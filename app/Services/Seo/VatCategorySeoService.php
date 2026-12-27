<?php

namespace App\Services\Seo;

use App\Models\Country;
use App\Models\VatRateRule;
use App\Support\Vat\GoodsCategories;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The published VAT rates of goods and services, by category and by country.
 *
 * @phpstan-type Rate array{rate: float, notes: list<array{heading: ?string, note: ?string, source: string}>}
 */
class VatCategorySeoService
{
    /** Per rate, in a list that covers many countries or categories: this many notes, each cut at this length. */
    private const SHORT_NOTES = 2;

    private const SHORT_NOTE_LENGTH = 160;

    public function minimumCountryCoverage(): int
    {
        return max(2, (int) config('seo.category_minimum_country_coverage', 3));
    }

    /**
     * The categories with a page of their own, in reading order: enough member states list a rate for them.
     *
     * @return Collection<int, array{slug: string, country_count: int, minimum_rate: float, maximum_rate: float, last_verified_at: CarbonImmutable, updated_at: CarbonImmutable}>
     */
    public function eligibleCategories(): Collection
    {
        $rules = $this->currentRulesQuery()
            ->toBase()
            ->get(['country_id', 'category_slug', 'rate', 'verified_at', 'updated_at'])
            ->groupBy('category_slug');

        return collect(GoodsCategories::all())
            ->filter(fn (string $slug) => GoodsCategories::comparable($slug)
                && $rules->get($slug, collect())->unique('country_id')->count() >= $this->minimumCountryCoverage())
            ->map(fn (string $slug) => [
                'slug' => $slug,
                'country_count' => $rules[$slug]->unique('country_id')->count(),
                'minimum_rate' => (float) $rules[$slug]->min(fn (object $rule) => (float) $rule->rate),
                'maximum_rate' => (float) $rules[$slug]->max(fn (object $rule) => (float) $rule->rate),
                'last_verified_at' => CarbonImmutable::parse($rules[$slug]->max('verified_at')),
                'updated_at' => CarbonImmutable::parse($rules[$slug]->max('updated_at')),
            ])
            ->values();
    }

    public function categoryIsEligible(string $category): bool
    {
        return $this->eligibleCategories()->contains('slug', $category);
    }

    /**
     * Each member state's rates for one category, by country name: a low rate often covers a few goods only, so the
     * order says nothing about which country taxes the category least.
     *
     * @return Collection<int, array{country: Country, rates: Collection<int, Rate>}>
     */
    public function forCategory(string $category): Collection
    {
        return $this->currentRulesQuery()
            ->where('category_slug', $category)
            ->with('country')
            ->get()
            ->groupBy('country_id')
            ->map(fn (Collection $rules) => ['country' => $rules->first()->country, 'rates' => $this->rates($rules)])
            ->sort(fn (array $a, array $b) => Country::compareNames($a['country']->display_name, $b['country']->display_name))
            ->values();
    }

    /**
     * One country's categories in reading order, each with its rates.
     *
     * @return Collection<string, Collection<int, Rate>> By category slug
     */
    public function forCountry(Country $country): Collection
    {
        $rules = $this->currentRulesQuery()->where('country_id', $country->id)->get()->groupBy('category_slug');

        return collect(GoodsCategories::all())
            ->filter(fn (string $slug) => $rules->has($slug))
            ->mapWithKeys(fn (string $slug) => [$slug => $this->rates($rules[$slug])]);
    }

    /**
     * When all the published rules of a country, or of every country, were last checked, and the newest change.
     *
     * @return ?array{verified_at: CarbonImmutable, updated_at: CarbonImmutable}
     */
    public function dates(?Country $country = null): ?array
    {
        $dates = $this->currentRulesQuery()
            ->when($country, fn (Builder $query) => $query->where('country_id', $country->id))
            ->toBase()
            ->selectRaw('MIN(verified_at) as verified_at, MAX(updated_at) as updated_at')
            ->first();

        return $dates?->verified_at === null ? null : [
            'verified_at' => CarbonImmutable::parse($dates->verified_at),
            'updated_at' => CarbonImmutable::parse($dates->updated_at),
        ];
    }

    /**
     * The newest change to the published rules of each country that has any, in one query for all of them.
     *
     * @return Collection<int, CarbonImmutable> By country ID
     */
    public function changedAtByCountry(): Collection
    {
        return $this->currentRulesQuery()
            ->toBase()
            ->groupBy('country_id')
            ->selectRaw('country_id, MAX(updated_at) as updated_at')
            ->pluck('updated_at', 'country_id')
            ->map(fn (?string $updatedAt) => CarbonImmutable::parse($updatedAt));
    }

    /**
     * The member states with a page of their rates by goods and services.
     *
     * @return Collection<int, Country>
     */
    public function countries(): Collection
    {
        return Country::query()
            ->where('is_eu_member', true)
            ->whereIn('id', $this->currentRulesQuery()->select('country_id'))
            ->get()
            ->sort(fn (Country $a, Country $b) => Country::compareNames($a->display_name, $b->display_name))
            ->values();
    }

