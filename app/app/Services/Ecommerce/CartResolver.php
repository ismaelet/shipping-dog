<?php

namespace App\Services\Ecommerce;

use App\Helpers\EcommerceHelper;
use App\Models\Ecommerce\Order;
use App\Models\Ecommerce\ShippingMethod;
use Illuminate\Support\Facades\Auth;

class CartResolver
{
    /**
     * Get the active cart.
     */
    public function cart(): ?Order
    {
        if (Auth::check()) {
            $order = Auth::user()->cart()->first();
        } else {
            $order = Order::whereKey(session('cart_id'))
                ->where('status', EcommerceHelper::statusFromTag('open'))->first();
        }

        if ($order) {
            app(InventoryCart::class)->expire($order->id);
            $order->refresh();
            if ((int) $order->status !== EcommerceHelper::statusFromTag('open')) {
                return null;
            }
        }

        return $order;
    }

    public function getOrCreate(): Order
    {
        $order = $this->cart();

        if (! $order) {
            $order = Order::create(['user_id' => Auth::id()]);
            if (! Auth::check()) {
                session(['cart_id' => $order->id]);
            }
            $order->shipping_method_id = ShippingMethod::defaultShippingMethodId();
        }

        if ($order->step > EcommerceHelper::stepFromTag('address')) {
            $order->step = EcommerceHelper::stepFromTag('address');
        }
        $order->save();

        return $order;
    }

    /**
     * Get the ID of the active cart.
     */
    public function cartId(): ?int
    {
        return $this->cart()?->id;
    }
}
