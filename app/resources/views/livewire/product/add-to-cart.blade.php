@pushOnce('styles')
    <style>
        .quantity {
            input::-webkit-outer-spin-button,
            input::-webkit-inner-spin-button {
                -webkit-appearance: none;
                margin: 0;
            }

            input[type='number'] {
                border: none;
                outline: none;
                padding: 0;
                margin: 0;
                text-align: center;
                -moz-appearance: textfield;
            }
        }
    </style>
@endpushOnce

<div class="grid gap-8">
    <x-product.price :product="$pricedProduct" :$inventoryItem />

    @if ($suggestions)
        <aside
            class="border-primary-400/30 bg-primary-400/10 rounded-2xl border p-4"
            aria-label="Varianti in offerta"
            aria-live="polite"
        >
            <p class="text-heading-400 text-sm font-bold">In offerta selezionando:</p>
            <ul class="mt-3 grid gap-3">
                @foreach (array_slice($suggestions, 0, 3) as $suggestion)
                    <li
                        class="flex flex-wrap items-center justify-between gap-3"
                        wire:key="suggested-offer-{{ $suggestion['inventory_id'] }}"
                    >
                        <div class="min-w-0 text-sm">
                            <p class="text-heading-400 font-semibold">
                                {{ $suggestion['label'] }}: {{ $suggestion['value'] }}
                            </p>
                            <p class="text-primary-400 mt-1">
                                Risparmi {{ price($suggestion['saving']) }} (−{{ $suggestion['percentage'] }}%) · {{ price($suggestion['price']) }}
                            </p>
                        </div>
                        <x-button
                            :href="$suggestion['url']"
                            variant="secondary"
                            size="sm"
                            width="auto"
                            :aria-label="'Scegli '.$suggestion['label'].': '.$suggestion['value']"
                        >Scegli</x-button>
                    </li>
                @endforeach
            </ul>
        </aside>
    @endif

    @if ($showOptions)
        <div class="grid gap-4">
            @if ($options['colors']->isNotEmpty())
                <livewire:product.options.color
                    :product="$product"
                    :defaultColorId="$colorId"
                    :offerHints="$offerHints['color'] ?? []"
                />
            @endif
            @if ($options['sizes']->isNotEmpty())
                <x-product.options.size
                    :product="$product"
                    :sizes="$options['sizes']"
                    :defaultSizeId="$sizeId"
                    :offerHints="$offerHints['size'] ?? []"
                />
            @endif
            @if ($product->type->gender)
                <x-product.options.gender :$product />
            @endif
            @if ($product->type->variants->count() || $product->type->main_type)
                <x-product.variants :$product :productColors="$options['colors']" />
            @endif
            @if ($options['positions']->isNotEmpty())
                <livewire:product.options.position
                    :$product
                    :defaultPositionId="$positionId"
                    :offerHints="$offerHints['position'] ?? []"
                />
            @endif
            @if ($options['logos']->isNotEmpty())
                <x-product.options.logo
                    :$product
                    :logos="$options['logos']"
                    :selectedLogoId="$logoId"
                    :offerHints="$offerHints['logo'] ?? []"
                />
            @endif
        </div>
        @if ($warning)
            <x-alert type="error" :message="$warning->message" />
        @endif
    @endif

    @error('offer')
        <p role="alert" class="text-danger-400">{{ $message }}</p>
    @enderror
    @error('quantity')
        <p role="alert" class="text-danger-400">{{ $message }}</p>
    @enderror

    <form
        class="grid grid-cols-1 gap-2 sm:flex sm:gap-0"
        wire:submit.prevent="addToCart"
        x-data="{
    quantity: @entangle('quantity'),
    maxQuantity: @entangle('maxQuantity'),

    decrease() {
        this.quantity = Math.max(1, Number(this.quantity || 1) - 1)
    },

    increase() {
        this.quantity = Math.min(this.maxQuantity, Number(this.quantity || 1) + 1)
    },
}"
    >
        <label class="quantity text-heading-400 border-border-400 flex grow items-center justify-between rounded-l-full rounded-r-full border py-3 sm:grow-0 sm:rounded-r-none sm:border-r-0 sm:py-0">
            <button
                type="button"
                @click="decrease()"
                :disabled="quantity <= 1"
                class="w-10! cursor-pointer disabled:cursor-default disabled:opacity-50"
            >
                -
            </button>

            <input
                type="number"
                name="quantity"
                x-model.number="quantity"
                min="1"
                :max="maxQuantity"
                step="1"
                class="text-heading-400! w-8.5! bg-transparent!"
            />

            <button
                type="button"
                @click="increase()"
                :disabled="quantity >= maxQuantity"
                class="w-10! cursor-pointer disabled:cursor-default disabled:opacity-50"
            >
                +
            </button>
        </label>

        <x-button type="submit" wire:loading.attr="disabled" class="relative grow sm:rounded-l-none">
            <span class="contents" wire:loading.class="invisible">
                Aggiungi al carrello
                <x-icon-bag />
            </span>

            <span class="absolute h-4 w-12" wire:loading><x-icon-loading /></span>
        </x-button>
    </form>
</div>
