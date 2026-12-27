<?php

// The pages are spread over three files, because one test worker runs a whole file and this check was the slowest.

beforeEach(fn () => seedMetaLengthCountries());

it('fits search result limits in every language', function (string $path) {
    expect(metaLengthProblems($path))->toBe([]);
})->with([
    'cross-border VAT' => '/cross-border-vat',
    'OSS return' => '/oss-vat-return',
    'VAT map' => '/vat-map',
    'MCP server' => '/mcp-server',
    'tools' => '/tools',
])->group('slow');
