@use('App\Models\Country')
@use('App\Support\Seo\SeoPolicy')
@use('App\Support\Vat\OssReturn')

@php
    $canonical = app(SeoPolicy::class)->canonicalHost().locale_path('/oss-vat-return');
    $ecb = 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html';
    $labelClass = 'mb-1.5 block text-[0.8125rem] font-semibold text-ink-muted';
    $columns = [
        'country' => __('ui.calculator.country_label'),
        'amount' => __('ui.calculator.amount'),
        'date' => __('ui.oss.date'),
        'rate' => __('ui.calculator.vat_rate'),
        'currency' => __('ui.stats.currency'),
    ];
    $types = ['standard' => __('ui.rate_type.standard'), 'reduced' => __('ui.rate_type.reduced')];
    $config = [
        'countries' => $countries,
        'quarters' => $quarters,
        'locale' => app()->getLocale(),
        'texts' => [
            'percent' => Country::formatPercent(1),
            'tooLong' => __('ui.oss.too_long', ['limit' => Country::formatNumber(50000, 0)]),
            'unreadable' => __('ui.oss.unreadable'),
            'types' => $types,
            'titles' => ['ISO', $columns['country'], __('ui.calculator.rate_label'), $columns['rate'].' (%)', __('ui.oss.taxable').' (EUR)', __('ui.shared_calc.vat_amount').' (EUR)'],
            'total' => __('ui.oss.total'),
        ],
    ];
@endphp

