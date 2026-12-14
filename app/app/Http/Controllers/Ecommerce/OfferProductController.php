<?php

namespace App\Http\Controllers\Ecommerce;

use App\Http\Controllers\Controller;
use App\Models\Ecommerce\InventoryItem;
use App\Services\Ecommerce\InventoryProduct;
use Illuminate\Http\RedirectResponse;

class OfferProductController extends Controller
{
    public function __invoke(InventoryItem $inventoryItem, InventoryProduct $products): RedirectResponse
    {
        $product = $products->resolve($inventoryItem);

        return redirect()->route('products.show', [
            'product' => $product,
            'color_id' => $inventoryItem->color_id ?: 0,
            'size_id' => $inventoryItem->size_id ?: 0,
            'position_id' => $inventoryItem->position_id ?: 0,
            'logo_id' => $inventoryItem->logo_id ?: 0,
        ]);
    }
}
