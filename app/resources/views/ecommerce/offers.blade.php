@pushOnce('styles')
    <style>
        :root {
            --spacing-breakout: 1600px;
            --spacing-content: 1440px;
        }

        .hero-image {
            object-position: 70% 50%;
        }

        .hero-gradient {
            background: linear-gradient(
                to right,
                alpha(from var(--color-slate-950) / 90%),
                alpha(from var(--color-slate-950) / 55%) 30%,
                transparent 50%
            );
        }
    </style>
@endpushOnce

<x-layouts.main :$location :$title>
    <section class="full-width">
        <div class="breakout py-5">
            <div class="bg-background-400 dark relative isolate flex items-center overflow-hidden rounded-4xl px-6 py-12 sm:px-10 lg:h-96 lg:px-16 lg:py-0">
                <img
                    src="{{ Vite::image('offers-header.webp') }}"
                    alt=""
                    class="hero-image absolute inset-0 size-full object-cover opacity-50 sm:opacity-90"
                />

                <div class="hero-gradient absolute inset-0"></div>

                <div class="relative max-w-2xl">
                    <p class="text-primary-300 text-xs font-bold tracking-[0.2em] uppercase">Fino a esaurimento</p>

                    <h1 class="font-heading mt-6 max-w-2xl text-4xl font-semibold tracking-[-0.04em] text-white sm:text-6xl lg:text-7xl">
                        Angolo delle offerte
                    </h1>

                    <p class="text-heading-400 mt-5 max-w-lg text-sm leading-7 sm:text-base sm:text-white/70">
                        Capi già stampati a prezzo ridotto. Scegli la combinazione di taglia, colore e stampa che fa per
                        te.
                    </p>
                </div>
            </div>
        </div>

        <livewire:shop.offer-list />
    </section>
</x-layouts.main>
