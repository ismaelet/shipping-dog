<x-layouts.main title="Pagamento ordine #{{ $order->id }}">
    <div class="grid gap-8 py-12">
        <x-heading variant="section">Paga con carta</x-heading>
        <p>Ordine #{{ $order->id }} — Totale: {{ number_format($payment->amount / 100, 2, ',', '.') }} €</p>
        <p>I dati della carta vengono inseriti nei campi sicuri Nexi. La tua banca potrebbe richiedere un'autenticazione.</p>

        <form
            data-nexi-build
            data-sdk="{{ route('nexi.orders.build.sdk', ['order' => $order, 'payment' => $payment]) }}"
            data-origin="{{ app(\App\Services\Payments\NexiService::class)->buildDomain() }}"
            data-integrity="{{ $payment->build_sri_hash }}"
            data-flow="{{ json_encode($flow) }}"
            method="POST"
            action="{{ route('nexi.orders.build.finalize', ['order' => $order, 'payment' => $payment]) }}"
            class="grid gap-6"
        >
            @csrf
            <div data-nexi-fields class="grid gap-4"></div>
            <p data-nexi-status role="status" aria-live="polite">Caricamento dei campi sicuri Nexi…</p>
            <label class="flex items-start gap-3">
                <input type="checkbox" name="privacy" value="1" required />
                <span>Ho letto l'<a href="https://www.nexi.it/privacy/xpay.html" target="_blank" rel="noopener noreferrer" class="text-link">informativa privacy Nexi</a>.</span>
            </label>
            <div>
                <x-button type="button" data-nexi-confirm disabled>
                    <x-icon-credit-card />
                    Paga {{ number_format($payment->amount / 100, 2, ',', '.') }} €
                </x-button>
            </div>
            <noscript>Abilita JavaScript per utilizzare i campi sicuri Nexi.</noscript>
        </form>
        @include('ecommerce.cart.nexi-recap-link')
    </div>
</x-layouts.main>
