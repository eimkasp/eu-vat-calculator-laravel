<?php

it('explains both ways to pay on the donate page, with the configured prices', function () {
    $response = $this->get('/donate')
        ->assertSuccessful()
        ->assertSee('<title>Donate: support free EU VAT rates and tools | EU VAT Info</title>', false)
        ->assertSee('Support EU VAT Info')
        ->assertSee('/api/x402/donate')
        ->assertSee('/api/x402/info')
        ->assertSee('PAYMENT-SIGNATURE')
        ->assertSee('Test connection')
        ->assertSee('github.com/sponsors/eimkasp');

    // Without the tags, because the page also carries the prices in its Livewire state.
    $text = strip_tags($response->getContent());

    foreach (config('x402.routes') as $route) {
        expect($text)->toContain($route['price']);
    }
});
