<?php

namespace App\Livewire;

use App\Models\Country;
use App\Services\CountryAnalyticsService;
use App\Support\Vat\AmountParser;
use App\Support\Vat\Money;
use App\Support\Vat\StandardRateHistory;
use App\Support\Vat\VatCalculation;
use App\Support\Vat\VatMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;

class HeroCalculator extends Component
{
    /** Amounts offered as one-tap buttons below the amount field. */
    public const QUICK_AMOUNTS = [100, 500, 1000, 5000, 10000];

    private const HISTORY_KEY = 'hero_calc_history';

    private const HISTORY_LIMIT = 6;

    #[Url(as: 'country', history: true)]
    public string $selectedCountrySlug = '';

    #[Locked]
    public string $mode = 'exclude';

    #[Locked]
    public string $amount = '100';

    #[Locked]
    public float $selectedRate = 0;

    #[Locked]
    public string $currency = 'EUR';

    #[Locked]
    public string $currencySymbol = '€';

    /** @var list<array{type: string, rate: float, label: string}> */
    #[Locked]
    public array $rates = [];

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $history = [];

    #[Locked]
    public string $surface = 'dark';

    #[Locked]
    public string $variant = 'full';

    /** Shows the several-items table under the calculator; the calculator pages turn it on. */
    #[Locked]
    public bool $lines = false;

    #[Locked]
    public ?string $errorMessage = null;

    #[Locked]
    public ?float $customRate = null;

    /**
     * The standard rate on a chosen day; "rate" is null when none is recorded.
     *
     * @var ?array{date: string, rate: ?float, period: string}
     */
    #[Locked]
    public ?array $dated = null;

    private ?string $previousCountrySlug = null;

    public function mount(
        ?string $initialCountry = null,
        string $surface = 'dark',
        string $variant = 'full',
        ?string $initialAmount = null,
        ?string $initialRate = null,
        ?string $initialMode = null,
        bool $lines = false,
        ?string $initialDate = null,
    ): void {
        $this->surface = $surface;
        $this->lines = $lines;
        $this->variant = in_array($variant, ['full', 'compact'], true) ? $variant : 'full';

        $candidates = [$initialCountry, $this->selectedCountrySlug, request()->cookie('hero_calc_country'), 'germany'];
        $this->selectFirstAvailable($candidates);
        $this->loadCountry();
        $this->applyPrefill($initialAmount, $initialRate, $initialMode);

        // A rate in the address is the visitor's own choice, so a date next to it has nothing to decide.
        if ($initialDate !== null && ! is_numeric($initialRate)) {
            $this->rateOn($initialDate);
        }

        $this->history = array_values(array_filter((array) session(self::HISTORY_KEY, []), 'is_array'));
    }

    /**
     * @return list<array{slug: string, name: string, iso: string, rate: float, group: string}>
     */
    #[Computed]
    public function countries(): array
    {
        return Cache::remember('hero_calculator_countries_v5_'.app()->getLocale(), 600, fn () => Country::calculatorAvailable()
            ->get()
            ->sort(fn (Country $a, Country $b) => [(int) $b->is_eu_member, Country::compareNames($a->display_name, $b->display_name)] <=> [(int) $a->is_eu_member, 0])
            ->values()
            ->map(fn (Country $country) => [
                'slug' => $country->slug,
                'name' => $country->display_name,
                'iso' => strtolower((string) $country->iso_code),
                'rate' => (float) $country->standard_rate,
                'group' => $country->calculatorGroup(),
            ])
            ->all());
    }

    #[Computed]
    public function country(): ?Country
    {
        return $this->findCountry($this->selectedCountrySlug);
    }

    public function updatingSelectedCountrySlug(): void
    {
        $this->previousCountrySlug = $this->selectedCountrySlug;
    }

    /**
     * The slug is bound to the query string, so back/forward navigation may set it directly; it is
     * validated exactly like an explicit selection and an unsupported value keeps the current country.
     */
    public function updatedSelectedCountrySlug(mixed $slug): void
    {
        $this->selectedCountrySlug = (string) $this->previousCountrySlug;
        $this->selectCountry(is_string($slug) ? $slug : '');
    }

    /**
     * Looks up the country's standard rate on a day such as 2020-10-01; an unusable day clears the choice.
     *
     * @return ?array{date: string, rate: ?float, period: string}
     */
    #[Renderless]
    public function rateOn(string $date): ?array
    {
        $day = StandardRateHistory::parseDate($date);
        $country = $this->country;

        if (! $day || ! $country) {
            return $this->dated = null;
        }

        $period = StandardRateHistory::on($country, $day);
        $format = Country::formatDate(...);

        return $this->dated = [
            'date' => $day->toDateString(),
            'rate' => $period['rate'] ?? null,
            'period' => match (true) {
                $period === null => __('ui.calculator.date_none'),
                $period['from'] === null => '',
                $period['to'] === null && $period['from']->isPast() => __('ui.calculator.rate_since', ['date' => $format($period['from'])]),
                default => trim($format($period['from']).' – '.($period['to'] ? $format($period['to']) : '')),
            },
        ];
    }

