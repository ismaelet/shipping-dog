<?php

namespace Tests\Feature;

use App\Livewire\Cart\OrderItemsList;
use App\Livewire\Product\AddToCart;
use App\Livewire\Seller\Sales;
use App\Livewire\Shop\OfferList;
use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Order;
use App\Models\Ecommerce\OrderItem;
use App\Models\Ecommerce\Product;
use App\Models\Ecommerce\Seller;
use App\Models\NexiPayment;
use App\Models\User;
use App\Services\Ecommerce\InventoryCart;
use App\Services\Payments\NexiFulfillment;
use App\Services\Payments\NexiOrderSnapshot;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InventoryCartTest extends TestCase
{
    use DatabaseTransactions;

    private InventoryItem $stock;

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $this->seller = Seller::create(['user_id' => $owner->id, 'name' => 'Inventory seller', 'status' => 1]);
        $typeId = DB::table('product_types')->insertGetId([
            'tag' => 'inventory-cart-test', 'name' => 'Stock shirt', 'names' => 'Stock shirts',
            'gender_id' => 1, 'category' => 'c',
        ]);
        $colorId = DB::table('product_colors')->insertGetId([
            'tag' => 'inventory-cart-test', 'name' => 'Stock colour', 'primary_color_hex' => '#ffffff',
        ]);
        $positionId = DB::table('product_positions')->insertGetId(['tag' => 'inventory-cart-test', 'name' => 'Stock print']);
        $productId = DB::table('products')->insertGetId([
            'name' => 'Returned stock shirt', 'user_id' => $owner->id,
            'type_id' => $typeId, 'color_id' => $colorId,
        ]);
        DB::table('product_product_color')->insert(['product_id' => $productId, 'product_color_id' => $colorId]);
        DB::table('items_prices')->insert(['product_id' => $productId, 'price' => 20, 'gain_w' => 3, 'gain_c' => 3]);
        DB::table('prices_default')->insert(['type_id' => $typeId, 'price' => 20, 'gain_w' => 3, 'gain_c' => 3]);
        $id = DB::table('inventory')->insertGetId([
            'product_id' => $productId, 'type_id' => $typeId,
            'color_id' => $colorId, 'size_id' => 0, 'position_id' => $positionId,
        ]);
        $this->stock = InventoryItem::findOrFail($id);
    }

    public function test_adding_offer_reserves_exact_variant_and_updates_guest_cart(): void
    {
        Livewire::test(OfferList::class)
            ->call('addToCart', $this->stock->id)
            ->assertHasNoErrors()
            ->assertDispatched('update-cart')
            ->assertDispatched('order-items-updated')
            ->assertDontSee('Returned stock shirt');

        $line = OrderItem::where('inventory_item_id', $this->stock->id)->sole();
        $this->assertSame($line->order_id, session('cart_id'));
        $this->assertEquals($this->stock->color_id, $line->color_id);
        $this->assertEquals($this->stock->position_id, $line->position_id);
        $this->assertEquals($this->stock->size_id, $line->size_id);
        $this->assertEquals(1, $line->quantity);
        $this->assertEquals(16.0, $line->total_amount_to_pay);
        $this->assertEquals(0, $line->total_seller_earnings_after_reduction);
        $this->assertEquals(0, $line->seller_id);
        $this->assertTrue($line->inventory_reserved_until->equalTo(now()->addHours(24)->startOfSecond()));
        $this->assertEquals(1, $line->order->quantity);
        $this->get(route('offers'))->assertOk();
    }

    public function test_cart_charges_platform_minimum_when_custom_owner_price_is_lower(): void
    {
        DB::table('prices_default')->where('type_id', $this->stock->type_id)->update([
            'price' => 15.49, 'gain_w' => 3.5, 'gain_c' => 2.5,
        ]);
        DB::table('items_prices')->where('product_id', $this->stock->product_id)->update([
            'price' => 12, 'gain_w' => 3, 'gain_c' => 3,
        ]);
        $line = app(InventoryCart::class)->add($this->stock->id);

        $this->assertEquals(10.82, $line->unit_amount_to_pay);
        $this->assertEquals(10.82, $line->total_amount_to_pay);
        $this->assertEquals(0, $line->total_seller_earnings_after_reduction);
        $line->updatePrices();
        $this->assertEquals(10.82, $line->unit_amount_to_pay);
    }

    public function test_a_second_customer_cannot_reserve_the_same_item(): void
    {
        $first = app(InventoryCart::class)->add($this->stock->id);
        $this->actingAs(User::factory()->create());

        try {
            app(InventoryCart::class)->add($this->stock->id);
            $this->fail('A reserved item must be unavailable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('offer', $exception->errors());
        }
        $this->assertSame(1, OrderItem::where('inventory_item_id', $this->stock->id)->count());
        $this->assertNotEquals(auth()->id(), $first->user_id);
    }

    public function test_expiration_removes_only_the_expired_line_and_recalculates_totals(): void
    {
        $this->freezeSecond();
        $line = app(InventoryCart::class)->add($this->stock->id);
        $normal = OrderItem::create([
            'order_id' => $line->order_id, 'quantity' => 1,
            'unit_amount_to_pay' => 10, 'total_amount_to_pay' => 10,
        ]);
        $line->order->update(['token' => 'old-checkout']);
        $this->travel(23)->hours();
        app(InventoryCart::class)->expire();
        $this->assertNotNull($line->fresh());
        $this->travel(1)->hours();
        $this->artisan('inventory:expire-reservations')->assertSuccessful();

        $this->assertNull($line->fresh());
        $this->assertNotNull($normal->fresh());
        $this->assertNotNull($this->stock->fresh());
        $order = Order::findOrFail($line->order_id);
        $this->assertEquals(1, $order->quantity);
        $this->assertEquals(10 + $order->shippingFee(), $order->price);
        $this->assertNull($order->token);
        Livewire::test(OfferList::class)->assertSee('Returned stock shirt');
        $this->actingAs(User::factory()->create());
        $replacement = app(InventoryCart::class)->add($this->stock->id);
        $this->assertNotEquals($line->order_id, $replacement->order_id);
    }

    public function test_opening_cart_also_expires_abandoned_inventory_items(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $this->travel(25)->hours();
        $this->assertNull(cart());
        $this->assertNull($line->fresh());
        $order = Order::findOrFail($line->order_id);
        $this->assertEquals(0, $order->quantity);
        $this->assertEquals(0, $order->price);
        $this->get(route('cart'))->assertRedirect(route('cart.empty'));
        $this->get(route('cart.empty'))->assertOk();
    }

    public function test_removing_cart_item_releases_stock_immediately(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        Livewire::test(OrderItemsList::class)->call('removeItem', $line->id)->assertHasNoErrors();
        $this->assertNull($line->fresh());
        Livewire::test(OfferList::class)->assertSee('Returned stock shirt');
    }

    public function test_normal_products_do_not_merge_with_the_inventory_line(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        Livewire::test(AddToCart::class, ['product' => Product::findOrFail($this->stock->product_id)])
            ->set('colorId', $this->stock->color_id)
            ->set('sizeId', $this->stock->size_id)
            ->set('positionId', $this->stock->position_id)
            ->set('logoId', $this->stock->logo_id)
            ->call('addToCart')->assertHasNoErrors();
        $this->assertEquals(1, $line->fresh()->quantity);
        $this->assertSame(2, OrderItem::where('order_id', $line->order_id)->count());
    }

    public function test_cart_changes_invalidate_an_existing_paypal_checkout(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $line->order->update(['payment_method_id' => 1, 'token' => 'previous-paypal-checkout']);
        $duplicate = $this->stock->replicate();
        $duplicate->save();
        app(InventoryCart::class)->add($duplicate->id);
        $this->assertNull(Order::findOrFail($line->order_id)->token);
    }

    public function test_credit_repricing_keeps_the_offer_price_and_zero_earnings(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $line->product->specific_price()->update(['price' => 100]);
        $line->update(['credit' => true]);
        $line->updatePrices();
        $this->assertEquals(16.0, $line->total_amount_after_discount);
        $this->assertEquals(0, $line->total_amount_to_pay);
        $line->update(['credit' => false]);
        $line->updatePrices();
        $this->assertEquals(16.0, $line->total_amount_to_pay);
        $this->assertEquals(0, $line->total_seller_earnings_after_reduction);
    }

    public function test_confirmation_consumes_only_reserved_item_and_does_not_credit_seller(): void
    {
        $duplicate = $this->stock->replicate();
        $duplicate->save();
        $line = app(InventoryCart::class)->add($this->stock->id);
        $order = Order::findOrFail($line->order_id);
        $order->confirm(sendNotification: false, createShipment: false);
        $order->confirm(sendNotification: false, createShipment: false);

        $this->assertNull($this->stock->fresh());
        $this->assertNotNull($duplicate->fresh());
        $this->assertEquals(2, $line->fresh()->status);
        $this->assertEquals(0, $line->fresh()->total_seller_earnings_after_reduction);
        $this->assertNull($line->fresh()->inventory_reserved_until);
        $this->assertSame(0, $this->seller->order_items()->whereKey($line->id)->count());
    }

    public function test_ordinary_order_cannot_consume_reserved_stock(): void
    {
        app(InventoryCart::class)->add($this->stock->id);
        $order = Order::create();
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $this->stock->product_id,
            'color_id' => $this->stock->color_id, 'size_id' => $this->stock->size_id,
            'position_id' => $this->stock->position_id,
        ]);
        $order->confirm(sendNotification: false, createShipment: false);
        $this->assertNotNull($this->stock->fresh());
    }

    public function test_missing_inventory_rolls_back_confirmation(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $this->stock->delete();
        try {
            Order::findOrFail($line->order_id)->confirm(sendNotification: false, createShipment: false);
            $this->fail('Missing inventory must stop confirmation.');
        } catch (ValidationException) {
            $this->assertEquals(0, $line->fresh()->status);
            $this->assertEquals(0, Order::findOrFail($line->order_id)->status);
        }
    }

    public function test_unlinked_stock_gets_a_hidden_product_for_cart_rendering(): void
    {
        DB::table('inventory')->where('id', $this->stock->id)->update(['product_id' => null]);
        $line = app(InventoryCart::class)->add($this->stock->id);
        $this->assertEquals(0, $line->product->status);
        $this->assertEquals(16.0, $line->total_amount_to_pay);
        $this->assertEquals($line->product_id, $this->stock->fresh()->product_id);
        $this->get(route('offers'))->assertOk();
    }

    public function test_captured_nexi_payment_keeps_stock_until_fulfillment_even_after_expiry(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $order = Order::findOrFail($line->order_id);
        $order->update(['status' => 1, 'payment_method_id' => 2]);
        $payment = NexiPayment::create([
            'order_id' => $order->id, 'transaction_id' => 'inventory-paid-test',
            'amount' => 1600, 'status' => 'paid', 'fulfillment_status' => 'pending',
            'order_fingerprint' => app(NexiOrderSnapshot::class)->fingerprint($order->fresh()),
        ]);
        $this->travel(25)->hours();
        app(InventoryCart::class)->expire();
        $this->assertNotNull($line->fresh());
        Livewire::test(OfferList::class)->assertDontSee('Returned stock shirt');

        app(NexiFulfillment::class)->confirm($payment->id);
        $this->assertEquals('confirmed', $payment->fresh()->fulfillment_status);
        $this->assertNull($this->stock->fresh());
        $this->assertEquals(0, $line->fresh()->total_seller_earnings_after_reduction);
    }

    public function test_late_payment_cannot_take_stock_reserved_by_another_buyer(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $order = Order::findOrFail($line->order_id);
        $order->update(['status' => 1, 'payment_method_id' => 2]);
        $payment = NexiPayment::create([
            'order_id' => $order->id, 'transaction_id' => 'inventory-late-test',
            'amount' => 1600, 'status' => 'pending', 'fulfillment_status' => 'pending',
            'order_fingerprint' => app(NexiOrderSnapshot::class)->fingerprint($order->fresh()),
        ]);
        $this->travel(25)->hours();
        app(InventoryCart::class)->expire();
        $this->actingAs(User::factory()->create());
        $replacement = app(InventoryCart::class)->add($this->stock->id);
        $payment->update(['status' => 'paid']);
        app(NexiFulfillment::class)->confirm($payment->id);

        $this->assertEquals('review', $payment->fresh()->fulfillment_status);
        $this->assertNotNull($this->stock->fresh());
        $this->assertNotNull($replacement->fresh());
        $this->assertNull($line->fresh());
    }

    public function test_inventory_purchase_is_excluded_from_seller_sales_and_popularity(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        // Retaining a seller association must still not expose a resale to the seller.
        $line->update(['seller_id' => $this->seller->id]);
        Order::findOrFail($line->order_id)->confirm(sendNotification: false, createShipment: false);
        Livewire::test(Sales::class, ['seller' => $this->seller])
            ->assertViewHas('sales', fn ($sales) => $sales->isEmpty());
        $this->artisan('update:sale-count')->assertSuccessful();
        $this->assertEquals(0, Product::findOrFail($line->product_id)->sales);
        $this->assertSame(0, $this->seller->order_items()->whereKey($line->id)->count());
    }

    public function test_expired_paypal_checkout_is_stopped_before_capture(): void
    {
        $line = app(InventoryCart::class)->add($this->stock->id);
        $line->order->update(['payment_method_id' => 1, 'token' => 'expired-paypal-token']);
        $this->travel(25)->hours();
        $this->get(route('paypal.order.capture', ['order' => $line->order_id, 'token' => 'expired-paypal-token']))
            ->assertStatus(409);
        Http::assertNothingSent();
        $this->assertNotNull($this->stock->fresh());
    }
}
