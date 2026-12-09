@php
    $siteUrl = app(\App\Support\Seo\SeoPolicy::class)->canonicalHost();
    $siteHost = parse_url($siteUrl, PHP_URL_HOST);
    $pageUrl = $siteUrl.'/terms';
@endphp

@section('seo')
    <x-seo-meta
        title="Terms of use and tax disclaimer | EU VAT Info"
        description="Terms of use, tax disclaimer, data licensing, and API fair-use rules for EU VAT Info, published by UAB BusinessPress."
        :url="$pageUrl"
        type="website"
    >
        <x-json-ld :data="[
            '@type' => 'WebPage',
            '@id' => $pageUrl.'#webpage',
            'name' => 'Terms of use and tax disclaimer',
            'description' => 'Terms of use and tax disclaimer for EU VAT Info, published by UAB BusinessPress.',
            'url' => $pageUrl,
            'isPartOf' => ['@type' => 'WebSite', '@id' => $siteUrl.'/#website', 'name' => 'EU VAT Info', 'url' => $siteUrl.'/'],
            'publisher' => ['@type' => 'Organization', 'name' => 'UAB BusinessPress', 'url' => 'https://businesspress.io'],
        ]" />
    </x-seo-meta>
@endsection

<div>
    <x-page-header
        title="Terms of use"
        description="Conditions for using EU VAT Info, our calculators, VIES validation tools, open VAT dataset and public APIs."
        :breadcrumbs="['Terms of use' => '']"
    >
        <x-slot:actions>
            <span class="inline-flex items-center gap-2 rounded-control border border-line bg-surface-subtle px-3 py-1.5 text-sm text-ink-muted">
                <x-ui.icon name="clock" class="size-4" />
                <span>Last updated <time class="tabular" datetime="2026-12-07">7 December 2026</time></span>
            </span>
        </x-slot:actions>
    </x-page-header>

    <div class="app-container py-8 sm:py-10">
        <div class="app-surface max-w-4xl p-5 sm:p-10">
            <div class="app-prose max-w-none">
                <h2>1. Publisher and scope</h2>
                <p>
                    These Terms of Use govern your access to and use of EU VAT Info (<a href="{{ $siteUrl }}">{{ $siteHost }}</a>),
                    its public APIs, embeddable calculator widget, Model Context Protocol (MCP) server and mobile
                    applications, published and operated by <strong>UAB BusinessPress</strong> ("we", "us", "our").
                    By accessing or using the Service, you agree to these Terms.
                </p>
                <p>
                    EU VAT Info is an independent informational service. It is not affiliated with, endorsed by, or
                    operated by the European Union, the European Commission or any national tax administration.
                </p>

                <h2>2. Informational reference only — not tax or legal advice</h2>
                <p>
                    All VAT rates, calculations, historical changes, VIES lookup results and VAT guides on EU VAT Info
                    are provided for general informational and educational purposes only. Nothing on this site
                    constitutes tax, legal, financial or accounting advice.
                </p>
                <p>
                    The correct VAT rate or place-of-supply treatment for any real-world transaction depends on the exact
                    classification of the goods or services, customer status (B2B vs B2C), registration thresholds,
                    special schemes (such as OSS or IOSS), and national exemptions. Always verify binding obligations
                    with the relevant national tax authority or a qualified tax professional before filing returns or
                    issuing invoices.
                </p>

                <h2>3. Data accuracy and third-party availability</h2>
                <p>
                    We compile VAT rates from the European Commission's Taxes in Europe Database (TEDB), Your Europe,
                    national tax authority publications and open datasets, and verify them regularly. However, tax
                    legislation can change at short notice, and we do not warrant that every figure is error-free,
                    complete or current at all times.
                </p>
                <p>
                    The VAT number validator relies on the European Commission's VIES interface. Individual member-state
                    VIES registers experience periodic maintenance windows and downtime outside our control. A valid or
                    invalid response should be interpreted alongside the official VIES rules and retained consultation
                    numbers where applicable.
                </p>

                <h2>4. Acceptable use, API and MCP fair use</h2>
                <p>You may use the website, REST API and MCP server for personal, commercial or research purposes provided you do not:</p>
                <ul>
                    <li>Attempt to bypass rate limits, disrupt infrastructure or run abusive automated scraping against VIES endpoints</li>
                    <li>Misrepresent results from EU VAT Info as official government filings or certified tax determinations</li>
                    <li>Embed or frame site pages outside the dedicated <a href="{{ route('widget.embed') }}">embed widget</a> routes</li>
                </ul>
                <p>
                    Public API and MCP endpoints apply fair-use rate limiting to protect service stability and respect
                    upstream European Commission VIES limits.
                </p>

                <h2>5. Open data licence and intellectual property</h2>
                <p>
                    The compiled <a href="{{ locale_path('/datasets/eu-vat-rates') }}">EU VAT rates dataset</a> is made
                    available under the <strong>Creative Commons Attribution 4.0 International (CC BY 4.0)</strong>
                    licence unless otherwise stated. Application source code is published on
                    <a href="https://github.com/eimkasp/eu-vat.info" target="_blank" rel="noopener noreferrer">GitHub<x-ui.new-tab /></a>
                    under its repository licence. Trademarks, branding and editorial articles remain the property of
                    UAB BusinessPress.
                </p>

                <h2>6. Limitation of liability</h2>
                <p>
                    To the maximum extent permitted by applicable law, the Service is provided "as is" and "as available"
                    without warranties of any kind, express or implied. UAB BusinessPress shall not be liable for any
                    indirect, incidental, consequential or financial losses, penalties, interest or tax assessments
                    arising from reliance on rates, calculations, guides or VIES checks obtained through the Service.
                </p>

                <h2>7. Privacy, changes and contact</h2>
                <p>
                    Your use of the Service is also subject to our <a href="{{ locale_path('/privacy') }}" rel="nofollow">Privacy Policy</a>.
                    We may update these Terms of Use from time to time by posting a revised version on this page.
                </p>
                <p>
                    Questions about these Terms or publisher matters can be sent to
                    <a href="mailto:privacy@businesspress.io">privacy@businesspress.io</a> or via our
                    <a href="{{ locale_path('/contact') }}" rel="nofollow">contact page</a>.
                </p>
            </div>
        </div>
    </div>
</div>
