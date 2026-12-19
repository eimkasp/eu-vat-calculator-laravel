<?php

use App\Livewire\HeroCalculator;
use App\Models\Country;
use Livewire\Livewire;

beforeEach(function () {
    Country::factory()->create([
        'name' => 'France',
        'slug' => 'france',
        'iso_code' => 'FR',
        'standard_rate' => 20,
        'reduced_rate' => 10,
        'super_reduced_rate' => 2.1,
        'parking_rate' => null,
    ]);
});

it('shows the several-items table on the calculator pages with the country\'s rates', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertSee('data-vat-lines', false)
        ->assertSee('Several items')
        ->assertSee('Add item')
        ->assertSeeInOrder(['<option value="20">20% Standard</option>', '<option value="10">10% Reduced</option>', '<option value="2.1">2.1% Super-reduced</option>', '<option value="0">0%</option>'], false);
})->with(['/vat-calculator/france', '/vat-calculator?country=france']);

it('keeps the several-items table off the home page, the compact calculator and the embed widget', function () {
    $this->get('/')->assertOk()->assertDontSee('data-vat-lines', false);
    $this->get('/embed/france')->assertOk()->assertDontSee('data-vat-lines', false);

    Livewire::test(HeroCalculator::class, ['initialCountry' => 'france', 'variant' => 'compact', 'lines' => true])
        ->assertDontSeeHtml('data-vat-lines');
});

it('writes the rates in the page language', function () {
    $this->get('/fr/vat-calculator/france')
        ->assertOk()
        ->assertSee('<option value="2.1">2,1', false);
});
