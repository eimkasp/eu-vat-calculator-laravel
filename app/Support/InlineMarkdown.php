<?php

namespace App\Support;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\InlinesOnly\InlinesOnlyExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Str::inlineMarkdown() with one converter for a whole page. Laravel builds a new one for every call, which costs far
 * more than converting a line.
 */
class InlineMarkdown
{
    private static ?MarkdownConverter $converter = null;

    public static function toHtml(string $text): string
    {
        return (string) (self::$converter ??= self::converter())->convert($text);
    }

    private static function converter(): MarkdownConverter
    {
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new InlinesOnlyExtension);

        return new MarkdownConverter($environment);
    }
}
