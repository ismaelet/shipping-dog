<?php

namespace App\Livewire\Shop;

use App\Models\Ecommerce\InventoryItem;
use App\Services\Ecommerce\InventoryCart;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class OfferList extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $size = '';

    #[Url]
    public string $color = '';

    #[Url]
    public string $position = '';

    #[Url]
    public string $sort = 'discount';

    public function updated($property): void
    {
        if (in_array($property, ['search', 'category', 'size', 'color', 'position', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category', 'size', 'color', 'position');
        $this->resetPage();
    }

    public function addToCart(int $inventoryId): void
    {
        app(InventoryCart::class)->add($inventoryId);
        $this->resetPage();
        $this->dispatch('update-cart');
        $this->dispatch('order-items-updated');
    }

    public function render()
    {
        app(InventoryCart::class)->expire();
        $inventory = InventoryItem::with([
            'product.seller.prices', 'product.specific_price', 'product.base_price',
            'product.design_with_trashed', 'product.color', 'product.position',
            'product.type', 'type.price', 'design', 'color', 'size', 'position',
        ])->doesntHave('reservedOrderItem')->orderBy('id')->get();

        $filters = collect([
            ['category', 'Categoria', 'Tutte le categorie', $inventory->map(fn ($item) => $item->type ?? $item->product?->type)],
            ['size', 'Taglia', 'Tutte le taglie', $inventory->pluck('size')],
            ['color', 'Colore', 'Tutti i colori', $inventory->pluck('color')],
            ['position', 'Posizione di stampa', 'Fronte e retro', $inventory->pluck('position')],
        ])->map(fn ($filter) => [...array_slice($filter, 0, 3), $filter[3]->filter()->unique('id')->values()]);

        $items = $inventory->filter(function ($item) {
            $type = $item->type ?? $item->product?->type;
            $name = $item->product?->name ?? $item->design?->name ?? $type?->name ?? '';

            return ($this->search === '' || mb_stripos($name, trim($this->search)) !== false)
                && ($this->category === '' || (string) $type?->id === $this->category)
                && ($this->size === '' || (string) $item->size_id === $this->size)
                && ($this->color === '' || (string) $item->color_id === $this->color)
                && ($this->position === '' || (string) $item->position_id === $this->position);
        });

        $items = match ($this->sort) {
            'price-asc' => $items->sortBy(fn ($item) => $item->offerPrice() ?? INF),
            'price-desc' => $items->sortByDesc(fn ($item) => $item->offerPrice() ?? -INF),
            'new' => $items->sortByDesc('id'),
            default => $items->sortByDesc(fn ($item) => $item->discountPercentage()),
        };

        $page = $this->getPage();
        $items = new LengthAwarePaginator($items->values()->forPage($page, 24), $items->count(), 24, $page, [
            'path' => request()->url(),
        ]);

        return view('livewire.shop.offer-list', compact('items', 'filters'));
    }
}
