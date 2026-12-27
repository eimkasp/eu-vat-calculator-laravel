<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Says which rendered pages are still good: every stored page carries the version it was rendered under. The version
 * is worked out from the deploy, the data and the day on every request instead of being bumped by hooks, because the
 * rate jobs also write past the models.
 */
class PageCacheVersion
{
    /** In the default cache store, so `cache:clear` and the admin's cache buttons drop the pages as well. */
    public const KEY = 'page_cache_version';

    /**
     * Pages are put together from smaller caches that live up to an hour and may still hold what was true before the
     * change; for a moment after a deploy, PHP also still runs the old code. No page is stored until both have passed.
     */
    public const SETTLE_SECONDS = 3900;

    /**
     * @return array{id: string, settled: bool}
     */
    public static function current(): array
    {
        $now = now();
        $state = sha1(json_encode([self::deploy(), self::data($now->toDateTimeString()), $now->toDateString()], JSON_THROW_ON_ERROR));
        // Straight from the store, without cache events: Pulse writes to the database for every one it sees.
        $store = Cache::getStore();
        $version = $store->get(self::KEY);

        if (! is_array($version) || $version['state'] !== $state) {
            $version = ['state' => $state, 'id' => Str::random(), 'since' => $now->getTimestamp()];
            $store->forever(self::KEY, $version);
        }

        return ['id' => $version['id'], 'settled' => $now->getTimestamp() - $version['since'] >= self::SETTLE_SECONDS];
    }

    /**
     * Every deploy builds the assets again. The settings count too: they switch ads and languages on, and the
     * application key signs the Livewire components in a page.
     *
     * @return list<string|int|false>
     */
    private static function deploy(): array
    {
        return [base_path(), ...array_map(
            fn (string $file) => is_file($file) ? filemtime($file) : false,
            [public_path('build/manifest.json'), app()->getCachedConfigPath(), app()->environmentFilePath()],
        )];
    }

    /**
     * The tables the pages are built from, all of them small. Banners and rates of goods also start or end at a set
     * time, so the rows that are due count as well.
     *
     * @return list<object>
     */
    private static function data(string $now): array
    {
        return DB::select(<<<'SQL'
            select 'countries' as source, count(*) as total, max(updated_at) as changed, max(last_verified_at) as checked, null as started, null as ended from countries
            union all select 'vat_rates', count(*), max(updated_at), null, null, null from vat_rates
            union all select 'vat_rate_changes', count(*), max(updated_at), null, null, null from vat_rate_changes
            union all select 'vat_rate_rules', count(*), max(updated_at), max(verified_at), sum(case when published_at <= ? then 1 else 0 end), null from vat_rate_rules
            union all select 'banners', count(*), max(updated_at), null, sum(case when starts_at <= ? then 1 else 0 end), sum(case when ends_at < ? then 1 else 0 end) from banners
            SQL, [$now, $now, $now]);
    }
}
