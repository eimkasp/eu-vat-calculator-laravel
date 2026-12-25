<?php

use App\Livewire\Changelog;
use App\Support\InlineMarkdown;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('converts a line the way Laravel does, whatever was converted before it', function (string $text) {
    expect(InlineMarkdown::toHtml($text))->toBe(Str::inlineMarkdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]));
})->with([
    '',
    '**Bold**, `code`, ~~gone~~ and https://eu-vat.info',
    '[link](https://eu-vat.info) and [unsafe](javascript:alert(1))',
    '<script>alert(1)</script> & <b>raw</b>',
    '[id]: https://eu-vat.info',
    'A [id] nobody defined on this line',
]);

it('shows the changelog as HTML and does not write it into the page a second time', function () {
    $page = Livewire::test(Changelog::class)->assertOk()->assertSee('<code>', false);

    expect($page->snapshot['data'])->toBe([]);
});
