<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VatValidationLog extends Model
{
    protected $fillable = [
        'country_code',
        'vat_number',
        'is_valid',
        'name',
        'address',
        'request_identifier',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'is_valid' => 'boolean',
    ];

    /**
     * The columns hold 255 characters. MySQL refuses a longer value, and with it the answer from VIES would be lost.
     */
    protected static function booted(): void
    {
        static::saving(function (self $log) {
            foreach (['name', 'address', 'user_agent'] as $column) {
                $log->$column = $log->$column === null ? null : mb_substr(mb_scrub($log->$column), 0, 255);
            }
        });
    }
}
