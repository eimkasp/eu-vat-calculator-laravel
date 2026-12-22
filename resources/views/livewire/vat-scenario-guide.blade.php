@php
    $baseUrl = app(\App\Support\Seo\SeoPolicy::class)->canonicalHost();
    $canonical = $baseUrl.locale_path('/vat-guides/'.$scenario);
    $sourceTitle = fn (string $url) => match (Str::afterLast(rtrim((string) parse_url($url, PHP_URL_PATH), '/'), '/')) {
        'place-taxation_en' => 'Place of taxation',
        'persons-liable-vat_en' => 'Persons liable for VAT',
        'vat-special-schemes-oss_en' => 'One Stop Shop (OSS)',
        default => 'VAT guidance',
    };
    $faqs = $guide['faqs'] ?? [];
@endphp

@section('seo')
    <x-seo-meta :title="$guide['title'].' | EU VAT Info'" :description="$guide['summary']" :url="$canonical" type="article">
        <script type="application/ld+json">{!! json_encode([
            '@@context' => 'https://schema.org',
            '@graph' => array_values(array_filter([
                ['@type' => 'Article', '@id' => $canonical.'#article', 'headline' => $guide['title'], 'description' => $guide['summary'], 'mainEntityOfPage' => $canonical, 'author' => ['@type' => 'Organization', 'name' => 'EU VAT Info'], 'publisher' => ['@type' => 'Organization', 'name' => 'UAB BusinessPress', 'url' => 'https://businesspress.io'], 'citation' => $guide['sources']],
                $faqs ? [
                    '@type' => 'FAQPage',
                    'mainEntity' => collect($faqs)->map(fn (array $faq) => [
                        '@type' => 'Question',
                        'name' => $faq['q'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                    ])->all(),
                ] : null,
            ])),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-seo-meta>
@endsection

<article>
    <x-page-header :title="$guide['title']" :description="$guide['summary']" eyebrow="EU VAT scenario guide" :breadcrumbs="['VAT tools' => locale_path('/tools'), $guide['title'] => '']" />

    <div class="app-container space-y-8 py-8 sm:py-10">
        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="space-y-6">
                <div class="app-surface min-w-0 divide-y divide-line">
                    <section class="p-5 sm:p-6" aria-labelledby="guide-rule">
                        <h2 id="guide-rule" class="text-lg font-bold text-ink">General rule</h2>
                        <p class="mt-2 max-w-[68ch] text-base leading-7 text-ink-muted">{{ $guide['rule'] }}</p>
                    </section>

                    @if(! empty($guide['who_pays']))
                        <section class="p-5 sm:p-6" aria-labelledby="guide-who-pays">
                            <h2 id="guide-who-pays" class="text-lg font-bold text-ink">Who accounts for VAT</h2>
                            <p class="mt-2 max-w-[68ch] text-base leading-7 text-ink-muted">{{ $guide['who_pays'] }}</p>
                        </section>
                    @endif

                    @if(! empty($guide['worked_example']))
                        <section class="p-5 sm:p-6" aria-labelledby="guide-example">
                            <h2 id="guide-example" class="text-lg font-bold text-ink">Worked example: {{ $guide['worked_example']['title'] }}</h2>
                            <div class="mt-3 space-y-3 rounded-control border border-line bg-surface-subtle p-4 text-sm leading-6 text-ink-muted">
                                <p><strong class="text-ink">Scenario:</strong> {{ $guide['worked_example']['scenario'] }}</p>
                                <p><strong class="text-ink">VAT treatment:</strong> {{ $guide['worked_example']['calculation'] }}</p>
                                <p><strong class="text-ink">Reporting outcome:</strong> {{ $guide['worked_example']['outcome'] }}</p>
                            </div>
                        </section>
                    @endif

                    @if(! empty($guide['invoice_requirements']))
                        <section class="p-5 sm:p-6" aria-labelledby="guide-invoicing">
                            <h2 id="guide-invoicing" class="text-lg font-bold text-ink">Invoicing and documentation requirements</h2>
                            <ul class="mt-3 space-y-2 text-sm leading-6 text-ink-muted">
                                @foreach($guide['invoice_requirements'] as $item)
                                    <li class="flex items-start gap-2.5">
                                        <x-ui.icon name="check" class="mt-1 size-4 shrink-0 text-action" />
                                        <span>{{ $item }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    <section class="p-5 sm:p-6" aria-labelledby="guide-exceptions">
                        <h2 id="guide-exceptions" class="text-lg font-bold text-ink">Important exceptions</h2>
                        <p class="mt-2 max-w-[68ch] text-base leading-7 text-ink-muted">{{ $guide['exceptions'] }}</p>
                    </section>

                    @if(! empty($guide['checklist']))
                        <section class="p-5 sm:p-6" aria-labelledby="guide-checklist">
                            <h2 id="guide-checklist" class="text-lg font-bold text-ink">Pre-invoice compliance checklist</h2>
                            <ol class="mt-3 space-y-2.5 text-sm leading-6 text-ink-muted">
                                @foreach($guide['checklist'] as $step)
                                    <li class="flex items-start gap-3">
                                        <span class="tabular flex size-5 shrink-0 items-center justify-center rounded-full bg-action-soft font-display text-[0.6875rem] font-semibold text-action-deep" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <span>{{ $step }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    <section class="p-5 sm:p-6" aria-labelledby="guide-references">
                        <h2 id="guide-references" class="text-lg font-bold text-ink">Legal references</h2>
                        <ul class="mt-3 flex flex-wrap gap-2">
                            @foreach($guide['legal_refs'] as $reference)
                                <li class="app-badge bg-surface-muted text-ink">{{ $reference }}</li>
                            @endforeach
                        </ul>
                        <p class="app-note mt-5">
                            <x-ui.icon name="info" class="mt-1 size-4 text-action" />
                            <span>This guide summarizes the general EU framework. Classification, establishment, customer evidence, national implementation and special schemes can change the result. Confirm material transactions with the relevant tax authority or adviser.</span>
                        </p>
                    </section>
                </div>

                @if($faqs)
                    <x-faq-list :faqs="$faqs" title="Frequently asked questions" id="scenario-faq" />
                @endif
            </div>

            <aside class="space-y-6 lg:sticky lg:top-24">
                <div class="app-surface p-5">
                    <h2 class="text-base font-bold text-ink">Official sources</h2>
                    <ul class="-mx-2 mt-2 space-y-0.5 text-sm">
                        @foreach($guide['sources'] as $source)
                            <li>
                                <a class="group flex items-start justify-between gap-3 rounded-control p-2 transition-colors hover:bg-surface-subtle" href="{{ $source }}" target="_blank" rel="noopener noreferrer">
                                    <span>
                                        <span class="block font-semibold text-action group-hover:underline">{{ $sourceTitle($source) }}</span>
                                        <span class="block text-xs text-ink-muted">European Commission</span>
                                    </span>
                                    <x-ui.icon name="arrow-up-right" class="mt-0.5 size-4 text-ink-quiet" />
                                <x-ui.new-tab /></a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-5 space-y-2">
                        <a class="app-button-primary w-full" href="{{ locale_path('/cross-border-vat') }}">Check whose VAT applies</a>
                        <a class="app-button-secondary w-full" href="{{ locale_path('/vat-calculator') }}">Open VAT calculator</a>
                        <a class="app-button-secondary w-full" href="{{ locale_path('/vat-number-validator') }}">Check a VAT number</a>
                    </div>
                </div>
            </aside>
        </div>

        <section aria-labelledby="related-scenarios">
            <h2 id="related-scenarios" class="text-xl font-bold text-ink">Related VAT scenarios</h2>
            <ul class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach(config('vat-scenarios') as $relatedSlug => $relatedGuide)
                    @continue($relatedSlug === $scenario)
                    <li>
                        <a class="app-surface pressable flex h-full items-center justify-between gap-3 p-4 text-sm font-semibold text-ink hover:border-line-strong hover:text-action" href="{{ locale_path('/vat-guides/'.$relatedSlug) }}">
                            {{ $relatedGuide['title'] }}
                            <x-ui.icon name="chevron-right" class="size-4 text-ink-quiet" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</article>
