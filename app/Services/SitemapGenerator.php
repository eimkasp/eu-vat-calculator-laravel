<?php

namespace App\Services;

use App\Models\Country;
use App\Models\VatRateChange;
use App\Support\Seo\SeoPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

class SitemapGenerator
{
    public const SECTIONS = ['core', 'countries', 'validators', 'changes', 'categories', 'editorial'];

    /** Sections listed in the index only while they have pages (categories need verified rules). */
    public const OPTIONAL_SECTIONS = ['categories'];

    public function __construct(
        protected SeoPolicy $seoPolicy,
        protected BlogPostRepository $blogPosts,
        protected Seo\VatCategorySeoService $vatCategories,
    ) {}

    public function generate(): string
    {
        return $this->generateIndex();
    }

    public function generateIndex(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (self::SECTIONS as $section) {
            $records = $this->recordsFor($section);

            if (in_array($section, self::OPTIONAL_SECTIONS, true) && $records->isEmpty()) {
                continue;
            }

            $xml .= "    <sitemap>\n";
            $xml .= '        <loc>'.$this->escape($this->seoPolicy->canonicalHost().'/sitemaps/'.$section.'.xml')."</loc>\n";
            $xml .= '        <lastmod>'.$this->lastModified($records)."</lastmod>\n";
            $xml .= "    </sitemap>\n";
        }

        return $xml."</sitemapindex>\n";
    }

