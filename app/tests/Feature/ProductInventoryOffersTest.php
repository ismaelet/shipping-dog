<?php

namespace Tests\Feature;

use App\Livewire\Product\AddToCart;
use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\OrderItem;
use App\Models\Ecommerce\Product;
use App\Models\Ecommerce\Seller;
use App\Models\User;
use App\Services\Ecommerce\InventoryCart;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ProductInventoryOffersTest extends TestCase
{
    use DatabaseTransactions;

    private Product $product;

    private InventoryItem $stock;

    private array $colors;

    private array $sizes;

    private array $positions;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create();
        Seller::create(['user_id' => $owner->id, 'name' => 'Variant offers seller', 'status' => 1]);
        $typeId = DB::table('product_types')->insertGetId([
            'tag' => 'variant-offer-test', 'name' => 'Variant shirt', 'names' => 'Variant shirts',
            'category' => 'c', 'gender_id' => 1,
        ]);
        DB::table('product_type_infos')->insert(['product_type_id' => $typeId, 'description' => 'Variant shirt details']);
        foreach ([1, 2] as $i) {
            $this->colors[] = DB::table('product_colors')->insertGetId([
                'tag' => 'variant-offer-'.$i, 'name' => 'Colour '.$i, 'primary_color_hex' => '#ffffff',
            ]);
            $this->sizes[] = DB::table('items_sizes')->insertGetId(['tag' => 'variant-offer-'.$i, 'name' => 'Size '.$i]);
            $this->positions[] = DB::table('product_positions')->insertGetId(['tag' => 'variant-offer-'.$i, 'name' => 'Print '.$i]);
        }
        foreach ($this->sizes as $id) {
            DB::table('product_size_product_type')->insert(['product_size_id' => $id, 'product_type_id' => $typeId]);
        }
        foreach ($this->positions as $id) {
            DB::table('product_position_product_type')->insert(['product_position_id' => $id, 'product_type_id' => $typeId, 'printable' => 1]);
        }
        $designId = DB::table('designs')->insertGetId(['name' => 'Variant design', 'user_id' => $owner->id, 'custom' => 1]);
        $productId = DB::table('products')->insertGetId([
            'name' => 'Variant offer shirt', 'user_id' => $owner->id, 'design_id' => $designId,
            'type_id' => $typeId, 'color_id' => $this->colors[0], 'positions' => implode(',', $this->positions),
        ]);
        foreach ($this->colors as $id) {
            DB::table('product_product_color')->insert(['product_id' => $productId, 'product_color_id' => $id]);
        }
        DB::table('prices_default')->insert(['type_id' => $typeId, 'price' => 20, 'gain_w' => 3, 'gain_c' => 3]);
        DB::table('items_prices')->insert(['product_id' => $productId, 'price' => 20, 'gain_w' => 3, 'gain_c' => 3]);
        $logoId = DB::table('logos')->insertGetId(['name' => 'Stock logo', 'logo_group_id' => 0]);
        $stockId = DB::table('inventory')->insertGetId([
            'product_id' => $productId, 'design_id' => $designId, 'type_id' => $typeId,
            'color_id' => $this->colors[1], 'size_id' => $this->sizes[1],
            'position_id' => $this->positions[1], 'logo_id' => $logoId,
        ]);
        $this->product = Product::findOrFail($productId);
        $this->stock = InventoryItem::findOrFail($stockId);
    }

    private function purchase(array $overrides = [])
    {
        return Livewire::test(AddToCart::class, [
            'product' => $this->product,
            'colorId' => $this->stock->color_id,
            'sizeId' => $this->stock->size_id,
            'positionId' => $this->stock->position_id,
            'logoId' => $this->stock->logo_id,
            ...$overrides,
        ]);
    }

    public function test_offer_link_selects_every_inventory_detail_on_product_page(): void
    {
        $url = route('products.show', [
            'product' => $this->product,
            'color_id' => $this->stock->color_id, 'size_id' => $this->stock->size_id,
            'position_id' => $this->stock->position_id, 'logo_id' => $this->stock->logo_id,
        ]);
        $this->get(route('offers.product', $this->stock))->assertRedirect($url);
        $this->get($url)->assertOk()
            ->assertViewHas('defaultColor', fn ($color) => $color->id === $this->stock->color_id)
            ->assertViewHas('defaultSize', fn ($size) => $size->id === $this->stock->size_id)
            ->assertViewHas('defaultPosition', fn ($position) => $position->id === $this->stock->position_id)
            ->assertViewHas('defaultLogoId', $this->stock->logo_id)
            ->assertSee('data-inventory-offer="'.$this->stock->id.'"', false)
            ->assertSee(price(16.0));
    }

    public function test_normal_page_shows_no_inventory_discount_until_all_details_match(): void
    {
        $this->get($this->product->url())->assertOk()->assertDontSee('data-inventory-offer=', false);
        $this->purchase([
            'colorId' => $this->colors[0], 'sizeId' => $this->sizes[0],
            'positionId' => $this->positions[0], 'logoId' => 0,
        ])->assertSet('offeredInventoryId', null)
            ->dispatch('change-color', id: $this->colors[1])->assertSet('offeredInventoryId', null)
            ->dispatch('change-size', id: $this->sizes[1])->assertSet('offeredInventoryId', null)
            ->dispatch('change-position', id: $this->positions[1])->assertSet('offeredInventoryId', null)
            ->dispatch('change-logo', id: $this->stock->logo_id)->assertSet('offeredInventoryId', $this->stock->id)
            ->assertSee('data-inventory-offer="'.$this->stock->id.'"', false);
    }

    public function test_changing_any_detail_removes_discount_and_changing_back_restores_it(): void
    {
        foreach (['color' => $this->colors[0], 'size' => $this->sizes[0], 'position' => $this->positions[0], 'logo' => 0] as $field => $otherId) {
            $this->purchase()->assertSet('offeredInventoryId', $this->stock->id)
                ->dispatch('change-'.$field, id: $otherId)
                ->assertSet('offeredInventoryId', null)->assertDontSee('data-inventory-offer=', false)
                ->dispatch('change-'.$field, id: $this->stock->{$field.'_id'})
                ->assertSet('offeredInventoryId', $this->stock->id);
        }
    }

    public function test_another_stocked_combination_uses_its_own_offer(): void
    {
        $other = $this->stock->replicate();
        $other->color_id = $this->colors[0];
        $other->save();
        $this->purchase()->dispatch('change-color', id: $this->colors[0])
            ->assertSet('offeredInventoryId', $other->id)
            ->call('addToCart')->assertHasNoErrors();
        $line = OrderItem::where('inventory_item_id', $other->id)->sole();
        $this->assertEquals($other->color_id, $line->color_id);
        $this->assertEquals(16.0, $line->unit_amount_to_pay);
        $this->assertEquals(0, $line->total_seller_earnings_after_reduction);
    }

    public function test_product_page_purchase_uses_inventory_reservations(): void
    {
        $this->purchase()->assertSet('maxQuantity', 1)->call('addToCart')->assertHasNoErrors()
            ->assertDispatched('update-cart')->assertSet('offeredInventoryId', null);
        $line = OrderItem::where('inventory_item_id', $this->stock->id)->sole();
        $this->assertEquals(16.0, $line->unit_amount_to_pay);
        $this->assertEquals(0, $line->seller_id);
        $this->assertEquals($this->stock->logo_id, $line->logo_id);
        $this->assertNotNull($line->inventory_reserved_until);
    }

    public function test_nonmatching_combination_is_a_normal_purchase_with_seller_earnings(): void
    {
        $this->purchase(['colorId' => $this->colors[0], 'logoId' => 0])
            ->call('addToCart')->assertHasNoErrors();
        $line = OrderItem::where('product_id', $this->product->id)->sole();
        $this->assertNull($line->inventory_item_id);
        $this->assertEquals(20, $line->unit_amount_to_pay);
        $this->assertGreaterThan(0, $line->total_seller_earnings_after_reduction);
    }

    public function test_stock_claimed_after_price_display_does_not_silently_charge_normal_price(): void
    {
        $component = $this->purchase();
        app(InventoryCart::class)->add($this->stock->id);
        $component->call('addToCart')->assertHasErrors('offer');
        $this->assertSame(1, OrderItem::where('product_id', $this->product->id)->count());
    }

    public function test_null_and_zero_logo_values_match_and_stock_becomes_available_after_expiry(): void
    {
        $this->stock->update(['logo_id' => 0]);
        $this->purchase(['logoId' => 0])->assertSet('offeredInventoryId', $this->stock->id);
        app(InventoryCart::class)->add($this->stock->id);
        $this->purchase(['logoId' => 0])->assertSet('offeredInventoryId', null);
        $this->travel(25)->hours();
        $this->purchase(['logoId' => 0])->assertSet('offeredInventoryId', $this->stock->id);
    }

    public function test_offer_quantity_cannot_exceed_one(): void
    {
        $this->purchase()->set('quantity', 2)->call('addToCart')->assertHasErrors('quantity');
        $this->assertSame(0, OrderItem::where('inventory_item_id', $this->stock->id)->count());
    }

    public function test_nearby_stock_highlights_the_one_different_option_with_actual_savings(): void
    {
        foreach (['color' => $this->colors[0], 'size' => $this->sizes[0], 'position' => $this->positions[0], 'logo' => 0] as $field => $otherId) {
            $this->purchase([$field.'Id' => $otherId, 'showOptions' => true])
                ->assertViewHas('suggestions', function ($suggestions) use ($field) {
                    $this->assertCount(1, $suggestions);
                    $this->assertSame($field, $suggestions[0]['field']);
                    $this->assertEquals($this->stock->{$field.'_id'}, $suggestions[0]['option_id']);
                    $this->assertSame(4.0, $suggestions[0]['saving']);
                    $this->assertSame(20, $suggestions[0]['percentage']);
                    $this->assertSame(16.0, $suggestions[0]['price']);

                    return true;
                })
                ->assertSee('In offerta selezionando:')
                ->assertSee('data-offer-option="'.$field.':'.$this->stock->{$field.'_id'}.'"', false)
                ->assertSee(route('offers.product', $this->stock), false);
        }
    }

    public function test_suggestions_clear_after_matching_and_return_when_selection_changes_back(): void
    {
        $this->purchase(['colorId' => $this->colors[0]])
            ->assertViewHas('suggestions', fn ($suggestions) => count($suggestions) === 1)
            ->dispatch('change-color', id: $this->colors[1])
            ->assertSet('offeredInventoryId', $this->stock->id)
            ->assertViewHas('suggestions', [])
            ->dispatch('change-color', id: $this->colors[0])
            ->assertViewHas('suggestions', fn ($suggestions) => count($suggestions) === 1);
    }

    public function test_stock_differing_by_two_details_is_not_suggested(): void
    {
        $this->purchase(['colorId' => $this->colors[0], 'sizeId' => $this->sizes[0]])
            ->assertViewHas('suggestions', [])
            ->assertDontSee('In offerta selezionando:');
    }

    public function test_reserved_stock_is_not_suggested_and_returns_after_expiration(): void
    {
        app(InventoryCart::class)->add($this->stock->id);
        $this->purchase(['colorId' => $this->colors[0]])->assertViewHas('suggestions', []);
        $this->travel(25)->hours();
        $this->purchase(['colorId' => $this->colors[0]])
            ->assertViewHas('suggestions', fn ($suggestions) => count($suggestions) === 1);
    }

    public function test_savings_are_relative_to_current_selection_including_its_extras(): void
    {
        DB::table('logos')->where('id', $this->stock->logo_id)->update(['price' => 5]);
        $this->purchase(['logoId' => 0])
            ->assertViewHas('suggestions', fn ($suggestions) => $suggestions[0]['saving'] === 4.0)
            ->dispatch('change-logo', id: $this->stock->logo_id)
            ->dispatch('change-color', id: $this->colors[0])
            ->assertViewHas('suggestions', fn ($suggestions) => $suggestions[0]['saving'] === 9.0);
    }

    public function test_suggestions_are_not_shown_if_the_owner_already_has_a_lower_price(): void
    {
        $this->actingAs(User::findOrFail($this->product->user_id));
        $this->purchase(['colorId' => $this->colors[0]])->assertViewHas('suggestions', []);
    }

    public function test_duplicate_inventory_variants_produce_one_suggestion_per_option(): void
    {
        $duplicate = $this->stock->replicate();
        $duplicate->save();
        $this->purchase(['colorId' => $this->colors[0]])
            ->assertViewHas('suggestions', fn ($suggestions) => count($suggestions) === 1);
    }

    public function test_unlinked_stock_gets_a_product_and_an_exact_variant_link(): void
    {
        $this->stock->update(['product_id' => null]);
        $response = $this->get(route('offers.product', $this->stock));
        $response->assertRedirect();
        $product = $this->stock->fresh()->product;
        $this->assertNotNull($product);
        $this->assertEquals(0, $product->status);
        $this->assertTrue($product->colors->contains('id', $this->stock->color_id));
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('data-inventory-offer="'.$this->stock->id.'"', false);
    }
}
