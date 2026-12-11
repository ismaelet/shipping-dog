<?php

namespace App\Models;

use App\Models\Ecommerce\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NexiPayment extends Model
{
    protected $hidden = ['hosted_page_url', 'return_token', 'security_token', 'build_session_id', 'build_fields', 'build_redirect_url'];

    protected $fillable = [
        'order_fingerprint',
        'order_id',
        'transaction_id',
        'amount',
        'currency',
        'status',
        'paid_at',
        'return_token',
        'fulfillment_status',
        'fulfillment_started_at',
        'fulfilled_at',
        'fulfillment_error',
        'provider_order_id',
        'hosted_page_url',
        'security_token',
        'initialization_status',
        'initialized_at',
        'checkout_mode',
        'build_session_id',
        'build_fields',
        'build_sri_hash',
        'finalization_status',
        'build_redirect_url',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'fulfillment_started_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'initialized_at' => 'datetime',
            'security_token' => 'encrypted',
            'build_session_id' => 'encrypted',
            'build_fields' => 'encrypted:array',
            'build_redirect_url' => 'encrypted',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function canResume(): bool
    {
        return $this->status === 'pending'
            && ! $this->sessionExpired()
            && $this->initialization_status === 'ready'
            && ($this->checkout_mode === 'build'
                ? filled($this->build_session_id) && $this->finalization_status === 'not_started'
                : filled($this->hosted_page_url))
            && filled($this->security_token);
    }

    public function canRequestRetry(): bool
    {
        return $this->initialization_status === 'ready'
            && filled($this->provider_order_id) && filled($this->security_token)
            && ($this->status === 'cancelled' || ($this->status === 'pending' && $this->sessionExpired()));
    }

    private function sessionExpired(): bool
    {
        // Build expiry is determined by Nexi, not the HPP URL lifetime.
        return $this->checkout_mode !== 'build'
            && (! $this->initialized_at || $this->initialized_at->lte(now()->subMinutes(15)));
    }
}
