@section('seo')
    @php($base = rtrim((string) config('seo.canonical_url'), '/'))
    <x-seo-meta :title="__('ui.home_page.title')" :description="__('ui.home_page.meta_desc')" type="website">
        <x-json-ld :data="[
            '@type' => 'WebSite',
            '@id' => $base.'/#website',
            'name' => 'EU VAT Info',
            'alternateName' => array_values(array_unique(['eu-vat.info', __('ui.site_name')])),
            'url' => $base.'/',
            'description' => __('ui.home_page.meta_desc'),
            'inLanguage' => app()->getLocale(),
            'publisher' => ['@id' => $base.'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url(locale_path('/')).'?search={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ]" />
        <x-json-ld :data="[
            '@type' => 'Organization',
            '@id' => $base.'/#organization',
            'name' => 'EU VAT Info',
            'legalName' => 'UAB BusinessPress',
            'url' => $base.'/',
            'logo' => $base.'/icon-512x512.png',
            'description' => 'Current EU VAT rates, VAT calculators, VIES VAT number validation and open VAT data for the 27 EU member states.',
            'parentOrganization' => [
                '@type' => 'Organization',
                'name' => 'UAB BusinessPress',
                'url' => 'https://businesspress.io',
            ],
            'sameAs' => [
                'https://github.com/eimkasp/eu-vat.info',
                'https://chromewebstore.google.com/detail/eu-vat-calculator/fifmbbpgopnifnoginhmjjedjnabdkka',
            ],
        ]" />
        <x-json-ld :data="\App\Support\Seo\DatasetSchema::rates()" />
    </x-seo-meta>
@endsection

@if(app()->getLocale() === config('translation.default_language', 'en'))
    @push('head')
        <link rel="amphtml" href="{{ url('/amp') }}">
    @endpush
@endif

<div>
    <section class="hero-field" aria-labelledby="home-heading">
        <x-hero-backdrop />
        <div class="app-container relative pb-10 pt-8 sm:pb-14 sm:pt-12">
            <div class="mb-7 max-w-2xl sm:mb-9">
                <h1 id="home-heading" class="text-4xl font-semibold tracking-[-0.03em] text-ink sm:text-5xl sm:leading-[1.04]">
                    {{ __('ui.home_page.heading') }}
                    {{ __('ui.home_page.heading_accent') }}
                </h1>
                <p class="mt-4 max-w-[54ch] text-base leading-7 text-ink-muted sm:text-lg">
                    {{ __('ui.home_page.subtitle') }}
                </p>
            </div>

            <livewire:hero-calculator surface="field" />
        </div>
    </section>

    <section class="app-container py-12 sm:py-16">
        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <x-country-rates-table :countries="$countries" :search="$search" :stats="$stats" :rate-changes="$rateChanges" />
            <x-home-sidebar />
        </div>
    </section>

    <section class="app-container app-deferred pb-12 sm:pb-16" aria-labelledby="home-guide-heading">
        <div class="app-surface p-6 sm:p-8">
            <div class="max-w-3xl">
                <h2 id="home-guide-heading" class="text-2xl font-semibold tracking-[-0.02em] text-ink">{{ __('ui.home_page.guide_heading') }}</h2>
                <p class="mt-2 max-w-[68ch] text-base leading-7 text-ink-muted">{{ __('ui.home_page.guide_intro') }}</p>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                <div class="space-y-2">
                    <h3 class="text-lg font-semibold text-ink">{{ __('ui.home_page.guide_rates_title') }}</h3>
                    <p class="text-sm leading-6 text-ink-muted">{{ __('ui.home_page.guide_rates_body') }}</p>
                </div>

                <div class="space-y-2">
                    <h3 class="text-lg font-semibold text-ink">{{ __('ui.home_page.guide_formulas_title') }}</h3>
                    <p class="text-sm leading-6 text-ink-muted">{{ __('ui.home_page.guide_formulas_body') }}</p>
                    <p class="app-note text-xs leading-5">
                        <x-ui.icon name="calculator" class="mt-0.5 size-4 shrink-0 text-action" />
                        <span>{{ __('ui.home_page.guide_formulas_example') }}</span>
                    </p>
                </div>

                <div class="space-y-2">
                    <h3 class="text-lg font-semibold text-ink">{{ __('ui.home_page.guide_crossborder_title') }}</h3>
                    <p class="text-sm leading-6 text-ink-muted">{{ __('ui.home_page.guide_crossborder_body') }}</p>
                </div>

                <div class="space-y-2">
                    <h3 class="text-lg font-semibold text-ink">{{ __('ui.home_page.guide_sources_title') }}</h3>
                    <p class="text-sm leading-6 text-ink-muted">{{ __('ui.home_page.guide_sources_body') }}</p>
                </div>
            </div>

            <div class="mt-6 flex flex-wrap gap-3 border-t border-line pt-6">
                <a href="{{ locale_path('/blog') }}" class="app-button-secondary">
                    <x-ui.icon name="book" class="size-4" />
                    {{ __('ui.home_page.guide_read_guides') }}
                </a>
                <a href="{{ locale_path('/vat-number-validator') }}" class="app-button-secondary">
                    <x-ui.icon name="shield-check" class="size-4" />
                    {{ __('ui.home_page.guide_validate_vat') }}
                </a>
                <a href="{{ locale_path('/about') }}" class="app-button-secondary">
                    <x-ui.icon name="info" class="size-4" />
                    {{ __('ui.home_page.guide_about_data') }}
                </a>
            </div>
        </div>
    </section>
</div>
