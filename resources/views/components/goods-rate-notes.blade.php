@props(['rates', 'of'])

@use('App\Models\Country')

{{-- What the Commission writes about each rate, in its own English, or the tax authority where it is silent. Nothing is shown for a rate without a note. --}}
@if(collect($rates)->contains(fn (array $rate) => $rate['notes'] !== []))
    <details class="group -mt-3">
        <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 text-sm font-semibold text-action [&::-webkit-details-marker]:hidden">
            {{ __('ui.goods.covers') }}<span class="sr-only">: {{ $of }}</span>
            <x-ui.icon name="chevron-down" class="size-4 transition-transform group-open:rotate-180" />
        </summary>
        <dl class="max-w-[72ch] space-y-4 pb-4 text-sm leading-6">
            @foreach($rates as $rate)
                @if($rate['notes'] !== [])
                    <div>
                        <dt class="tabular font-semibold text-ink">{{ $rate['rate'] === 0.0 ? __('ui.goods.exempt') : Country::formatPercent($rate['rate']) }}</dt>
                        @foreach($rate['notes'] as $note)
                            <dd class="mt-1 break-words text-ink-muted" lang="en">
                                {{ implode(': ', array_filter([$note['heading'], $note['note']])) }}
                                @if($note['source'] !== config('services.tedb.page'))
                                    <a href="{{ $note['source'] }}" target="_blank" rel="noopener noreferrer" class="app-link">{{ parse_url($note['source'], PHP_URL_HOST) }}<x-ui.new-tab /></a>
                                @endif
                            </dd>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </dl>
    </details>
@endif
