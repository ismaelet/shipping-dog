<?php

namespace App\Models\Ecommerce;

use App\Models\Ecommerce\Design\Logo;
use App\Models\Ecommerce\Product\ProductColor;
use App\Models\Ecommerce\Product\ProductPosition;
use App\Models\Ecommerce\Product\ProductSize;
use App\Models\Ecommerce\Product\ProductType;
use App\Services\Ecommerce\ProductPriceCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InventoryItem extends Model
{
    protected $table = 'inventory';

    protected $fillable = [
        'product_id',
        'design_id',
        'type_id',
        'color_id',
        'size_id',
        'position_id',
        'logo_id',
    ];

    public function reservedOrderItem(): HasOne
    {
        return $this->hasOne(OrderItem::class, 'inventory_item_id');
    }

    public function offerPrice(): ?float
    {
        $defaultPrice = $this->product?->base_price ?? $this->type?->price;
        $ownerPrice = $this->product
            ? $this->product->sellerPrice()
            : ($defaultPrice ? ($defaultPrice->price - $defaultPrice->gain_w / .75) * .9 : null);

        if ($ownerPrice === null) {
            return null;
        }

        $minimum = $defaultPrice
            ? app(ProductPriceCalculator::class)->minimumPrice(
                $defaultPrice->price,
                $defaultPrice->gain_w,
                $defaultPrice->gain_c,
            )
            : 0;

        return round(max($ownerPrice, $minimum), 2);
    }

    public function originalPrice(): ?float
    {
        $price = $this->product?->productPrice() ?? $this->type?->price?->price;

        return $price === null ? null : (float) $price;
    }

    public function discountPercentage(): int
    {
        $original = $this->originalPrice();
        $offer = $this->offerPrice();

        return $original > 0 && $offer !== null
            ? max(0, (int) round((1 - $offer / $original) * 100))
            : 0;
    }

    /**
     * Lifecycle hooks
     */
    protected static function booted(): void
    {

        // After creating a record
        static::created(function (self $record) {
            if (! $record->product) {
                $product = Product::where('design_id', $record->design_id)
                    ->where('type_id', $record->type_id)
                    ->first();

                if ($product) {
                    $record->product()->associate($product);
                    $record->save();
                }
            }

            if (! $record->type) {
                if ($record->product) {
                    $record->type()->associate($record->product->type);
                    $record->save();
                }
            }
        });
    }

    /**
     * Get the product that owns the inventory item.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the design that owns the inventory item.
     */
    public function design()
    {
        return $this->belongsTo(Design::class);
    }

    /**
     * Get the type that owns the inventory item.
     */
    public function type()
    {
        return $this->belongsTo(ProductType::class);
    }

    /**
     * Get the color that owns the inventory item.
     */
    public function color()
    {
        return $this->belongsTo(ProductColor::class);
    }

    /**
     * Get the size that owns the inventory item.
     */
    public function size()
    {
        return $this->belongsTo(ProductSize::class);
    }

    /**
     * Get the position that owns the inventory item.
     */
    public function position()
    {
        return $this->belongsTo(ProductPosition::class);
    }

    /**
     * Get the logo that owns the inventory item.
     */
    public function logo()
    {
        return $this->belongsTo(Logo::class);
    }
}
