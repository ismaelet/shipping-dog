<?php

use App\Models\Ecommerce\Order;
use App\Models\NexiPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe('shipping_dog_test');
    config([
        'app.url' => 'https://shipping-dog.test',
        'services.nexi.checkout' => 'build',
        'services.nexi.sandbox' => true,
        'services.nexi.sandbox_api_key' => 'test-build-api-key',
        'services.nexi.test_order_id' => null,
        'services.nexi.external_operations_enabled' => false,
    ]);
    URL::forceRootUrl('https://shipping-dog.test');
    URL::forceScheme('https');
    DB::table('payment_methods')->updateOrInsert(['id' => 2], ['tag' => 'nexi', 'name' => 'Carta', 'desc' => '', 'active' => 1]);
    $this->order = Order::create(['price' => '12.34', 'payment_method_id' => 2, 'shipping_method_id' => 11, 'status' => 0, 'step' => 4]);
    DB::table('addresses')->insert(['order_id' => $this->order->id, 'full_name' => 'Build Buyer', 'address' => 'Test street', 'city' => 'Test', 'email' => 'buyer@example.test']);
    DB::table('order_items')->insert(['order_id' => $this->order->id, 'quantity' => 1, 'total_amount_to_pay' => '12.34']);
    $this->withSession(['cart_id' => $this->order->id]);
    $this->fields = [['id' => 'PAY_WITH_CARD', 'type' => 'ACTION', 'class' => 'CARD', 'src' => 'https://xpaysandbox.nexigroup.com/phoenix-0.0/v3/?id=PAY_WITH_CARD&sessionid=build-session']];
    $this->state = 'PAYMENT_METHOD_SELECTION';
    $this->finalState = 'PAYMENT_COMPLETE';
    $this->result = 'EXECUTED';
    $this->timeout = false;
    $this->initialization = null;
    $this->sdkScript = 'class Build {}';
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if (str_ends_with($path, '/hfsdk.js')) {
            return Http::response($this->sdkScript);
        }
        if (str_ends_with($path, '/orders/build')) {
            return Http::response($this->initialization ?? [
                'fields' => $this->fields, 'securityToken' => 'build-notification-secret',
                'sessionId' => 'build-session', 'sriHash' => 'sha384-'.base64_encode(hash('sha384', $this->sdkScript, true)),
            ]);
        }
        if (str_ends_with($path, '/build/state')) {
            return Http::response(['sessionId' => 'build-session', 'state' => $this->state, 'fieldSet' => ['fields' => $this->fields]]);
        }
        if (str_ends_with($path, '/build/finalize_payment')) {
            if ($this->timeout) {
                throw new ConnectionException('simulated timeout');
            }

            return Http::response(['state' => $this->finalState, 'url' => 'https://bank.example/authenticate']);
        }
        if (str_contains($path, '/orders/')) {
            return Http::response(['operations' => [[
                'orderId' => basename($path), 'operationType' => 'AUTHORIZATION',
                'operationResult' => $this->result, 'operationAmount' => '1234', 'operationCurrency' => 'EUR',
            ]]]);
        }
        throw new RuntimeException('Unexpected provider request');
    });
    $this->start = fn () => $this->post(route('nexi.orders.store', $this->order));
    $this->finalize = fn () => $this->post(route('nexi.orders.build.finalize', ['order' => $this->order, 'payment' => NexiPayment::first()]), ['privacy' => 1]);
});

it('creates a Build v3 session once and renders only safe iframe data on our website', function () {
    $this->get(route('nexi.orders.create', $this->order))->assertOk();
    Http::assertNothingSent();
    ($this->start)()->assertRedirect();
    $payment = NexiPayment::first();
    expect($payment->build_email_supplied)->toBeTrue();
    ($this->start)()->assertRedirect(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]));
    expect(NexiPayment::count())->toBe(1);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['version'] === '3'
        && $request['merchantUrl'] === 'https://shipping-dog.test'
        && $request['order']['customerInfo']['cardHolderEmail'] === 'buyer@example.test'
        && $request['paymentSession']['captureType'] === 'IMPLICIT'
        && $request['paymentSession']['amount'] === '1234'
        && $request['order']['currency'] === 'EUR');
    $this->get(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]))
        ->assertOk()->assertSee('data-nexi-build', false)->assertSee('informativa privacy Nexi')
        ->assertDontSee('test-build-api-key')->assertDontSee('build-notification-secret')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect(DB::table('nexi_payments')->value('build_session_id'))->not->toBe('build-session');
    expect($payment->toArray())->not->toHaveKeys(['build_session_id', 'build_fields', 'security_token']);
});

it('independently verifies completion and never finalizes twice', function () {
    ($this->start)();
    $this->state = 'READY_FOR_PAYMENT';
    ($this->finalize)()->assertRedirect();
    expect(NexiPayment::first()->status)->toBe('paid');
    expect(NexiPayment::first()->finalization_status)->toBe('complete');
    ($this->finalize)()->assertRedirect();
    Http::assertSentCount(4); // init, state, finalize, independent order verification
    expect($this->order->fresh()->status)->toBe(1); // browser cannot fulfill the order
});

