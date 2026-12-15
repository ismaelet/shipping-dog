@props(['product', 'logos', 'selectedLogoId' => 0, 'offerHints' => []])

<div x-data>
    <x-product.options.label>{{ $product->logoGroup()?->name ?? 'Logo' }}</x-product.options.label>
    <div class="product-options grid-cols-2">
        @if (! $product->logoGroup()?->forced || ! $selectedLogoId || isset($offerHints[0]))
            <label @class(['product-option', 'outline-primary-400 outline-2 outline-offset-2 outline-dashed' => isset($offerHints[0])])>
                <input type="radio" name="logo_id" value="0" @checked(! $selectedLogoId) @change="$dispatch('change-logo', { id: 0 })" />
                <span class="inline-flex items-center gap-2">Nessun logo <x-product.offer-hint :hint="$offerHints[0] ?? null" /></span>
            </label>
        @endif
        @foreach ($logos as $logo)
            <label @class(['product-option', 'outline-primary-400 outline-2 outline-offset-2 outline-dashed' => isset($offerHints[$logo->id])])>
                <input type="radio" name="logo_id" value="{{ $logo->id }}" @checked($logo->id == $selectedLogoId) @change="$dispatch('change-logo', { id: {{ $logo->id }} })" />
                <span class="inline-flex items-center gap-2">{{ $logo->name }} <x-product.offer-hint :hint="$offerHints[$logo->id] ?? null" /></span>
            </label>
        @endforeach
    </div>
</div>
