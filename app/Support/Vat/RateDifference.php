<?php

namespace App\Support\Vat;

use App\Models\Country;

/**
 * A rate the site shows that the Commission does not list, or the other way round. At least one side is set.
 */
final readonly class RateDifference
{
    public function __construct(
        public string $type,
        public ?float $shown,
        public ?float $listed,
    ) {}

    public function key(): string
    {
        return implode('|', [
            $this->type,
            $this->shown === null ? '-' : Country::formatRate($this->shown),
            $this->listed === null ? '-' : Country::formatRate($this->listed),
        ]);
    }

    public function describe(): string
    {
        $type = str_replace('_', '-', $this->type);

        return match (true) {
            $this->shown === null => "the Commission lists a {$type} rate of ".Country::formatRate($this->listed).'% that the site does not show',
            $this->listed === null => "the site shows a {$type} rate of ".Country::formatRate($this->shown).'% that the Commission does not list',
            default => "the site shows a {$type} rate of ".Country::formatRate($this->shown).'%, the Commission lists '.Country::formatRate($this->listed).'%',
        };
    }
}
