<x-layouts.form
    title="Pagamento ordine #{{ $order->id }}"
    method="POST"
    action="{{ route('nexi.orders.store', $order) }}"
>
    <x-slot name="body">
        @if ($payment?->canRequestRetry())
            <input type="hidden" name="retry_payment_id" value="{{ $payment->id }}" />
            <p class="text-center">Verificheremo il pagamento precedente con Nexi. Un nuovo pagamento sarà disponibile solo se Nexi conferma l'annullamento. Se hai già pagato, attendi la conferma.</p>
        @elseif (! $payment || $payment->canResume())
            <p class="text-center">{{ ($payment?->checkout_mode ?? config('services.nexi.checkout')) === 'build' ? 'Continua per inserire i dati della carta nei campi sicuri Nexi su questo sito.' : 'Continua sul sito sicuro Nexi per pagare con carta.' }} Se hai già pagato, attendi la conferma senza ripetere il pagamento.</p>
        @else
            <p class="text-center">Pagamento Nexi in verifica. Contatta l'assistenza prima di riprovare.</p>
        @endif
    </x-slot>

    <x-slot name="footer">
        @if (! $payment || $payment->canResume() || $payment->canRequestRetry())
            <x-button type="submit">
                <x-icon-credit-card />
                {{ $payment?->canRequestRetry() ? 'Riprova pagamento' : ($payment ? 'Riprendi pagamento' : 'Paga con Nexi') }}
            </x-button>
        @endif
    </x-slot>
</x-layouts.form>
