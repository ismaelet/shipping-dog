<x-layouts.main title="Pagamento ordine #{{ $order->id }}">
    <div class="grid gap-8 py-10 sm:py-14">
        <header class="grid gap-3">
            <p class="text-primary-400 flex items-center gap-2 text-sm font-semibold">
                <x-icon-lock class="size-4" />
                Checkout sicuro
            </p>
            <x-heading variant="section-small" level="1">Completa il pagamento</x-heading>
            <p>Un ultimo passo per confermare il tuo ordine.</p>
        </header>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-10">
            <section class="card grid gap-6 p-5 sm:p-8" aria-labelledby="nexi-card-title">
                <div class="border-border-400 flex items-center justify-between gap-4 border-b pb-5">
                    <div class="grid gap-1">
                        <x-heading id="nexi-card-title" variant="article-small" level="2">Carta di credito o debito</x-heading>
                        <p class="text-sm">Pagamento gestito da Nexi</p>
                    </div>
                    <x-icon-credit-card class="text-primary-400 size-8 shrink-0" />
                </div>

                <form
                    data-nexi-build
                    data-sdk="{{ route('nexi.orders.build.sdk', ['order' => $order, 'payment' => $payment]) }}"
                    data-origin="{{ app(\App\Services\Payments\NexiService::class)->buildDomain() }}"
                    data-integrity="{{ $payment->build_sri_hash }}"
                    data-field-css="{{ Vite::asset('resources/css/nexi-fields.css') }}"
                    data-email-supplied="{{ $payment->build_email_supplied ? '1' : '0' }}"
                    data-flow="{{ json_encode($flow) }}"
                    method="POST"
                    action="{{ route('nexi.orders.build.finalize', ['order' => $order, 'payment' => $payment]) }}"
                    class="grid gap-5"
                >
                    @csrf
                    <div data-nexi-fields class="grid grid-cols-2 gap-x-4 gap-y-4"></div>
                    <p data-nexi-status role="status" aria-live="polite" class="text-sm">Caricamento dei campi sicuri Nexi…</p>
                    <div class="border-border-400 border-t pt-5 text-sm leading-relaxed">
                        <x-checkbox
                            name="privacy"
                            value="1"
                            required
                            text="Ho letto l'<a href='https://www.nexi.it/privacy/xpay.html' target='_blank' rel='noopener noreferrer' class='text-link'>informativa privacy Nexi</a>."
                        />
                    </div>
                    <x-button type="button" data-nexi-confirm disabled class="w-full">
                        <x-icon-lock />
                        Paga {{ number_format($payment->amount / 100, 2, ',', '.') }} €
                    </x-button>
                    <p class="text-center text-xs leading-relaxed">La tua banca potrebbe richiedere un'autenticazione per autorizzare il pagamento.</p>
                    <noscript>Abilita JavaScript per utilizzare i campi sicuri Nexi.</noscript>
                </form>
            </section>

            <aside class="card grid gap-6 p-5 sm:p-7" aria-labelledby="nexi-summary-title">
                <div class="grid gap-2">
                    <x-heading id="nexi-summary-title" variant="article-small" level="2">Il tuo ordine</x-heading>
                    <p class="text-sm">Ordine #{{ $order->id }}</p>
                </div>
                <div class="border-border-400 flex items-center justify-between gap-4 border-y py-5">
                    <span class="text-heading-400 font-semibold">Totale da pagare</span>
                    <span class="text-heading-400 font-heading text-2xl font-semibold">{{ number_format($payment->amount / 100, 2, ',', '.') }} €</span>
                </div>
                <p class="flex items-start gap-3 text-sm leading-relaxed">
                    <x-icon-lock class="text-primary-400 mt-1 size-4 shrink-0" />
                    <span>I dati della carta sono protetti e gestiti direttamente da Nexi.</span>
                </p>
                <x-button href="{{ $order->recapUrl() }}" variant="secondary" size="sm">
                    <x-icon-arrow-left />
                    Visualizza ordine
                </x-button>
            </aside>
        </div>
    </div>
</x-layouts.main>
