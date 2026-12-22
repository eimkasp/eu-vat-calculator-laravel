<?php

namespace App\Services\Tedb;

use App\Models\Country;
use App\Models\VatRateRule;
use App\Support\Vat\GoodsCategories;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the Commission's list of rates into the rate each member state applies to each category of goods and services
 * (`vat_rate_rules`). The notes are the Commission's own text.
 *
 * @phpstan-type Row array{category: string, type: string, rate: float, heading: ?string, note: ?string, cn: list<string>, cpa: list<string>, from?: string, to?: string, source?: string, checked?: string}
 */
final class GoodsRateImporter
{
    /** The list the site starts with, so a new database has the rates before the first weekly import. */
    public const SNAPSHOT = 'data/goods-rates.json';

    private const TYPES = ['reduced', 'super_reduced', 'parking', 'exempt'];

    /** The service cuts a note off at this many characters. */
    private const NOTE_LIMIT = 495;

    /** The import runs every week, so a rate last seen longer ago than this was missing from two answers in a row. */
    private const DAYS_TO_KEEP_A_GAP = 10;

    /**
     * @param  Collection<int, TedbRate>  $rates
     * @return Collection<string, list<Row>> By ISO code
     */
    public function rows(Collection $rates, CarbonInterface $on): Collection
    {
        return $rates
            ->filter(fn (TedbRate $rate) => $rate->rate !== null
                && in_array($rate->type, self::TYPES, true)
                && GoodsCategories::slugFor($rate->category) !== null
                && ! in_array($rate->category, GoodsCategories::LEFT_OUT[$rate->country] ?? [], true))
            ->groupBy('country')
            ->map(fn (Collection $lines) => $lines
                ->map(fn (TedbRate $rate) => [
                    'category' => $category = GoodsCategories::slugFor($rate->category),
                    'type' => $rate->type,
                    'rate' => $rate->rate,
                    'heading' => $this->heading($rate, $category),
                    'note' => $this->note($rate->comment),
                    'cn' => $rate->cnCodes,
                    'cpa' => $rate->cpaCodes,
                ])
                // The same rate can be listed twice, for a supply and for an import.
                ->groupBy(fn (array $row) => $this->key($row))
                ->map(fn (Collection $same) => [
                    ...$same->first(),
                    'cn' => $same->pluck('cn')->flatten()->unique()->values()->all(),
                    'cpa' => $same->pluck('cpa')->flatten()->unique()->values()->all(),
                ])
                ->flatMap(fn (array $row) => $this->withEnding($lines->first()->country, $row))
                ->reject(fn (array $row) => isset($row['to']) && $row['to'] < $on->toDateString())
                ->pipe(fn (Collection $listed) => $listed->concat($this->supplement($rates->where('country', $lines->first()->country), $listed)))
                ->sortBy(fn (array $row) => [array_search($row['category'], GoodsCategories::all(), true), $row['rate']])
                ->values()
                ->all());
    }

    /**
     * Replaces each country's rates with the ones given. A row that stays the same keeps its dates. A category that
     * disappears, or a country that loses more than half its rows, stays until a second answer says the same: one
     * short answer is more often a gap than a change of law.
     *
     * @param  Collection<string, list<Row>>  $rows
     * @return array{changed: list<string>, skipped: list<string>, held: list<string>} Country names
     */
    public function store(Collection $rows, CarbonInterface $listedOn): array
    {
        $result = ['changed' => [], 'skipped' => [], 'held' => []];
        $recent = fn (VatRateRule $rule) => $rule->verified_at?->gt($listedOn->copy()->subDays(self::DAYS_TO_KEEP_A_GAP)) ?? false;

        foreach (Country::query()->where('is_eu_member', true)->orderBy('name')->get() as $country) {
            $new = collect($rows->get($country->iso_code, []))->keyBy($this->key(...));
            $known = VatRateRule::query()->where('country_id', $country->id)->get()->keyBy(fn (VatRateRule $rule) => $this->key([
                'category' => $rule->category_slug,
                'type' => $rule->rate_type,
                'rate' => (float) $rule->rate,
                'heading' => $rule->heading,
                'note' => $rule->note,
                'from' => $rule->effective_from?->toDateString(),
                'to' => $rule->effective_to?->toDateString(),
                'source' => $rule->source_url,
            ]));

            if ($new->isEmpty() || ($new->count() * 2 < $known->count() && $known->contains($recent))) {
                $result['skipped'][] = $country->name;

                continue;
            }

            $categories = $new->pluck('category')->flip();
            [$held, $gone] = $known->diffKeys($new)->partition(fn (VatRateRule $rule) => ! $categories->has($rule->category_slug)
                && ! $rule->effective_to?->lt($listedOn->copy()->startOfDay())
                && $recent($rule));
            $added = $new->diffKeys($known);

            DB::transaction(function () use ($country, $new, $known, $gone, $added, $listedOn) {
                VatRateRule::query()->whereKey($gone->modelKeys())->delete();
                // Past the model: finding the same rate again is a check, not a change, so `updated_at` stays.
                $found = $known->intersectByKeys($new)->reject(fn (VatRateRule $rule) => $rule->source_url !== $this->source());
                DB::table('vat_rate_rules')->whereIn('id', $found->modelKeys())->update(['verified_at' => $listedOn]);
                $added->each(fn (array $row) => $this->create($country, $row, $listedOn));
            });

            if ($gone->isNotEmpty() || $added->isNotEmpty()) {
                $result['changed'][] = $country->name;
            }

            if ($held->isNotEmpty()) {
                $result['held'][] = $country->name;
            }
        }

        return $result;
    }

