<?php

use App\Models\Country;
use App\Models\VatRateRule;
use App\Services\Seo\VatCategorySeoService;
use App\Services\SitemapGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function categoryCountry(string $name, string $slug, string $iso, bool $eu = true): Country
{
    return Country::factory()->create([
        'name' => $name,
        'slug' => $slug,
        'iso_code' => $iso,
        'is_eu_member' => $eu,
    ]);
}

function categoryRule(Country $country, array $overrides = []): VatRateRule
{
    return VatRateRule::create(array_merge([
        'country_id' => $country->id,
        'category_slug' => 'books',
        'category_name' => 'Books',
        'rate_type' => 'reduced',
        'rate' => 7,
        'effective_from' => now()->subYear()->toDateString(),
        'effective_to' => null,
        'legal_basis' => 'National VAT Act, books provision',
        'source_url' => 'https://example.gov/books-vat',
        'verified_at' => now()->subDay(),
        'published_at' => now()->subDay(),
    ], $overrides));
}

it('counts a rule as current within its dates and when its start is unknown', function () {
    $country = categoryCountry('Germany', 'germany', 'DE');
    $current = categoryRule($country);
    $undated = categoryRule($country, ['category_slug' => 'food', 'effective_from' => null]);
    categoryRule($country, ['category_slug' => 'water', 'effective_from' => now()->addMonth()->toDateString()]);
    categoryRule($country, ['category_slug' => 'hotels', 'effective_to' => now()->subMonth()->toDateString()]);

    expect(VatRateRule::indexable()->current()->pluck('id')->all())->toBe([$current->id, $undated->id]);
});

