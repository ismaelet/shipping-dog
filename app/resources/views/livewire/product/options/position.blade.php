<div class="{{ count($positions) < 2 || $product->isCustom() ? 'hidden' : '' }}">
    <x-product.options.label>Posizione della stampa</x-product.options.label>

    <div class="product-options columns-[10rem]">
        @foreach ($positions as $key => $position)
            <label @class(['product-option', 'outline-primary-400 outline-2 outline-offset-2 outline-dashed' => isset($offerHints[$position->id])])>
                <input
                    type="radio"
                    name="position_id"
                    value="{{ $position->id }}"
                    wire:model.live="selectedPositionId"
                    @checked($position->id === $selectedPositionId)
                />

                <span class="inline-flex items-center gap-2">
                    {{ $position->name }}
                    <x-product.offer-hint :hint="$offerHints[$position->id] ?? null" />
                </span>
            </label>
        @endforeach
    </div>
</div>
