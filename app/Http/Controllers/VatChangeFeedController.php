<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\VatRateChange;
use App\Support\Seo\SeoPolicy;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Machine-readable views of the VAT changes page: an Atom feed for readers and an iCalendar file for calendars.
 * Both are English, like the API and llms.txt, and link each change to its own page.
 */
class VatChangeFeedController extends Controller
{
    private const ATOM_ENTRIES = 50;

    private const CALENDAR_MONTHS_BACK = 24;

    private const CACHE_SECONDS = 900;

    public function atom(SeoPolicy $seo): Response
    {
        $base = $seo->canonicalHost();

        $xml = Cache::remember('vat_changes_atom_v2', self::CACHE_SECONDS, function () use ($base) {
            $changes = $this->changes()->limit(self::ATOM_ENTRIES)->get();
            $updated = $changes->max('updated_at') ?? now();

            $entries = $changes->map(fn (VatRateChange $change) => implode("\n", [
                '  <entry>',
                '    <title>'.$this->xml($this->title($change)).'</title>',
                '    <id>'.$this->xml($this->url($base, $change)).'</id>',
                '    <link rel="alternate" type="text/html" href="'.$this->xml($this->url($base, $change)).'"/>',
                '    <published>'.($change->created_at ?? $change->change_date)->toAtomString().'</published>',
                '    <updated>'.($change->updated_at ?? $change->change_date)->toAtomString().'</updated>',
                '    <summary>'.$this->xml($this->summary($change)).'</summary>',
                '  </entry>',
            ]))->implode("\n");

            return implode("\n", array_filter([
                '<?xml version="1.0" encoding="UTF-8"?>',
                '<feed xmlns="http://www.w3.org/2005/Atom" xml:lang="en">',
                '  <title>EU VAT rate changes</title>',
                '  <subtitle>Recorded and upcoming VAT rate changes in the 27 EU member states.</subtitle>',
                '  <id>'.$base.'/vat-changes</id>',
                '  <link rel="self" type="application/atom+xml" href="'.$base.'/vat-changes/feed.xml"/>',
                '  <link rel="alternate" type="text/html" href="'.$base.'/vat-changes"/>',
                '  <updated>'.$updated->toAtomString().'</updated>',
                '  <author><name>EU VAT Info</name><uri>'.$base.'/</uri></author>',
                $entries,
                '</feed>',
            ]))."\n";
        });

        return response($xml, 200, [
            'Content-Type' => 'application/atom+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.self::CACHE_SECONDS,
        ]);
    }

    public function calendar(SeoPolicy $seo): Response
    {
        $base = $seo->canonicalHost();
        $host = (string) parse_url($base, PHP_URL_HOST);

        $ics = Cache::remember('vat_changes_calendar_v2', self::CACHE_SECONDS, function () use ($base, $host) {
            $changes = $this->changes()
                ->whereDate('change_date', '>=', now()->subMonths(self::CALENDAR_MONTHS_BACK)->toDateString())
                ->get();

            $lines = [
                'BEGIN:VCALENDAR',
                'VERSION:2.0',
                'PRODID:-//EU VAT Info//VAT rate changes//EN',
                'CALSCALE:GREGORIAN',
                'METHOD:PUBLISH',
                'X-WR-CALNAME:EU VAT rate changes',
                'X-WR-CALDESC:'.$this->ics('Recorded and upcoming VAT rate changes in the 27 EU member states.'),
            ];

            foreach ($changes as $change) {
                $date = $change->change_date;

                array_push(
                    $lines,
                    'BEGIN:VEVENT',
                    'UID:vat-change-'.$change->country->slug.'-'.$change->rate_type.'-'.$date->toDateString().'@'.$host,
                    'DTSTAMP:'.($change->updated_at ?? $date)->utc()->format('Ymd\THis\Z'),
                    'DTSTART;VALUE=DATE:'.$date->format('Ymd'),
                    'DTEND;VALUE=DATE:'.$date->copy()->addDay()->format('Ymd'),
                    'SUMMARY:'.$this->ics($this->title($change, withDate: false)),
                    'DESCRIPTION:'.$this->ics($this->summary($change)),
                    'URL:'.$this->url($base, $change),
                    'TRANSP:TRANSPARENT',
                    'END:VEVENT',
                );
            }

            $lines[] = 'END:VCALENDAR';

            return implode("\r\n", array_map($this->fold(...), $lines))."\r\n";
        });

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="eu-vat-rate-changes.ics"',
            'Cache-Control' => 'public, max-age='.self::CACHE_SECONDS,
        ]);
    }

    /**
     * EU member changes, upcoming ones first.
     */
    private function changes(): Builder
    {
        return VatRateChange::query()
            ->with('country:id,name,slug,iso_code')
            ->whereHas('country', fn (Builder $query) => $query->where('is_eu_member', true))
            ->orderByDesc('change_date')
            ->orderBy('id');
    }

    private function title(VatRateChange $change, bool $withDate = true): string
    {
        $title = sprintf(
            '%s: %s %s%% to %s%%',
            $change->country->name,
            $this->subject($change),
            Country::formatRate($change->old_rate),
            Country::formatRate($change->new_rate),
        );

        return $withDate ? $title.', '.$change->change_date->format('j F Y') : $title;
    }

    private function summary(VatRateChange $change): string
    {
        $sentence = sprintf(
            '%s in %s %s from %s%% to %s%% on %s.',
            $change->category ? $this->subject($change) : 'The '.$this->subject($change),
            $change->country->name,
            $change->change_date->isFuture() ? 'changes' : 'changed',
            Country::formatRate($change->old_rate),
            Country::formatRate($change->new_rate),
            $change->change_date->format('j F Y'),
        );

        return (new Collection([$sentence, $change->editorialDescription(), $change->source_url ? 'Source: '.$change->source_url : null]))
            ->filter()
            ->implode(' ');
    }

    /**
     * What changes: the whole rate, or VAT on the goods or services that move to another rate.
     */
    private function subject(VatRateChange $change): string
    {
        return $change->category
            ? 'VAT on '.lcfirst($change->categoryLabel('en'))
            : mb_strtolower((string) trans('ui.rate_type.'.$change->rate_type, [], 'en')).' VAT rate';
    }

    private function url(string $base, VatRateChange $change): string
    {
        return $base.'/vat-changes/'.$change->country->slug.'/'.$change->rate_type.'/'.$change->change_date->toDateString();
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function ics(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $value);
    }

    /**
     * iCalendar lines are at most 75 octets; longer ones continue on a line that starts with a space.
     */
    private function fold(string $line): string
    {
        $folded = [];

        while (strlen($line) > 75) {
            $chunk = mb_strcut($line, 0, $folded === [] ? 75 : 74, 'UTF-8');
            $folded[] = $chunk;
            $line = substr($line, strlen($chunk));
        }

        $folded[] = $line;

        return implode("\r\n ", $folded);
    }
}
