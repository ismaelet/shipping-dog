@props(['item'])

<article {{ $attributes->class('bg-surface-400 min-w-0 overflow-hidden rounded-[22px]') }}>
    <div class="bg-background-400 relative aspect-4/5 overflow-hidden">
        @if ($item->product)
            <img src="{{ $item->product->image(color: $item->color, position: $item->position) }}" alt="{{ $item->product->name }}" loading="lazy" class="size-full object-cover" />
        @else
            <img src="{{ Vite::image('placeholder.webp') }}" alt="Articolo in offerta" loading="lazy" class="size-full object-cover" />
        @endif
        @if ($item->discountPercentage() > 0)
            <span class="bg-primary-400 text-background-400 absolute top-3.5 left-3.5 rounded-full px-3 py-1 text-[13px] font-bold">−{{ $item->discountPercentage() }}%</span>
        @endif
    </div>
    <div class="space-y-3 p-4">
        <div>
            <h3 class="text-heading-400 text-[17px] font-bold">{{ $item->product?->name ?? $item->design?->name ?? $item->type?->name ?? 'Articolo in offerta' }}</h3>
            <p class="mt-0.5 text-[13px]">{{ $item->type?->name ?? $item->product?->type?->name }}</p>
        </div>
        <dl class="bg-background-400 grid grid-cols-3 gap-1.5 rounded-[10px] p-2.5">
            <div><dt class="text-[11px]">Taglia</dt><dd class="text-heading-400 text-[13px] font-semibold">{{ $item->size?->name ?? '—' }}</dd></div>
            <div><dt class="text-[11px]">Colore</dt><dd class="text-heading-400 text-[13px] font-semibold wrap-break-word">{{ $item->color?->name ?? '—' }}</dd></div>
            <div><dt class="text-[11px]">Stampa</dt><dd class="text-heading-400 text-[13px] font-semibold">{{ $item->position?->name ?? '—' }}</dd></div>
        </dl>
        <div class="flex flex-wrap items-baseline gap-2.5">
            @if ($item->offerPrice() !== null)
                <span class="text-primary-200 text-2xl font-bold">{{ price($item->offerPrice()) }}</span>
                @if ($item->originalPrice() > $item->offerPrice())
                    <del class="text-sm">{{ price($item->originalPrice()) }}</del>
                @endif
            @else
                <span class="text-sm">Prezzo non disponibile</span>
            @endif
        </div>
        <x-button :href="route('offers.product', $item)" variant="plain" size="sm" class="w-full py-2 font-sans! font-bold filter-none!">Visualizza prodotto</x-button>
        <x-button wire:click="addToCart({{ $item->id }})" wire:loading.attr="disabled" variant="secondary" size="sm" class="bg-background-400 w-full [--_padding-y:0.875rem] font-sans! font-bold filter-none!">Aggiungi al carrello</x-button>
    </div>
</article>
