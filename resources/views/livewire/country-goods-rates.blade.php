@use('App\Models\Country')
@use('App\Support\Seo\SeoPolicy')
@use('App\Support\Vat\GoodsCategories')

@php
    $host = app(SeoPolicy::class)->canonicalHost();
    $canonical = $host.locale_path('/vat-rates/'.$country->slug);
    $name = $country->display_name;
    $standard = Country::formatPercent($country->standard_rate);
    $title = __('ui.goods.country_title', ['country' => $name]);
    $description = __('ui.goods.country_desc', ['country' => $name, 'rate' => $standard]);
@endphp

@section('seo')
    <x-seo-meta :title="$title" :description="$description" :url="$canonical">
        <x-json-ld :data="[
            '@type' => 'WebPage',
            '@id' => $canonical.'#webpage',
            'name' => $title,
            'url' => $canonical,
            'inLanguage' => app()->getLocale(),
            'dateModified' => $dates['updated_at']->toIso8601String(),
            'isBasedOn' => config('services.tedb.page'),
            'about' => ['@type' => 'Country', 'name' => $name, 'identifier' => $country->iso_code],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header :title="$title" :breadcrumbs="[__('ui.goods.title') => locale_path('/vat-rates/categories'), $name => '']" />

    <div class="app-container space-y-6 py-8 sm:py-10">
        <x-rate-freshness :updated="$dates['updated_at']" :checked="$dates['verified_at']" />

        <section class="app-surface overflow-hidden" aria-label="{{ $title }}">
            <table class="app-table">
                <thead>
                    <tr>
                        <th scope="col" class="pl-5 sm:pl-6">{{ __('ui.goods.category') }}</th>
                        <th scope="col" class="pr-5 text-right sm:pr-6">{{ __('ui.top_calc.rate') }}</th>
                    </tr>
                </thead>
                @foreach($listed as $slug => $rates)
                    @php($hasNotes = $rates->contains(fn (array $rate) => $rate['notes'] !== []))
                    <tbody id="{{ $slug }}" class="scroll-mt-24 target:bg-surface-subtle">
                        <tr>
                            <th scope="row" class="pl-5 text-left font-semibold text-ink sm:pl-6">
                                @if($comparable->contains($slug))
                                    <a class="flex min-h-8 items-center hover:text-action" href="{{ locale_path('/vat-rates/categories/'.$slug) }}">{{ GoodsCategories::name($slug) }}</a>
                                @else
                                    {{ GoodsCategories::name($slug) }}
                                @endif
                            </th>
                            <td class="pr-5 text-right sm:pr-6"><x-goods-rate-values :rates="$rates" /></td>
                        </tr>
                        @if($hasNotes)
                            <tr>
                                <td colspan="2" class="border-t-0 px-5 pt-0 pb-1 sm:px-6"><x-goods-rate-notes :rates="$rates" :of="GoodsCategories::name($slug)" /></td>
                            </tr>
                        @endif
                    </tbody>
                @endforeach
                <tbody>
                    @foreach($unspecified as $option)
                        <tr>
                            <th scope="row" class="pl-5 text-left text-ink-muted sm:pl-6">{{ __('ui.goods.unspecified') }}</th>
                            <td class="tabular pr-5 text-right font-bold text-ink sm:pr-6">{{ Country::formatPercent($option['rate']) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row" class="pl-5 text-left font-semibold text-ink sm:pl-6">{{ __('ui.goods.the_rest') }}</th>
                        <td class="tabular pr-5 text-right font-bold text-ink sm:pr-6">{{ $standard }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <p class="app-note">
            <x-ui.icon name="info" class="mt-1 size-4 text-action" />
            <span>{{ __('ui.goods.disclaimer') }}</span>
        </p>

        <div class="flex flex-wrap gap-2.5">
            <a href="{{ locale_path('/vat-calculator/'.$country->slug) }}" class="app-button-primary">
                <x-ui.icon name="calculator" class="size-4" />
                {{ __('ui.nav.vat_calculator') }}
            </a>
            @if($country->hasVatHistory())
                <a href="{{ locale_path('/vat-rates/'.$country->slug.'/history') }}" class="app-button-secondary">
                    <x-ui.icon name="history" class="size-4" />
                    {{ __('ui.country_page.rate_history_link') }}
                </a>
            @endif
        </div>

        <nav aria-label="{{ __('ui.goods.countries') }}">
            <x-goods-country-links :countries="$countries->reject(fn ($other) => $other->is($country))" />
        </nav>
    </div>
</div>
