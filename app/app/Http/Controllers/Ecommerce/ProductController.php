<?php

namespace App\Http\Controllers\Ecommerce;

use App\Actions\Designs\EditDesign;
use App\Http\Controllers\Controller;
use App\Models\Ecommerce\InventoryItem;
use App\Models\Ecommerce\Product;
use App\Models\Warning;
use App\Services\Ecommerce\InventoryCart;
use App\Services\Ecommerce\InventoryOffers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Resource action: Display the specified product
     */
    public function show(Product $product, Request $request): View|RedirectResponse
    {
        if (
            ! $product?->id ||
            ! $product?->seller ||
            $product->trashed() ||
            ($product->status == 0 && ! $product->userIsOwner() && ! is_admin()
                && ! InventoryItem::where('product_id', $product->id)->exists())
        ) {
            return redirect()->route('shop');
        }

        $request->validate([
            'color_id' => ['nullable', 'integer', 'min:0'],
            'size_id' => ['nullable', 'integer', 'min:0'],
            'position_id' => ['nullable', 'integer', 'min:0'],
            'logo_id' => ['nullable', 'integer', 'min:0'],
        ]);
        app(InventoryCart::class)->expire();
        $options = app(InventoryOffers::class)->options($product);
        $productColors = $options['colors'];
        $defaultColor = $productColors->firstWhere('id', $request->integer('color_id') ?: $product->color_id)
            ?? $productColors->first();
        $defaultSize = $options['sizes']->firstWhere('id', $request->integer('size_id')) ?? $options['sizes']->first();
        $defaultPosition = $options['positions']->firstWhere('id', $request->integer('position_id') ?: $product->position_id)
            ?? $options['positions']->first();
        $defaultLogo = $options['logos']->firstWhere('id', $request->integer('logo_id'));
        $defaultLogoId = $request->has('logo_id')
            ? ($defaultLogo?->id ?? 0)
            : ($product->logo()?->id ?? 0);

        if ($defaultColor) {
            $product->color_id = $defaultColor->id;
        }
        if ($defaultPosition) {
            $product->position_id = $defaultPosition->id;
        }
        $product->logo_id = $defaultLogoId;
        $title = $product->name;
        $thumbnail = $product->image(1024);

        $sameDesignProducts = Product::whereHas('type', function ($query) {
            $query->doesntHave('main_type');
        })
            ->where('design_id', $product->design_id)
            ->where('type_id', '<>', $product->type_id)
            ->where('products.status', 1)
            ->where('products.deleted', 0)
            ->with(
                'design',
                'design_with_trashed',
                'color',
                'position',
                'type',
                'seller.prices',
                'specific_price',
                'base_price',
            )
            ->get();

        $relatedGarments = $sameDesignProducts->where('type.category', 'c')
            ->take(4)
            ->sortBy('type.sort');
        $relatedAccessories = $sameDesignProducts->where('type.category', 'm')
            ->take(7 - $relatedGarments->count())
            ->sortBy('type.sort');

        $productsWithSameDesign = $relatedGarments->merge($relatedAccessories);

        $warning = Warning::currentWarning();

        $breadcrumbs = [
            ['label' => 'Prodotti', 'url' => route('shop')],
            ['label' => $product->type->name, 'url' => route('shop', ['type' => $product->type->id])],
            ['label' => $product->name, 'url' => null],
        ];

        return view('ecommerce.product', [
            'product' => $product,
            'location' => 'shop',
            'title' => $title,
            'thumbnail' => $thumbnail,
            'productColors' => $productColors,
            'defaultColor' => $defaultColor,
            'defaultSize' => $defaultSize,
            'defaultPosition' => $defaultPosition,
            'defaultLogoId' => $defaultLogoId,
            'warning' => $warning,
            'breadcrumbs' => $breadcrumbs,
            'productsWithSameDesign' => $productsWithSameDesign,
        ]);
    }

    /**
     * Custom action: Change the status
     */
    public function changeStatus(Product $product, Request $request): RedirectResponse
    {
        EditDesign::product($product->id);
        $request->validate([
            'status' => 'required|in:0,1',
        ]);

        EditDesign::status($product, (bool) $request->status);

        return redirect()->back();
    }
}
