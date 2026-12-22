<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note that a rate on the site looks wrong, from a visitor or from the weekly check against the Commission's
 * database (`vat:check-commission`). It holds no personal data: no name, email or IP address.
 */
class RateReport extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_CORRECTED = 'corrected';

    public const STATUS_DISMISSED = 'dismissed';

    public const ORIGIN_VISITOR = 'visitor';

    public const ORIGIN_COMMISSION = 'commission';

    public const RATE_TYPES = ['standard', 'reduced', 'super_reduced', 'parking'];

    protected $fillable = [
        'country_id',
        'origin',
        'rate_type',
        'shown_rate',
        'reported_rate',
        'source_url',
        'listed_on',
        'status',
        'locale',
    ];

    protected $casts = [
        'shown_rate' => 'decimal:2',
        'reported_rate' => 'decimal:2',
        'listed_on' => 'date',
    ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
