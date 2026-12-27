<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CountryAnalytic extends Model
{
    use HasFactory;
    use MassPrunable;

    protected $fillable = [
        'country_id',
        'type',
        'ip_address',
        'user_agent',
        'referer',
        'location_country',
        'location_city',
        'amount',
        'rate_used',
        'meta_data',
    ];

    protected $casts = [
        'meta_data' => 'array',
        'amount' => 'decimal:2',
        'rate_used' => 'decimal:2',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** The privacy policy keeps usage statistics for up to 12 months; the daily model:prune removes the rest. */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(12));
    }
}