it('opens embedded checkout directly from the payment selection POST', function () {
    $response = $this->post(route('cart.payment'), ['payment_method_id' => 2]);
    $payment = NexiPayment::firstOrFail();
    $response->assertRedirect(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]));
    expect($payment->checkout_mode)->toBe('build');
    expect(NexiPayment::count())->toBe(1);
    $this->get(route('nexi.orders.create', $this->order))
        ->assertRedirect(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]));
    Http::assertSentCount(1);
});

it('persists bank authentication redirects and reuses them without another finalize call', function () {
    ($this->start)();
    $this->state = 'READY_FOR_PAYMENT';
    $this->finalState = 'REDIRECTED_TO_EXTERNAL_DOMAIN';
    ($this->finalize)()->assertRedirect('https://bank.example/authenticate');
    ($this->finalize)()->assertRedirect('https://bank.example/authenticate');
    expect(NexiPayment::first()->status)->toBe('pending');
    Http::assertSentCount(3);
});

it('leaves uncertain finalization in review and never repeats the charge request', function () {
    ($this->start)();
    $this->state = 'READY_FOR_PAYMENT';
    $this->timeout = true;
    ($this->finalize)()->assertStatus(503);
    expect(NexiPayment::first()->finalization_status)->toBe('review');
    ($this->finalize)()->assertRedirect();
    Http::assertSentCount(2); // Laravel does not record fake requests that throw.
});

it('does not trust browser completion events or bypass privacy consent', function () {
    ($this->start)();
    $payment = NexiPayment::first();
    $this->post(route('nexi.orders.build.finalize', ['order' => $this->order, 'payment' => $payment]))->assertSessionHasErrors('privacy');
    ($this->finalize)()->assertStatus(409); // server says method selection, not ready
    expect($payment->fresh()->status)->toBe('pending');
    Http::assertSentCount(2);
});

it('handles SDK one-step completion without charging again and verifies the actual result', function () {
    ($this->start)();
    $this->state = 'PAYMENT_COMPLETE';
    $this->result = 'DECLINED';
    ($this->finalize)()->assertRedirect();
    expect(NexiPayment::first()->status)->toBe('failed');
    Http::assertSentCount(3); // no finalize call
});

it('requires ownership before accessing or finalizing embedded sessions', function () {
    ($this->start)();
    $payment = NexiPayment::first();
    $this->withSession(['cart_id' => null, 'nexi_order_id' => null]);
    $this->get(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]))->assertForbidden();
    ($this->finalize)()->assertForbidden();
    Http::assertSentCount(1);
});

it('blocks changed orders before sending a charge request', function () {
    ($this->start)();
    $this->order->update(['price' => '99.00']);
    $this->state = 'READY_FOR_PAYMENT';
    ($this->finalize)()->assertStatus(409);
    Http::assertSentCount(1);
});

it('preserves old Build sessions after switching new payments back to HPP', function () {
    ($this->start)();
    $payment = NexiPayment::first();
    config(['services.nexi.checkout' => 'hpp']);
    ($this->start)()->assertRedirect(route('nexi.orders.build', ['order' => $this->order, 'payment' => $payment]));
    Http::assertSentCount(1);
});

it('fails closed on malformed initialization without silently falling back to HPP', function () {
    $this->initialization = ['fields' => $this->fields, 'securityToken' => 'token', 'sessionId' => 'session', 'sriHash' => 'invalid'];
    ($this->start)()->assertStatus(503);
    expect(NexiPayment::first()->initialization_status)->toBe('review');
    ($this->start)()->assertStatus(409);
    Http::assertSentCount(1);
});

it('rejects untrusted iframe origins without falling back or repeating initialization', function (string $src) {
    $this->fields[0]['src'] = $src;
    ($this->start)()->assertStatus(503);
    expect(NexiPayment::first()->initialization_status)->toBe('review');
    ($this->start)()->assertStatus(409);
    Http::assertSentCount(1);
})->with([
    'https://xpaysandbox.nexigroup.com.attacker.example/card',
    'http://xpaysandbox.nexigroup.com/card',
    'javascript:alert(1)',
    'https://user:password@xpaysandbox.nexigroup.com/card',
]);

it('blocks unknown provider states before any finalization request', function () {
    ($this->start)();
    $this->state = 'UNKNOWN';
    ($this->finalize)()->assertStatus(503);
    expect(NexiPayment::first()->finalization_status)->toBe('not_started');
    Http::assertSentCount(2);
});

it('serves only integrity-verified SDK bytes without sending API credentials', function () {
    ($this->start)();
    $payment = NexiPayment::first();
    $url = route('nexi.orders.build.sdk', ['order' => $this->order, 'payment' => $payment]);
    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertSee('class Build {}', false);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/hfsdk.js') && ! $request->hasHeader('X-Api-Key'));
    $this->sdkScript = 'changed SDK';
    $this->get($url)->assertStatus(503);
    $this->withSession(['cart_id' => null, 'nexi_order_id' => null]);
    $this->get($url)->assertForbidden();
});
