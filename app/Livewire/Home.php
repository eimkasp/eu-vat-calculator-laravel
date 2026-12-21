<?php

namespace App\Livewire;

use App\Models\Country;
use App\Models\VatRateChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;
use Livewire\Component;

class Home extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public function render()
    {
        /** @var Collection<int, Country> $countries */
        $countries = Cache::remember('home_eu_countries_v3', 3600, fn () => Country::query()
            ->where('is_eu_member', true)
            ->orderBy('standard_rate')
            ->orderBy('name')
            ->get());

        $rates = $countries->map(fn (Country $country) => (float) $country->standard_rate);

        return view('livewire.home', [
            'countries' => $countries,
            'rateChanges' => $this->rateChanges(),
            'stats' => $countries->isEmpty() ? null : [
                'lowest' => $countries->first(),
                'highest' => $countries->sortByDesc(fn (Country $country) => (float) $country->standard_rate)->first(),
                'average' => round($rates->avg(), 1),
                'count' => $countries->count(),
            ],
        ]);
    }

    /**
     * The year of the next scheduled rate change, and the countries with a change dated in that year.
     *
     * @return array{year: int, countries: list<int>}|null
     */
    private function rateChanges(): ?array
    {
        return Cache::remember('home_rate_changes_v1', 3600, function () {
            $changes = VatRateChange::query()
                ->whereHas('country', fn (Builder $query) => $query->where('is_eu_member', true));

            $next = (clone $changes)->whereDate('change_date', '>', today())->orderBy('change_date')->first()?->change_date;

            return $next === null ? null : [
                'year' => $next->year,
                'countries' => $changes->whereYear('change_date', $next->year)->distinct()->pluck('country_id')->all(),
            ];
        });
    }
}
