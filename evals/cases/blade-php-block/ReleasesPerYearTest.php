<?php

use App\Livewire\Changelog;
use Livewire\Livewire;

it('shows the releases per year under the changelog', function () {
    $years = collect(Livewire::test(Changelog::class)->get('releases'))
        ->filter(fn (array $release) => $release['version'] !== 'Unreleased' && $release['date'])
        ->countBy(fn (array $release) => substr($release['date'], 0, 4))
        ->sortKeysDesc();
    $line = 'Releases per year: '.$years->map(fn (int $count, int|string $year) => "{$year}: {$count}")->implode(', ');

    $html = $this->get('/changelog')->assertOk()->getContent();

    expect(preg_match('#<p\b[^>]*data-releases-per-year[^>]*>(.*?)</p>#s', $html, $match))->toBe(1)
        ->and(trim(preg_replace('/\s+/', ' ', strip_tags($match[1]))))->toBe($line)
        ->and($html)->not->toContain('@php')->not->toContain('@endphp');
});
