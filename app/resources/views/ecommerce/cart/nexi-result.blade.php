<x-layouts.main title="Pagamento ordine #{{ $order->id }}">
    <div class="grid content-center justify-items-center gap-8 py-20 text-center">
        <x-heading variant="section">Pagamento ordine #{{ $order->id }}</x-heading>

        <div class="grid gap-4">
            @if ($payment->status === 'paid')
                <x-heading variant="article">Pagamento ricevuto</x-heading>
                <p>{{ in_array($payment->fulfillment_status, ['confirmed', 'fulfilled']) ? 'Ordine confermato.' : 'Conferma ordine in elaborazione.' }}</p>
            @elseif (in_array($payment->status, ['failed', 'cancelled']))
                <x-heading variant="article">Pagamento non completato</x-heading>
                <p>
                    Torna all'ordine per verificare se puoi riprovare il pagamento.
                    Se l'opzione non è disponibile, contatta l'assistenza.
                </p>
            @else
                <x-heading variant="article">In attesa della conferma Nexi</x-heading>
                <p>Aggiorna questa pagina tra qualche istante. Non ripetere il pagamento.</p>
            @endif

            <p>Totale: {{ number_format($payment->amount / 100, 2, ',', '.') }} €</p>
        </div>

        @include('ecommerce.cart.nexi-recap-link')
    </div>
</x-layouts.main>
