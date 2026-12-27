<?php

use App\Models\Country;
use App\Models\VatRateRule;
use App\Services\Seo\VatCategorySeoService;
use App\Services\Tedb\GoodsRateImporter;
use App\Services\Tedb\TedbClient;
use App\Services\Tedb\TedbRate;
use App\Support\Vat\GoodsCategories;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** A line of the Commission's list as the client returns it. */
function goodsLine(string $country, string $category, float $rate, ?string $note = null, string $type = 'reduced', array $cn = []): TedbRate
{
    return new TedbRate($country, $type, $rate, $category, ucfirst(strtolower($category)).' heading', $note, cnCodes: $cn);
}

function importGoods(array $lines, string $date = '2026-12-21'): array
{
    $importer = app(GoodsRateImporter::class);

    return $importer->store($importer->rows(collect($lines), CarbonImmutable::parse($date)), CarbonImmutable::parse($date));
}

function goodsCountry(string $name, string $iso, array $attributes = []): Country
{
    return Country::factory()->create(['name' => $name, 'slug' => str($name)->slug(), 'iso_code' => $iso, 'is_eu_member' => true, ...$attributes]);
}

it('turns the Commission\'s list into rates by category', function () {
    goodsCountry('Germany', 'DE');

    importGoods([
        goodsLine('DE', 'FOODSTUFFS', 7, "<p>Bread &amp;  milk</p>\n", cn: ['0401']),
        goodsLine('DE', 'FOODSTUFFS', 7, 'Bread & milk', cn: ['1905']),
        goodsLine('DE', 'PERIODICALS', 7, '-'),
        goodsLine('DE', 'SOMETHING_NEW', 7, 'VAT - Import - Newsprint'),
        goodsLine('DE', 'REGION', 5, 'One island'),
        goodsLine('DE', 'MEDICAL_CARE', 0, type: 'other'),
        new TedbRate('DE', 'standard', 19.0),
    ]);

    expect(VatRateRule::orderBy('id')->get()->map(fn ($rule) => [$rule->category_slug, (float) $rule->rate, $rule->heading, $rule->note, $rule->metadata])->all())->toBe([
        ['food', 7.0, null, 'Bread & milk', ['cn' => ['0401', '1905']]],
        ['books', 7.0, 'Periodicals heading', null, null],
        ['other', 7.0, 'Something_new heading', 'Newsprint', null],
    ]);
});

it('marks a note the service cut off', function () {
    goodsCountry('Germany', 'DE');
    importGoods([goodsLine('DE', 'FOODSTUFFS', 7, str_repeat('milk and ', 55).'bre')]);

    expect(VatRateRule::sole()->note)->toEndWith('milk and …');
});

it('keeps the dates of a rate that did not change and replaces one that did', function () {
    goodsCountry('Germany', 'DE');
    $this->travelTo('2026-12-01');
    importGoods([goodsLine('DE', 'FOODSTUFFS', 7), goodsLine('DE', 'RESTAURANT', 19)], '2026-12-01');

    $this->travelTo('2026-12-21');
    $result = importGoods([goodsLine('DE', 'FOODSTUFFS', 7), goodsLine('DE', 'RESTAURANT', 7)], '2026-12-21');

    [$food, $restaurants] = VatRateRule::orderBy('id')->get();

    expect($result)->toBe(['changed' => ['Germany'], 'skipped' => [], 'held' => []])
        ->and($food->updated_at->toDateString())->toBe('2026-12-01')
        ->and($food->verified_at->toDateString())->toBe('2026-12-21')
        ->and([$restaurants->category_slug, (float) $restaurants->rate, $restaurants->updated_at->toDateString()])->toBe(['restaurants', 7.0, '2026-12-21'])
        ->and(VatRateRule::count())->toBe(2);
});

it('removes what is missing only when a second answer says the same', function () {
    goodsCountry('Germany', 'DE');
    goodsCountry('France', 'FR');
    $food = goodsLine('DE', 'FOODSTUFFS', 7);
    $restaurants = goodsLine('DE', 'RESTAURANT', 7);
    $france = goodsLine('FR', 'FOODSTUFFS', 5.5);
    importGoods([$food, $restaurants, goodsLine('DE', 'PLANT', 7), $france], '2026-12-07');

    // One category is missing, and a whole country.
    expect(importGoods([$food, $restaurants], '2026-12-14'))->toBe(['changed' => [], 'skipped' => ['France'], 'held' => ['Germany']])
        ->and(VatRateRule::count())->toBe(4);

    expect(importGoods([$food, $restaurants], '2026-12-21'))->toBe(['changed' => ['Germany'], 'skipped' => ['France'], 'held' => []])
        ->and(VatRateRule::pluck('category_slug')->all())->toBe(['food', 'restaurants', 'food']);
});

