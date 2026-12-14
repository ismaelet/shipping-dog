<?php

namespace App\Http\Controllers\Services\Nexi;

use App\Helpers\EcommerceHelper;
use App\Http\Controllers\Controller;
use App\Models\Ecommerce\Order;
use App\Models\Ecommerce\PaymentMethod;
use App\Models\NexiPayment;
use App\Services\Ecommerce\InventoryCart;
use App\Services\Payments\NexiOrderSnapshot;
use App\Services\Payments\NexiPaymentReconciliation;
use App\Services\Payments\NexiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class NexiController extends Controller
{
    public function __construct(private readonly NexiService $nexi) {}

    public function create(Request $request, Order $order): Response|RedirectResponse
    {
        $this->authorizeCustomer($request, $order);
        abort_unless(in_array((int) $order->status, [0, 1], true), 409);
        abort_unless((int) $order->payment_method_id === 2 && PaymentMethod::allowedFor($order)->whereKey(2)->exists(), 422);

        $payment = $order->nexiPayments()->latest('id')->first();

        if ($payment?->checkout_mode === 'build' && $payment->canResume()) {
            return redirect()->route('nexi.orders.build', ['order' => $order, 'payment' => $payment]);
        }

        return $this->paymentView('ecommerce.cart.nexi-start', compact('order', 'payment'));
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeCustomer($request, $order);

        try {
            $this->nexi->assertConfigured();
            if (! in_array(config('services.nexi.checkout'), ['hpp', 'build'], true)) {
                throw new \InvalidArgumentException('Unknown Nexi checkout mode.');
            }
            [$payment, $initialize] = DB::transaction(function () use ($order, $request) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless(in_array((int) $order->status, [0, 1], true), 409);
                abort_unless((int) $order->payment_method_id === 2 && PaymentMethod::allowedFor($order)->whereKey(2)->exists(), 422);
                abort_if($order->isEmpty() || ! $order->address, 422);
                app(InventoryCart::class)->assertReserved($order);

                $amount = $this->nexi->amountInCents((string) $order->getRawOriginal('price'));
                $payment = $order->nexiPayments()->latest('id')->first();

                if ($request->has('retry_payment_id')) {
                    abort_unless($payment && is_scalar($request->input('retry_payment_id'))
                        && (string) $payment->id === (string) $request->input('retry_payment_id')
                        && $payment->canRequestRetry(), 409);
                    abort_unless($payment->amount === $amount && $payment->order_fingerprint
                        && hash_equals($payment->order_fingerprint, app(NexiOrderSnapshot::class)->fingerprint($order)), 409);

                    // The order lock serializes retry POSTs and notifications. Never trust a cached cancellation.
                    foreach ($order->nexiPayments()->orderBy('id')->get() as $previous) {
                        if ($previous->initialization_status !== 'ready'
                            || app(NexiPaymentReconciliation::class)->reconcile($previous->id, requireCurrentProviderState: true) !== 'cancelled') {
                            return [$previous->fresh(), false];
                        }
                    }
                    $payment = null;
                }

                if ($payment) {
                    abort_unless($payment->status === 'pending', 409, 'Il tentativo precedente richiede verifica prima di un nuovo pagamento.');
                    abort_unless($payment->amount === $amount && $payment->order_fingerprint
                        && hash_equals($payment->order_fingerprint, app(NexiOrderSnapshot::class)->fingerprint($order)), 409);

                    if ($payment->initialization_status === 'ready') {
                        abort_unless($payment->security_token && ($payment->checkout_mode === 'build' ? $payment->build_session_id : $payment->hosted_page_url), 409);
                        abort_unless($payment->canResume(), 409, 'Sessione scaduta. Torna all\'ordine per verificare e riprovare il pagamento.');

                        return [$payment, false];
                    }

                    abort_unless($payment->initialization_status === 'not_started', 409, 'L\'inizializzazione richiede verifica prima di essere ripetuta.');
                    $payment->update(['initialization_status' => 'creating']);

                    return [$payment, true];
                }

                $order->update([
                    'status' => EcommerceHelper::statusFromTag('received'),
                    'token' => Str::random(64),
                ]);
                $payment = $order->nexiPayments()->create([
                    'checkout_mode' => config('services.nexi.checkout'),
                    'transaction_id' => 'SD'.Str::upper(Str::random(16)),
                    'amount' => $amount,
                    'currency' => 'EUR',
                    'status' => 'pending',
                    'initialization_status' => 'creating',
                    'return_token' => Str::random(64),
                    'order_fingerprint' => app(NexiOrderSnapshot::class)->fingerprint($order->fresh()),
                ]);

                return [$payment, true];
            }, 3);
        } catch (\InvalidArgumentException $exception) {
            Log::error('Nexi initialization configuration or amount invalid', ['order_id' => $order->id]);
            abort(503, 'Pagamento temporaneamente non disponibile.');
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Nexi initialization failed', ['order_id' => $order->id, 'exception' => $exception::class]);
            abort(503, 'Pagamento temporaneamente non disponibile.');
        }

        $request->session()->put('nexi_order_id', $payment->order_id);
        $request->session()->put('nexi_recaps.'.$payment->order_id, true);
        if ((string) $request->session()->get('cart_id') === (string) $payment->order_id) {
            $request->session()->forget('cart_id');
        }

        if ($initialize) {
            try {
                $initializer = $payment->checkout_mode === 'build' ? 'createBuildSession' : 'createHostedPage';
                $arguments = [
                    $payment->transaction_id,
                    $payment->amount,
                    route('nexi.orders.result', ['order' => $payment->order_id, 'return_token' => $payment->return_token, 'orderId' => $payment->transaction_id]),
                    route('nexi.orders.cancel', ['order' => $payment->order_id, 'return_token' => $payment->return_token, 'orderId' => $payment->transaction_id]),
                    route('nexi.orders.notification'),
                ];
                if ($payment->checkout_mode === 'build') {
                    $arguments[] = $order->address?->email;
                }
                $session = $this->nexi->{$initializer}(...$arguments);

                DB::transaction(function () use ($payment, $session) {
                    $locked = NexiPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    abort_unless($locked->initialization_status === 'creating', 409);
                    $locked->update([
                        ...$session,
                        'initialization_status' => 'ready',
                        'initialized_at' => now(),
                    ]);
                }, 3);
                $payment = $payment->fresh();
            } catch (Throwable $exception) {
                NexiPayment::whereKey($payment->id)->where('initialization_status', 'creating')
                    ->update(['initialization_status' => 'review']);
                Log::error('Nexi initialization outcome requires reconciliation', [
                    'payment_id' => $payment->id,
                    'exception' => $exception::class,
                ]);
                abort(503, 'Pagamento temporaneamente non disponibile. Contatta l\'assistenza prima di riprovare.');
            }
        }

        if ($request->has('retry_payment_id') && ! $initialize) {
            return redirect()->route('nexi.orders.result', ['order' => $payment->order_id, 'return_token' => $payment->return_token]);
        }

        if ($payment->checkout_mode === 'build') {
            return redirect()->route('nexi.orders.build', ['order' => $order, 'payment' => $payment]);
        }

        return redirect()->away($payment->hosted_page_url)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function build(Request $request, Order $order, NexiPayment $payment): Response|RedirectResponse
    {
        $this->authorizeCustomer($request, $order);
        abort_unless($payment->order_id === $order->id && $payment->checkout_mode === 'build', 404);
        if (! $payment->canResume()) {
            return $this->buildResult($payment);
        }
        abort_unless(in_array((int) $order->status, [0, 1], true)
            && PaymentMethod::allowedFor($order)->whereKey(2)->exists()
            && $order->nexiPayments()->latest('id')->value('id') === $payment->id, 409);
        try {
            $flow = $this->nexi->buildState($payment->build_session_id);
        } catch (Throwable $exception) {
            Log::warning('Nexi Build session unavailable', ['payment_id' => $payment->id, 'exception' => $exception::class]);
            abort(503, 'Sessione Nexi non disponibile o scaduta. Contatta l’assistenza prima di riprovare.');
        }

        return $this->paymentView('ecommerce.cart.nexi-build', compact('order', 'payment', 'flow'));
    }

    public function finalizeBuild(Request $request, Order $order, NexiPayment $payment): RedirectResponse
    {
        $this->authorizeCustomer($request, $order);
        abort_unless($payment->order_id === $order->id && $payment->checkout_mode === 'build', 404);
        $request->validate(['privacy' => ['accepted']]);
        try {
            // Commit the claim before a potentially charging call, including across independent workers.
            [$payment, $flow, $finalize] = DB::transaction(function () use ($order, $payment) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $payment = NexiPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($payment->finalization_status !== 'not_started' || $payment->status !== 'pending') {
                    return [$payment, null, false];
                }
                abort_unless((int) $order->status === EcommerceHelper::statusFromTag('received')
                    && (int) $order->payment_method_id === 2
                    && PaymentMethod::allowedFor($order)->whereKey(2)->exists()
                    && $order->nexiPayments()->latest('id')->value('id') === $payment->id
                    && $payment->initialization_status === 'ready'
                    && $payment->currency === 'EUR'
                    && $payment->amount === $this->nexi->amountInCents((string) $order->getRawOriginal('price'))
                    && $payment->order_fingerprint
                    && hash_equals($payment->order_fingerprint, app(NexiOrderSnapshot::class)->fingerprint($order)), 409);
                $flow = $this->nexi->buildState($payment->build_session_id);
                abort_unless(in_array($flow['state'], ['READY_FOR_PAYMENT', 'PAYMENT_COMPLETE', 'REDIRECTED_TO_EXTERNAL_DOMAIN'], true), 409);
                $finalize = $flow['state'] === 'READY_FOR_PAYMENT';
                $payment->update([
                    'finalization_status' => $finalize ? 'processing' : 'complete',
                    'build_redirect_url' => $flow['url'] ?? null,
                ]);

                return [$payment, $flow, $finalize];
            }, 3);
            if ($finalize) {
                try {
                    $flow = $this->nexi->finalizeBuild($payment->build_session_id);
                    $payment->update(['finalization_status' => 'complete', 'build_redirect_url' => $flow['url'] ?? null]);
                } catch (Throwable $exception) {
                    NexiPayment::whereKey($payment->id)->update(['finalization_status' => 'review']);
                    throw $exception;
                }
            }
            if (($flow['state'] ?? null) === 'PAYMENT_COMPLETE') {
                app(NexiPaymentReconciliation::class)->reconcile($payment->id);
            }
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Nexi Build payment requires verification', ['payment_id' => $payment->id, 'exception' => $exception::class]);
            abort(503, 'Pagamento in verifica. Non ripetere il pagamento; contatta l’assistenza.');
        }
        if ($payment->status === 'pending' && $payment->build_redirect_url) {
            return redirect()->away($payment->build_redirect_url)->withHeaders([
                'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            ]);
        }

        return $this->buildResult($payment);
    }

    public function buildSdk(Request $request, Order $order, NexiPayment $payment): Response
    {
        $this->authorizeCustomer($request, $order);
        abort_unless($payment->order_id === $order->id && $payment->checkout_mode === 'build'
            && $payment->initialization_status === 'ready', 404);
        try {
            $script = $this->nexi->buildSdk($payment->build_sri_hash);
        } catch (Throwable $exception) {
            Log::warning('Nexi SDK unavailable', ['payment_id' => $payment->id, 'exception' => $exception::class]);
            abort(503);
        }

        return response($script)->withHeaders([
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function buildResult(NexiPayment $payment): RedirectResponse
    {
        return redirect()->route('nexi.orders.result', ['order' => $payment->order_id, 'return_token' => $payment->return_token])
            ->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function notification(Request $request): Response
    {
        if (! $request->isJson()) {
            return response('JSON notification required', 415);
        }

        $data = $request->json()->all();
        $orderId = data_get($data, 'operation.orderId');
        $securityToken = $data['securityToken'] ?? null;
        if (! is_string($orderId) || ! is_string($securityToken) || $securityToken === '') {
            return response('Invalid notification', 403);
        }

        $payment = NexiPayment::where('provider_order_id', $orderId)->first();
        if (! $payment) {
            return response('Payment not found', 404);
        }
        if (! is_string($payment->security_token) || ! hash_equals($payment->security_token, $securityToken)) {
            return response('Invalid notification', 403);
        }

        try {
            abort_unless($payment->currency === 'EUR', 422);
            app(NexiPaymentReconciliation::class)->reconcile($payment->id);
        } catch (Throwable $exception) {
            Log::error('Nexi notification verification failed', [
                'payment_id' => $payment->id,
                'exception' => $exception::class,
            ]);

            return response('Verification error', 503);
        }

        return response('OK');
    }

    public function result(Request $request, Order $order): Response
    {
        $payment = $this->paymentFromReturnToken($request, $order);
        $request->session()->put('nexi_recaps.'.$order->id, true);
        $state = $payment->resultState();

        return $this->paymentView('ecommerce.cart.nexi-result', compact('order', 'payment', 'state'));
    }

    public function status(Request $request, Order $order): JsonResponse
    {
        $payment = $this->paymentFromReturnToken($request, $order);

        return response()->json($payment->resultState())->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function paymentFromReturnToken(Request $request, Order $order): NexiPayment
    {
        $token = $request->query('return_token');
        abort_unless(is_string($token) && strlen($token) === 64, 403);
        $payment = $order->nexiPayments()->where('return_token', $token)->first();
        abort_unless($payment, 403);

        return $payment;
    }

    public function cancel(Request $request, Order $order): Response
    {
        return $this->result($request, $order);
    }

    private function paymentView(string $view, array $data): Response
    {
        return response()->view($view, $data)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function authorizeCustomer(Request $request, Order $order): void
    {
        if ($order->user_id) {
            abort_unless($request->user() && (string) $request->user()->id === (string) $order->user_id, 403);

            return;
        }

        abort_unless((string) $request->session()->get('cart_id') === (string) $order->id
            || (string) $request->session()->get('nexi_order_id') === (string) $order->id, 403);
    }
}
