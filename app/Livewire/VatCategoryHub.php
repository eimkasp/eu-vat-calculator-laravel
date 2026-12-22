<?php

namespace App\Livewire;

use App\Services\Seo\VatCategorySeoService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VatCategoryHub extends Component
{
    #[Locked]
    public string $category;

    public function mount(string $category): void
    {
        $this->category = $category;
    }

    public function render(VatCategorySeoService $goods)
    {
        $categories = $goods->eligibleCategories();
        $summary = $categories->firstWhere('slug', $this->category);

        abort_unless($summary, 404);

        $listed = $goods->forCategory($this->category);

        return view('livewire.vat-category-hub', [
            'summary' => $summary,
            'listed' => $listed,
            'notListed' => $goods->countries()->whereNotIn('id', $listed->pluck('country.id'))->values(),
            'categories' => $categories,
        ]);
    }
}