    public function hasCountry(Country $country): bool
    {
        return $country->is_eu_member && $this->currentRulesQuery()->where('country_id', $country->id)->exists();
    }

    /**
     * The categories one country taxes at each of its rates, for a one-line summary. The value is true when the
     * country taxes other goods of the same category at another rate.
     *
     * @return Collection<string, array<string, bool>> Category slugs by formatted rate
     */
    public function categoriesByRate(Country $country): Collection
    {
        $order = array_flip(GoodsCategories::all());

        $rules = $this->currentRulesQuery()
            ->where('country_id', $country->id)
            ->where('category_slug', '!=', GoodsCategories::OTHER)
            ->toBase()
            ->distinct()
            ->get(['category_slug', 'rate']);
        $rates = $rules->countBy('category_slug');

        return $rules
            ->sortBy(fn (object $rule) => $order[$rule->category_slug])
            ->groupBy(fn (object $rule) => Country::formatRate($rule->rate))
            ->map(fn (Collection $rules) => $rules->mapWithKeys(fn (object $rule) => [$rule->category_slug => $rates[$rule->category_slug] > 1])->all());
    }

    /**
     * The categories as the API and the MCP server give them, in English.
     *
     * @return list<array<string, mixed>>
     */
    public function categoryIndex(): array
    {
        return $this->eligibleCategories()->map(fn (array $category) => [
            'slug' => $category['slug'],
            'name' => GoodsCategories::name($category['slug'], 'en'),
            'countries' => $category['country_count'],
            'lowest_rate' => $category['minimum_rate'],
            'highest_rate' => $category['maximum_rate'],
            'last_checked' => $category['last_verified_at']->toIso8601String(),
        ])->all();
    }

    /**
     * Every member state's rates for one category as the API and the MCP server give them; null when it has no page.
     *
     * @return ?array<string, mixed>
     */
    public function categoryData(string $category, bool $fullNotes = true): ?array
    {
        $summary = $this->eligibleCategories()->firstWhere('slug', $category);

        if ($summary === null) {
            return null;
        }

        $listed = $this->forCategory($category);

        return [
            'slug' => $category,
            'name' => GoodsCategories::name($category, 'en'),
            'countries' => $listed->map(fn (array $row) => $this->countryIdentity($row['country']) + ['rates' => $this->ratesData($row['rates'], $fullNotes)])->all(),
            'not_listed' => $this->countries()
                ->whereNotIn('id', $listed->pluck('country.id'))
                ->map(fn (Country $country) => $this->countryIdentity($country))
                ->values()
                ->all(),
            'last_checked' => $summary['last_verified_at']->toIso8601String(),
        ];
    }

    /**
     * One country's rates by category as the API and the MCP server give them; null when nothing is listed.
     *
     * @return ?array<string, mixed>
     */
    public function countryData(Country $country, bool $fullNotes = true): ?array
    {
        if (! $this->hasCountry($country)) {
            return null;
        }

        return $this->countryIdentity($country) + [
            'categories' => $this->forCountry($country)->map(fn (Collection $rates, string $slug) => [
                'slug' => $slug,
                'name' => GoodsCategories::name($slug, 'en'),
                'rates' => $this->ratesData($rates, $fullNotes),
            ])->values()->all(),
            'last_checked' => $this->dates($country)['verified_at']->toIso8601String(),
        ];
    }

    /**
     * @return array{country: string, iso_code: string, slug: string, standard_rate: float}
     */
    private function countryIdentity(Country $country): array
    {
        return [
            'country' => $country->name,
            'iso_code' => $country->iso_code,
            'slug' => $country->slug,
            'standard_rate' => (float) $country->standard_rate,
        ];
    }

    /**
     * @param  Collection<int, Rate>  $rates
     * @return list<array<string, mixed>>
     */
    private function ratesData(Collection $rates, bool $fullNotes): array
    {
        if ($fullNotes) {
            return $rates->all();
        }

        return $rates->map(fn (array $rate) => [
            'rate' => $rate['rate'],
            'covers' => array_map(
                fn (array $note) => Str::limit(implode(': ', array_filter([$note['heading'], $note['note']])), self::SHORT_NOTE_LENGTH, ' …', preserveWords: true),
                array_slice($rate['notes'], 0, self::SHORT_NOTES),
            ),
            'more_notes' => max(0, count($rate['notes']) - self::SHORT_NOTES),
        ])->all();
    }

    /**
     * @param  Collection<int, VatRateRule>  $rules
     * @return Collection<int, Rate>
     */
    private function rates(Collection $rules): Collection
    {
        return $rules
            ->groupBy('rate')
            ->map(fn (Collection $same) => [
                'rate' => (float) $same->first()->rate,
                'notes' => $same->map(fn (VatRateRule $rule) => ['heading' => $rule->heading, 'note' => $rule->note, 'source' => $rule->source_url])
                    ->filter(fn (array $note) => $note['heading'] !== null || $note['note'] !== null)
                    ->values()
                    ->all(),
            ])
            ->sortBy('rate')
            ->values();
    }

    private function currentRulesQuery(): Builder
    {
        return VatRateRule::query()
            ->indexable()
            ->current();
    }
}
