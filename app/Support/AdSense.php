<?php

namespace App\Support;

/**
 * Google AdSense, switched on by ADSENSE_ID: the ca-pub-… client ID shown in AdSense ("pub-…" works too).
 */
class AdSense
{
    /** Google's certification authority ID for ads.txt, the same for every publisher. */
    private const GOOGLE_CERTIFICATION_ID = 'f08c47fec0942fa0';

    /**
     * Languages supported by Google AdSense (excludes Irish `ga` and Maltese `mt`).
     *
     * @var list<string>
     */
    public const SUPPORTED_LOCALES = [
        'bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'hr',
        'hu', 'it', 'lt', 'lv', 'nl', 'pl', 'pt', 'ro', 'sk', 'sl', 'sv',
    ];

    /**
     * Route names (without `locale.` prefix) where AdSense ads must not load
     * (legal/trust pages, internal/developer tools, navigation hubs, thin/utility views, and the OSS return, where
     * visitors open their sales and no outside script should run beside them).
     *
     * @var list<string>
     */
    public const NO_ADS_ROUTES = [
        'about',
        'brand',
        'changelog',
        'contact',
        'donate',
        'entity-map',
        'html-sitemap',
        'oss-vat-return',
        'privacy',
        'shared-calculation',
        'styleguide',
        'terms',
        'tools',
        'top-calculations',
        'top-calculations.amount',
    ];

    public static function publisherId(): ?string
    {
        $id = trim((string) config('app.adsense_id'));

        return preg_match('/^(?:ca-)?(pub-\d{10,20})$/', $id, $match) ? $match[1] : null;
    }

    public static function clientId(): ?string
    {
        $publisher = self::publisherId();

        return $publisher ? 'ca-'.$publisher : null;
    }

    /**
     * The ad script runs in production only, so local and test traffic never requests ads.
     */
    public static function loadsScript(): bool
    {
        return self::publisherId() !== null && app()->isProduction();
    }

    public static function supportsLocale(?string $locale = null): bool
    {
        $locale ??= app()->getLocale();

        return in_array($locale, self::SUPPORTED_LOCALES, true);
    }

    public static function allowsRoute(?string $routeName = null): bool
    {
        if ($routeName === null || $routeName === '') {
            return true;
        }

        $base = (string) preg_replace('/^locale\./', '', $routeName);

        return ! in_array($base, self::NO_ADS_ROUTES, true);
    }

    public static function shouldLoadScriptForRequest(bool $pageDisabled = false): bool
    {
        if ($pageDisabled || ! self::loadsScript()) {
            return false;
        }

        if (! self::supportsLocale(app()->getLocale())) {
            return false;
        }

        if (! self::allowsRoute(request()->route()?->getName())) {
            return false;
        }

        if (str_contains((string) request()->attributes->get('seo.robots'), 'noindex')) {
            return false;
        }

        return true;
    }

    public static function adsTxt(): ?string
    {
        $publisher = self::publisherId();

        return $publisher ? 'google.com, '.$publisher.', DIRECT, '.self::GOOGLE_CERTIFICATION_ID."\n" : null;
    }
}
