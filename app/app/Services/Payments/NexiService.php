<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class NexiService
{
    public function assertConfigured(): void
    {
        $this->apiKey();
    }

    public function createHostedPage(
        string $orderId,
        int $amountInCents,
        string $resultUrl,
        string $cancelUrl,
        string $notificationUrl
    ): array {
        $response = $this->request()->post('/orders/hpp', $this->initializationPayload(
            $orderId, $amountInCents, $resultUrl, $cancelUrl, $notificationUrl,
        ));

        if (! $response->successful()) {
            throw new RuntimeException('Nexi HPP initialization returned HTTP '.$response->status().'.');
        }

        $data = $response->json();
        if (! is_array($data)
            || ! is_string($data['hostedPage'] ?? null)
            || ! is_string($data['securityToken'] ?? null)
            || $data['securityToken'] === ''
            || ! $this->isNexiHostedPage($data['hostedPage'])) {
            throw new RuntimeException('Nexi HPP initialization returned an invalid response.');
        }

        return [
            'provider_order_id' => $orderId,
            'hosted_page_url' => $data['hostedPage'],
            'security_token' => $data['securityToken'],
        ];
    }

    private function initializationPayload(string $orderId, int $amountInCents, string $resultUrl, string $cancelUrl, string $notificationUrl): array
    {
        if ($amountInCents <= 0 || $amountInCents > 99999999) {
            throw new InvalidArgumentException('Invalid payment amount.');
        }

        if (! preg_match('/^[a-zA-Z0-9_-]{1,27}$/', $orderId)) {
            throw new InvalidArgumentException('Invalid Nexi order ID.');
        }

        foreach ([$resultUrl, $cancelUrl, $notificationUrl] as $url) {
            if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || strlen($url) > 2048) {
                throw new InvalidArgumentException('Nexi requires public HTTPS callback URLs within protocol limits.');
            }
        }

        return [
            'order' => [
                'orderId' => $orderId,
                'amount' => (string) $amountInCents,
                'currency' => 'EUR',
            ],
            'paymentSession' => [
                'amount' => (string) $amountInCents,
                'actionType' => 'PAY',
                'captureType' => 'IMPLICIT',
                'resultUrl' => $resultUrl,
                'cancelUrl' => $cancelUrl,
                'notificationUrl' => $notificationUrl,
            ],
        ];
    }

    public function buildDomain(): string
    {
        return config('services.nexi.sandbox') ? 'https://xpaysandbox.nexigroup.com' : 'https://xpay.nexigroup.com';
    }

    public function buildSdk(string $expectedHash): string
    {
        // The provider SDK lacks cross-origin SRI/CORS headers. Serve only hash-verified bytes.
        // Do not use request(): API credentials must never be attached to a static SDK request.
        $response = Http::connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->get($this->buildDomain().'/monetaweb/resources/hfsdk.js');
        if (! $response->successful() || ! hash_equals($expectedHash, 'sha384-'.base64_encode(hash('sha384', $response->body(), true)))) {
            throw new RuntimeException('Nexi SDK integrity verification failed.');
        }

        return $response->body();
    }

    public function createBuildSession(string $orderId, int $amountInCents, string $resultUrl, string $cancelUrl, string $notificationUrl, ?string $checkoutEmail = null): array
    {
        $payload = $this->initializationPayload($orderId, $amountInCents, $resultUrl, $cancelUrl, $notificationUrl);
        $emailSupplied = $checkoutEmail !== null && filter_var($checkoutEmail, FILTER_VALIDATE_EMAIL) && strlen($checkoutEmail) <= 255;
        if ($emailSupplied) {
            $payload['order']['customerInfo']['cardHolderEmail'] = $checkoutEmail;
        }
        $merchantUrl = config('app.url');
        if (! is_string($merchantUrl) || ! preg_match('~^https://[a-zA-Z0-9.-]+$~D', $merchantUrl)) {
            throw new InvalidArgumentException('Build requires APP_URL to be an HTTPS origin without a trailing slash.');
        }
        $response = $this->request()->post('/orders/build', [...$payload, 'merchantUrl' => $merchantUrl, 'version' => '3']);
        $data = $response->json();
        if (! $response->successful() || ! is_array($data)
            || ! is_string($data['sessionId'] ?? null) || $data['sessionId'] === ''
            || ! is_string($data['securityToken'] ?? null) || $data['securityToken'] === ''
            || ! is_string($data['sriHash'] ?? null) || ! preg_match('/^sha384-[A-Za-z0-9+\/]{64}$/D', $data['sriHash'])) {
            throw new RuntimeException('Invalid Nexi Build initialization response.');
        }

        return [
            'provider_order_id' => $orderId,
            'security_token' => $data['securityToken'],
            'build_session_id' => $data['sessionId'],
            'build_fields' => $this->buildFields($data['fields'] ?? null),
            'build_sri_hash' => $data['sriHash'],
            'build_email_supplied' => $emailSupplied,
        ];
    }

    public function buildState(string $sessionId): array
    {
        $response = $this->request()->get('/build/state', ['sessionId' => $sessionId]);
        if (! $response->successful() || ! is_array($data = $response->json())
            || (isset($data['sessionId']) && $data['sessionId'] !== $sessionId)) {
            throw new RuntimeException('Unable to verify Nexi Build session state.');
        }

        return $this->buildFlow($data);
    }

    public function finalizeBuild(string $sessionId): array
    {
        // Never retry this call: an uncertain response may have charged the card.
        $response = $this->request()->post('/build/finalize_payment', ['sessionId' => $sessionId]);
        if (! $response->successful() || ! is_array($data = $response->json())) {
            throw new RuntimeException('Nexi Build finalization outcome requires verification.');
        }
        $flow = $this->buildFlow($data);
        if (! in_array($flow['state'], ['PAYMENT_COMPLETE', 'REDIRECTED_TO_EXTERNAL_DOMAIN'], true)) {
            throw new RuntimeException('Unexpected Nexi Build finalization state.');
        }

        return $flow;
    }

    private function buildFlow(array $data): array
    {
        $state = $data['state'] ?? null;
        if (! in_array($state, ['PAYMENT_METHOD_SELECTION', 'CARD_DATA_COLLECTION', 'READY_FOR_PAYMENT', 'REDIRECTED_TO_EXTERNAL_DOMAIN', 'PAYMENT_COMPLETE'], true)) {
            throw new RuntimeException('Unknown Nexi Build state.');
        }
        $flow = ['state' => $state];
        if (in_array($state, ['PAYMENT_METHOD_SELECTION', 'CARD_DATA_COLLECTION'], true)) {
            $flow['fields'] = $this->buildFields(data_get($data, 'fieldSet.fields'));
        }
        if ($state === 'REDIRECTED_TO_EXTERNAL_DOMAIN') {
            $url = $data['url'] ?? null;
            if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
                || parse_url($url, PHP_URL_SCHEME) !== 'https'
                || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
                throw new RuntimeException('Invalid Nexi authentication redirect.');
            }
            $flow['url'] = $url;
        }

        // Deliberately omit operation/card data. Only GET /orders can confirm payment.
        return $flow;
    }

    private function buildFields(mixed $fields): array
    {
        if (! is_array($fields) || ! array_is_list($fields) || $fields === []) {
            throw new RuntimeException('Missing Nexi Build fields.');
        }
        $allowed = ['PAY_WITH_CARD', 'CARD_NUMBER', 'EXPIRATION_DATE', 'SECURITY_CODE', 'CARDHOLDER_NAME', 'CARDHOLDER_SURNAME', 'CARDHOLDER_EMAIL', 'PRIVACY_CONDITIONS'];
        $safe = [];
        foreach ($fields as $field) {
            if (! is_array($field)) {
                throw new RuntimeException('Invalid Nexi Build field.');
            }
            if (($field['class'] ?? null) === 'APM') {
                continue;
            }
            $src = $field['src'] ?? null;
            if (! in_array($field['id'] ?? null, $allowed, true)
                || ! is_string($src) || ! filter_var($src, FILTER_VALIDATE_URL)
                || ! str_starts_with($src, $this->buildDomain().'/')
                || ! in_array($field['type'] ?? null, ['TEXT', 'ACTION'], true)) {
                throw new RuntimeException('Untrusted Nexi Build field.');
            }
            $safe[] = ['id' => $field['id'], 'src' => $src, 'type' => $field['type']];
        }
        if ($safe === []) {
            throw new RuntimeException('Card payment is unavailable on this Nexi terminal.');
        }

        return $safe;
    }

    /**
     * Return the provider's current state based only on executed order operations.
     */
    public function orderStatus(string $providerOrderId, int $expectedAmount): string
    {
        $response = $this->request()->get('/orders/'.rawurlencode($providerOrderId));

        if (! $response->successful()) {
            throw new RuntimeException('Nexi order verification returned HTTP '.$response->status().'.');
        }

        $data = $response->json();
        if (! is_array($data) || ! is_array($data['operations'] ?? null)) {
            throw new RuntimeException('Nexi order verification returned an invalid response.');
        }

        $authorized = false;
        $failure = null;
        $uncertain = false;
        foreach ($data['operations'] as $operation) {
            if (! is_array($operation)) {
                $uncertain = true;

                continue;
            }

            $type = strtoupper((string) ($operation['operationType'] ?? ''));
            $result = strtoupper((string) ($operation['operationResult'] ?? ''));
            if (! $this->operationMatchesExpectedPayment($operation, $providerOrderId, $expectedAmount)) {
                $uncertain = true;

                continue;
            }

            if (in_array($type, ['CAPTURE', 'AUTHORIZATION'], true) && $result === 'EXECUTED') {
                return 'paid';
            }

            if ($type === 'AUTHORIZATION' && $result === 'AUTHORIZED') {
                $authorized = true;
            }

            if (in_array($type, ['AUTHORIZATION', 'CAPTURE'], true)
                && in_array($result, ['DECLINED', 'DENIED_BY_RISK', 'THREEDS_FAILED', 'FAILED', 'CANCELED'], true)) {
                $failure = $result === 'CANCELED' && $failure !== 'failed' ? 'cancelled' : 'failed';
            } elseif (! ($type === 'AUTHORIZATION' && $result === 'AUTHORIZED')) {
                $uncertain = true;
            }
        }

        return $authorized ? 'authorized' : ($uncertain ? 'pending' : ($failure ?? 'pending'));
    }

    public function amountInCents(string $price): int
    {
        if (! preg_match('/^([0-9]{1,6})(?:\.([0-9]{1,2}))?$/', $price, $parts)) {
            throw new InvalidArgumentException('Invalid payment amount.');
        }

        $amount = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($amount <= 0 || $amount > 99999999) {
            throw new InvalidArgumentException('Invalid payment amount.');
        }

        return $amount;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'X-Api-Key' => $this->apiKey(),
                'Correlation-Id' => (string) Str::uuid(),
            ])
            ->connectTimeout(5)
            ->timeout(15)
            ->baseUrl($this->baseUrl());
    }

    private function apiKey(): string
    {
        $apiKey = config('services.nexi.sandbox')
            ? config('services.nexi.sandbox_api_key')
            : config('services.nexi.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw new InvalidArgumentException('Nexi REST API key is not configured.');
        }

        return $apiKey;
    }

    private function baseUrl(): string
    {
        return config('services.nexi.sandbox')
            ? 'https://xpaysandbox.nexigroup.com/api/phoenix-0.0/psp/api/v1'
            : 'https://xpay.nexigroup.com/api/phoenix-0.0/psp/api/v1';
    }

    private function isNexiHostedPage(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === 'nexigroup.com' || str_ends_with($host, '.nexigroup.com');
    }

    private function operationMatchesExpectedPayment(array $operation, string $providerOrderId, int $expectedAmount): bool
    {
        $amount = $operation['operationAmount'] ?? null;
        $currency = $operation['operationCurrency'] ?? null;

        return ($operation['orderId'] ?? null) === $providerOrderId
            && (is_string($amount) || is_int($amount))
            && preg_match('/^[0-9]{1,8}$/', (string) $amount) === 1
            && (int) $amount === $expectedAmount
            && $currency === 'EUR';
    }
}
