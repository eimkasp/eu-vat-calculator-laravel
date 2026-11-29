<?php

use App\Models\Country;
use App\Support\Seo\MetaTitle;

/*
 * Translated pages name each country the way their language does (Deutschland, Allemagne), so a page's title,
 * H1 and description match what people search for. English keeps the stored names.
 */

beforeEach(function () {
    foreach ([['Germany', 'germany', 'DE', 19, 7], ['France', 'france', 'FR', 20, 5.5], ['Greece', 'greece', 'EL', 24, 13]] as [$name, $slug, $iso, $standard, $reduced]) {
        Country::factory()->create([
            'name' => $name, 'slug' => $slug, 'iso_code' => $iso, 'standard_rate' => $standard, 'reduced_rate' => $reduced,
            'is_eu_member' => true, 'vies_available' => true,
        ]);
    }
});

it('names a country in the page language and keeps the stored name in English', function () {
    $germany = Country::where('slug', 'germany')->first();
    $greece = Country::where('slug', 'greece')->first();

    expect($germany->localizedName('en'))->toBe('Germany')
        ->and($germany->localizedName('de'))->toBe('Deutschland')
        ->and($germany->localizedName('fr'))->toBe('Allemagne')
        ->and($greece->localizedName('de'))->toBe('Griechenland')
        ->and((new Country(['name' => 'Somewhere', 'iso_code' => 'ABC']))->localizedName('de'))->toBe('Somewhere');

    app()->setLocale('lt');
    expect($germany->display_name)->toBe('Vokietija');
});

it('uses the local country name in the title, heading and description of translated pages', function (string $path, string $local) {
    $html = $this->get('/de'.$path)->assertOk()->getContent();

    preg_match('#<title>(.*?)</title>#s', $html, $title);
    preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $h1);
    preg_match('#<meta name="description" content="([^"]*)"#', $html, $description);

    expect(html_entity_decode($title[1]))->toContain($local)->not->toContain('Germany')
        ->and(strip_tags($h1[1]))->toContain($local)
        ->and(html_entity_decode($description[1]))->toContain($local);

    expect($this->get($path)->assertOk()->getContent())->toContain('Germany');
})->with([
    'calculator' => ['/vat-calculator/germany', 'Deutschland'],
    'validator' => ['/vat-number-validator/germany', 'Deutschland'],
    'comparison' => ['/compare/germany-vs-france-vat', 'Deutschland'],
    'shared calculation' => ['/vat-calculation/germany/100/19/exclude', 'Deutschland'],
]);

it('keeps every country calculator title within 60 characters in every language', function () {
    $problems = [];

    foreach (array_keys(config('translation.supported_languages')) as $locale) {
        app()->setLocale($locale);

        foreach (['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'EL', 'HU', 'IS', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'NO', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'CH', 'TR', 'GB'] as $iso) {
            $name = (new Country(['name' => $iso, 'iso_code' => $iso]))->display_name;
            $title = MetaTitle::fit(__('ui.calculator.meta_title_country', ['country' => $name, 'rate' => '25.5']), [__('ui.site_name')]);

            if (mb_strlen($title) > 60) {
                $title = MetaTitle::fit(__('ui.calculator.country_heading', ['country' => $name]), [__('ui.site_name')]);
            }

            if (mb_strlen($title) > 60) {
                $problems[] = "{$locale} {$iso}: {$title}";
            }
        }
    }

    expect($problems)->toBe([]);
});
