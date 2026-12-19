<?php

namespace App\Livewire;

use App\Models\Country;
use App\Models\RateReport;
use App\Support\Vat\AmountParser;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Lets a visitor flag a rate that looks wrong on a country calculator page. Reports land in the admin panel;
 * nothing on the site changes until someone checks the source.
 */
class RateReportForm extends Component
{
    private const REPORTS_PER_HOUR = 5;

    #[Locked]
    public string $countrySlug = '';

    public bool $open = false;

    public string $rateType = 'standard';

    public string $correctRate = '';

    public string $sourceUrl = '';

    public string $website = '';

    #[Locked]
    public bool $sent = false;

    public function mount(string $countrySlug): void
    {
        $this->countrySlug = $countrySlug;
    }

    #[Computed]
    public function country(): ?Country
    {
        return Country::query()->where('slug', $this->countrySlug)->first();
    }

    public function submit(): void
    {
        $this->open = true;
        $country = $this->country;

        // A filled honeypot is a bot: answer as if the report was accepted and store nothing.
        if ($this->website !== '' || ! $country) {
            $this->sent = true;

            return;
        }

        $this->sourceUrl = trim($this->sourceUrl);
        $rate = AmountParser::parse($this->correctRate, app()->getLocale());

        $this->validate([
            'rateType' => ['required', Rule::in(RateReport::RATE_TYPES)],
            'sourceUrl' => ['nullable', 'string', 'max:500', 'url:http,https'],
        ], [
            'sourceUrl' => __('ui.rate_report.invalid_source'),
        ]);

        if ($rate === null || $rate < 0 || $rate > 100) {
            $this->addError('correctRate', __('ui.rate_report.invalid_rate'));

            return;
        }

        $rate = round($rate, 2);
        $shown = $country->rateForType($this->rateType);

        if ($shown !== null && abs($shown - $rate) < 0.005) {
            $this->addError('correctRate', __('ui.rate_report.same_rate'));

            return;
        }

        $limiterKey = 'rate-report:'.sha1((string) request()->ip());

        if (RateLimiter::tooManyAttempts($limiterKey, self::REPORTS_PER_HOUR)) {
            $this->addError('correctRate', __('ui.rate_report.too_many'));

            return;
        }

        RateLimiter::hit($limiterKey, 3600);

        RateReport::create([
            'country_id' => $country->id,
            'rate_type' => $this->rateType,
            'shown_rate' => $shown,
            'reported_rate' => $rate,
            'source_url' => $this->sourceUrl !== '' ? $this->sourceUrl : null,
            'locale' => app()->getLocale(),
        ]);

        $this->sent = true;
    }

    public function render()
    {
        return view('livewire.rate-report-form', [
            'country' => $this->country,
        ]);
    }
}
