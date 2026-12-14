<?php

namespace Tests\Feature;

use App\Livewire\Product\AddToCart;
use App\Models\Ecommerce\OrderItem;
use App\Models\Ecommerce\Product;
use App\Models\Ecommerce\Product\ProductType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class OwnerProductPricingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_prices_are_displayed_correctly_and_charged_without_earnings(): void
    {
        $owner = User::factory()->create();
        $owner->seller()->create(['name' => 'Pricing shop', 'sort' => 1, 'status' => true]);
        $this->actingAs($owner);
        $type = ProductType::where('hidden', 0)->whereHas('colors')->whereHas('positions')->with('colors', 'positions')->firstOrFail();
        $product = Product::create([
            'name' => 'Owner pricing test', 'user_id' => $owner->id, 'design_id' => 0,
            'type_id' => $type->id, 'color_id' => $type->colors->first()->id,
            'positions' => (string) $type->positions->first()->id, 'status' => 1,
        ]);
        $product->colors()->sync([$product->color_id]);
        $product->specific_price()->create(['price' => 30, 'gain_w' => 7.5, 'gain_c' => 6]);

        $this->blade('<x-product.price :product="$product" />', ['product' => $product])
            ->assertSee('<p class="product-price">'.$product->customerPriceString().'</p>', false)
            ->assertSee('line-through">'.$product->fullPriceString().'</p>', false);

        $component = Livewire::test(AddToCart::class, ['product' => $product])
            ->set('colorId', $product->color_id)->set('quantity', 2)
            ->call('addToCart')->assertHasNoErrors();
        $this->assertOwnerItemAmounts($product, 2);
        $owner->unsetRelation('cart');
        $component->call('addToCart')->assertHasNoErrors();
        $this->assertOwnerItemAmounts($product, 3);
    }

    private function assertOwnerItemAmounts(Product $product, int $quantity): void
    {
        $item = OrderItem::where('product_id', $product->id)->sole();
        $this->assertEquals($quantity, $item->quantity);
        $this->assertEquals($product->sellerPrice(), $item->unit_amount_to_pay);
        $this->assertEquals($product->sellerPrice() * $quantity, $item->total_amount_to_pay);
        $this->assertEquals(0, $item->unit_seller_earnings_after_reduction);
        $this->assertEquals(0, $item->total_seller_earnings_after_reduction);
        $this->assertEquals($item->total_amount_to_pay + $item->order->shipping, $item->order->price);
    }
}
