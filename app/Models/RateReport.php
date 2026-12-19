<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor's note that a rate on the site looks wrong. It holds no personal data: no name, email or IP address.
 */
class RateReport extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_CORRECTED = 'corrected';

    public const STATUS_DISMISSED = 'dismissed';

    public const RATE_TYPES = ['standard', 'reduced', 'super_reduced', 'parking'];

    protected $fillable = [
        'country_id',
        'rate_type',
        'shown_rate',
        'reported_rate',
        'source_url',
        'status',
        'locale',
    ];

    protected $casts = [
        'shown_rate' => 'decimal:2',
        'reported_rate' => 'decimal:2',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
