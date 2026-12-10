<x-layouts.form
    title="Pagamento ordine #{{ $order->id }}"
    method="POST"
    action="{{ route('nexi.orders.store', $order) }}"
>
    <x-slot name="body">
        @if (! $payment || $payment->canResume())
            <p class="text-center">Continua sul sito sicuro Nexi per pagare con carta. Se hai già pagato, attendi la conferma senza ripetere il pagamento.</p>
        @else
            <p class="text-center">Pagamento Nexi in verifica. Contatta l'assistenza prima di riprovare.</p>
        @endif
    </x-slot>

    <x-slot name="footer">
        @if (! $payment || $payment->canResume())
            <x-button type="submit">
                <x-icon-credit-card />
                {{ $payment ? 'Riprendi pagamento' : 'Paga con Nexi' }}
            </x-button>
        @endif
    </x-slot>
</x-layouts.form>