    /**
     * Changes the country, and looks the same day up again when the visitor had chosen one.
     */
    public function selectCountry(string $slug, ?string $date = null): void
    {
        if (! $this->findCountry($slug)) {
            $this->errorMessage = __('ui.calculator.unsupported_country');

            return;
        }

        $this->selectedCountrySlug = $slug;
        unset($this->country);
        $this->loadCountry();
        $this->rateOn((string) $date);

        cookie()->queue('hero_calc_country', $slug, 60 * 24 * 90);
    }

    /**
     * Persists a settled calculation to the visitor's history and records it for analytics.
     */
    #[Renderless]
    public function calculate(string $mode, float|int|string $rate, float|int|string|null $amount): void
    {
        $country = $this->country;
        $parsed = AmountParser::parse($amount, app()->getLocale());

        if (! $country || $parsed === null || $parsed <= 0) {
            return;
        }

        $calculation = VatCalculation::make($parsed, min(max((float) $rate, 0), 100), VatMode::fromInput($mode));

        $entry = [
            'key' => implode('|', [$country->slug, $calculation->rate, $calculation->input(), $calculation->mode->value]),
            'slug' => $country->slug,
            'country' => $country->display_name,
            'iso' => strtolower((string) $country->iso_code),
            'amount' => $calculation->input(),
            'rate' => $calculation->rate,
            'mode' => $calculation->mode->value,
            'net' => $calculation->net,
            'vat' => $calculation->vat,
            'gross' => $calculation->gross,
            'currency' => $country->currencyCode(),
            'label' => Money::format($calculation->gross, $country->currencyCode()),
        ];

        $history = array_values(array_filter($this->history, fn (array $item) => ($item['key'] ?? null) !== $entry['key']));
        $this->history = array_slice([$entry, ...$history], 0, self::HISTORY_LIMIT);
        session()->put(self::HISTORY_KEY, $this->history);

        if (RateLimiter::attempt('calculator-analytics:'.session()->getId(), 30, fn () => true)) {
            app(CountryAnalyticsService::class)->trackView($country, request(), 'calculator', [
                'amount' => $calculation->input(),
                'rate_used' => $calculation->rate,
                'result' => $calculation->gross,
                'vat_included' => $calculation->mode->value,
            ]);
        }
    }

    #[Renderless]
    public function clearHistory(): void
    {
        $this->history = [];
        session()->forget(self::HISTORY_KEY);
    }

    public function render()
    {
        $calculation = VatCalculation::make(
            AmountParser::parse($this->amount, app()->getLocale()) ?? 0,
            $this->customRate ?? $this->dated['rate'] ?? $this->selectedRate,
            VatMode::fromInput($this->mode),
        );

        return view('livewire.hero-calculator', [
            'calculation' => $calculation,
            'country' => $this->country,
        ]);
    }

    /**
     * Restores a calculation opened from a shared result link; a rate the country does not use becomes a custom rate.
     */
    private function applyPrefill(?string $amount, ?string $rate, ?string $mode): void
    {
        if ($mode !== null) {
            $this->mode = VatMode::fromInput($mode)->value;
        }

        $parsed = $amount !== null ? AmountParser::parse($amount, 'en') : null;

        if ($parsed !== null && $parsed > 0 && $parsed <= VatCalculation::MAX_AMOUNT) {
            $this->amount = number_format($parsed, fmod($parsed, 1.0) === 0.0 ? 0 : 2, '.', '');
        }

        if ($rate === null || ! is_numeric($rate)) {
            return;
        }

        $rate = round(min(max((float) $rate, 0), 100), 2);

        if (in_array($rate, array_map('floatval', array_column($this->rates, 'rate')), true)) {
            $this->selectedRate = $rate;
        } else {
            $this->customRate = $rate;
        }
    }

    private function loadCountry(): void
    {
        $country = $this->country;

        if (! $country) {
            $this->rates = [];

            return;
        }

        $this->errorMessage = null;
        $this->currency = $country->currencyCode();
        $this->currencySymbol = $country->currency_display;
        $this->rates = array_map(fn (array $option) => $option + [
            'label' => __('ui.rate_type.'.$option['type']),
        ], $country->rateOptions());

        $available = array_column($this->rates, 'rate');

        if (! in_array((float) $this->selectedRate, $available, true)) {
            $this->selectedRate = (float) ($available[0] ?? 0);
        }
    }

    /** Leaves the country that was found in the computed property, so it is not looked up again. */
    private function selectFirstAvailable(array $candidates): void
    {
        foreach (array_filter($candidates, fn ($candidate) => is_string($candidate) && $candidate !== '') as $candidate) {
            $this->selectedCountrySlug = $candidate;
            unset($this->country);

            if ($this->country) {
                return;
            }
        }

        $this->selectedCountrySlug = (string) ($this->countries[0]['slug'] ?? '');
        unset($this->country);
    }

    private function findCountry(string $slug): ?Country
    {
        if ($slug === '') {
            return null;
        }

        return Country::calculatorAvailable()->where('slug', $slug)->first();
    }
}
