<?php

use App\Models\Country;

beforeEach(function () {
    Country::factory()->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE', 'standard_rate' => 19, 'is_eu_member' => true]);
});

it('answers API errors in JSON whatever the caller accepts', function (string $method, string $path, int $status, string $message) {
    $this->call($method, $path, server: ['HTTP_ACCEPT' => '*/*'])
        ->assertStatus($status)
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('message', $message);
})->with([
    'wrong parameter' => ['GET', '/api/v1/calculate?amount=10&country=germany&mode=sideways', 422, 'The selected mode is invalid.'],
    'missing parameter' => ['POST', '/api/v1/validate', 422, 'The country code field is required. (and 1 more error)'],
    'unknown country' => ['GET', '/api/v1/countries/atlantis', 404, 'Country not found.'],
    'unknown country, unversioned' => ['GET', '/api/countries/atlantis', 404, 'Country not found.'],
    'unknown path' => ['GET', '/api/v1/nothing', 404, 'The route api/v1/nothing could not be found.'],
    'wrong method' => ['GET', '/api/v1/oss-return', 405, 'The GET method is not supported for route api/v1/oss-return. Supported methods: POST.'],
]);

it('names the parameter that is wrong', function () {
    $this->get('/api/v1/calculate?amount=ten&country=germany')->assertStatus(422)->assertJsonPath('errors.amount.0', 'The amount field must be a number.');
});

it('keeps HTML errors on the website', function () {
    $this->get('/api-docs/nothing')->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8');
});
