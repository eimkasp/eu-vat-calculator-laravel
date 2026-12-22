@use('App\Models\Country')
@use('App\Support\Seo\SeoPolicy')
@use('App\Support\Vat\CrossBorderVat')
@use('App\Support\Vat\Money')

@php
    $canonical = app(SeoPolicy::class)->canonicalHost().locale_path('/cross-border-vat');
    $limitChoice = $this->limit;
    $limit = Money::format(CrossBorderVat::THRESHOLD, 'EUR', null, 0);
    $headline = fn (CrossBorderVat $case) => __('ui.cross.'.match ($case->outcome) {
        'charge' => 'charge',
        'customer' => 'no_vat',
        'import' => 'import',
        default => 'none',
    });
    $segments = [
        'customer' => ['consumer' => __('ui.cross.consumer'), 'business' => __('ui.cross.business')],
        'limit' => ['under' => __('ui.cross.up_to', ['limit' => $limit]), 'over' => __('ui.cross.over', ['limit' => $limit])],
    ];
    $sourceNames = [
        'eur-lex.europa.eu' => '2006/112/EC, Art. '.implode(', ', $answer->articles),
        'taxation-customs.ec.europa.eu' => __('ui.useful_links.eu_commission'),
        'vat-one-stop-shop.ec.europa.eu' => 'One Stop Shop (OSS)',
    ];
    // The Commission's page on the place of taxation comes first and is the one to keep.
    $sources = collect($answer->sources(app()->getLocale()))->reverse()->keyBy(fn (string $url) => $sourceNames[parse_url($url, PHP_URL_HOST)])->reverse();
    $customerCountry = $this->countries->get($to);
    $number = $answer->business && $customerCountry?->vies_available
        ? locale_path('/vat-number-validator/'.$customerCountry->slug)
        : null;
@endphp

