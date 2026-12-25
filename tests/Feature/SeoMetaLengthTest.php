<?php

// The pages are spread over three files, because one test worker runs a whole file and this check was the slowest.

beforeEach(fn () => seedMetaLengthCountries());

it('fits search result limits in every language', function (string $path) {
    expect(metaLengthProblems($path))->toBe([]);
})->with([
    'home' => '/',
    'calculator' => '/vat-calculator',
    'top calculations' => '/top-vat-calculations',
    'top calculations for one amount' => '/top-vat-calculations/10000',
    'shared calculation' => '/vat-calculation/czech-republic/10000/21/include',
])->group('slow');
