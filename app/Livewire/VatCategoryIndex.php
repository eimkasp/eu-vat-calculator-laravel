<?php

namespace App\Livewire;

use App\Services\Seo\VatCategorySeoService;
use Livewire\Component;

class VatCategoryIndex extends Component
{
    public function render(VatCategorySeoService $goods)
    {
        $categories = $goods->eligibleCategories();

        abort_if($categories->isEmpty(), 404);

        return view('livewire.vat-category-index', [
            'categories' => $categories,
            'countries' => $goods->countries(),
        ]);
    }
}
