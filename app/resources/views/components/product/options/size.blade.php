@props(['product', 'sizes' => null, 'defaultSizeId' => null, 'offerHints' => []])

@php
    $sizes ??= $product->type->sizes;
    $showTable = $product->type->measures?->count() && $product->type->category == 'c';

    $label = $product->type->category == 'c' ? 'Taglia' : 'Dimensione';
@endphp

@pushOnce('styles')
    <style>
        .product-options--size {
            grid-template-columns: repeat(auto-fill, minmax(min(calc(25rem / var(--children)), 15rem), 1fr));
        }
    </style>
@endpushOnce

<div x-data>
    <x-product.options.label>
        <span>{{ $label }}</span>

        @if ($showTable)
            <button
                type="button"
                class="dark:text-primary-200 text-primary-300 hover:text-primary-400 cursor-pointer text-sm transition-colors"
                @click="$dispatch('open-modal', { name: 'product-size-guide' })"
            >
                info taglie
            </button>
        @endif
    </x-product.options.label>

    <div class="product-options product-options--size" style="--children: {{ $sizes->count() }};">
        @foreach ($sizes as $size)
            <label @class(['product-option', 'outline-primary-400 outline-2 outline-offset-2 outline-dashed' => isset($offerHints[$size->id])])>
                <input
                    type="radio"
                    name="size_id"
                    value="{{ $size->id }}"
                    @checked($size->id == $defaultSizeId)
                    @click="$dispatch('change-size', { id: {{ $size->id }} })"
                />
                <span class="inline-flex items-center gap-2">
                    {{ $size->name }}
                    <x-product.offer-hint :hint="$offerHints[$size->id] ?? null" />
                </span>
            </label>
        @endforeach
    </div>

    {{-- Size table --}}
    @if ($showTable)
        <x-product.measure-table :$product :$showTable />
    @endif
</div>
