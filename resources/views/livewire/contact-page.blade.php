@php
    $siteUrl = app(\App\Support\Seo\SeoPolicy::class)->canonicalHost();
    $siteHost = parse_url($siteUrl, PHP_URL_HOST);
    $pageUrl = $siteUrl.'/contact';
@endphp

@section('seo')
    <x-seo-meta
        title="Contact EU VAT Info and UAB BusinessPress"
        description="Contact UAB BusinessPress regarding EU VAT Info rate corrections, editorial inquiries, API questions, privacy requests, or publisher matters."
        :url="$pageUrl"
        type="website"
    >
        <x-json-ld :data="[
            '@type' => 'ContactPage',
            '@id' => $pageUrl.'#webpage',
            'name' => 'Contact EU VAT Info',
            'description' => 'Contact details for UAB BusinessPress, publisher of EU VAT Info.',
            'url' => $pageUrl,
            'isPartOf' => ['@type' => 'WebSite', '@id' => $siteUrl.'/#website', 'name' => 'EU VAT Info', 'url' => $siteUrl.'/'],
            'mainEntity' => [
                '@type' => 'Organization',
                'name' => 'UAB BusinessPress',
                'url' => 'https://businesspress.io',
                'email' => 'privacy@businesspress.io',
            ],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header
        title="Contact us"
        description="Reach UAB BusinessPress about VAT rate corrections, editorial feedback, privacy requests, or technical issues on EU VAT Info."
        :breadcrumbs="['Contact' => '']"
    />

    <div class="app-container py-8 sm:py-10">
        <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="app-surface p-5 sm:p-10">
                <div class="app-prose max-w-none">
                    <h2>1. Direct email contact</h2>
                    <p>
                        EU VAT Info (<a href="{{ $siteUrl }}">{{ $siteHost }}</a>) is published by
                        <strong>UAB BusinessPress</strong>. For editorial inquiries, VAT rate corrections,
                        advertising or partnership inquiries, and GDPR privacy requests, email us at:
                    </p>
                    <p>
                        <strong>Email:</strong> <a href="mailto:privacy@businesspress.io">privacy@businesspress.io</a>
                    </p>
                    <p>We review messages on business days and aim to respond within 2–3 business days.</p>

                    <h2>2. Reporting a VAT rate or rule update</h2>
                    <p>
                        If a member state has enacted a new standard, reduced, super-reduced or parking VAT rate—or if
                        you notice a discrepancy on a country page—please include:
                    </p>
                    <ul>
                        <li>The country name and the rate category affected (standard, reduced, super-reduced or parking)</li>
                        <li>The previous rate, new rate and effective date</li>
                        <li>A link to the official national tax authority notice, European Commission TEDB entry or official gazette</li>
                    </ul>
                    <p>
                        We verify every submitted change against primary European Commission or national tax authority
                        sources before updating the database and <a href="{{ locale_path('/vat-changes') }}">VAT rate history</a>.
                    </p>

                    <h2>3. Technical issues, API and open-source contributions</h2>
                    <p>
                        Bug reports, REST API or MCP server feedback, translation suggestions and code contributions can
                        also be opened directly on our public repository:
                    </p>
                    <ul>
                        <li>
                            <strong>GitHub Issues:</strong>
                            <a href="https://github.com/eimkasp/eu-vat.info/issues" target="_blank" rel="noopener noreferrer">github.com/eimkasp/eu-vat.info/issues<x-ui.new-tab /></a>
                        </li>
                        <li>
                            <strong>Publisher website:</strong>
                            <a href="https://businesspress.io" target="_blank" rel="noopener noreferrer">businesspress.io<x-ui.new-tab /></a>
                        </li>
                    </ul>

                    <h2>4. Individual tax advice and VIES records</h2>
                    <p>
                        Please note that UAB BusinessPress is an independent publisher, not a tax authority or accounting
                        firm. We cannot provide tailored tax advice for specific transactions, and we cannot register,
                        correct or update VAT numbers in the EU VIES database.
                    </p>
                    <p>
                        If a valid VAT number shows as unregistered in <a href="{{ locale_path('/vat-number-validator') }}">VIES</a>,
                        the taxable person must contact their national tax administration so the registration is updated
                        in the national VIES feed. You can also consult the official
                        <a href="https://europa.eu/youreurope/business/taxation/vat/" target="_blank" rel="noopener noreferrer">European Commission Your Europe VAT guide<x-ui.new-tab /></a>.
                    </p>
                </div>
            </div>

            <aside class="space-y-6 lg:sticky lg:top-24">
                <section class="app-surface p-5" aria-labelledby="contact-summary-heading">
                    <h2 id="contact-summary-heading" class="text-base font-semibold text-ink">Publisher contact</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Company</dt>
                            <dd class="mt-0.5 font-semibold text-ink">UAB BusinessPress</dd>
                        </div>
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Email</dt>
                            <dd class="mt-0.5"><a href="mailto:privacy@businesspress.io" class="app-link">privacy@businesspress.io</a></dd>
                        </div>
                        <div>
                            <dt class="font-display text-[0.8125rem] font-medium text-ink-muted">Corporate site</dt>
                            <dd class="mt-0.5"><a href="https://businesspress.io" target="_blank" rel="noopener noreferrer" class="app-link">businesspress.io<x-ui.new-tab /></a></dd>
                        </div>
                    </dl>
                </section>

                <section class="app-surface p-5" aria-labelledby="contact-links-heading">
                    <h2 id="contact-links-heading" class="text-base font-semibold text-ink">Related pages</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li><a href="{{ locale_path('/about') }}" class="app-link">About EU VAT Info</a></li>
                        <li><a href="{{ locale_path('/terms') }}" rel="nofollow" class="app-link">Terms of use and tax disclaimer</a></li>
                        <li><a href="{{ locale_path('/privacy') }}" rel="nofollow" class="app-link">Privacy policy</a></li>
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</div>
