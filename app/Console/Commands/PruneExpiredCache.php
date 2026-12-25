<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The database cache removes an expired row only when somebody asks for its key again, so the rows of one-off
 * visitors (rate limits, VAT number checks) would stay for good.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'cache:prune-expired';

    protected $description = 'Delete the expired rows of the database cache';

    public function handle(): int
    {
        $store = config('cache.stores.'.config('cache.default'));

        if (($store['driver'] ?? null) !== 'database') {
            $this->info('The cache is not kept in the database.');

            return self::SUCCESS;
        }

        $rows = fn () => DB::connection($store['connection'] ?? null)
            ->table($store['table'])
            ->where('expiration', '<=', now()->getTimestamp());
        $deleted = 0;

        // By key: a delete over the unindexed expiration column would lock the whole table while it runs.
        while (($keys = $rows()->limit(1000)->pluck('key'))->isNotEmpty()) {
            $deleted += $rows()->whereIn('key', $keys)->delete();
        }

        $this->info("Deleted {$deleted} expired cache rows.");

        return self::SUCCESS;
    }
}