    /**
     * @return array{listed_on: string, countries: array<string, list<Row>>}
     */
    public static function snapshot(): array
    {
        return json_decode((string) file_get_contents(base_path(self::SNAPSHOT)), true, flags: JSON_THROW_ON_ERROR);
    }

    /** One row per line, so a refreshed snapshot shows what changed. */
    public function writeSnapshot(Collection $rows, CarbonInterface $listedOn): void
    {
        $encode = fn (mixed $value) => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $countries = $rows->sortKeys()->map(fn (array $lines, string $iso) => $encode($iso).": [\n".implode(",\n", array_map($encode, $lines))."\n]");

        file_put_contents(base_path(self::SNAPSHOT), "{\"listed_on\": \"{$listedOn->toDateString()}\", \"countries\": {\n".$countries->implode(",\n")."\n}}\n");
    }

    /**
     * The row with its last day, followed by the rate that replaces it when that is already law.
     *
     * @param  Row  $row
     * @return list<Row>
     */
    private function withEnding(string $iso, array $row): array
    {
        $ending = collect(GoodsCategories::ENDINGS)->first(fn (array $ending) => $ending['country'] === $iso && str_contains((string) $row['note'], $ending['note']));

        if ($ending === null) {
            return [$row];
        }

        $next = ['rate' => $ending['next'], 'heading' => null, 'note' => null, 'from' => CarbonImmutable::parse($ending['to'])->addDay()->toDateString()];

        return array_filter([
            [...$row, 'to' => $ending['to']],
            $ending['next'] === null ? null : [...$row, ...$next, 'type' => 'reduced'],
        ]);
    }

    /**
     * The goods TEDB leaves out for a rate it lists: only while it lists that rate, and only the categories it does
     * not name at it.
     *
     * @param  Collection<int, TedbRate>  $rates  The country's whole answer
     * @param  Collection<int, Row>  $listed
     * @return Collection<int, Row>
     */
    private function supplement(Collection $rates, Collection $listed): Collection
    {
        $supplement = GoodsCategories::SUPPLEMENTS[$rates->first()->country] ?? null;

        if ($supplement === null || ! $rates->contains(fn (TedbRate $rate) => $rate->type === $supplement['type'] && $rate->rate === $supplement['rate'])) {
            return collect();
        }

        return collect($supplement['goods'])
            ->reject(fn (string $note, string $category) => $listed->contains(fn (array $row) => $row['category'] === $category && $row['type'] === $supplement['type']))
            ->map(fn (string $note, string $category) => [
                'category' => $category,
                'type' => $supplement['type'],
                'rate' => $supplement['rate'],
                'heading' => null,
                'note' => $note,
                'cn' => [],
                'cpa' => [],
                'source' => $supplement['source'],
                'checked' => $supplement['checked'],
            ])
            ->values();
    }

    /** @param Row $row */
    private function create(Country $country, array $row, CarbonInterface $listedOn): void
    {
        VatRateRule::create([
            'country_id' => $country->id,
            'category_slug' => $row['category'],
            'category_name' => GoodsCategories::name($row['category'], 'en'),
            'rate_type' => $row['type'],
            'rate' => $row['rate'],
            'heading' => $row['heading'],
            'note' => $row['note'],
            'effective_from' => $row['from'] ?? null,
            'effective_to' => $row['to'] ?? null,
            'source_url' => $row['source'] ?? $this->source(),
            'verified_at' => isset($row['checked']) ? CarbonImmutable::parse($row['checked']) : $listedOn,
            'published_at' => now(),
            'metadata' => array_filter(['cn' => $row['cn'], 'cpa' => $row['cpa']]) ?: null,
        ]);
    }

    private function key(array $row): string
    {
        return md5(json_encode([
            $row['category'],
            $row['type'],
            number_format($row['rate'], 2, '.', ''),
            $row['heading'],
            $row['note'],
            $row['from'] ?? null,
            $row['to'] ?? null,
            $row['source'] ?? $this->source(),
        ], JSON_THROW_ON_ERROR));
    }

    /** The default serves a deploy that migrates before it refreshes the cached configuration. */
    private function source(): string
    {
        return config('services.tedb.page', 'https://ec.europa.eu/taxation_customs/tedb/#/vat-search');
    }

    private function heading(TedbRate $rate, string $category): ?string
    {
        $isCategory = $rate->category === (GoodsCategories::HEADINGS[$category][0] ?? null);

        return $isCategory || in_array($rate->category, GoodsCategories::LEGAL_HEADINGS, true) ? null : $this->text($rate->categoryDescription);
    }

    private function note(?string $comment): ?string
    {
        $note = $this->text($comment);
        $note = $note === null ? null : preg_replace('/^(VAT - Import - |Comments (?=[A-Z])|\(continuation\) )/', '', $note);

        // Nothing but punctuation or a tariff code says nothing about the goods.
        if ($note === null || ! preg_match('/\p{L}{3}/u', $note)) {
            return null;
        }

        return mb_strlen($note) >= self::NOTE_LIMIT && ! preg_match('/[.)]$/', $note)
            ? Str::beforeLast($note, ' ').' …'
            : $note;
    }

    private function text(?string $value): ?string
    {
        $value = Str::squish(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5));

        return $value === '' ? null : $value;
    }
}
