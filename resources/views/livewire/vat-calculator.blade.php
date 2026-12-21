@use('App\Models\Country')

@if($isCountryPage)
    @php
        $rateLabel = Country::formatRate($country->standard_rate);
        $calcMetaTitle = __('ui.calculator.meta_title_country', ['country' => $country->display_name, 'rate' => $rateLabel]);
        // A long local country name (Обединеното кралство) can push the title past 60 characters: drop the rate then.
        if (mb_strlen(\App\Support\Seo\MetaTitle::fit($calcMetaTitle, [__('ui.site_name')])) > 60) {
            $calcMetaTitle = __('ui.calculator.country_heading', ['country' => $country->display_name]);
        }
        $calcMetaDesc = __('ui.calculator.meta_desc_country', ['country' => $country->display_name, 'rate' => $rateLabel]);
        $calcCanonical = app(\App\Support\Seo\SeoPolicy::class)->localizedUrl('/vat-calculator/'.$country->slug, app()->getLocale());
        $faqs = \App\Support\Vat\CountryFaq::for($country);
    @endphp
    @section('seo')
        <x-seo-meta :title="$calcMetaTitle" :description="$calcMetaDesc" :url="$calcCanonical" :image="app(\App\Support\Seo\CountryOgImage::class)->url($country)" :image-alt="app(\App\Support\Seo\CountryOgImage::class)->alt($country)">
            <x-json-ld :data="[
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('ui.calculator.schema_breadcrumb_home'), 'item' => url(locale_path('/'))],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('ui.calculator.schema_breadcrumb_calculator'), 'item' => url(locale_path('/vat-calculator'))],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $country->display_name, 'item' => $calcCanonical],
                ],
            ]" />
            <x-json-ld :data="[
                '@type' => 'WebPage',
                '@id' => $calcCanonical.'#webpage',
                'name' => __('ui.calculator.schema_page_name', ['country' => $country->display_name]),
                'description' => __('ui.calculator.schema_page_desc', ['country' => $country->display_name, 'rate' => $rateLabel]),
                'url' => $calcCanonical,
                'inLanguage' => app()->getLocale(),
                'dateModified' => $country->updated_at?->toIso8601String(),
                'isPartOf' => ['@type' => 'WebSite', '@id' => rtrim((string) config('seo.canonical_url'), '/').'/#website', 'name' => 'EU VAT Info', 'url' => rtrim((string) config('seo.canonical_url'), '/').'/'],
                'mainEntity' => [
                    '@type' => 'WebApplication',
                    '@id' => $calcCanonical.'#calculator',
                    'name' => __('ui.calculator.schema_app_name', ['country' => $country->display_name]),
                    'applicationCategory' => 'FinanceApplication',
                    'operatingSystem' => 'All',
                    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => $country->currencyCode()],
                    'featureList' => 'VAT calculation, Add VAT, Remove VAT, Multiple rate types',
                    'about' => ['@type' => 'Country', 'name' => $country->display_name],
                ],
            ]" />
            <x-json-ld :data="[
                '@type' => 'FAQPage',
                'mainEntity' => collect($faqs)->map(fn (array $faq) => [
                    '@type' => 'Question',
                    'name' => $faq['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                ])->all(),
            ]" />
        </x-seo-meta>
    @endsection
@else
    @section('seo')
        <x-seo-meta :title="__('ui.calculator.meta_title_generic')" :description="__('ui.calculator.meta_desc_generic')">
            <x-json-ld :data="[
                '@type' => 'WebApplication',
                'name' => __('ui.sitemap.calculator'),
                'description' => __('ui.calculator.meta_desc_generic'),
                'url' => url(locale_path('/vat-calculator')),
                'applicationCategory' => 'FinanceApplication',
                'operatingSystem' => 'All',
                'inLanguage' => app()->getLocale(),
                'isAccessibleForFree' => true,
                'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'],
                'publisher' => ['@type' => 'Organization', 'name' => 'EU VAT Info', 'url' => url('/')],
            ]" />
            <x-json-ld :data="[
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('ui.calculator.schema_breadcrumb_home'), 'item' => url(locale_path('/'))],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('ui.calculator.schema_breadcrumb_calculator'), 'item' => url(locale_path('/vat-calculator'))],
                ],
            ]" />
        </x-seo-meta>
    @endsection
