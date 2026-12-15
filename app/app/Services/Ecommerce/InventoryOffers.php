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

    public function nearby(Product $product, ?int $colorId, ?int $sizeId, ?int $positionId, ?int $logoId): array
    {
        $selection = ['color' => $colorId, 'size' => $sizeId, 'position' => $positionId, 'logo' => $logoId];
        $labels = ['color' => 'Colore', 'size' => 'Taglia', 'position' => 'Stampa', 'logo' => 'Logo'];
        $stock = $this->availableFor($product)->with([
            'color', 'size', 'position', 'logo',
            'product.seller.prices', 'product.specific_price', 'product.base_price', 'type.price',
        ])->orderBy('id')->get();

        return $stock->map(function ($item) use ($product, $selection, $labels) {
            $differences = array_keys(array_filter($selection, fn ($id, $field) => (int) $id !== (int) $item->{$field.'_id'}, ARRAY_FILTER_USE_BOTH));
            if (count($differences) !== 1) {
                return null;
            }
            $field = $differences[0];
            $value = $item->{$field}?->name ?? ($field === 'logo' && ! $item->logo_id ? 'Nessun logo' : null);
            $offer = $item->offerPrice();
            if ($value === null || $offer === null) {
                return null;
            }

            $regular = $product->customerPrice();
            $saving = round($regular - $offer, 2);
            if ($saving <= 0) {
                return null;
            }

            return [
                'inventory_id' => $item->id,
                'field' => $field,
                'label' => $labels[$field],
                'option_id' => (int) $item->{$field.'_id'},
                'value' => $value,
                'price' => $offer,
                'saving' => $saving,
                'percentage' => (int) round($saving / $regular * 100),
                'url' => route('offers.product', $item),
            ];
        })->filter()->sortByDesc('saving')->unique(fn ($suggestion) => $suggestion['field'].':'.$suggestion['option_id'])->values()->all();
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
