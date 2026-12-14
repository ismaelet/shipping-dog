<?php

namespace App\Services\Ecommerce;

use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class InventoryOffers
{
    public function availableFor(Product $product): Builder
    {
        return InventoryItem::query()->doesntHave('reservedOrderItem')
            ->where(function ($query) use ($product) {
                $query->where('product_id', $product->id)
                    ->orWhere(function ($query) use ($product) {
                        $query->whereNull('product_id')->where('type_id', $product->type_id)
                            ->where('design_id', $product->design_id);
                    });
            });
    }

    public function options(Product $product): array
    {
        $stock = $this->availableFor($product)->with('color', 'size', 'position', 'logo')->get();

        return [
            'colors' => $product->colors->merge($stock->pluck('color')->filter())->unique('id')->values(),
            'sizes' => $product->type->sizes->merge($stock->pluck('size')->filter())->unique('id')->values(),
            'positions' => $product->positions()->merge($stock->pluck('position')->filter())->unique('id')->values(),
            'logos' => ($product->logos() ?? new Collection)
                ->merge($stock->pluck('logo')->filter())->unique('id')->values(),
        ];
    }

    public function find(Product $product, ?int $colorId, ?int $sizeId, ?int $positionId, ?int $logoId): ?InventoryItem
    {
        app(InventoryCart::class)->expire();
        $query = $this->availableFor($product);
        foreach (['color_id' => $colorId, 'size_id' => $sizeId, 'position_id' => $positionId, 'logo_id' => $logoId] as $column => $id) {
            $query->where(function ($query) use ($column, $id) {
                $query->where($column, $id ?: 0);
                if (! $id) {
                    $query->orWhereNull($column);
                }
            });
        }

        return $query->with([
            'product.seller.prices', 'product.specific_price', 'product.base_price', 'type.price',
        ])->orderBy('id')->get()->first(fn ($item) => $item->offerPrice() !== null);
    }
}