it('leaves a country alone when most of its rates are missing from one answer', function () {
    goodsCountry('Germany', 'DE');
    $rows = [goodsLine('DE', 'FOODSTUFFS', 7, 'Bread'), goodsLine('DE', 'FOODSTUFFS', 7, 'Milk'), goodsLine('DE', 'FOODSTUFFS', 7, 'Fruit')];
    importGoods($rows, '2026-12-07');

    expect(importGoods([$rows[0]], '2026-12-14')['skipped'])->toBe(['Germany'])
        ->and(importGoods([$rows[0]], '2026-12-21')['changed'])->toBe(['Germany'])
        ->and(VatRateRule::sole()->note)->toBe('Bread');
});

it('ends a rate on the last day its note names and starts the one the law sets after it', function () {
    $croatia = goodsCountry('Croatia', 'HR', ['standard_rate' => 25]);
    goodsCountry('Austria', 'AT');
    importGoods([
        goodsLine('HR', 'WOOD_ARTICLE98', 5, 'Applies to supply of firewood made until March 31, 2027.'),
        goodsLine('AT', 'FOODSTUFFS', 10),
        goodsLine('AT', 'SOLAR_PANELS', 0, 'From January 1, 2024, to March 30, 2025, the supply of photovoltaic modules', 'exempt'),
    ]);
    $firewood = fn () => app(VatCategorySeoService::class)->forCountry($croatia)['firewood']->pluck('rate')->all();

    expect(VatRateRule::where('category_slug', 'solar-panels')->count())->toBe(0)
        ->and($firewood())->toBe([5.0]);

    $this->travelTo('2027-03-31 12:00');
    expect($firewood())->toBe([5.0]);

    $this->travelTo('2027-04-01 12:00');
    expect($firewood())->toBe([13.0]);
});

it('names Spain\'s 4% goods from the tax agency only while the Commission lists the rate without them', function () {
    $spain = goodsCountry('Spain', 'ES');
    $rest = array_map(fn (string $heading) => goodsLine('ES', $heading, 10), ['FOODSTUFFS', 'RESTAURANT', 'ACCOMMODATION', 'SUPPLY_WATER', 'PLANT', 'TRANSPORT_PASSENGERS', 'CULTURAL_EVENTS', 'HAIRDRESSING']);
    $goods = GoodsCategories::SUPPLEMENTS['ES'];
    importGoods([...$rest, goodsLine('ES', 'EXEMPTION_SUPERREDUCED', 4, '-', 'super_reduced')], '2027-01-04');

    expect(VatRateRule::where('rate', 4)->pluck('category_slug')->sort()->values()->all())->toBe(collect($goods['goods'])->keys()->sort()->values()->all())
        ->and(VatRateRule::where('rate', 4)->pluck('source_url')->unique()->all())->toBe([$goods['source']])
        // The page shows the oldest check, which is the one of the tax agency's list.
        ->and(app(VatCategorySeoService::class)->dates($spain)['verified_at']->toDateString())->toBe($goods['checked']);

    importGoods([...$rest, goodsLine('ES', 'FOODSTUFFS', 4, 'Bread', 'super_reduced')], '2027-01-11');
    expect(VatRateRule::where('category_slug', 'food')->where('rate', 4)->pluck('note')->all())->toBe(['Bread'])
        ->and(VatRateRule::where('category_slug', 'books')->count())->toBe(1);

    // Another rate in the Commission's list: the goods of the old one no longer count.
    importGoods([...$rest, goodsLine('ES', 'EXEMPTION_SUPERREDUCED', 5, '-', 'super_reduced')], '2027-01-18');
    expect(VatRateRule::where('rate', 4)->count())->toBe(0);
});

it('changes nothing when the service fails', function () {
    Sleep::fake();
    goodsCountry('Germany', 'DE');
    importGoods([goodsLine('DE', 'FOODSTUFFS', 7)]);

    Http::fake(['*' => Http::response('down', 503)]);

    expect(Artisan::call('vat:import-goods-rates'))->toBe(1)
        ->and(VatRateRule::count())->toBe(1);
});

