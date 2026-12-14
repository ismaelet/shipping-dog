<div class="py-16 md:py-20">
    <header class="border-border-400 mb-10 flex flex-col gap-6 border-b pb-8 md:flex-row md:items-end md:justify-between">
        <div>
            <x-eyebrow>Prezzi ribassati</x-eyebrow>
            <x-heading variant="section-small">Prodotti in promozione</x-heading>
            <p class="mt-2 text-sm">{{ $items->count() }} varianti in questa pagina</p>
        </div>
        <label class="border-border-400 bg-surface-400 flex items-center gap-3 rounded-full border px-5 py-3">
            <x-icon-search class="size-4" />
            <span class="sr-only">Cerca tra le offerte</span>
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="Cerca tra le offerte…"
                class="text-heading-400 min-w-0 border-0 bg-transparent text-sm outline-none"
            />
        </label>
    </header>
    @error('offer')
        <p role="alert" class="text-danger-400 mb-6">{{ $message }}</p>
    @enderror
    <div class="grid min-w-0 grid-cols-1 gap-8 md:grid-cols-[15rem_minmax(0,1fr)]">
        <aside class="space-y-6">
            <div class="space-y-3">
                <h2 class="font-heading text-heading-400 text-base">Filtra le offerte</h2>
                @foreach ($filters as [$property, $label, $placeholder, $options])
                    <div wire:key="filter-{{ $property }}">
                        <label
                            for="offer-{{ $property }}"
                            class="mb-1.5 block text-[13px] font-semibold"
                        >{{ $label }}</label>
                        <x-select
                            id="offer-{{ $property }}"
                            wire:model.live="{{ $property }}"
                            class="w-full rounded-full text-sm"
                            data-variant="surface"
                        >
                            <option value="">{{ $placeholder }}</option>
                            @foreach ($options as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </x-select>
                    </div>
                @endforeach
                @if ($search || $category || $size || $color || $position)
                    <button type="button" wire:click="clearFilters" class="text-link text-sm">Rimuovi i filtri</button>
                @endif
            </div>
            <div class="bg-primary-400/15 rounded-2xl p-5">
                <img src="{{ Vite::image('shop/independent-design.svg') }}" alt="" class="size-6" />
                <h3 class="font-heading text-heading-400 mt-4 text-base">Varianti già pronte</h3>
                <p class="dark:text-primary-200 mt-2 text-sm leading-6">
                    Lo sconto vale solo per la combinazione indicata, fino a esaurimento scorte.
                </p>
            </div>
        </aside>
        <section class="min-w-0" aria-label="Offerte disponibili" wire:loading.class="opacity-50">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-4 text-sm">
                <p>Mostra {{ $items->total() }} offerte</p>
                <div class="flex items-center gap-2">
                    <label for="offer-sort">Ordina:</label>
                    <x-select
                        id="offer-sort"
                        wire:model.live="sort"
                        class="rounded-full text-sm"
                        data-variant="surface"
                    >
                        <option value="discount">Sconto maggiore</option>
                        <option value="price-asc">Prezzo crescente</option>
                        <option value="price-desc">Prezzo decrescente</option>
                        <option value="new">Più recenti</option>
                    </x-select>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @forelse ($items as $item)
                    <x-offer-card :$item wire:key="offer-{{ $item->id }}" />
                @empty
                    <p class="text-heading-400 col-span-full py-20 text-center">Nessuna offerta trovata</p>
                @endforelse
            </div>
            <div class="mt-12">{{ $items->onEachSide(1)->links('pagination.livewire') }}</div>
        </section>
    </div>
</div>
