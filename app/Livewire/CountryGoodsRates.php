<?php

namespace App\Livewire;

use App\Models\Country;
use App\Services\Seo\VatCategorySeoService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CountryGoodsRates extends Component
{
    #[Locked]
    public Country $country;

    public function mount(string $slug, VatCategorySeoService $goods): void
    {
        $this->country = Country::query()->where('slug', $slug)->firstOrFail();

        abort_unless($goods->hasCountry($this->country), 404);
    }

    public function render(VatCategorySeoService $goods)
    {
        $listed = $goods->forCountry($this->country);
        $rates = $listed->flatten(1)->pluck('rate')->unique();

        return view('livewire.country-goods-rates', [
            'listed' => $listed,
            // A rate the country has while the Commission's list names nothing it applies to.
            'unspecified' => collect($this->country->rateOptions())
                ->filter(fn (array $option) => $option['type'] !== 'standard' && ! $rates->contains($option['rate']))
                ->values(),
            'comparable' => $goods->eligibleCategories()->pluck('slug'),
            'countries' => $goods->countries(),
            'dates' => $goods->dates($this->country),
        ]);
    }
}
