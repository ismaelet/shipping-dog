<?php

namespace App\Services\Ecommerce;

use App\Helpers\EcommerceHelper;
use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Order;
use App\Models\Ecommerce\OrderItem;
use App\Models\Ecommerce\Product;
use App\Models\NexiPayment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryCart
{
    public function add(int $inventoryId): OrderItem
    {
        $this->expire();
        $order = app(CartResolver::class)->getOrCreate();

        return DB::transaction(function () use ($inventoryId, $order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $order->status === EcommerceHelper::statusFromTag('open'), 409);
            $stock = InventoryItem::whereKey($inventoryId)->lockForUpdate()->first();

            if (! $stock || $stock->reservedOrderItem()->exists()) {
                throw ValidationException::withMessages(['offer' => 'Questa offerta non è più disponibile.']);
            }

            $stock->load('product.seller.prices', 'product.specific_price', 'product.base_price', 'type.price');
            $price = $stock->offerPrice();
            if ($price === null || $price < 0) {
                throw ValidationException::withMessages(['offer' => 'Il prezzo di questa offerta non è disponibile.']);
            }

            // A stock record can predate its catalog product. Create a hidden product
            // only in that case, so cart rendering and fulfillment use existing APIs.
            $product = $stock->product;
            if (! $product) {
                if (! $stock->type) {
                    throw ValidationException::withMessages(['offer' => 'I dettagli di questa offerta non sono disponibili.']);
                }
                $product = Product::create([
                    'name' => $stock->design?->name ?? $stock->type->name,
                    'design_id' => $stock->design_id,
                    'user_id' => $stock->design?->user_id ?? 1,
                    'type_id' => $stock->type_id,
                    'color_id' => $stock->color_id,
                    'status' => false,
                ]);
                $product->specific_price()->create([
                    'price' => $stock->type->price->price,
                    'gain_w' => $stock->type->price->gain_w,
                    'gain_c' => $stock->type->price->gain_c,
                ]);
                $stock->update(['product_id' => $product->id]);
            }

            $line = OrderItem::create([
                'order_id' => $order->id,
                'user_id' => Auth::id(),
                'product_id' => $product->id,
                'design_id' => $stock->design_id ?? $product->design_id,
                'type_id' => $stock->type_id ?? $product->type_id,
                'color_id' => $stock->color_id,
                'size_id' => $stock->size_id,
                'position_id' => $stock->position_id,
                'logo_id' => $stock->logo_id,
                'seller_id' => 0,
                'inventory' => 1,
                'inventory_item_id' => $stock->id,
                'inventory_reserved_until' => now()->addHours(24),
                ...app(OrderItemAmountCalculator::class)->inventoryAmounts($stock->originalPrice() ?? $price, $price),
            ]);
            $order->unsetRelation('order_items');
            $order->updateOrderItems();

            return $line;
        }, 3);
    }

    public function expire(?int $orderId = null): void
    {
        $orderIds = OrderItem::whereNotNull('inventory_item_id')
            ->where('inventory_reserved_until', '<=', now())
            ->when($orderId !== null, fn ($query) => $query->where('order_id', $orderId))
            ->distinct()->pluck('order_id');

        foreach ($orderIds as $id) {
            DB::transaction(function () use ($id) {
                $order = Order::whereKey($id)->lockForUpdate()->first();
                if (! $order) {
                    OrderItem::where('order_id', $id)->whereNotNull('inventory_item_id')
                        ->where('inventory_reserved_until', '<=', now())->delete();

                    return;
                }
                if ((int) $order->status >= EcommerceHelper::statusFromTag('confirmed')) {
                    return;
                }
                // A captured payment awaiting durable fulfillment has completed purchase.
                if (NexiPayment::where('order_id', $id)->where('status', 'paid')->exists()) {
                    return;
                }
                $expired = $order->order_items()->whereNotNull('inventory_item_id')
                    ->where('inventory_reserved_until', '<=', now())->lockForUpdate()->get();
                if ($expired->isEmpty()) {
                    return;
                }
                $expired->each->delete();
                $order->unsetRelation('order_items');
                $order->update(['token' => null, 'step' => EcommerceHelper::stepFromTag('address')]);
                $order->updateOrderItems();
                if ($order->quantity === 0) {
                    $order->update(['price' => 0, 'shipping' => 0, 'status' => EcommerceHelper::statusFromTag('cancelled')]);
                }
            }, 3);
        }
    }

    public function assertReserved(Order $order): void
    {
        foreach ($order->order_items as $item) {
            if (! $item->inventory_item_id) {
                continue;
            }
            $stock = InventoryItem::whereKey($item->inventory_item_id)->lockForUpdate()->first();
            $expired = $item->inventory_reserved_until?->lte(now())
                && ! NexiPayment::where('order_id', $order->id)->where('status', 'paid')->exists();
            if (! $stock || (int) $item->quantity !== 1 || $expired) {
                throw ValidationException::withMessages(['offer' => 'Un articolo in offerta non è più disponibile.']);
            }
        }
    }
}