it('rejects malformed category source URLs at write time and from existing rows', function () {
    $country = categoryCountry('Germany', 'germany', 'DE');
    $valid = categoryRule($country);

    foreach (['', 'javascript:alert(1)', 'example.gov/books', 'https://', 'https://not a valid host'] as $source) {
        expect(fn () => categoryRule($country, [
            'category_slug' => 'invalid-'.md5($source),
            'source_url' => $source,
        ]))->toThrow(ValidationException::class);
    }

    DB::table('vat_rate_rules')->insert([
        'country_id' => $country->id,
        'category_slug' => 'legacy-invalid-source',
        'category_name' => 'Legacy invalid source',
        'rate_type' => 'reduced',
        'rate' => 7,
        'effective_from' => now()->subYear()->toDateString(),
        'source_url' => 'https://not a valid host',
        'verified_at' => now()->subDay(),
        'published_at' => now()->subDay(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(VatRateRule::indexable()->current()->pluck('id')->all())->toBe([$valid->id]);
});

it('qualifies category hubs only after verified EU country coverage reaches the threshold', function () {
    config()->set('seo.category_minimum_country_coverage', 3);

    foreach ([
        ['Germany', 'germany', 'DE'],
        ['France', 'france', 'FR'],
        ['Spain', 'spain', 'ES'],
    ] as [$name, $slug, $iso]) {
        categoryRule(categoryCountry($name, $slug, $iso));
    }

    categoryRule(categoryCountry('Switzerland', 'switzerland', 'CH', false));
    categoryRule(categoryCountry('Italy', 'italy', 'IT'), [
        'category_slug' => 'food',
        'category_name' => 'Food',
        'source_url' => null,
    ]);

    $categories = app(VatCategorySeoService::class)->eligibleCategories();

    expect($categories)->toHaveCount(1)
        ->and($categories->first()['slug'])->toBe('books')
        ->and($categories->first()['country_count'])->toBe(3);
});

it('compares the countries of a category once enough of them list a rate', function () {
    config()->set('seo.category_minimum_country_coverage', 3);

    foreach ([['Germany', 'germany', 'DE', 7], ['France', 'france', 'FR', 5.5], ['Spain', 'spain', 'ES', 4]] as [$name, $slug, $iso, $rate]) {
        categoryRule(categoryCountry($name, $slug, $iso), ['rate' => $rate, 'note' => "What {$name} covers", 'source_url' => "https://example.gov/{$slug}"]);
    }

    categoryRule(categoryCountry('Italy', 'italy', 'IT'), ['category_slug' => 'food']);

    $this->get('/vat-rates/categories')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-rates/categories">', false)
        ->assertSee('/vat-rates/categories/books')
        ->assertDontSee('/vat-rates/categories/food')
        ->assertSee('4% – 7%');

    $this->get('/vat-rates/categories/books')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-rates/categories/books">', false)
        ->assertSeeInOrder(['France', '5.5%', 'Germany', '7%', 'https://example.gov/germany', 'Spain', '4%', 'What Spain covers', __('ui.goods.not_listed'), 'Italy'])
        ->assertSee('"@type":"CollectionPage"', false);
});

it('does not publish category directories or hubs below the coverage threshold', function () {
    config()->set('seo.category_minimum_country_coverage', 3);

    categoryRule(categoryCountry('Germany', 'germany', 'DE'));
    categoryRule(categoryCountry('France', 'france', 'FR'));

    $this->get('/vat-rates/categories')->assertNotFound();
    $this->get('/vat-rates/categories/books')->assertNotFound();
});

it('lists one country by category, with the standard rate for the rest', function () {
    $country = categoryCountry('Germany', 'germany', 'DE');
    $country->update(['standard_rate' => 19, 'reduced_rate' => '7', 'super_reduced_rate' => null, 'parking_rate' => 12]);
    categoryRule($country, ['note' => 'Printed books only.']);
    categoryRule($country, ['category_slug' => 'food', 'rate' => 0, 'rate_type' => 'exempt']);

    $this->get('/vat-rates/germany')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-rates/germany">', false)
        ->assertSeeInOrder(['id="food"', '0% or exempt', 'id="books"', '7%', 'Printed books only.', __('ui.goods.unspecified'), '12%', __('ui.goods.the_rest'), '19%'], false);

    $this->get('/vat-calculator/germany')
        ->assertOk()
        ->assertSee('/vat-rates/germany"', false)
        ->assertSee('Books, newspapers and magazines')
        ->assertDontSee(__('ui.rate_type_desc.reduced').'</span>', false);
});

it('has no page for a country without published rules or outside the EU', function () {
    categoryRule(categoryCountry('Germany', 'germany', 'DE'), ['verified_at' => null]);
    categoryRule(categoryCountry('Switzerland', 'switzerland', 'CH', false));

    $this->get('/vat-rates/germany')->assertNotFound();
    $this->get('/vat-rates/switzerland')->assertNotFound();
    $this->get('/vat-rates/atlantis')->assertNotFound();
});

it('lists the pages in the sitemap in every language, and in llms.txt', function () {
    config()->set('seo.category_minimum_country_coverage', 3);

    foreach ([['Germany', 'germany', 'DE'], ['France', 'france', 'FR'], ['Spain', 'spain', 'ES']] as [$name, $slug, $iso]) {
        categoryRule(categoryCountry($name, $slug, $iso));
    }

    $this->get('/sitemaps/categories.xml')
        ->assertOk()
        ->assertSee('<loc>https://eu-vat.info/vat-rates/categories</loc>', false)
        ->assertSee('<loc>https://eu-vat.info/de/vat-rates/categories/books</loc>', false)
        ->assertSee('<loc>https://eu-vat.info/vat-rates/germany</loc>', false);

    $this->get('/llms.txt')
        ->assertOk()
        ->assertSee('https://eu-vat.info/vat-rates/categories/books');
});

it('reads the sitemap dates of every country together, and the categories once for the index', function () {
    config()->set('seo.category_minimum_country_coverage', 3);

    $add = function (string $name, string $slug, string $iso, string $changed) {
        $rule = categoryRule(categoryCountry($name, $slug, $iso));
        DB::table('vat_rate_rules')->where('id', $rule->id)->update(['updated_at' => $changed]);
    };
    $queries = function (Closure $generate): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $generate();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $generator = app(SitemapGenerator::class);

    $add('Germany', 'germany', 'DE', '2026-02-01 10:00:00');
    $add('France', 'france', 'FR', '2026-03-02 11:00:00');
    $add('Spain', 'spain', 'ES', '2026-04-03 12:00:00');

    $section = $queries(fn () => $generator->generateSection('categories'));
    $index = $queries(fn () => $generator->generateIndex());

    $add('Italy', 'italy', 'IT', '2026-05-04 13:00:00');

    expect($queries(fn () => $generator->generateSection('categories')))->toBe($section)
        ->and($queries(fn () => $generator->generateIndex()))->toBe($index)
        ->and($index)->toBe(collect(SitemapGenerator::SECTIONS)->sum(fn (string $name) => $queries(fn () => $generator->generateSection($name))));

    $lastmod = fn (string $path) => str($generator->generateSection('categories'))
        ->after("<loc>https://eu-vat.info{$path}</loc>")->betweenFirst('<lastmod>', '</lastmod>')->toString();

    expect($lastmod('/vat-rates/germany'))->toBe('2026-02-01T10:00:00+00:00')
        ->and($lastmod('/de/vat-rates/spain'))->toBe('2026-04-03T12:00:00+00:00')
        ->and($lastmod('/vat-rates/categories/books'))->toBe('2026-05-04T13:00:00+00:00');
});
