<?php

namespace App\Livewire;

use App\Models\Country;
use App\Models\VatValidationLog;
use App\Services\ViesValidationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class ViesValidatorPage extends Component
{
    public const NUMBER_PATTERN = '/^[0-9A-Z+*]{2,14}$/';

    private const EXAMPLE = ['LT', '100019070512'];

    private const LOOKUPS_PER_MINUTE = 20;

    /** Numbers checked in one go, the same limit as the batch API. */
    public const BULK_LIMIT = 10;

    /** VIES answers one number at a time; numbers still waiting after this many seconds are reported as not checked. */
    private const BULK_SECONDS = 20;

    #[Url(except: '')]
    public string $country_code = '';

    #[Url(except: '')]
    public string $vat_number = '';

    #[Locked]
    public ?string $slug = null;

    /** "single" for one number, "bulk" for a list. The browser switches it without a request. */
    public string $mode = 'single';

    public bool $requesterOpen = false;

    /** The visitor's own VAT number; with it VIES issues a consultation number. It never enters the URL. */
    public string $requester_number = '';

    public string $bulk_input = '';

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    /** @var list<array{number: string, status: string, name: ?string}>|null */
    #[Locked]
    public ?array $bulkResults = null;

    #[Locked]
    public bool $bulkTruncated = false;

    public ?string $error = null;

    public function mount(?string $slug = null): void
    {
        if ($slug !== null) {
            $this->slug = $slug;
            abort_unless($this->pageCountry, 404);

            $this->country_code = collect($this->countries)->firstWhere('slug', $slug)['iso'] ?? '';
        }

        $this->normalize();

        if ($this->country_code !== '' && $this->vat_number !== '' && $this->inputIsWellFormed()) {
            $this->validateVat(app(ViesValidationService::class));
        }
    }

    /**
     * @return list<array{iso: string, prefix: string, name: string, slug: string}>
     */
    #[Computed]
    public function countries(): array
    {
        return Cache::remember('vies_validator_countries_v2_'.app()->getLocale(), 3600, fn () => Country::query()
            ->where('is_eu_member', true)
            ->where('vies_available', true)
            ->orderBy('name')
            ->get(['name', 'slug', 'iso_code'])
            ->map(fn (Country $country) => [
                'iso' => strtoupper((string) $country->iso_code),
                'prefix' => strtoupper((string) $country->iso_code) === 'GR' ? 'EL' : strtoupper((string) $country->iso_code),
                'name' => $country->display_name,
                'slug' => $country->slug,
            ])
            ->sort(fn (array $a, array $b) => Country::compareNames($a['name'], $b['name']))
            ->values()
            ->all());
    }

    #[Computed]
    public function pageCountry(): ?Country
    {
        return $this->slug ? Country::query()->where('slug', $this->slug)->first() : null;
    }

    #[Computed]
    public function selectedCountry(): ?array
    {
        return collect($this->countries)->firstWhere('iso', $this->country_code);
    }

    public function validateVat(ViesValidationService $service): void
    {
        $this->reset('result', 'error');
        $this->normalize();

        $this->validate([
            'country_code' => ['required', Rule::in(array_column($this->countries, 'iso'))],
            'vat_number' => ['required', 'regex:'.self::NUMBER_PATTERN],
        ], [
            'country_code' => __('ui.vies_page.unsupported_country'),
            'vat_number' => __('ui.vies_page.invalid_format'),
        ]);

        $this->mode = 'single';
        $requester = $this->requester();
        $limiterKey = 'vies-page:'.request()->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::LOOKUPS_PER_MINUTE)) {
            $this->error = __('ui.vies_page.rate_limited');

            return;
        }

        RateLimiter::hit($limiterKey, 60);

        $data = $service->validate($this->country_code, $this->vat_number, requester: $requester);

        if (isset($data['error'])) {
            $code = (string) ($data['error_code'] ?? '');

            if ($code === 'INVALID_REQUESTER_INFO') {
                $this->requesterOpen = true;
                $this->addError('requester_number', __('ui.vies_page.requester_rejected'));

                return;
            }

            $this->error = $code === 'INVALID_INPUT' || str_starts_with($code, 'VOW-ERR')
                ? __('ui.vies_page.format_rejected', ['country' => $this->selectedCountry['name'] ?? $this->country_code])
                : __('ui.vies_page.service_unavailable');

            return;
        }

        $source = (string) ($data['source'] ?? 'vies_api');
        $name = $this->displayValue($data['name'] ?? null);
        $address = $this->displayValue($data['address'] ?? null);

        if ($source !== 'vies_api') {
            VatValidationLog::create([
                'country_code' => $this->country_code,
                'vat_number' => $this->vat_number,
                'is_valid' => (bool) ($data['valid'] ?? false),
                'name' => $name,
                'address' => $address,
                'request_identifier' => $data['request_identifier'] ?? null,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }

        $this->result = [
            'valid' => (bool) ($data['valid'] ?? false),
            'country_code' => $this->country_code,
            'prefix' => $this->selectedCountry['prefix'] ?? $this->country_code,
            'vat_number' => $this->vat_number,
            'name' => $name,
            'address' => $address,
            'request_identifier' => $this->displayValue($data['request_identifier'] ?? null),
            'requester' => $requester ? $this->requester_number : null,
            'source' => match ($source) {
                'vies_api' => 'live',
                'database_fallback' => 'fallback',
                default => 'recent',
            },
            'checked' => rescue(fn () => Carbon::parse($data['request_date'] ?? $data['last_checked_at'] ?? now())->toDateString(), now()->toDateString(), false),
        ];

        $this->dispatch('validation-complete',
            cc: $this->result['country_code'],
            prefix: $this->result['prefix'],
            vn: $this->result['vat_number'],
            valid: $this->result['valid'],
            name: $name,
        );
    }

    /**
     * Checks a pasted list, one number per line, each with its country prefix. Lines that cannot be sent to VIES
     * are reported in place, so the result keeps the order of the list.
     */
    public function validateBulk(ViesValidationService $service): void
    {
        $this->reset('bulkResults', 'bulkTruncated', 'error');
        $this->mode = 'bulk';

        $numbers = collect(preg_split('/[\r\n,;]+/', strtoupper($this->bulk_input)) ?: [])
            ->map(fn (string $line) => substr((string) preg_replace('/[\s.\-\/]+/', '', $line), 0, 32))
            ->filter()
            ->unique()
            ->values();

        if ($numbers->isEmpty()) {
            $this->addError('bulk_input', __('ui.vies_page.bulk_empty'));

            return;
        }

        $this->bulkTruncated = $numbers->count() > self::BULK_LIMIT;
        $numbers = $numbers->take(self::BULK_LIMIT);
        $limiterKey = 'vies-page:'.request()->ip();

        if (RateLimiter::remaining($limiterKey, self::LOOKUPS_PER_MINUTE) < $numbers->count()) {
            $this->error = __('ui.vies_page.rate_limited');

            return;
        }

        $deadline = microtime(true) + self::BULK_SECONDS;

        $this->bulkResults = $numbers->map(function (string $number) use ($service, $limiterKey, $deadline): array {
            $row = ['number' => $number, 'status' => 'prefix', 'name' => null];
            $country = $this->countryForPrefix(substr($number, 0, 2));
            $rest = substr($number, 2);

            if (! $country) {
                return $row;
            }

            if (preg_match(self::NUMBER_PATTERN, $rest) !== 1) {
                return ['status' => 'format'] + $row;
            }

            if (microtime(true) > $deadline) {
                return ['status' => 'unavailable'] + $row;
            }

            RateLimiter::hit($limiterKey, 60);
            $data = $service->validate($country['iso'], $rest);

            if (isset($data['error'])) {
                $code = (string) ($data['error_code'] ?? '');

                return ['status' => $code === 'INVALID_INPUT' || str_starts_with($code, 'VOW-ERR') ? 'format' : 'unavailable'] + $row;
            }

            return [
                'number' => $country['prefix'].$rest,
                'status' => ($data['valid'] ?? false) ? 'valid' : 'invalid',
                'name' => $this->displayValue($data['name'] ?? null),
            ];
        })->all();
    }

    public function prefillExample(ViesValidationService $service): void
    {
        [$this->country_code, $this->vat_number] = self::EXAMPLE;

        $this->validateVat($service);
    }

    public function render()
    {
        return view('livewire.vies-validator-page', [
            'pageCountry' => $this->pageCountry,
        ]);
    }

    /**
     * Uppercases the number, drops separators and moves a recognised member-state prefix into the country field.
     */
    private function normalize(): void
    {
        $number = strtoupper((string) preg_replace('/[\s.\-\/]+/', '', $this->vat_number));
        $this->country_code = strtoupper(trim($this->country_code));

        if (strlen($number) > 4) {
            $prefixed = $this->countryForPrefix(substr($number, 0, 2));

            if ($prefixed) {
                $this->country_code = $prefixed['iso'];
                $number = substr($number, 2);
            }
        }

        $this->vat_number = substr($number, 0, 32);
        unset($this->selectedCountry);
    }

    /**
     * The visitor's own VAT number, split the way VIES expects it, or null when the field is empty.
     *
     * @return array{country_code: string, vat_number: string}|null
     */
    private function requester(): ?array
    {
        $number = substr(strtoupper((string) preg_replace('/[\s.\-\/]+/', '', $this->requester_number)), 0, 32);
        $this->requester_number = $number;

        if ($number === '') {
            return null;
        }

        $country = $this->countryForPrefix(substr($number, 0, 2));
        $rest = substr($number, 2);

        if (! $country || preg_match(self::NUMBER_PATTERN, $rest) !== 1) {
            $this->requesterOpen = true;

            throw ValidationException::withMessages(['requester_number' => __('ui.vies_page.requester_invalid')]);
        }

        $this->requester_number = $country['prefix'].$rest;

        return ['country_code' => $country['iso'], 'vat_number' => $rest];
    }

    /**
     * @return array{iso: string, prefix: string, name: string, slug: string}|null
     */
    private function countryForPrefix(string $prefix): ?array
    {
        if (! ctype_alpha($prefix)) {
            return null;
        }

        return collect($this->countries)->firstWhere('prefix', $prefix)
            ?? collect($this->countries)->firstWhere('iso', $prefix);
    }

    private function inputIsWellFormed(): bool
    {
        return in_array($this->country_code, array_column($this->countries, 'iso'), true)
            && preg_match(self::NUMBER_PATTERN, $this->vat_number) === 1;
    }

    private function displayValue(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return in_array($value, [null, '', '---', 'N/A'], true) ? null : $value;
    }
}
