<?php

namespace Tests\Feature;

use App\Livewire\Shop\OfferList;
use App\Models\Ecommerce\BasePrice;
use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Product;
use App\Models\Ecommerce\Product\ProductType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class OffersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_offers_page_renders_and_is_linked_in_navigation(): void
    {
        $this->get(route('offers'))
            ->assertOk()
            ->assertViewIs('ecommerce.offers')
            ->assertSee('Angolo delle offerte')
            ->assertSee('Prodotti in promozione')
            ->assertSee(route('offers'));
    }

    public function test_page_renders_linked_inventory_previews_with_lazy_loading_disabled(): void
    {
        $typeId = DB::table('product_types')->insertGetId([
            'tag' => 'offers-preview-test', 'name' => 'Test shirt',
            'names' => 'Test shirts', 'gender_id' => 1, 'category' => 'c',
        ]);
        $colorId = DB::table('product_colors')->insertGetId([
            'tag' => 'offers-preview-test', 'name' => 'Test colour',
            'primary_color_hex' => '#ffffff',
        ]);
        $positionId = DB::table('product_positions')->insertGetId([
            'tag' => 'offers-preview-test', 'name' => 'Test print',
        ]);

        // Multiple products ensure Eloquent enforces the lazy-loading restriction.
        foreach (['Returned shirt one', 'Returned shirt two'] as $name) {
            $productId = DB::table('products')->insertGetId([
                'name' => $name, 'user_id' => 1, 'type_id' => $typeId,
                'color_id' => $colorId,
            ]);
            DB::table('items_prices')->insert([
                'product_id' => $productId, 'price' => 20, 'gain_w' => 3, 'gain_c' => 3,
            ]);
            DB::table('inventory')->insert([
                'product_id' => $productId, 'color_id' => $colorId,
                'size_id' => 0, 'position_id' => $positionId,
            ]);
        }

        $previous = Model::preventsLazyLoading();
        Model::preventLazyLoading();

        try {
            $this->get(route('offers'))
                ->assertOk()
                ->assertSee('Returned shirt one')
                ->assertSee('Returned shirt two');
        } finally {
            Model::preventLazyLoading($previous);
        }
    }

    public function test_inventory_offer_uses_the_owner_price(): void
    {
        $product = Mockery::mock(Product::class)->makePartial();
        $product->shouldReceive('sellerPrice')->once()->andReturn(13.456);
        $product->shouldReceive('productPrice')->once()->andReturn(20.0);
        $item = new InventoryItem;
        $item->setRelation('product', $product);

        $this->assertSame(13.46, $item->offerPrice());
        $this->assertSame(20.0, $item->originalPrice());
    }

    public function test_unlinked_inventory_uses_the_type_price_and_handles_missing_prices(): void
    {
        $type = new ProductType;
        $type->setRelation('price', new BasePrice(['price' => 20, 'gain_w' => 3, 'gain_c' => 3]));
        $item = new InventoryItem;
        $item->setRelation('product', null);
        $item->setRelation('type', $type);

        $this->assertSame(16.0, $item->offerPrice());
        $this->assertSame(20, $item->discountPercentage());
        $item->setRelation('type', null);
        $this->assertNull($item->offerPrice());
        $this->assertSame(0, $item->discountPercentage());
    }

    public function test_platform_default_minimum_is_used_instead_of_product_specific_prices(): void
    {
        $product = Mockery::mock(Product::class)->makePartial();
        $product->setRelation('base_price', new BasePrice([
            'price' => 15.49, 'gain_w' => 3.5, 'gain_c' => 2.5,
        ]));
        $product->shouldReceive('sellerPrice')->andReturn(9.74);
        $item = new InventoryItem;
        $item->setRelation('product', $product);

        $this->assertSame(10.82, $item->offerPrice());
    }

    public function test_owner_price_is_kept_when_above_platform_minimum(): void
    {
        $product = Mockery::mock(Product::class)->makePartial();
        $product->setRelation('base_price', new BasePrice([
            'price' => 15.49, 'gain_w' => 3.5, 'gain_c' => 2.5,
        ]));
        $product->shouldReceive('sellerPrice')->andReturn(12.345);
        $item = new InventoryItem;
        $item->setRelation('product', $product);

        $this->assertSame(12.35, $item->offerPrice());
    }

    public function test_inventory_rows_are_listed_individually_and_filters_reset_pagination(): void
    {
        $id = DB::table('inventory')->insertGetId([
            'product_id' => null, 'type_id' => null, 'color_id' => 0,
            'size_id' => 0, 'position_id' => 0,
        ]);

        Livewire::test(OfferList::class)
            ->assertViewHas('items', fn ($items) => $items->total() === InventoryItem::count())
            ->set('sort', 'new')
            ->assertSee('offer-'.$id, false)
            ->assertSee('disabled', false)
            ->call('setPage', 2)
            ->set('search', 'no-offers-match-this-string')
            ->assertSee('Nessuna offerta trovata')
            ->assertSet('paginators.page', 1)
            ->call('clearFilters')
            ->assertSet('search', '');
    }
}
