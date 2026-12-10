<?php

namespace App\Services\Payments;

use App\Models\Ecommerce\Order;
use Illuminate\Http\Request;

class NexiCheckoutRecovery
{
    public function pendingOrder(Request $request): ?Order
    {
        $orderId = $request->session()->get('nexi_order_id');
        if (! $orderId && ! $request->user()) {
            return null;
        }

        return Order::where('payment_method_id', 2)->where('status', 1)
            ->whereHas('nexiPayments')
            ->where(function ($query) use ($request, $orderId) {
                if ($request->user()) {
                    $query->where('user_id', $request->user()->id);
                } else {
                    $query->whereNull('user_id')->whereKey($orderId);
                }
            })->latest('id')->first();
    }
}