@section('seo')
    <x-seo-meta :title="__('ui.cross.meta_title')" :description="__('ui.cross.meta_description')" :url="$canonical" :robots="request()->hasAny(['from', 'to', 'customer', 'sale', 'limit', 'amount']) ? 'noindex, follow' : null">
        <x-json-ld :data="[
            '@type' => 'WebApplication',
            '@id' => $canonical.'#app',
            'name' => __('ui.cross.title'),
            'description' => __('ui.cross.meta_description'),
            'url' => $canonical,
            'applicationCategory' => 'FinanceApplication',
            'operatingSystem' => 'Any',
            'inLanguage' => app()->getLocale(),
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header :title="__('ui.cross.title')" :breadcrumbs="[__('ui.cross.nav') => '']" />

    <div class="app-container space-y-10 py-8 sm:py-10">
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <form wire:submit.prevent class="app-surface space-y-6 p-5 sm:p-6" aria-label="{{ __('ui.cross.title') }}">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach(['from' => __('ui.cross.seller'), 'to' => __('ui.cross.customer')] as $field => $label)
                        <div>
                            <label for="sale-{{ $field }}" class="mb-1.5 block text-[0.8125rem] font-semibold text-ink-muted">{{ $label }}</label>
                            <select id="sale-{{ $field }}" wire:model.live="{{ $field }}" class="app-select">
                                @foreach($this->countries as $slug => $country)
                                    <option value="{{ $slug }}">{{ $country->display_name }}</option>
                                @endforeach
                                <option value="{{ CrossBorderVat::OUTSIDE }}">{{ __('ui.cross.outside') }}</option>
                            </select>
                        </div>
                    @endforeach
                </div>

                @foreach(['customer' => __('ui.cross.customer_type'), 'sale' => __('ui.cross.sale'), 'limit' => __('ui.cross.threshold')] as $field => $label)
                    @continue($field === 'limit' && ! $answer->dependsOnThreshold())

                    <div wire:key="field-{{ $field }}">
                        <p id="sale-{{ $field }}-label" class="mb-2 text-[0.8125rem] font-semibold text-ink-muted">{{ $label }}</p>
                        @if($field === 'sale')
                            <div role="radiogroup" aria-labelledby="sale-sale-label" @keydown.arrow-right.prevent="$rove($event)" @keydown.arrow-down.prevent="$rove($event)" @keydown.arrow-left.prevent="$rove($event)" @keydown.arrow-up.prevent="$rove($event)" class="flex flex-wrap gap-2">
                                @foreach(CrossBorderVat::SUPPLIES as $supply)
                                    <button
                                        type="button"
                                        role="radio"
                                        @click="$wire.set('sale', @js($supply))"
                                        aria-checked="{{ $sale === $supply ? 'true' : 'false' }}"
                                        :aria-checked="($wire.sale === @js($supply)).toString()"
                                        tabindex="{{ $sale === $supply ? '0' : '-1' }}"
                                        :tabindex="$wire.sale === @js($supply) ? 0 : -1"
                                        class="app-chip min-h-11 px-3.5"
                                        :class="$wire.sale === @js($supply) && 'app-chip-active'"
                                    >{{ __('ui.cross.'.$supply) }}</button>
                                @endforeach
                            </div>
                        @else
                            <div role="radiogroup" aria-labelledby="sale-{{ $field }}-label" @keydown.arrow-right.prevent="$rove($event)" @keydown.arrow-down.prevent="$rove($event)" @keydown.arrow-left.prevent="$rove($event)" @keydown.arrow-up.prevent="$rove($event)" class="app-segmented" data-position="{{ array_key_last($segments[$field]) === $this->$field ? 'end' : 'start' }}" :data-position="$wire.{{ $field }} === @js(array_key_last($segments[$field])) ? 'end' : 'start'">
                                <span class="app-segmented-thumb" aria-hidden="true"></span>
                                @foreach($segments[$field] as $value => $option)
                                    <button
                                        type="button"
                                        role="radio"
                                        @click="$wire.set(@js($field), @js($value))"
                                        aria-checked="{{ $this->$field === $value ? 'true' : 'false' }}"
                                        :aria-checked="($wire.{{ $field }} === @js($value)).toString()"
                                        tabindex="{{ $this->$field === $value ? '0' : '-1' }}"
                                        :tabindex="$wire.{{ $field }} === @js($value) ? 0 : -1"
                                        class="app-segment"
                                    >{{ $option }}</button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                <div wire:key="field-amount" @class(['hidden' => $answer->outcome !== 'charge'])>
                    <label for="sale-amount" class="mb-1.5 block text-[0.8125rem] font-semibold text-ink-muted">{{ __('ui.calculator.amount_excl_vat') }}</label>
                    <input id="sale-amount" type="text" inputmode="decimal" maxlength="20" autocomplete="off" wire:model.live.debounce.300ms="amount" class="app-field tabular max-w-48" @if($amountInvalid) aria-invalid="true" aria-describedby="sale-amount-error" @endif>
                    @if($amountInvalid)
                        <p id="sale-amount-error" class="mt-1.5 text-sm font-medium text-danger" role="alert">{{ __('ui.calculator.invalid_amount') }}</p>
                    @endif
                </div>
            </form>

            <section class="app-surface divide-y divide-line" aria-live="polite" aria-labelledby="sale-answer" data-case="{{ $answer->case }}">
                <div class="p-5 sm:p-6">
                    <h2 id="sale-answer" class="text-2xl font-semibold tracking-[-0.02em] text-ink">{{ $headline($answer) }}</h2>
                    @if($answer->country)
                        @if($answer->outcome === 'customer')
                            <p class="mt-3 text-base text-ink-muted">{{ __('ui.cross.declares') }}</p>
                        @endif
                        <p class="{{ $answer->outcome === 'customer' ? 'mt-1' : 'mt-3' }} flex flex-wrap items-center gap-x-3 gap-y-1 text-lg font-semibold text-ink">
                            <x-ui.flag :iso="$answer->country->iso_code" class="h-5" />
                            <span>{{ $answer->country->display_name }}</span>
                            <span class="tabular text-action-deep">{{ Country::formatPercent($answer->rate()) }}</span>
                        </p>
                    @endif
                    <p class="mt-4 max-w-[62ch] text-base leading-7 text-ink-muted">{{ $answer->reason() }}</p>
                    @if($answer->hasServiceExceptions())
                        <p class="mt-2 max-w-[62ch] text-sm leading-6 text-ink-muted">{{ __('ui.cross.exceptions') }}</p>
                    @endif
                </div>

                @if($calculation)
                    <dl class="divide-y divide-line text-sm">
                        @foreach([
                            [__('ui.shared_calc.vat_amount'), $calculation->vat, 'text-action-deep'],
                            [__('ui.shared_calc.total_incl_vat'), $calculation->gross, 'text-ink'],
                        ] as [$label, $value, $tone])
                            <div class="flex items-center justify-between gap-4 px-5 py-3 sm:px-6">
                                <dt class="text-ink-muted">{{ $label }}</dt>
                                <dd class="tabular font-semibold {{ $tone }}">{{ Money::format($value, $answer->seller?->currencyCode() ?? 'EUR') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if($answer->invoiceWording())
                    <div class="p-5 sm:p-6">
                        <h3 class="text-sm font-semibold text-ink">{{ __('ui.cross.invoice') }}</h3>
                        <ul class="mt-2 space-y-1.5">
                            @foreach($answer->invoiceWording() as $language => $wording)
                                <li class="flex flex-wrap items-baseline justify-between gap-x-4 text-base text-ink">
                                    <span @if($language) lang="{{ $language }}" @endif>{{ $wording }}</span>
                                    @if($language)
                                        <span class="text-sm text-ink-muted">{{ \Locale::getDisplayLanguage($language, app()->getLocale()) }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if($answer->needsVatNumbers())
                            <p class="mt-3 max-w-[62ch] text-base leading-7 text-ink-muted">{{ __('ui.cross.numbers') }}</p>
                        @endif
                    </div>
                @endif

                @if($number || $answer->country)
                    <ul class="space-y-2 p-5 text-sm sm:p-6">
                        @if($number)
                            <li><a href="{{ $number }}" class="app-link">{{ __('ui.vies_page.country_h1', ['country' => $customerCountry->display_name]) }}</a></li>
                        @endif
                        @if(in_array($answer->scheme, ['union', 'non_union'], true))
                            <li><a href="{{ locale_path('/oss-vat-return') }}" class="app-link">{{ __('ui.oss.title') }}</a></li>
                        @endif
                        @if($answer->country)
                            <li><a href="{{ locale_path('/vat-rates/'.$answer->country->slug) }}" class="app-link">{{ __('ui.goods.country_title', ['country' => $answer->country->display_name]) }}</a></li>
                        @endif
                    </ul>
                @endif
            </section>
        </div>

        <section aria-labelledby="sale-cases">
            <h2 id="sale-cases" class="text-lg font-semibold text-ink">
                {{ $this->countries->get($from)?->display_name ?? __('ui.cross.outside') }}
                <span aria-hidden="true">→</span>
                {{ $customerCountry?->display_name ?? __('ui.cross.outside') }}
            </h2>
            <div class="app-surface relative mt-4 overflow-x-auto" tabindex="0" role="group" aria-labelledby="sale-cases">
                <table class="app-table">
                    <thead>
                        <tr>
                            <th scope="col" class="pl-5 sm:pl-6">{{ __('ui.cross.sale') }}</th>
                            <th scope="col">{{ __('ui.cross.consumer') }}</th>
                            <th scope="col" class="pr-5 sm:pr-6">{{ __('ui.cross.business') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(CrossBorderVat::SUPPLIES as $supply)
                            <tr>
                                <th scope="row" class="pl-5 font-medium text-ink sm:pl-6">{{ __('ui.cross.'.$supply) }}</th>
                                @foreach(['consumer', 'business'] as $type)
                                    @php($case = $this->answer($type, $supply))
                                    <td @class(['pr-5 sm:pr-6' => $type === 'business', 'bg-action-soft' => $type === $customer && $supply === $sale])>
                                        <a href="{{ locale_path('/cross-border-vat').'?'.http_build_query(['from' => $from, 'to' => $to, 'customer' => $type, 'sale' => $supply, 'limit' => $limitChoice]) }}" rel="nofollow" wire:click.prevent="choose('{{ $type }}', '{{ $supply }}')" class="app-link" @if($type === $customer && $supply === $sale) aria-current="true" @endif>{{ $case->outcome === 'customer' ? __('ui.cross.declares') : $headline($case) }}</a>
                                        @if($case->country && $case->outcome !== 'customer')
                                            <span class="block text-sm text-ink-muted">{{ $case->country->display_name }} <span class="tabular">{{ Country::formatPercent($case->rate()) }}</span></span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="max-w-[72ch] space-y-3 text-sm leading-6 text-ink-muted">
            <p>{{ __('ui.cross.limits') }}</p>
            @if($sources->isNotEmpty())
                <p class="flex flex-wrap gap-x-4 gap-y-1">
                    @foreach($sources as $name => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="app-link">{{ $name }}<x-ui.new-tab /></a>
                    @endforeach
                </p>
            @endif
        </section>
    </div>
</div>
