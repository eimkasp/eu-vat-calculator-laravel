<?php

namespace App\Services\Tedb;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/**
 * Reads VAT rates from the European Commission's Taxes in Europe Database (TEDB). The service is public, needs no
 * key and answers for one date at a time: https://ec.europa.eu/taxation_customs/tedb/ws/VatRetrievalService.wsdl
 */
class TedbClient
{
    private const SERVICE = 'urn:ec.europa.eu:taxud:tedb:services:v1:IVatRetrievalService';

    private const TYPES = self::SERVICE.':types';

    private const ACTION = 'urn:ec.europa.eu:taxud:tedb:services:v1:VatRetrievalService/RetrieveVatRates';

    private const RATE_TYPES = [
        'DEFAULT' => 'standard',
        'REDUCED_RATE' => 'reduced',
        'SUPER_REDUCED_RATE' => 'super_reduced',
        'PARKING_RATE' => 'parking',
        'EXEMPTED' => 'exempt',
    ];

    /**
     * @param  list<string>  $countries  ISO codes; Greece may be GR or EL
     * @return Collection<int, TedbRate>
     *
     * @throws TedbUnavailable
     */
    public function rates(array $countries, CarbonInterface $on): Collection
    {
        try {
            $response = Http::timeout((int) config('services.tedb.timeout', 60))
                ->retry(3, 2000, throw: false)
                ->withHeaders(['SOAPAction' => '"'.self::ACTION.'"'])
                ->withBody($this->envelope($countries, $on), 'text/xml; charset=utf-8')
                ->post((string) config('services.tedb.endpoint'));
        } catch (ConnectionException $exception) {
            throw new TedbUnavailable('The Commission\'s rates service did not answer: '.$exception->getMessage(), previous: $exception);
        }

        if (! $response->successful()) {
            throw new TedbUnavailable('The Commission\'s rates service answered with HTTP '.$response->status().'.');
        }

        return $this->parse($response->body());
    }

    /**
     * @return Collection<int, TedbRate>
     *
     * @throws TedbUnavailable
     */
    public function parse(string $xml): Collection
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw new TedbUnavailable('The Commission\'s rates service did not answer with XML.');
        }

        $document->registerXPathNamespace('t', self::TYPES);
        $rows = $document->xpath('//t:vatRateResults') ?: [];

        if ($rows === []) {
            throw new TedbUnavailable('The Commission\'s rates service returned no rates.');
        }

        return collect($rows)->map(function (SimpleXMLElement $row) {
            $row = $row->children(self::TYPES);
            $country = strtoupper((string) $row->memberState);
            $value = (string) $row->rate->value;

            return new TedbRate(
                country: $country === 'EL' ? 'GR' : $country,
                type: self::RATE_TYPES[(string) $row->rate->type] ?? 'other',
                rate: is_numeric($value) ? (float) $value : null,
                category: $this->text($row->category->identifier),
                categoryDescription: $this->text($row->category->description),
                comment: $this->text($row->comment),
                recordedOn: preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $row->situationOn, $date) ? $date[0] : null,
                cnCodes: $this->codes($row->cnCodes),
                cpaCodes: $this->codes($row->cpaCodes),
            );
        });
    }

    /**
     * @param  list<string>  $countries
     */
    private function envelope(array $countries, CarbonInterface $on): string
    {
        $codes = implode('', array_map(
            fn (string $code) => '<t:isoCode>'.e($code === 'GR' ? 'EL' : $code).'</t:isoCode>',
            array_map('strtoupper', $countries),
        ));

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/" xmlns:v="'.self::SERVICE.'" xmlns:t="'.self::TYPES.'">'
            .'<s:Body><v:retrieveVatRatesReqMsg>'
            .'<t:memberStates>'.$codes.'</t:memberStates>'
            .'<t:situationOn>'.$on->toDateString().'</t:situationOn>'
            .'</v:retrieveVatRatesReqMsg></s:Body></s:Envelope>';
    }

    private function text(?SimpleXMLElement $node): ?string
    {
        $text = trim((string) $node);

        return $text === '' ? null : $text;
    }

    /**
     * @return list<string>
     */
    private function codes(?SimpleXMLElement $codes): array
    {
        $values = [];

        foreach ($codes?->code ?? [] as $code) {
            $values[] = trim((string) $code->value);
        }

        return array_values(array_filter($values, fn (string $value) => $value !== ''));
    }
}
