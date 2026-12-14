@props(['product', 'logos', 'selectedLogoId' => 0])

<div x-data>
    <x-product.options.label>{{ $product->logoGroup()?->name ?? 'Logo' }}</x-product.options.label>
    <div class="product-options grid-cols-2">
        @if (! $product->logoGroup()?->forced || ! $selectedLogoId)
            <label class="product-option">
                <input type="radio" name="logo_id" value="0" @checked(! $selectedLogoId) @change="$dispatch('change-logo', { id: 0 })" />
                Nessun logo
            </label>
        @endif
        @foreach ($logos as $logo)
            <label class="product-option">
                <input type="radio" name="logo_id" value="{{ $logo->id }}" @checked($logo->id == $selectedLogoId) @change="$dispatch('change-logo', { id: {{ $logo->id }} })" />
                {{ $logo->name }}
            </label>
        @endforeach
    </div>
</div>
