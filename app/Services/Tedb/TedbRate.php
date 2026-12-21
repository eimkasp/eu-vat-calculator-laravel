<?php

namespace App\Services\Tedb;

/**
 * One line of the Commission's Taxes in Europe Database: a rate a member state applies, and what it applies to.
 */
final readonly class TedbRate
{
    /**
     * @param  string  $country  ISO code as the site stores it (GR, not the Commission's EL)
     * @param  'standard'|'reduced'|'super_reduced'|'parking'|'exempt'|'other'  $type
     * @param  ?string  $category  The Commission's identifier, such as FOODSTUFFS; null for the standard rate
     * @param  ?string  $recordedOn  The date the member state last confirmed the line, not the day the rate took effect
     * @param  list<string>  $cnCodes
     * @param  list<string>  $cpaCodes
     */
    public function __construct(
        public string $country,
        public string $type,
        public ?float $rate,
        public ?string $category = null,
        public ?string $categoryDescription = null,
        public ?string $comment = null,
        public ?string $recordedOn = null,
        public array $cnCodes = [],
        public array $cpaCodes = [],
    ) {}

    /**
     * A rate for part of the country only, such as Corsica or the Azores. The Canary Islands come as a second
     * standard rate, so standard rates are compared by the highest one instead.
     */
    public function isRegional(): bool
    {
        return $this->category === 'REGION';
    }

    public function isTemporary(): bool
    {
        return $this->category === 'TEMPORARY_EXEMPTION_RATE';
    }
}
