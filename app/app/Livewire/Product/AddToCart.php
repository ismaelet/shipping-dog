<?php

namespace App\Livewire\Product;

use App\Models\Ecommerce\OrderItem;
use App\Models\Ecommerce\Product;
use App\Models\Ecommerce\Product\ProductColor;
use App\Models\Ecommerce\Product\ProductPosition;
use App\Models\Warning;
use App\Services\Ecommerce\CartResolver;
use App\Services\Ecommerce\InventoryCart;
use App\Services\Ecommerce\InventoryOffers;
use App\Services\Ecommerce\OrderItemAmountCalculator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class AddToCart extends Component
{
    /**
     * Property: The product associated with the component
     */
    #[Locked]
    public Product $product;

    /**
     * Property: The quantity of the product to add to the cart
     */
    public int $quantity = 1;

    /**
     * Property: The maximum quantity allowed for the product
     */
    #[Locked]
    public int $maxQuantity = 999;

    /**
     * Property: The color ID for the product
     */
    public ?int $colorId = null;

    /**
     * Property: The size ID for the product
     */
    public ?int $sizeId = null;

    /**
     * Property: The position ID for the product
     */
    public ?int $positionId = null;

    /**
     * Property: The logo ID for the product
     */
    public ?int $logoId = null;

    #[Locked]
    public ?int $offeredInventoryId = null;

    #[Locked]
    public bool $showOptions = false;

    #[Locked]
    public ?Warning $warning = null;

    public function mount(): void
    {
        $this->colorId ??= $this->product->color_id ?: null;
        $this->sizeId ??= $this->product->type->sizes->first()?->id;
        $this->positionId ??= $this->product->positions()->first()?->id;
        $this->logoId ??= $this->product->logo()?->id ?? 0;
    }

    /**
     * Lifecycle hook: Render the component view
     */
    public function render(): View
    {
        $inventoryItem = app(InventoryOffers::class)->find(
            $this->product, $this->colorId, $this->sizeId, $this->positionId, $this->logoId,
        );
        $this->offeredInventoryId = $inventoryItem?->id;
        $this->maxQuantity = $inventoryItem ? 1 : 999;
        $pricedProduct = $this->configuredProduct();
        $options = $this->showOptions ? app(InventoryOffers::class)->options($this->product) : [];
        $suggestions = $inventoryItem ? [] : app(InventoryOffers::class)->nearby(
            $pricedProduct, $this->colorId, $this->sizeId, $this->positionId, $this->logoId,
        );
        $offerHints = [];
        foreach ($suggestions as $suggestion) {
            $offerHints[$suggestion['field']][$suggestion['option_id']] = $suggestion;
        }

        return view('livewire.product.add-to-cart', compact('inventoryItem', 'pricedProduct', 'options', 'suggestions', 'offerHints'));
    }

    /**
     * Action: Add the product to the cart
     */
    public function addToCart(): void
    {
        $inventoryItem = app(InventoryOffers::class)->find(
            $this->product, $this->colorId, $this->sizeId, $this->positionId, $this->logoId,
        );
        if ($this->offeredInventoryId && ! $inventoryItem) {
            throw ValidationException::withMessages(['offer' => 'Questa offerta non è più disponibile. Controlla il prezzo prima di riprovare.']);
        }
        $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.($inventoryItem ? 1 : 999)],
        ]);

        if ($inventoryItem) {
            app(InventoryCart::class)->add($inventoryItem->id);
        } else {
            if (! $this->product->status && ! $this->product->userIsOwner() && ! is_admin()) {
                throw ValidationException::withMessages(['offer' => 'Questa variante non è disponibile.']);
            }
            DB::transaction(function (): void {
                $this->createOrderItem();
            });
        }

        // Dispatch an event to update the cart
        $this->dispatch('update-cart');
        $this->dispatch('order-items-updated');

        // Reset the quantity to 1 after adding to cart
        $this->quantity = 1;
    }

    /**
     * Event handler: Handle updates to the color option
     */
    #[On('change-color')]
    public function updateColor(int $id): void
    {
        $this->colorId = $id;
        $this->quantity = 1;
        $this->resetErrorBag();
    }

    /**
     * Event handler: Handle updates to the size option
     */
    #[On('change-size')]
    public function updateSize(int $id): void
    {
        $this->sizeId = $id;
        $this->quantity = 1;
        $this->resetErrorBag();
    }

    /**
     * Event handler: Handle updates to the position option
     */
    #[On('change-position')]
    public function updatePosition(int $id): void
    {
        $this->positionId = $id;
        $this->quantity = 1;
        $this->resetErrorBag();
    }

    /**
     * Event handler: Handle updates to the logo option
     */
    #[On('change-logo')]
    public function updateLogo(int $id): void
    {
        $this->logoId = $id;
        $this->quantity = 1;
        $this->resetErrorBag();
    }

    private function configuredProduct(): Product
    {
        $product = clone $this->product;
        if ($this->colorId !== null) {
            $product->color_id = $this->colorId;
            $product->setRelation('color', ProductColor::find($this->colorId));
        }
        if ($this->positionId !== null) {
            $product->position_id = $this->positionId;
            $product->setRelation('position', ProductPosition::find($this->positionId));
        }
        $product->logo_id = $this->logoId ?? 0;

        return $product;
    }

    /**
     * Helper method: Create an order item for the product and add it to the cart
     */
    private function createOrderItem(): void
    {
        $product = $this->configuredProduct();

        // Get the cart
        $order = app(CartResolver::class)->getOrCreate();

        // Get the selected color, or default to the first available color
        $color = $product->colors->firstWhere('id', $this->colorId);

        if (! $color) {
            throw ValidationException::withMessages(['offer' => 'Il colore selezionato non è valido per questo prodotto.']);
        }

        foreach (['sizeId' => $product->type->sizes, 'positionId' => $product->positions()] as $property => $choices) {
            if ($choices->isNotEmpty() && ! $choices->contains('id', $this->{$property})) {
                throw ValidationException::withMessages(['offer' => 'La variante selezionata non è valida per questo prodotto.']);
            }
        }
        if ($this->logoId && ! $product->logos()?->contains('id', $this->logoId)) {
            throw ValidationException::withMessages(['offer' => 'Il logo selezionato non è valido per questo prodotto.']);
        }

        // Check if the order item already exists in the cart
        $orderItem = OrderItem::where('order_id', $order->id)
            ->where('product_id', $product->id)
            ->where('color_id', $color->id)
            ->where('size_id', $this->sizeId)
            ->where('position_id', $this->positionId)
            ->where('logo_id', $this->logoId)
            ->where('design_id', $product->design_id)
            ->where('type_id', $product->type->id)
            ->where('credit', false)
            ->whereNull('inventory_item_id')
            ->first();

        if ($orderItem) {
            // Update the quantity of the existing order item
            $orderItem->quantity += $this->quantity;

            $amounts = app(OrderItemAmountCalculator::class)->calculate(
                product: $product,
                color: $color,
                quantity: $orderItem->quantity,
            );

            $orderItem->update([
                'quantity' => $orderItem->quantity,
                ...$amounts,
            ]);
        } else {
            // Create a new order item
            $amounts = app(OrderItemAmountCalculator::class)->calculate(
                product: $product,
                color: $color,
                quantity: $this->quantity,
            );

            OrderItem::create([
                'product_id' => $product->id,
                'color_id' => $color->id,
                'size_id' => $this->sizeId,
                'position_id' => $this->positionId,
                'logo_id' => $this->logoId,
                'quantity' => $this->quantity,
                'user_id' => Auth::id(),
                'order_id' => $order->id,
                'seller_id' => $product->seller->id,
                'design_id' => $product->design_id,
                'type_id' => $product->type->id,
                'gender_id' => $product->type->gender?->id,

                ...$amounts,
            ]);
        }

        // Update the cart data
        $order->updateOrderItems();

        // Re-apply the coupon, if present
        if ($order->coupon?->code) {
            $couponCode = $order->coupon->code;

            $order->removeCoupon();
            $order->applyCoupon($couponCode);
        }
    }
}