it('changes nothing when the service answers for a few countries only', function () {
    goodsCountry('Germany', 'DE');
    importGoods([goodsLine('DE', 'FOODSTUFFS', 7)]);

    $this->mock(TedbClient::class)->shouldReceive('rates')->once()->andReturn(collect([goodsLine('DE', 'FOODSTUFFS', 9)]));

    expect(Artisan::call('vat:import-goods-rates'))->toBe(1)
        ->and((float) VatRateRule::sole()->rate)->toBe(7.0);
});

it('ships a list that covers all 27 member states and loads twice without a change', function () {
    $this->seed();

    expect(VatRateRule::distinct()->count('country_id'))->toBe(27)
        ->and(VatRateRule::whereNotIn('category_slug', GoodsCategories::all())->count())->toBe(0);

    $this->artisan('vat:import-goods-rates', ['--snapshot' => true])->expectsOutput('No rate changed.')->assertSuccessful();

    // Spot checks against national sources: French books 5.5%, Irish food 0%, Spanish food 4% and 10%.
    $this->getJson('/api/v1/countries/FR/categories')->assertOk()->assertJsonPath('data.categories.3.slug', 'books');
    $rates = fn (string $iso, string $slug) => collect($this->getJson("/api/v1/countries/{$iso}/categories")->json('data.categories'))->firstWhere('slug', $slug)['rates'];
    expect(array_column($rates('FR', 'books'), 'rate'))->toEqual([2.1, 5.5])
        ->and($rates('IE', 'food')[0]['rate'])->toEqual(0)
        ->and(array_column($rates('ES', 'food'), 'rate'))->toEqual([4, 10]);

    foreach (['en', 'de', 'fi', 'mt'] as $locale) {
        $prefix = $locale === 'en' ? '' : '/'.$locale;
        $this->get($prefix.'/vat-rates/categories')->assertOk();
        $this->get($prefix.'/vat-rates/categories/food')->assertOk()->assertDontSee('ui.goods');
        $this->get($prefix.'/vat-rates/spain')->assertOk()->assertDontSee('ui.goods')->assertSee('sede.agenciatributaria.gob.es')
            ->assertSee('<link rel="canonical" href="'.config('seo.canonical_url').$prefix.'/vat-rates/spain">', false)
            ->assertSee('href="'.$prefix.'/vat-rates/categories/food"', false)
            ->assertSee('href="/vat-rates/spain/history"', false);
    }

    // Titles fit a search result in every language.
    foreach (config('translation.supported_languages', []) as $locale => $unused) {
        $locale = is_int($locale) ? $unused : $locale;
        foreach (GoodsCategories::all() as $slug) {
            expect(mb_strlen(__('ui.goods.category_title', ['category' => GoodsCategories::name($slug, $locale)], $locale)))->toBeLessThanOrEqual(60, "{$locale} {$slug}");
        }
    }

    $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.slug', 'food');
    $this->getJson('/api/v1/categories/books')->assertOk()->assertJsonPath('data.name', 'Books, newspapers and magazines')->assertJsonStructure(['data' => ['countries' => [['country', 'standard_rate', 'rates' => [['rate', 'notes']]]], 'not_listed', 'last_checked']]);
    $this->getJson('/api/v1/categories/energy')->assertNotFound();
    $this->getJson('/api/v1/countries/norway/categories')->assertNotFound();

    $call = fn (array $arguments) => $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_vat_rates_by_category', 'arguments' => $arguments]])->assertOk()->json('result');
    expect($call([])['structuredContent']['categories'][0]['slug'])->toBe('food')
        ->and($call(['category' => 'books', 'country' => 'ES'])['structuredContent']['categories'][0]['rates'][0]['notes'][0]['note'])->toContain('Books, newspapers')
        ->and($call(['category' => 'food', 'country' => 'Denmark'])['structuredContent']['comment'])->toContain('standard rate')
        ->and(collect($call(['category' => 'food'])['structuredContent']['countries'])->firstWhere('iso_code', 'AT')['rates'][0])->toMatchArray(['rate' => 0, 'covers' => ['From August 1, 2024, donations for charitable purposes of food listed in Annex 1 to Sec. 10 of the Austrian VAT Act 1994, concerning CN Codes please see above']])
        ->and($call(['category' => 'energy', 'country' => 'IE'])['structuredContent']['comment'])->not->toContain('standard rate')
        ->and($call(['category' => 'other', 'country' => 'BE'])['structuredContent']['categories'][0]['slug'])->toBe('other')
        ->and($call(['category' => 'cars'])['isError'])->toBeTrue()
        ->and($call(['country' => 'Norway'])['isError'])->toBeTrue();
});
