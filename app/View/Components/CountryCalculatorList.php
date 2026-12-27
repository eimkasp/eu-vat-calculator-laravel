<?php

namespace App\View\Components;

use App\Models\Country;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\Component;

class CountryCalculatorList extends Component
{
    public $countries;

    /**
     * Create a new component instance.
     */
    public function __construct()
    {
        // The cache holds the few columns the list shows: whole models are forty times as large.
        $rows = Cache::remember('calculator_country_directory_v3', 600, fn () => Country::calculatorAvailable()
            ->orderByDesc('is_eu_member')
            ->orderBy('name', 'ASC')
            ->toBase()
            ->get(['name', 'slug', 'iso_code', 'standard_rate', 'is_eu_member'])
            ->map(fn (object $row) => (array) $row)
            ->all());

        $this->countries = Country::hydrate($rows)->groupBy(fn (Country $country) => $country->calculatorGroup());
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.country-calculator-list');
    }
}