@endif

@if($isCountryPage && app()->getLocale() === config('translation.default_language', 'en'))
    @push('head')
        <link rel="amphtml" href="{{ url('/amp/vat-calculator/'.$country->slug) }}">
    @endpush
@endif

<div>
    @if($isCountryPage)
        <section data-country-atmosphere class="hero-field">
            <x-hero-backdrop />
            <div class="app-container relative pb-10 pt-6 sm:pb-14 sm:pt-8">
                <x-calculator.country-header :country="$country" />

                <div id="calculator" role="region" class="mt-6 scroll-mt-24 sm:mt-8" aria-label="{{ __('ui.calculator.country_heading', ['country' => $country->display_name]) }}">
                    <livewire:hero-calculator :key="'hero-calc-'.$country->id" :initial-country="$country->slug" :initial-amount="$prefill['amount']" :initial-rate="$prefill['rate']" :initial-mode="$prefill['mode']" :initial-date="$prefill['date']" surface="country-image" :lines="true" />
                </div>
            </div>
        </section>

        <div class="app-container py-10 sm:py-14">
            <div class="grid grid-cols-1 items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <div class="min-w-0 space-y-8">
                    <x-calculator.country-reference :country="$country">
                        <livewire:rate-report-form :country-slug="$country->slug" :key="'rate-report-'.$country->id" />
                    </x-calculator.country-reference>
                    <x-calculator.common-amounts :country="$country" />

                    @if($country->is_eu_member)
                        @php
                            $comparisonPairs = app(\App\Services\Seo\InternalLinkService::class)->approvedPairsFor($country);
                            $categoryRules = app(\App\Services\Seo\VatCategorySeoService::class)->rulesForCountry($country->slug);
                            $comparisonCountries = Country::query()
                                ->whereIn('slug', $comparisonPairs->flatten()->reject(fn ($slug) => $slug === $country->slug)->all())
                                ->where('is_eu_member', true)
                                ->get()
                                ->keyBy('slug');
                        @endphp
                        <section aria-labelledby="country-guide-title" class="app-surface p-5 sm:p-6">
                            <h2 id="country-guide-title" class="text-xl font-semibold text-ink">{{ __('ui.country_page.vat_guide_heading', ['country' => $country->display_name]) }}</h2>
                            <p class="mt-3 max-w-[64ch] text-sm leading-6 text-ink-muted">
                                {{ __('ui.country_page.vat_registration_text', ['country' => $country->display_name, 'rate' => Country::formatRate($country->standard_rate)]) }}
                            </p>

                            <div class="mt-5 flex flex-wrap gap-2.5">
                                @if($country->vies_available)
                                    <a href="{{ locale_path('/vat-number-validator/'.$country->slug) }}" class="app-button-secondary w-full justify-start gap-1.5 px-3.5 sm:w-auto sm:px-5">
                                        <x-ui.icon name="shield-check" class="size-4" />
                                        {{ __('ui.country_page.validate_vat_cta', ['country' => $country->display_name]) }}
                                    </a>
                                @endif
                                @if($country->hasVatHistory())
                                    <a href="{{ locale_path('/vat-rates/'.$country->slug.'/history') }}" class="app-button-secondary w-full justify-start sm:w-auto">
                                        <x-ui.icon name="history" class="size-4" />
                                        {{ __('ui.country_page.rate_history_link') }}
                                    </a>
                                @endif
                                <a href="{{ locale_path('/vat-map') }}" class="app-button-secondary">
                                    <x-ui.icon name="map" class="size-4" />
                                    {{ __('ui.country_page.vat_map_link') }}
                                </a>
                            </div>

                            @if($comparisonPairs->isNotEmpty() || $categoryRules->isNotEmpty())
                                <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-5">
                                    @foreach($comparisonPairs as $comparisonPair)
                                        @php($other = $comparisonCountries->get($comparisonPair[0] === $country->slug ? $comparisonPair[1] : $comparisonPair[0]))
                                        @if($other)
                                            <a class="app-chip" href="{{ locale_path('/compare/'.implode('-vs-', $comparisonPair).'-vat') }}">
                                                <x-ui.flag :iso="$other->iso_code" size="xs" />
                                                {{ __('ui.country_page.compare_with', ['country' => $other->display_name]) }}
                                            </a>
                                        @endif
                                    @endforeach
                                    @foreach($categoryRules as $categoryRule)
                                        <a class="app-chip" href="{{ locale_path('/vat-rates/'.$country->slug.'/categories/'.$categoryRule->category_slug) }}">
                                            {{ __('ui.country_page.category_rate', ['category' => $categoryRule->category_name]) }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endif

                    <x-faq-list :faqs="$faqs" :title="__('ui.calculator.faq_heading', ['country' => $country->display_name])" id="country-faq" />
                </div>

                <aside class="space-y-6">
                    <section aria-labelledby="related-calculators-title" class="app-surface p-5">
                        <h2 id="related-calculators-title" class="text-base font-bold text-ink">{{ __('ui.country_page.related') }}</h2>
                        <div class="mt-3">
                            <x-related-countries :country="$country" />
                        </div>
                    </section>
                    <x-country-calculator-list />
                </aside>
            </div>
        </div>
    @else
        <section class="hero-field">
            <x-hero-backdrop />
            <div class="app-container relative pb-10 pt-6 sm:pb-14 sm:pt-8">
                <x-site-breadcrumbs :items="[__('ui.calculator.breadcrumb_label') => '']" />
                <div class="mb-7 mt-6 max-w-2xl sm:mb-9">
                    <h1 class="text-3xl font-semibold tracking-[-0.03em] text-ink sm:text-5xl sm:leading-[1.04]">{{ __('ui.calculator.european_heading') }}</h1>
                    <p class="mt-4 max-w-[54ch] text-base leading-7 text-ink-muted sm:text-lg">{{ __('ui.calculator.generic_subtitle') }}</p>
                </div>
                <livewire:hero-calculator :key="'hero-calc-default'" :initial-amount="$prefill['amount']" :initial-rate="$prefill['rate']" :initial-mode="$prefill['mode']" :initial-date="$prefill['date']" surface="field" :lines="true" />
            </div>
        </section>

        <div class="app-container space-y-8 py-10 sm:py-14">
            <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section class="app-surface p-4 sm:p-6">
                    <x-europe-map :countries="\App\Models\Country::forMap()" />
                </section>
                <aside class="space-y-6">
                    <x-country-calculator-list />
                </aside>
            </div>

            <section class="app-surface app-deferred p-6 sm:p-8" aria-labelledby="calc-guide-heading">
                <div class="max-w-3xl">
                    <h2 id="calc-guide-heading" class="text-2xl font-semibold tracking-[-0.02em] text-ink">{{ __('ui.calculator.guide_heading') }}</h2>
                    <p class="mt-2 max-w-[68ch] text-base leading-7 text-ink-muted">{{ __('ui.calculator.guide_intro') }}</p>
                </div>

                <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div class="space-y-2">
                        <h3 class="text-lg font-semibold text-ink">{{ __('ui.calculator.guide_add_title') }}</h3>
                        <p class="text-sm leading-6 text-ink-muted">{{ __('ui.calculator.guide_add_body') }}</p>
                    </div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-semibold text-ink">{{ __('ui.calculator.guide_remove_title') }}</h3>
                        <p class="text-sm leading-6 text-ink-muted">{{ __('ui.calculator.guide_remove_body') }}</p>
                    </div>
                    <div class="space-y-2">
                        <h3 class="text-lg font-semibold text-ink">{{ __('ui.calculator.guide_which_rate_title') }}</h3>
                        <p class="text-sm leading-6 text-ink-muted">{{ __('ui.calculator.guide_which_rate_body') }}</p>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap gap-3 border-t border-line pt-6">
                    <a href="{{ locale_path('/vat-guides/b2b-services') }}" class="app-button-secondary">{{ __('ui.home_page.guide_read_guides') }}</a>
                    <a href="{{ locale_path('/vat-number-validator') }}" class="app-button-secondary">{{ __('ui.home_page.guide_validate_vat') }}</a>
                    <a href="{{ locale_path('/compare') }}" class="app-button-secondary">{{ __('ui.nav.compare') }}</a>
                </div>
            </section>
        </div>
    @endif
</div>
