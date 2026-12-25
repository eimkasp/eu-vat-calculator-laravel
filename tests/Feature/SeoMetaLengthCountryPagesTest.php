<?php

// The pages are spread over three files, because one test worker runs a whole file and this check was the slowest.

beforeEach(fn () => seedMetaLengthCountries());

it('fits search result limits in every language', function (string $path) {
    expect(metaLengthProblems($path))->toBe([]);
})->with([
    'country calculator' => '/vat-calculator/czech-republic',
    'country validator' => '/vat-number-validator/czech-republic',
    'validator' => '/vat-number-validator',
    'rate history' => '/vat-changes',
    'comparisons' => '/compare',
])->group('slow');
