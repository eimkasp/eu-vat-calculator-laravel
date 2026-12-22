@php
    $siteUrl = app(\App\Support\Seo\SeoPolicy::class)->canonicalHost();
    $siteHost = parse_url($siteUrl, PHP_URL_HOST);
    $pageUrl = $siteUrl.'/about';
@endphp

@section('seo')
    <x-seo-meta
        title="About EU VAT Info | UAB BusinessPress"
        description="EU VAT Info is an independent EU VAT rate reference, calculator and VIES validator published by UAB BusinessPress using European Commission data."
        :url="$pageUrl"
        type="website"
    >
        <x-json-ld :data="[
            '@type' => 'AboutPage',
            '@id' => $pageUrl.'#webpage',
            'name' => 'About EU VAT Info',
            'description' => 'Independent EU VAT rate reference, calculator and VIES validator published by UAB BusinessPress.',
            'url' => $pageUrl,
            'isPartOf' => ['@type' => 'WebSite', '@id' => $siteUrl.'/#website', 'name' => 'EU VAT Info', 'url' => $siteUrl.'/'],
            'mainEntity' => [
                '@type' => 'Organization',
                'name' => 'UAB BusinessPress',
                'url' => 'https://businesspress.io',
                'email' => 'privacy@businesspress.io',
                'publishingPrinciples' => $pageUrl,
                'sameAs' => ['https://github.com/eimkasp/eu-vat.info'],
            ],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header
        title="About EU VAT Info"
        description="An independent European VAT reference, calculator and VIES validator published by UAB BusinessPress."
        :breadcrumbs="['About' => '']"
    />

    <div class="app-container py-8 sm:py-10">
        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="app-surface p-5 sm:p-10">
                <div class="app-prose max-w-none">
                    <h2>1. Publisher and editorial independence</h2>
                    <p>
                        EU VAT Info (<a href="{{ $siteUrl }}">{{ $siteHost }}</a>) is published and operated by
                        <strong>UAB BusinessPress</strong> (<a href="https://businesspress.io" target="_blank" rel="noopener noreferrer">businesspress.io<x-ui.new-tab /></a>),
                        a software and publishing company registered in the European Union.
                    </p>
                    <p>
                        <strong>Independence notice:</strong> EU VAT Info is an independent reference service. It is
                        <strong>not</strong> affiliated with, endorsed by, sponsored by, or operated on behalf of the
                        European Union, the European Commission, or any national tax authority.
                    </p>

                    <h2>2. Who the site is built for</h2>
                    <p>
                        Cross-border businesses, freelancers, accountants, bookkeepers and software teams frequently need to
                        confirm a member state's current standard or reduced VAT rate, extract VAT from a gross invoice total,
                        or check whether a customer's VAT number is active in VIES before issuing a zero-rated B2B invoice.
                        Instead of checking separate national portals in different formats, EU VAT Info gathers the 27 EU
                        member states' rates, rate history, calculators and validation tools in one accessible reference.
                    </p>

                    <h2>3. Data sources and verification methodology</h2>
                    <p>Every VAT rate and rule published on EU VAT Info is cross-checked against primary public sources:</p>
                    <ul>
                        <li>
                            <strong>European Commission Taxes in Europe Database (TEDB):</strong> Used as the primary
                            machine-readable reference for member states' standard, reduced, super-reduced and parking rates.
                            Every member state's rates are compared with it each week, and differences are reviewed by hand.
                        </li>
                        <li>
                            <strong>Your Europe VAT Rules and Rates:</strong> Consulted alongside TEDB to verify current
                            applied rates and resolve discrepancies in reduced or transitional categories.
                        </li>
                        <li>
                            <strong>National tax authorities and official gazettes:</strong> Used to verify scheduled rate
                            changes, effective dates and legislative references documented in our
                            <a href="{{ locale_path('/vat-changes') }}">VAT rate history</a> and
                            <a href="{{ locale_path('/blog') }}">VAT updates</a>.
                        </li>
                        <li>
                            <strong>Open vat-rates historical dataset:</strong> Synced weekly for standard-rate history and
                            non-EU European reference rates, with automated integrity checks and public source code on
                            <a href="https://github.com/eimkasp/eu-vat.info" target="_blank" rel="noopener noreferrer">GitHub<x-ui.new-tab /></a>.
                        </li>
                        <li>
                            <strong>European Commission VIES:</strong> Our <a href="{{ locale_path('/vat-number-validator') }}">VAT number validator</a>
                            queries the live VIES register directly and caches recent responses briefly to reduce load on the EU service.
                        </li>
                    </ul>

                    <h2>4. Editorial standards and corrections</h2>
                    <p>
                        Reference articles, scenario guides and rate-change summaries cite official European Commission
                        directives, EU VAT Directive articles or national tax authority announcements with an explicit
                        fact-check date. Calculation formulas (adding VAT on net amounts and extracting VAT from gross
                        amounts) follow standard EU invoicing arithmetic and are tested automatically across our web tools,
                        REST API and mobile app.
                    </p>
                    <p>
                        If you spot an outdated rate, a missing legislative reference or a translation issue, please let us
                        know via our <a href="{{ locale_path('/contact') }}" rel="nofollow">contact page</a> and include a link to the
                        official tax authority announcement so we can verify and update the record promptly.
                    </p>

                    <h2>5. How EU VAT Info is funded</h2>
                    <p>
                        The calculators, VIES validator, rate tables, REST API, MCP server and CSV/JSON datasets are free
                        to use without registration. Site operations, server infrastructure and ongoing data verification
                        are supported by non-intrusive advertising (disclosed in our <a href="{{ locale_path('/privacy') }}" rel="nofollow">privacy policy</a>)
                        and optional community sponsorship on <a href="{{ locale_path('/donate') }}" rel="nofollow">GitHub Sponsors and x402</a>.
                    </p>

                    <h2>6. Important tax disclaimer</h2>
                    <p>
                        Information on EU VAT Info is provided for general reference only and does not constitute tax,
                        legal or accounting advice. VAT treatment depends on supply classification, place-of-supply rules,
                        customer status and national exemptions. Always confirm material transactions with the relevant
                        national tax authority or a qualified adviser. See our <a href="{{ locale_path('/terms') }}" rel="nofollow">terms of use</a>
                        for full details.
                    </p>
                </div>
            </div>

            <aside class="space-y-6 lg:sticky lg:top-24">
                <section class="app-surface p-5" aria-labelledby="publisher-facts-heading">
                    <h2 id="publisher-facts-heading" class="text-base font-semibold text-ink">Publisher details</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Publisher</dt>
                            <dd class="mt-0.5 font-semibold text-ink">UAB BusinessPress</dd>
                        </div>
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Website</dt>
                            <dd class="mt-0.5"><a href="{{ $siteUrl }}" class="app-link">{{ $siteHost }}</a></dd>
                        </div>
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Contact email</dt>
                            <dd class="mt-0.5"><a href="mailto:privacy@businesspress.io" class="app-link">privacy@businesspress.io</a></dd>
                        </div>
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Primary data sources</dt>
                            <dd class="mt-0.5 text-ink-muted">European Commission TEDB, Your Europe, VIES</dd>
                        </div>
                    </dl>
                </section>

                <section class="app-surface p-5" aria-labelledby="about-links-heading">
                    <h2 id="about-links-heading" class="text-base font-semibold text-ink">Governance and policies</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li><a href="{{ locale_path('/contact') }}" rel="nofollow" class="app-link">Contact UAB BusinessPress</a></li>
                        <li><a href="{{ locale_path('/terms') }}" rel="nofollow" class="app-link">Terms of use and tax disclaimer</a></li>
                        <li><a href="{{ locale_path('/privacy') }}" rel="nofollow" class="app-link">Privacy policy</a></li>
                        <li><a href="{{ locale_path('/datasets/eu-vat-rates') }}" class="app-link">Open EU VAT rates dataset</a></li>
                        <li><a href="{{ locale_path('/blog') }}" class="app-link">EU VAT guides and updates</a></li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</div>
