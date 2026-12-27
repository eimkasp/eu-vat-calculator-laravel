<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Process;

it('repaints only the cells of the hero ground that change', function () {
    $result = Process::path(base_path())->run(['node', '--test', 'tests/js/rate-field.test.mjs']);

    expect($result->successful())->toBeTrue($result->output().$result->errorOutput());
});

it('keeps the canvas of the hero ground through a Livewire update', function () {
    expect(Blade::render('<x-hero-backdrop />'))->toContain('class="hero-ground" aria-hidden="true" wire:ignore');
});