    public function generateSection(string $section): string
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'."\n";
        $xml .= '        xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        foreach ($this->recordsFor($section) as $record) {
            $xml .= $this->urlEntries($record);
        }

        return $xml."</urlset>\n";
    }

    public function writeToFile(): string
    {
        $directory = storage_path('app/seo');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/sitemap.xml';
        File::put($path, $this->generateIndex());

        return $path;
    }

    public function getBaseUrl(): string
    {
        return $this->seoPolicy->canonicalHost();
    }

    public function setBaseUrl(string $url): self
    {
        config()->set('seo.canonical_url', rtrim($url, '/'));

        return $this;
    }

    protected function recordsFor(string $section): Collection
    {
        return match ($section) {
            'core' => $this->coreRecords(),
            'countries' => $this->countryRecords('/vat-calculator'),
            'validators' => $this->countryRecords('/vat-number-validator'),
            'changes' => $this->changeRecords(),
            'categories' => $this->categoryRecords(),
            'editorial' => $this->editorialRecords(),
        };
    }

    protected function coreRecords(): Collection
    {
        $release = $this->releaseDate();

        $euCountries = Country::query()
            ->where('is_eu_member', true)
            ->get(['slug', 'updated_at'])
            ->keyBy('slug');
        $latestCountryUpdate = $euCountries->max('updated_at');
        $datasetLastmod = $latestCountryUpdate
            ? CarbonImmutable::parse($latestCountryUpdate)->toAtomString()
            : $release;
        // Pages that show the current rates change with the data and with each release.
        $lastmod = max($release, $datasetLastmod);

        $records = collect([
            ['path' => '/', 'lastmod' => $lastmod],
            ['path' => '/vat-calculator', 'lastmod' => $lastmod],
            ['path' => '/vat-number-validator', 'lastmod' => $lastmod],
            ['path' => '/cross-border-vat', 'lastmod' => $lastmod],
            ['path' => '/oss-vat-return', 'lastmod' => $lastmod],
            ['path' => '/vat-validation-api', 'lastmod' => $lastmod, 'locales' => $this->englishOnly()],
            ['path' => '/vat-map', 'lastmod' => $lastmod],
            ['path' => '/tools', 'lastmod' => $lastmod],
            ['path' => '/datasets/eu-vat-rates', 'lastmod' => $datasetLastmod, 'locales' => $this->englishOnly()],
            ['path' => '/mcp-server', 'lastmod' => $release],
            ['path' => '/styleguide', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/brand', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/entity-map', 'locales' => $this->englishOnly(), 'lastmod' => $lastmod],
            ['path' => '/compare', 'lastmod' => $lastmod],
            ['path' => '/chrome-extension', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/about', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/contact', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/terms', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/changelog', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/donate', 'locales' => $this->englishOnly(), 'lastmod' => $release],
            ['path' => '/privacy', 'locales' => $this->englishOnly(), 'lastmod' => $release],
        ]);

        $existingSlugs = $euCountries->keys()->all();

        foreach (config('seo.comparisons', []) as $pair) {
            if (count(array_intersect($pair, $existingSlugs)) === 2) {
                $comparisonLastmod = collect($pair)
                    ->map(fn (string $slug) => $euCountries->get($slug)?->updated_at)
                    ->filter()
                    ->max();

                $records->push([
                    'path' => '/compare/'.implode('-vs-', $pair).'-vat',
                    'lastmod' => $comparisonLastmod
                        ? CarbonImmutable::parse($comparisonLastmod)->toAtomString()
                        : $lastmod,
                ]);
            }
        }

        foreach (array_keys(config('vat-scenarios', [])) as $scenario) {
            $records->push([
                'path' => '/vat-guides/'.$scenario,
                'lastmod' => $release,
                'locales' => $this->englishOnly(),
            ]);
        }

        return $records;
    }

    protected function countryRecords(string $prefix): Collection
    {
        $query = Country::query();

        if ($prefix === '/vat-calculator') {
            $query->calculatorAvailable();
        } else {
            $query->where('is_eu_member', true)
                ->where('vies_available', true);
        }

        return $query
            ->orderBy('slug')
            ->get()
            ->map(fn (Country $country) => [
                'path' => $prefix.'/'.$country->slug,
                'lastmod' => ($country->updated_at ?? now())->toAtomString(),
            ]);
    }

    protected function changeRecords(): Collection
    {
        $latest = VatRateChange::query()
            ->whereHas('country', fn ($query) => $query->where('is_eu_member', true))
            ->max('updated_at');
        $lastmod = $latest
            ? CarbonImmutable::parse($latest)->toAtomString()
            : $this->releaseDate();

        $records = collect([
            ['path' => '/vat-changes', 'lastmod' => $lastmod],
        ]);

        Country::query()
            ->where('is_eu_member', true)
            ->withMax('vatRates', 'updated_at')
            ->withMax('vatRateChanges', 'updated_at')
            ->where(function ($query) {
                $query->whereHas('vatRates')->orWhereHas('vatRateChanges');
            })
            ->get()
            ->each(function (Country $country) use ($records) {
                $lastModified = collect([
                    $country->updated_at,
                    $country->vat_rates_max_updated_at,
                    $country->vat_rate_changes_max_updated_at,
                ])->filter()
                    ->map(fn ($timestamp) => CarbonImmutable::parse($timestamp))
                    ->sortDesc()
                    ->first();

                $records->push([
                    'path' => '/vat-rates/'.$country->slug.'/history',
                    'lastmod' => ($lastModified ?? now()->startOfDay()->toImmutable())->toAtomString(),
                    'locales' => $this->englishOnly(),
                ]);
            });

        $changes = VatRateChange::query()
            ->with('country')
            ->whereHas('country', fn ($query) => $query->where('is_eu_member', true))
            ->get();

        foreach ($changes as $change) {
            $records->push([
                'path' => '/vat-changes/'.$change->country->slug.'/'.$change->rate_type.'/'.$change->change_date->toDateString(),
                'lastmod' => $change->updated_at->toAtomString(),
                'locales' => $this->englishOnly(),
            ]);
        }

        foreach ($changes->pluck('change_date')->map->year->unique()->sort() as $year) {
            $yearLastmod = $changes->filter(fn ($change) => $change->change_date->year === $year)->max('updated_at');
            $records->push([
                'path' => '/vat-changes/year/'.$year,
                'lastmod' => $yearLastmod->toAtomString(),
                'locales' => $this->englishOnly(),
            ]);
        }

        $upcoming = $changes->filter(fn ($change) => $change->change_date->isFuture());
        if ($upcoming->isNotEmpty()) {
            $records->push([
                'path' => '/vat-changes/upcoming',
                'lastmod' => $upcoming->max('updated_at')->toAtomString(),
                'locales' => $this->englishOnly(),
            ]);
        }

        return $records;
    }

    protected function editorialRecords(): Collection
    {
        $posts = $this->blogPosts->all();
        $records = collect([
            [
                'path' => '/blog',
                'lastmod' => $posts->max('updated_at')?->toAtomString() ?? $this->releaseDate(),
                'locales' => $this->englishOnly(),
            ],
        ]);

        return $records->concat($posts->map(fn (array $post) => [
            'path' => '/blog/'.$post['slug'],
            'lastmod' => $post['updated_at']->toAtomString(),
            'locales' => $this->englishOnly(),
        ]));
    }

    protected function categoryRecords(): Collection
    {
        $categories = $this->vatCategories->eligibleCategories();

        if ($categories->isEmpty()) {
            return collect();
        }

        $countries = $this->vatCategories->countries();
        $changedAt = $this->vatCategories->changedAtByCountry();

        return collect([['path' => '/vat-rates/categories', 'lastmod' => $categories->max('updated_at')->toAtomString()]])
            ->concat($categories->map(fn (array $category) => [
                'path' => '/vat-rates/categories/'.$category['slug'],
                'lastmod' => $category['updated_at']->toAtomString(),
            ]))
            ->concat($countries->map(fn (Country $country) => [
                'path' => '/vat-rates/'.$country->slug,
                'lastmod' => $changedAt[$country->id]->toAtomString(),
            ]));
    }

    /**
     * The locales for a page whose body is English everywhere: only its English URL is listed.
     *
     * @return array<int, string>
     */
    protected function englishOnly(): array
    {
        return [config('translation.default_language', 'en')];
    }

    /**
     * The indexable locales a record is published in: every indexable locale unless the record names its own.
     *
     * @param  array{path: string, lastmod: string, locales?: array<int, string>}  $record
     * @return array<int, string>
     */
    protected function localesFor(array $record): array
    {
        $indexable = $this->seoPolicy->indexableLocales();

        return isset($record['locales']) ? array_values(array_intersect($indexable, $record['locales'])) : $indexable;
    }

    /**
     * One entry per language of a page. They differ in their address only: every language lists the same alternates,
     * so that block is built once per page. Pages that declare hreflang themselves set `alternates` to false.
     *
     * @param  array{path: string, lastmod: string, locales?: array<int, string>, alternates?: bool}  $record
     */
    protected function urlEntries(array $record): string
    {
        $urls = [];
        foreach ($this->localesFor($record) as $locale) {
            $urls[$locale] = $this->escape($this->seoPolicy->localizedUrl($record['path'], $locale));
        }

        $shared = '        <lastmod>'.$this->escape($record['lastmod'])."</lastmod>\n";

        if ($urls !== [] && ($record['alternates'] ?? true)) {
            $default = $this->escape($this->seoPolicy->localizedUrl($record['path'], 'en'));

            foreach ([...$urls, 'x-default' => $default] as $language => $url) {
                $shared .= '        <xhtml:link rel="alternate" hreflang="'.$language.'" href="'.$url.'" />'."\n";
            }
        }

        $entries = '';
        foreach ($urls as $url) {
            $entries .= "    <url>\n        <loc>".$url."</loc>\n".$shared."    </url>\n";
        }

        return $entries;
    }

    protected function lastModified(Collection $records): string
    {
        return $records
            ->pluck('lastmod')
            ->filter()
            ->max() ?? now()->startOfDay()->toAtomString();
    }

    /**
     * The date of the latest release in CHANGELOG.md: when pages built from templates last changed. File times are
     * not used, because every deploy rewrites them.
     */
    protected function releaseDate(): string
    {
        $changelog = base_path('CHANGELOG.md');
        $date = File::exists($changelog) && preg_match('/^## \[[^\]]+\] — (\d{4}-\d{2}-\d{2})/m', File::get($changelog), $match)
            ? $match[1]
            : now()->toDateString();

        return CarbonImmutable::parse($date)->startOfDay()->toAtomString();
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
