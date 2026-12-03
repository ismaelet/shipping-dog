<?php

namespace Tests\Feature;

use App\Models\Ecommerce\Order;
use App\Services\GlsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class GlsTrackingLoggingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_missing_shipments_warn_once_per_order_even_with_stale_models(): void
    {
        Http::fake(['*' => Http::response('<Track>Spedizione non trovata</Track>', 200)]);
        $first = Order::create(['price' => '12.34', 'tracking' => '661214038']);
        $second = Order::create(['price' => '12.34', 'tracking' => '860004184']);
        $stale = Order::findOrFail($first->id);
        $updatedAt = $stale->getRawOriginal('updated_at');

        Log::shouldReceive('warning')->once()->with('GLS shipment not found', [
            'order_id' => $first->id, 'tracking' => $first->tracking,
        ]);
        Log::shouldReceive('warning')->once()->with('GLS shipment not found', [
            'order_id' => $second->id, 'tracking' => $second->tracking,
        ]);

        $service = new GlsService;
        $this->assertFalse($service->trackParcel($first));
        $this->assertFalse($service->trackParcel($stale));
        $this->assertSame($updatedAt, $stale->fresh()->getRawOriginal('updated_at'));
        $first->update(['tracking' => 'replacement-tracking']);
        $this->assertFalse($service->trackParcel($first->fresh()));
        $this->assertFalse($service->trackParcel($second));

        $this->assertNotNull($first->fresh()->gls_not_found_reported_at);
        Http::assertSentCount(4);
    }
}
