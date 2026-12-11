<?php

namespace App\Models\Ecommerce;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'tag',
        'desc',
        'active',
    ];

    public static function allowedFor(Order $order): Builder
    {
        $ids = (string) $order->price === '0.00' || (float) $order->price === 0.0
            ? [4]
            : ($order->shipping_method()->first()?->isLocalDelivery() ? [1, 2, 3] : [1, 2]);

        $testOrderId = config('services.nexi.test_order_id');
        $restricted = $testOrderId !== null && $testOrderId !== '';
        $isTestOrder = $restricted && ctype_digit((string) $testOrderId)
            && (int) $testOrderId > 0 && (string) $order->id === (string) $testOrderId;

        return static::whereIn('id', $ids)
            ->where(function (Builder $query) use ($isTestOrder) {
                $query->where('active', 1);
                if ($isTestOrder) {
                    $query->orWhere('id', 2);
                }
            })
            ->when($restricted && ! $isTestOrder, fn (Builder $query) => $query->where('id', '!=', 2));
    }
}
