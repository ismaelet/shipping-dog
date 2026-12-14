@props(['product', 'inventoryItem' => null])

@pushOnce('styles')
    <style>
        .product-price {
            color: var(--color-heading-400);
            font-size: var(--text-3xl);
            font-weight: var(--font-weight-bold);
        }
    </style>
@endpushOnce

<div class="">
    @if ($inventoryItem)
        <div data-inventory-offer="{{ $inventoryItem->id }}">
            <div class="flex flex-wrap items-center gap-4">
                <p class="product-price">{{ price($inventoryItem->offerPrice()) }}</p>
                @if ($product->fullPrice() > $inventoryItem->offerPrice())
                    <p class="text-danger-400 text-lg font-semibold line-through">{{ $product->fullPriceString() }}</p>
                @endif
            </div>
            <p class="text-primary-300 mt-1 text-sm">Offerta per questa variante già pronta, fino a esaurimento.</p>
        </div>
    @elseif ($product->userIsOwner())
        {{-- Price when there's a discount --}}
        <div class="flex flex-wrap items-center gap-4">
            <p class="product-price">{{ $product->customerPriceString() }}</p>
            <p class="text-danger-400 text-lg font-semibold line-through">{{ $product->fullPriceString() }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <p class="dark:text-primary-200 text-primary-300 text-sm">
                Prezzo scontato{{ $product->userIsOwner() ? ' solo per te' : '' }}
            </p>

            @if ($product->userIsOwner())
                <x-help.info>
                    Questo prezzo speciale è visibile a te, perché sei il proprietario di questo articolo. I clienti
                    vedranno solo il prezzo normale di
                    <span class="text-heading-400 font-bold">{{ $product->fullPriceString() }}</span>
                </x-help.info>
            @endif
        </div>
    @else
        {{-- Normal price --}}
        <p class="product-price">{{ $product->customerPriceString() }}</p>
    @endif
</div>
