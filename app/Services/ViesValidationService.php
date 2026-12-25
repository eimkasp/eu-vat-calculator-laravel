<?php

namespace App\Services;

use App\Models\VatValidationCache;
use App\Models\VatValidationLog;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ViesValidationService
{
    private const VIES_API_URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    private const CACHE_TTL = 86400; // 24 hours

    /** Refused numbers of a list are asked again until this many seconds have passed; the rest are reported as unavailable. */
    private const LIST_SECONDS = 20;

    /** VIES or the member state answers no more requests at the moment. This says nothing about the number. */
    private const BUSY = ['MS_MAX_CONCURRENT_REQ', 'MS_MAX_CONCURRENT_REQ_TIME', 'GLOBAL_MAX_CONCURRENT_REQ', 'GLOBAL_MAX_CONCURRENT_REQ_TIME', 'HTTP_429'];

    /**
     * Validate a VAT number against VIES using a Redis/array cache, then the database, then the live API.
     * Caller-specific name/address matching is computed per request and never cached.
     *
     * With a requester (the caller's own VAT number) VIES issues a consultation number, the proof that the check
     * was made. That needs a live answer, so the caches are skipped and nothing stored is offered instead.
     *
     * @param  array{country_code?: string, vat_number?: string}|null  $requester
     */
    public function validate(string $countryCode, string $vatNumber, ?string $companyName = null, ?string $address = null, ?array $requester = null): array
    {
        return $this->validateMany([[
            'country_code' => $countryCode,
            'vat_number' => $vatNumber,
            'company_name' => $companyName,
            'address' => $address,
            'requester' => $requester,
        ]])[0];
    }

    /**
     * Validate a short list (callers allow ten numbers). VIES is asked for all of them at once, so the list takes as
     * long as its slowest number. The results keep the keys and the order of the list.
     *
     * @param  array<array-key, array{country_code: string, vat_number: string, company_name?: ?string, address?: ?string, requester?: ?array}>  $checks
     * @return array<array-key, array>
     */
    public function validateMany(array $checks): array
    {
        $results = $open = $waiting = $read = [];

        foreach ($checks as $i => $check) {
            $countryCode = $this->viesCountryCode($check['country_code']);
            $payload = [
                'countryCode' => $countryCode,
                'vatNumber' => $this->cleanVatNumber($check['vat_number'], $countryCode),
            ] + $this->requesterPayload($check['requester'] ?? null);

            $results[$i] = $this->stored($payload);

            if (! $this->isCurrent($results[$i])) {
                $waiting[$i] = implode(' ', $payload);
                $open[$waiting[$i]] = $payload;
            }
        }

        $answers = $this->ask($open);

        foreach ($waiting as $i => $key) {
            // A number that is in the list twice is asked once; the second one finds what the first one stored.
            if (isset($read[$key]) && $this->isCurrent($stored = $this->stored($open[$key]))) {
                $results[$i] = $stored;

                continue;
            }

            $read[$key] = true;
            $results[$i] = $this->read($answers[$key], $open[$key], $results[$i]);
        }

        foreach ($checks as $i => $check) {
            $results[$i] = $this->withMatching($results[$i], $check['company_name'] ?? null, $check['address'] ?? null);
        }

        return $results;
    }

    /**
     * The stored result of a number: from the cache or, up to seven days old, from the database. An older one is
     * marked as the fallback, to be used only when VIES fails.
     */
    private function stored(array $payload): ?array
    {
        if (isset($payload['requesterNumber'])) {
            return null;
        }

        $cacheKey = $this->cacheKey($payload);

        if ($cached = Cache::get($cacheKey)) {
            return array_merge($cached, ['source' => 'cache']);
        }

        $dbResult = $this->getFromDatabase($payload['countryCode'], $payload['vatNumber']);

        if (! $dbResult || ! $this->isRecentValidation($dbResult)) {
            return $dbResult ? array_merge($dbResult, ['source' => 'database_fallback', 'warning' => 'VIES API unavailable']) : null;
        }

        Cache::put($cacheKey, $dbResult, self::CACHE_TTL);

        return array_merge($dbResult, ['source' => 'database']);
    }

    private function isCurrent(?array $stored): bool
    {
        return $stored !== null && $stored['source'] !== 'database_fallback';
    }

    private function cacheKey(array $payload): string
    {
        return "vat_validation_{$payload['countryCode']}_{$payload['vatNumber']}";
    }

    /**
     * Asks VIES for every number at once. VIES limits the requests it answers at a time, per member state and in
     * total, and refuses the others. That must not cost a number its answer, so a refused one is asked again, alone,
     * once the others are through. Not when its member state is down, and not after a request without an answer:
     * each one more could take another full timeout.
     *
     * @param  array<string, array<string, string>>  $payloads
     * @return array<string, Response|\Throwable>
     */
    private function ask(array $payloads): array
    {
        $deadline = microtime(true) + self::LIST_SECONDS;
        $answers = $this->send($payloads);

        if (count($payloads) < 2) {
            return $answers;
        }

        $isDown = fn (Response|\Throwable $answer) => $this->errorCode($answer) === 'MS_UNAVAILABLE';
        $down = array_column(array_intersect_key($payloads, array_filter($answers, $isDown)), 'countryCode');

        foreach ($payloads as $key => $payload) {
            if (! in_array($this->errorCode($answers[$key]), self::BUSY, true) || in_array($payload['countryCode'], $down, true)) {
                continue;
            }

            if (microtime(true) > $deadline) {
                break;
            }

            $answers[$key] = $this->send([$key => $payload])[$key];

            if ($answers[$key] instanceof \Throwable) {
                break;
            }

            if ($isDown($answers[$key])) {
                $down[] = $payload['countryCode'];
            }
        }

        return $answers;
    }

    /**
     * @param  array<string, array<string, string>>  $payloads
     * @return array<string, Response|\Throwable>
     */
    private function send(array $payloads): array
    {
        // Text that is not UTF-8 cannot be sent as JSON. In a pool that error would end the whole list, not one number.
        $broken = array_filter($payloads, fn (array $payload) => json_encode($payload) === false);
        $sendable = array_diff_key($payloads, $broken);

        $answers = $sendable === [] ? [] : Http::pool(function (Pool $pool) use ($sendable) {
            foreach ($sendable as $key => $payload) {
                $pool->as($key)->timeout(10)->acceptJson()->post(self::VIES_API_URL, $payload);
            }
        });

        return $answers + array_map(fn () => new \InvalidArgumentException('The VAT number is not UTF-8 text.'), $broken);
    }

    private function errorCode(Response|\Throwable $answer): mixed
    {
        return $answer instanceof Response ? $answer->json('errorWrappers.0.error') ?? 'HTTP_'.$answer->status() : null;
    }

    /**
     * Turns the answer of VIES into a result and stores it.
     */
    private function read(Response|\Throwable $response, array $payload, ?array $fallback): array
    {
        try {
            throw_if($response instanceof \Throwable, $response);

            $data = (array) $response->json();

            if ($response->successful() && ($data['actionSucceed'] ?? true) !== false && array_key_exists('valid', $data)) {
                $result = [
                    'valid' => (bool) $data['valid'],
                    'country_code' => $payload['countryCode'],
                    'vat_number' => $payload['vatNumber'],
                    'name' => $this->presentOrNull($data['name'] ?? null),
                    'address' => $this->presentOrNull($data['address'] ?? null),
                    'request_date' => $data['requestDate'] ?? now()->format('Y-m-d'),
                    'request_identifier' => $this->presentOrNull($data['requestIdentifier'] ?? null),
                ];

                $this->saveToDatabase($result);
                // A consultation number belongs to the requester who asked for it, so it never enters the shared cache.
                Cache::put($this->cacheKey($payload), array_merge($result, ['request_identifier' => null]), self::CACHE_TTL);

                return array_merge($result, ['source' => 'vies_api']);
            }

            return $this->failure((string) $this->errorCode($response), $fallback);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->failure('SERVICE_UNAVAILABLE', $fallback);
        }
    }

    /**
     * VIES answers most errors with HTTP 200 and "actionSucceed": false, so failures are never cached as an invalid number.
     * A stored result is only reused when the failure is on the VIES side rather than in the submitted number.
     */
    private function failure(string $code, ?array $fallback): array
    {
        $invalidInput = $code === 'INVALID_INPUT' || str_starts_with($code, 'VOW-ERR');

        if ($fallback && ! $invalidInput) {
            return $fallback;
        }

        return [
            'valid' => false,
            'error' => match (true) {
                $code === 'INVALID_REQUESTER_INFO' => 'VIES did not accept the requester VAT number.',
                $invalidInput => 'The VAT number format is not valid for this member state.',
                default => 'The VIES service is temporarily unavailable. Please try again shortly.',
            },
            'error_code' => $code,
            'source' => 'error',
        ];
    }

    /**
     * @param  array{country_code?: string, vat_number?: string}|null  $requester
     * @return array{}|array{requesterMemberStateCode: string, requesterNumber: string}
     */
    private function requesterPayload(?array $requester): array
    {
        $code = $this->viesCountryCode((string) ($requester['country_code'] ?? ''));
        $number = $this->cleanVatNumber((string) ($requester['vat_number'] ?? ''), $code);

        return $code !== '' && $number !== ''
            ? ['requesterMemberStateCode' => $code, 'requesterNumber' => $number]
            : [];
    }

    private function presentOrNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return in_array($value, [null, '', '---', 'N/A'], true) ? null : $value;
    }

    /**
     * VIES identifies Greece as EL even though its ISO 3166 code is GR.
     */
    public function viesCountryCode(string $countryCode): string
    {
        $countryCode = strtoupper(trim($countryCode));

        return $countryCode === 'GR' ? 'EL' : $countryCode;
    }

    private function withMatching(array $result, ?string $companyName, ?string $address): array
    {
        if (! ($result['valid'] ?? false) || (! $companyName && ! $address)) {
            return $result;
        }

        $result['name_match'] = $this->fuzzyMatch($companyName, $result['name'] ?? null);
        $result['address_match'] = $this->fuzzyMatch($address, $result['address'] ?? null);
        $result['confidence'] = $this->calculateConfidence($result);

        return $result;
    }

    /**
     * Normalise a VAT number and drop the member-state prefix only when it matches the country.
     */
    private function cleanVatNumber(string $vatNumber, string $countryCode): string
    {
        $cleaned = strtoupper((string) preg_replace('/[\s\-.]/', '', $vatNumber));
        $prefixes = $countryCode === 'EL' ? ['EL', 'GR'] : [$countryCode];

        foreach ($prefixes as $prefix) {
            if (str_starts_with($cleaned, $prefix) && strlen($cleaned) > strlen($prefix) + 1) {
                return substr($cleaned, strlen($prefix));
            }
        }

        return $cleaned;
    }

    /**
     * Fuzzy string matching with flexibility for Latin characters and case
     */
    private function fuzzyMatch(?string $input, ?string $reference): ?array
    {
        if (! $input || ! $reference) {
            return null;
        }

        // Normalize strings
        $normalizedInput = $this->normalizeString($input);
        $normalizedReference = $this->normalizeString($reference);

        // Calculate similarity
        similar_text($normalizedInput, $normalizedReference, $percent);

        // Calculate Levenshtein distance for additional accuracy
        $distance = levenshtein(
            substr($normalizedInput, 0, 255),
            substr($normalizedReference, 0, 255)
        );

        return [
            'input' => $input,
            'reference' => $reference,
            'similarity_percent' => round($percent, 2),
            'levenshtein_distance' => $distance,
            'is_match' => $percent >= 80, // 80% similarity threshold
            'is_close_match' => $percent >= 60 && $percent < 80,
        ];
    }

    /**
     * Normalize string for comparison - handle Latin chars, case, punctuation
     */
    private function normalizeString(string $str): string
    {
        // Convert to lowercase
        $str = mb_strtolower($str);

        // Replace Latin characters with ASCII equivalents
        $str = $this->removeDiacritics($str);

        // Remove punctuation except spaces
        $str = preg_replace('/[^\w\s]/', '', $str);

        // Normalize whitespace
        $str = preg_replace('/\s+/', ' ', $str);

        return trim($str);
    }

    /**
     * Remove diacritics from Latin characters
     */
    private function removeDiacritics(string $str): string
    {
        $replacements = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'ñ' => 'n', 'ç' => 'c', 'š' => 's', 'ž' => 'z',
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'ė' => 'e', 'į' => 'i', 'ų' => 'u', 'ū' => 'u', 'č' => 'c',
        ];

        return strtr($str, $replacements);
    }

    /**
     * Calculate overall confidence score
     */
    private function calculateConfidence(array $result): int
    {
        $score = 0;

        if ($result['valid']) {
            $score += 40; // Base score for valid VAT
        }

        if (isset($result['name_match']['is_match']) && $result['name_match']['is_match']) {
            $score += 30;
        } elseif (isset($result['name_match']['is_close_match']) && $result['name_match']['is_close_match']) {
            $score += 15;
        }

        if (isset($result['address_match']['is_match']) && $result['address_match']['is_match']) {
            $score += 30;
        } elseif (isset($result['address_match']['is_close_match']) && $result['address_match']['is_close_match']) {
            $score += 15;
        }

        return min(100, $score);
    }

    /**
     * Save validation result to database
     */
    private function saveToDatabase(array $result): void
    {
        VatValidationLog::create([
            'country_code' => $result['country_code'],
            'vat_number' => $result['vat_number'],
            'is_valid' => $result['valid'],
            'name' => $result['name'],
            'address' => $result['address'],
            'request_identifier' => $result['request_identifier'] ?? null,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        // Also save to cache table for faster lookups
        VatValidationCache::updateOrCreate(
            [
                'country_code' => $result['country_code'],
                'vat_number' => $result['vat_number'],
            ],
            [
                'is_valid' => $result['valid'],
                'name' => $result['name'],
                'address' => $result['address'],
                'last_checked_at' => now(),
            ]
        );
    }

    /**
     * Get validation from database
     */
    private function getFromDatabase(string $countryCode, string $vatNumber): ?array
    {
        $cached = VatValidationCache::where('country_code', $countryCode)
            ->where('vat_number', $vatNumber)
            ->first();

        if ($cached) {
            return [
                'valid' => $cached->is_valid,
                'country_code' => $cached->country_code,
                'vat_number' => $cached->vat_number,
                'name' => $cached->name,
                'address' => $cached->address,
                'last_checked_at' => $cached->last_checked_at,
            ];
        }

        return null;
    }

    /**
     * Check if validation is recent (within 7 days)
     */
    private function isRecentValidation(?array $result): bool
    {
        if (! $result || ! isset($result['last_checked_at'])) {
            return false;
        }

        return Carbon::parse($result['last_checked_at'])->greaterThan(now()->subDays(7));
    }
}