@section('seo')
    <x-seo-meta :title="__('ui.oss.meta_title')" :description="__('ui.oss.meta_description')" :url="$canonical">
        <x-json-ld :data="[
            '@type' => 'WebApplication',
            '@id' => $canonical.'#app',
            'name' => __('ui.oss.title'),
            'description' => __('ui.oss.meta_description'),
            'url' => $canonical,
            'applicationCategory' => 'FinanceApplication',
            'operatingSystem' => 'Any',
            'inLanguage' => app()->getLocale(),
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header :title="__('ui.oss.title')" :breadcrumbs="[__('ui.oss.nav') => '']" />

    <div class="app-container space-y-10 py-8 sm:py-10">
        <div wire:ignore x-data="ossReturn(@js($config))" class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <form @submit.prevent class="app-surface divide-y divide-line" aria-label="{{ __('ui.oss.title') }}">
                <div class="p-5 sm:p-6" @dragover.prevent @drop.prevent="openFile($event.dataTransfer.files[0])">
                    <label for="oss-sales" class="{{ $labelClass }}">{{ __('ui.oss.sales') }}</label>
                    <textarea
                        id="oss-sales"
                        x-ref="sales"
                        x-show="!fileName"
                        x-model="text"
                        @input.debounce.400ms="read(text)"
                        rows="7"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="FR;2026-10-03;49.90&#10;ES;2026-10-04;120.00"
                        class="app-field h-auto min-h-44 py-3 font-mono text-base leading-7"
                        :aria-invalid="Boolean(error).toString()"
                        aria-describedby="oss-error oss-private"
                    ></textarea>
                    <p x-show="fileName" x-cloak class="flex min-h-11 items-center gap-2 text-base font-medium text-ink">
                        <x-ui.icon name="file-text" class="size-4 shrink-0 text-ink-muted" />
                        <span class="min-w-0 truncate" x-text="fileName"></span>
                    </p>
                    <p id="oss-error" role="alert" class="mt-2 text-sm font-medium text-danger empty:hidden" x-text="error"></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="app-button-secondary" @click="$refs.file.click()"><x-ui.icon name="file-text" class="size-4" />{{ __('ui.oss.file') }}</button>
                        <input type="file" x-ref="file" accept=".csv,.tsv,.txt,text/csv,text/plain" class="hidden" tabindex="-1" aria-hidden="true" @change="openFile($event.target.files[0]); $event.target.value = ''">
                        <button type="button" class="app-button-ghost" x-show="!table && !text" @click="showExample()">{{ __('ui.oss.example') }}</button>
                        <button type="button" class="app-button-ghost" x-show="table || text" x-cloak @click="clear()">{{ __('ui.oss.clear') }}</button>
                    </div>
                    <p id="oss-private" class="mt-3 flex items-center gap-2 text-sm text-ink-muted"><x-ui.icon name="lock" class="size-4 shrink-0" />{{ __('ui.oss.private') }}</p>
                </div>

                <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                    <div>
                        <label for="oss-home" class="{{ $labelClass }}">{{ __('ui.oss.home') }}</label>
                        <select id="oss-home" x-model="home" @change="update()" class="app-select">
                            <option value="">{{ __('ui.oss.choose_home') }}</option>
                            @foreach($countries as $iso => $country)
                                <option value="{{ $iso }}">{{ $country['name'] }}</option>
                            @endforeach
                            <option value="non-eu">{{ __('ui.oss.outside') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="oss-quarter" class="{{ $labelClass }}">{{ __('ui.oss.quarter') }}</label>
                        <select id="oss-quarter" x-model="quarterId" @change="quarterChosen = true; update()" class="app-select">
                            @foreach($quarters as $index => $quarter)
                                <option value="{{ $quarter['id'] }}" @selected($index === 1)>{{ $quarter['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <p id="oss-mode" class="mb-2 text-[0.8125rem] font-semibold text-ink-muted">{{ __('ui.calculator.amount') }}</p>
                        <div role="radiogroup" aria-labelledby="oss-mode" @keydown.arrow-right.prevent="$rove($event)" @keydown.arrow-down.prevent="$rove($event)" @keydown.arrow-left.prevent="$rove($event)" @keydown.arrow-up.prevent="$rove($event)" class="app-segmented" data-position="start" :data-position="mode === 'exclude' ? 'end' : 'start'">
                            <span class="app-segmented-thumb" aria-hidden="true"></span>
                            @foreach(['include' => __('ui.calculator.includes_vat'), 'exclude' => __('ui.calculator.excludes_vat')] as $value => $option)
                                <button
                                    type="button"
                                    role="radio"
                                    @click="mode = @js($value); update()"
                                    aria-checked="{{ $value === 'include' ? 'true' : 'false' }}"
                                    :aria-checked="(mode === @js($value)).toString()"
                                    tabindex="{{ $value === 'include' ? '0' : '-1' }}"
                                    :tabindex="mode === @js($value) ? 0 : -1"
                                    class="app-segment"
                                >{{ $option }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <template x-if="table">
                    <fieldset class="p-5 sm:p-6">
                        <legend class="float-left mb-4 w-full text-sm font-semibold text-ink">{{ __('ui.oss.columns') }}</legend>
                        <div class="clear-both grid grid-cols-2 gap-4 sm:grid-cols-3">
                            @foreach($columns as $column => $label)
                                <div>
                                    <label for="oss-column-{{ $column }}" class="{{ $labelClass }}">{{ $label }}</label>
                                    <select id="oss-column-{{ $column }}" x-model.number="table.columns.{{ $column }}" @change="columnChanged(@js($column))" class="app-select">
                                        <option value="-1">{{ __('ui.compare.none') }}</option>
                                        <template x-for="(title, index) in table.titles" :key="index">
                                            <option :value="index" :selected="table.columns.{{ $column }} === index" x-text="title || `${index + 1}: ${table.rows[0]?.cells[index] ?? ''}`"></option>
                                        </template>
                                    </select>
                                </div>
                            @endforeach
                            <div x-show="table.columns.currency < 0">
                                <label for="oss-currency" class="{{ $labelClass }}">{{ __('ui.oss.all_in') }}</label>
                                <select id="oss-currency" x-model="currency" @change="update()" class="app-select">
                                    @foreach(['EUR', 'CZK', 'DKK', 'HUF', 'PLN', 'RON', 'SEK', 'BGN', 'GBP', 'CHF', 'NOK', 'USD'] as $code)
                                        <option value="{{ $code }}">{{ $code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div x-show="orderUnclear">
                                <label for="oss-order" class="{{ $labelClass }}">{{ __('ui.oss.date_order') }}</label>
                                <select id="oss-order" x-model="order" @change="pickQuarter(); update()" class="app-select">
                                    <option value="dmy">{{ __('ui.oss.day_first') }}</option>
                                    <option value="mdy">{{ __('ui.oss.month_first') }}</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                </template>

                <template x-if="result?.currencies.length">
                    <fieldset class="p-5 sm:p-6">
                        <legend class="float-left mb-4 w-full text-sm font-semibold text-ink">
                            <span x-text="@js(__('ui.oss.exchange')).replace(':date', quarter.last_day)"></span>
                        </legend>
                        <div class="clear-both space-y-3">
                            <template x-for="code in result.currencies" :key="code">
                                <label class="flex items-center gap-3 text-base text-ink">
                                    <span class="tabular whitespace-nowrap">1 EUR =</span>
                                    <input type="text" inputmode="decimal" maxlength="14" autocomplete="off" x-model="exchange[code]" @input.debounce.300ms="update()" class="app-field tabular max-w-36">
                                    <span x-text="code"></span>
                                </label>
                            </template>
                            <p class="text-sm"><a href="{{ $ecb }}" target="_blank" rel="noopener" class="app-link">{{ __('ui.oss.ecb') }}<x-ui.new-tab /></a></p>
                        </div>
                    </fieldset>
                </template>
            </form>

            <div class="space-y-6">
                <section x-show="table" x-cloak class="app-surface divide-y divide-line" aria-live="polite" aria-labelledby="oss-result" data-oss-result>
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 p-5 sm:p-6">
                        <h2 id="oss-result" class="text-2xl font-semibold tracking-[-0.02em] text-ink" x-text="quarter.label">{{ $quarters[1]['label'] }}</h2>
                        <p class="text-base text-ink-muted" x-text="@js(__('ui.oss.due')).replace(':date', quarter.due_day)">{{ __('ui.oss.due', ['date' => $quarters[1]['due_day']]) }}</p>
                    </div>
                    <template x-if="table && !home">
                        <p class="p-5 text-base font-medium text-ink sm:p-6"><label for="oss-home" class="app-link cursor-pointer">{{ __('ui.oss.choose_home') }}</label></p>
                    </template>
                    <template x-if="result && result.rows.length">
                        <div>
                            <div class="relative overflow-x-auto" tabindex="0" role="group" aria-labelledby="oss-result">
                            <table class="app-table" data-oss-rows>
                                <thead>
                                    <tr>
                                        <th scope="col" class="pl-4 sm:pl-6">{{ __('ui.calculator.country_label') }}</th>
                                        <th scope="col" class="text-right">{{ __('ui.calculator.rate_label') }}</th>
                                        <th scope="col" class="text-right">{{ __('ui.oss.taxable') }}</th>
                                        <th scope="col" class="pr-4 text-right sm:pr-6">{{ __('ui.calculator.vat_short') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in result.rows" :key="row.country + row.rate">
                                        <tr>
                                            <th scope="row" class="pl-4 font-medium text-ink sm:pl-6">
                                                <span class="flex items-center gap-2.5">
                                                    <img :src="`/images/flags/${row.country.toLowerCase()}.svg`" alt="" width="20" height="15" class="hidden h-3.5 w-auto rounded-xs sm:block">
                                                    <span x-text="country(row.country).name"></span>
                                                </span>
                                            </th>
                                            <td class="tabular text-right" x-text="percent(row.rate)"></td>
                                            <td class="tabular text-right" x-text="money(row.net)"></td>
                                            <td class="tabular pr-4 text-right font-semibold text-ink sm:pr-6" x-text="money(row.vat)"></td>
                                        </tr>
                                    </template>
                                    <tr>
                                        <th scope="row" colspan="2" class="pl-4 font-semibold text-ink sm:pl-6">{{ __('ui.oss.total') }}</th>
                                        <td class="tabular text-right font-semibold text-ink" x-text="money(result.net)"></td>
                                        <td class="tabular pr-4 text-right font-semibold text-action-deep sm:pr-6" x-text="money(result.vat)" data-oss-vat></td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                            <div class="border-t border-line p-5 sm:p-6">
                                <button type="button" class="app-button-primary" @click="download()"><x-ui.icon name="download" class="size-4" />{{ __('ui.vies_page.bulk_download') }}</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="result && result.left_out.length">
                        <div class="p-5 sm:p-6" data-oss-left-out>
                            <h3 class="flex items-center gap-2 text-sm font-semibold text-ink"><x-ui.icon name="alert-triangle" class="size-4 text-warning" />{{ __('ui.oss.left_out') }}</h3>
                            <dl class="mt-3 space-y-2 text-sm">
                                <template x-for="group in result.left_out" :key="group.reason">
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                        <dt class="text-ink"><span x-text="@js(__('ui.oss.reasons'))[group.reason]"></span> (<span class="tabular" x-text="group.sales.length"></span>)</dt>
                                        <dd class="tabular text-ink-muted" x-text="@js(__('ui.oss.lines')).replace(':lines', lines(group.sales))"></dd>
                                    </div>
                                </template>
                            </dl>
                        </div>
                    </template>
                </section>

                <section class="app-surface" aria-labelledby="oss-deadlines">
                    <h2 id="oss-deadlines" class="px-5 py-4 text-lg font-semibold text-ink sm:px-6">{{ __('ui.oss.deadlines') }}</h2>
                    <div class="border-t border-line">
                        <table class="app-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="pl-5 sm:pl-6">{{ __('ui.oss.quarter') }}</th>
                                    <th scope="col" class="pr-5 sm:pr-6">{{ __('ui.oss.due_by') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach(array_slice($quarters, 0, 4) as $quarter)
                                    <tr>
                                        <th scope="row" class="pl-5 font-medium text-ink sm:pl-6">{{ $quarter['label'] }}<span class="block text-sm font-normal text-ink-muted">{{ $quarter['period'] }}</span></th>
                                        <td class="tabular pr-5 sm:pr-6">{{ $quarter['due_day'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>

        <section aria-labelledby="oss-rules">
            <h2 id="oss-rules" class="text-lg font-semibold text-ink">{{ __('ui.oss.rules') }}</h2>
            <ul class="mt-4 max-w-[62ch] list-disc space-y-2 pl-5 text-base leading-7 text-ink-muted">
                @foreach(['weekend', 'nil', 'euro', 'corrections'] as $rule)
                    <li>{{ __('ui.oss.rule_'.$rule) }}</li>
                @endforeach
            </ul>
            <p class="mt-4 max-w-[68ch] text-sm leading-6 text-ink-muted">{{ __('ui.oss.limits') }}</p>
            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <a href="{{ str_replace('/EN/', '/'.strtoupper(app()->getLocale()).'/', OssReturn::SOURCES[0]) }}" target="_blank" rel="noopener" class="app-link">2006/112/EC, Art. 369f–369h<x-ui.new-tab /></a>
                <a href="{{ OssReturn::SOURCES[1] }}" target="_blank" rel="noopener" class="app-link">{{ __('ui.useful_links.eu_commission') }}<x-ui.new-tab /></a>
            </p>
        </section>
    </div>
</div>
