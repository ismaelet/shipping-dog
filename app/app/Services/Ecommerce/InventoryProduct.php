<?php

namespace App\Services\Ecommerce;

use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryProduct
{
    public function resolve(InventoryItem $stock): Product
    {
        return DB::transaction(function () use ($stock) {
            $stock = InventoryItem::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            if ($stock->product) {
                return $stock->product;
            }
            $stock->loadMissing('type.price', 'design');
            if (! $stock->type?->price) {
                throw ValidationException::withMessages(['offer' => 'I dettagli di questa offerta non sono disponibili.']);
            }
            $product = Product::create([
                'name' => $stock->design?->name ?? $stock->type->name,
                'design_id' => $stock->design_id,
                'user_id' => $stock->design?->user_id ?? 1,
                'type_id' => $stock->type_id,
                'color_id' => $stock->color_id,
                'positions' => (string) $stock->position_id,
                'status' => false,
            ]);
            $product->specific_price()->create([
                'price' => $stock->type->price->price,
                'gain_w' => $stock->type->price->gain_w,
                'gain_c' => $stock->type->price->gain_c,
            ]);
            $product->colors()->syncWithoutDetaching([$stock->color_id]);
            $stock->update(['product_id' => $product->id]);

            return $product;
        }, 3);
    }
}
