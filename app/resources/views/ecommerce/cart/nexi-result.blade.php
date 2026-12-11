<x-layouts.main title="Pagamento ordine #{{ $order->id }}">
    <div
        class="grid content-center justify-items-center gap-8 py-20 text-center"
        @if ($state['poll'])
            data-nexi-result
            data-status-url="{{ route('nexi.orders.status', ['order' => $order, 'return_token' => $payment->return_token]) }}"
        @endif
    >
        <x-heading variant="section">Pagamento ordine #{{ $order->id }}</x-heading>

        <div class="grid gap-4" aria-live="polite" aria-atomic="true">
            <x-heading variant="article" data-nexi-result-title>{{ $state['title'] }}</x-heading>
            <p data-nexi-result-message>{{ $state['message'] }}</p>
            @if ($state['poll'])
                <p data-nexi-result-updates class="text-sm">La pagina si aggiorna automaticamente.</p>
            @endif
            <p>Totale: {{ number_format($payment->amount / 100, 2, ',', '.') }} €</p>
        </div>

        @include('ecommerce.cart.nexi-recap-link')
    </div>
</x-layouts.main>
