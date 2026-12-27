# EU VAT Info — Agent Instructions

## Project Overview

EU VAT Info (`eu-vat.info`, set by `SEO_CANONICAL_URL`; the previous host `vat.businesspress.io` and `www.eu-vat.info`, listed in `SEO_LEGACY_HOSTS`, redirect to it) is a Laravel 13 web application providing comprehensive EU VAT rate information, calculators, validators, and country-specific guides. It serves developers, businesses, and tax professionals with real-time data sourced from the European Commission.

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | PHP 8.3+, Laravel 13 |
| Frontend | Livewire 4, Alpine.js, Blade components, Tailwind CSS 4 (semantic tokens, see DESIGN.md) |
| Admin | Filament 5 |
| Testing | Pest 4 / PHPUnit 12 |
| Database | MySQL (production), SQLite (testing) |
| API | Laravel Sanctum, REST JSON endpoints |
| i18n | 24 EU languages, DeepL API integration |
| SEO | Spatie Sitemap, hreflang, `llms.txt`, structured data |
| Deploy | Laravel Forge, Vite 8 |
| Monitoring | Laravel Pulse |

## Architecture

### Directory Structure

```
app/
├── Console/Commands/          # Artisan commands
├── Filament/                  # Admin panel (Filament 5)
│   ├── Pages/                 # Dashboard
│   ├── Resources/             # Country, Analytics, Banner resources
│   └── Widgets/               # Admin dashboard widgets
├── Http/
│   ├── Controllers/           # 3 web + 2 API controllers
│   ├── Middleware/             # SetLocale middleware
│   └── Resources/             # API resources
├── Jobs/                      # 4 async queue jobs
├── Livewire/                  # 18 reactive components (core UI)
├── Models/                    # 10 Eloquent models
├── Providers/                 # Service providers
├── Services/                  # Business logic services
├── Support/                   # VAT maths (Support/Vat), SiteNavigation, EuropeMapSvg
├── Traits/                    # HasAnalytics, TracksCountryViews
├── View/                      # View composers
└── helpers.php                # 4 global helper functions
resources/
├── views/
│   ├── livewire/              # 18 Livewire Blade templates
│   ├── components/            # 18 reusable Blade components
│   ├── layouts/               # App layout
│   └── widget/                # Embed widget views
├── css/                       # Tailwind source
└── js/                        # Alpine.js / app scripts
lang/                          # 24 language directories (bg, cs, da, de, el, en, es, et, fi, fr, ga, hr, hu, it, lt, lv, mt, nl, pl, pt, ro, sk, sl, sv)
public/
├── v1/                        # Frozen static archive of the site before the 5.0 redesign (never edit)
└── v2/                        # Frozen static archive of the 5.0 site (never edit)
routes/
├── web.php                    # Localised routes (/{locale}/path)
├── api.php                    # REST API endpoints
└── console.php                # Scheduled commands
```

### Models

| Model | Purpose | Key Relations |
|-------|---------|---------------|
| `Country` | EU country with VAT rates, currency, flags | hasMany VatRate, CountryAnalytic, VatRateChange |
| `VatRate` | Historical rates by type (standard/reduced/super/parking) | belongsTo Country |
| `VatRateRule` | The rate a country applies to a category of goods or services, with the source's note; written by the weekly import | belongsTo Country |
| `VatRateChange` | Tracks old→new rate changes with direction; `category` is set when only some goods or services change rate | belongsTo Country |
| `CountryAnalytic` | User interaction tracking (views, calculations) | belongsTo Country |
| `Translation` | DB-backed i18n strings | — |
| `Banner` | Promotional content with scheduling | — |
| `VatValidationCache` | Cached VIES validation results | — |
| `VatValidationLog` | VIES API request logs | — |
| `DataSource` | External data source metadata | — |
| `RateReport` | A visitor's report that a rate looks wrong (no personal data) | belongsTo Country |
| `User` | Admin users for Filament | — |

### Livewire Components (Core UI)

| Component | Route | Purpose |
|-----------|-------|---------|
| `Home` | `/` | Landing page: hero calculator, rates table, map card |
| `HeroCalculator` | embedded | The calculator (country page, generic page, home, embed widget); `:lines="true"` adds the several-items table |
| `RateReportForm` | embedded | "Report a wrong rate" under the rates on a country calculator page |
| `VatCalculator` | `/vat-calculator/{slug?}` | Calculator pages; `?amount=&rate=&mode=&date=` prefills |
| `ViesValidatorPage` | `/vat-number-validator/{slug?}` | VIES VAT number validation: one number, a list of up to 10, and a consultation number when the visitor adds their own VAT number |
| `OssReturnPage` | `/oss-vat-return` | Taxable amount and VAT per country and rate for a One Stop Shop return, from pasted sales or a CSV file |
| `VatMap` | `/vat-map` | Accessible Europe choropleth and ranked table |
| `VatChangesHistory` | `/vat-changes` | Filterable timeline of VAT rate changes |
| `SharedCalculation` | `/vat-calculation/{country}/{amount}/{rate}/{mode}` | Shareable result pages (indexable only for top calculations, see SEO indexing) |
| `TopCalculations` | `/top-vat-calculations/{amount?}` | Common amounts for every EU country |
| `VatComparison` | `/compare/{a}-vs-{b}-vat` | Approved country comparisons |
| `CrossBorderSale` | `/cross-border-vat` | Which country's VAT applies to a sale, who pays it and what the invoice needs; `?from=&to=&customer=&sale=&limit=&amount=` prefills |
| `VatCategoryIndex`, `VatCategoryHub` | `/vat-rates/categories/{category?}` | Rates by goods and services, compared across the EU |
| `CountryGoodsRates` | `/vat-rates/{country}` | One EU country's rates by goods and services |
| `HtmlSitemap` | `/sitemap` | HTML sitemap for SEO |
| `Styleguide` | `/styleguide` | Design system reference (English only, rendered from `app.css` and `DESIGN.md`) |
| `BrandGuidelines` | `/brand` | Brand guidelines: mark, colours from the tokens, type, voice, data credit |

### Services

| Service | Purpose |
|---------|---------|
| `CountryAnalyticsService` | IP geolocation + interaction tracking |
| `ViesValidationService` | Multi-layer cache: Redis → DB → VIES API, fuzzy matching, confidence scoring |
| `SitemapGenerator` | 24-language XML sitemap with locale alternates |
| `TranslationService` | DeepL + DB + cache fallback chain |

### Jobs (Queue)

| Job | Purpose |
|-----|---------|
| `SyncVatRatesFromGithub` | Auto-sync VAT rates from kdeldycke/vat-rates |
| `DetectVatRateChanges` | Compare old/new rates and create VatRateChange records |
| `TranslateText` | DeepL async translation for missing keys |
| `VerifyDataIntegrity` | Data consistency checks |

### API Endpoints

```
GET  /api/v1/countries                # All countries with every rate type
GET  /api/v1/countries/{slug}         # Single country (slug or ISO code)
GET  /api/v1/countries/{slug}/categories # One EU country's rates by category of goods and services
GET  /api/v1/categories               # Categories of goods and services with the range of rates
GET  /api/v1/categories/{slug}        # One category compared across the EU
GET  /api/v1/calculate                # VAT calculation (amount, country, rate_type, mode, date)
POST /api/v1/oss-return               # Taxable amount and VAT per country and rate for an OSS return (quarter, home, sales)
GET  /api/v1/countries/{slug}/history # Every recorded standard rate of a country with its dates
GET  /api/v1/cross-border             # Which VAT applies to a sale (from, to, customer, supply, over_threshold, amount)
POST /api/v1/validate                 # VIES validation
GET  /api/v1/openapi.json             # OpenAPI description of v1
GET  /api/countries                   # All countries (cached 600s)
GET  /api/countries/{slug}            # Single country
POST /api/vat/validation/validate     # Validate VAT number
POST /api/vat/validation/batch        # Batch validate (max 10)
GET  /api/vat/validation/health       # VIES service health
POST /api/mcp                         # MCP server (JSON-RPC)
GET  /api/mcp/server-card             # MCP Server Card (SEP-2127): identity and endpoint, no tools
GET  /.well-known/ai-catalog.json     # AI Catalog pointing at the Server Card
GET  /vat-changes/feed.xml            # Atom feed of recorded and upcoming rate changes (English, sessionless)
GET  /vat-changes/calendar.ics        # The same changes as an iCalendar file (upcoming and the last 24 months)
GET  /styleguide/design.tokens.json   # Design tokens (DTCG 2025.10, generated from app.css)
GET  /styleguide.md                   # DESIGN.md as Markdown
GET  /up                              # Application health check
```

## Key Conventions

### Routing
- Localised routes use `/{locale}/path` prefix for non-English languages
- English (default) has no prefix: `/country/germany`
- Route registration uses a `$registerRoutes` closure applied to both locale-prefixed and root groups
- Language switch: `GET /lang/{locale}`

### Translations
- 24 EU languages supported (all official EU languages)
- Default: English (`en`)
- Translation chain: Cache → Database → DeepL API → Fallback to English
- Language files in `lang/{locale}/ui.php`
- Config: `config/translation.php`
- Languages without DeepL: `ga` (Irish), `hr` (Croatian), `mt` (Maltese)
- `tests/Feature/TranslationCompletenessTest.php` requires every key of `lang/en/ui.php` in all 24 files with the same `:placeholders`. Write a full sentence per case instead of joining fragments, and give a word used after a number the case that sentence needs (see `top_calc.member_states`).

### SEO indexing
- Every supported language is indexable by default (`config/seo.php`); `SEO_INDEXABLE_LOCALES=en,de` limits it. Translated pages are self-canonical and carry hreflang for every indexable language.
- Pages whose body text is English in every language are listed in `SeoPolicy::ENGLISH_BODY_ROUTES`. Their translated URLs canonicalize to the English page, carry no hreflang and appear in the XML sitemap only in English. Remove a route from the list once its page is translated; `tests/Feature/SeoBodyLanguageTest.php` checks the sitemap against the list.
- Social tags: `<x-seo-meta>` writes `og:locale` as `language_TERRITORY` (`SeoPolicy::OG_LOCALES`) with an `og:locale:alternate` per indexable language when the page has hreflang, and `twitter:*` as `name=`. hreflang is skipped on `noindex` pages and on routes without a `locale.` twin; error pages pass `:canonical="false"`. AMP pages pair with the English pages only. `public/images/og-default.png` is rendered from `resources/og/default.html` by `scripts/render-og-image.mjs`.
- Country social images: the country calculator and history pages pass `App\Support\Seo\CountryOgImage::url()` to `<x-seo-meta :image :image-alt>`. `resources/og/country.blade.php` (fonts and flag inlined, text from existing `ui.*` keys, country names from PHP intl) is drawn by headless Chrome through `backstage/laravel-og-image` (`config/og-image.php`) at `/og/{locale}/vat-calculator/{slug}-{version}.png`. The version hashes everything the image shows, so a rate change gives a new URL; files live on the local disk under `og-images/`, are served sessionless with a one-year immutable cache, and fall back to `og-default.png` for five minutes when Chrome fails. Bump `CountryOgImage::TEMPLATE_VERSION` after changing the template. `og-image:countries` (daily at 05:30) draws the missing images; production needs Chrome or Chromium at `CHROME_PATH` (or a running one at `CHROME_URL`).
- Sitemap `lastmod` for template pages is the latest release date in `CHANGELOG.md` (deploys rewrite file times), or the data's own timestamps where a page shows data.
- Titles must fit 30–60 characters and descriptions 70–160 on the landing pages, in every language (`tests/Feature/SeoMetaLengthTest.php`). `App\Support\Seo\MetaTitle` drops a trailing ` | EU VAT Info` when it pushes a title past 60 characters; rewrite the string when that is not enough.
- Shared calculations are indexable only when `CalculationIndexing::isTopCalculation()` accepts them: a top amount (`TopCalculations::AMOUNTS`) at an EU member's standard rate, in either direction, which are exactly the links on the top calculations pages. Every other value is `noindex, follow` and canonicalizes to the country's calculator. Non-canonical segments (`1000.00`, `19.0`) redirect with a 301 (`CanonicalizeSharedCalculation`). The same set is listed in `/sitemaps/calculations.xml`, one entry per language and without sitemap alternates (the pages carry hreflang), so the section stays small.

### Frontend
- **Read `DESIGN.md` before any UI change.** It is the design system and styleguide (tokens, brand surfaces, component recipes, patterns, accessibility rules). `tests/Feature/DesignSystemTest.php` enforces it, and `.claude/skills/design-system` loads it for Claude Code.
- The design system is public at `/styleguide` (reference), `/brand` (brand guidelines, English-only like the styleguide) and `/storybook/` (static Storybook that `yarn build` writes to `public/storybook`, git-ignored and `noindex`; never add a `storybook` route or a `public/styleguide` folder, which would shadow the `/styleguide` route on nginx).
- Storybook (`yarn storybook`, `yarn build-storybook`) shows every styleguide example as a story. `App\Support\DesignSystem\ComponentCatalog` describes each example once for `/styleguide` and Storybook; after changing an example, a component it uses or `app.css`, run `php artisan design-system:storybook` and commit `storybook/` (`StorybookExportTest` fails while it is stale).
- `/styleguide` renders the design system with live examples from `resources/views/styleguide/examples`; `/styleguide/design.tokens.json` (Design Tokens Community Group JSON) and `/styleguide.md` are generated from `resources/css/app.css` and `DESIGN.md` by `App\Support\DesignSystem`, so they never need editing by hand. `tests/Feature/StyleguideTest.php` keeps them in step
- Interactive UI uses **Livewire 4** components with **Alpine.js** (`resources/js/app.js`) for instant client-side feedback — no SPA framework
- Styling: **Tailwind CSS 4** with semantic OKLCH tokens and `app-*` component classes in `resources/css/app.css`; no component library
- Look: solid and institutional — flat EU navy (`brand`) for header, heroes and footer, EU gold only as a thin accent on navy, opaque white surfaces with hairline borders; no glass, blur or decorative gradients
- Shape: `rounded-control` (4px), `rounded-card` (6px), `rounded-panel` (8px); no pill buttons, chips or badges (`rounded-full` is for dots and spinners)
- Dark mode: class-based (`.dark` on `<html>`), driven by the tokens — do not add `dark:` variants, raw palette colours, literal colours or default `shadow-*` utilities
- Icons: `<x-ui.icon name="…">` (inline Lucide paths); flags: `<x-ui.flag :iso="…">` (local SVGs); pagination: return `'pagination.livewire'` from `paginationView()`
- VAT maths: `App\Support\Vat` (PHP) mirrored by `resources/js/vat.js`; keep both in sync
- Numbers in running text: `Country::formatNumber()` and `Country::formatPercent()` write them the way the current language does (5,5 % in French); `Country::formatRate()` stays for URLs, data attributes and machine-readable values.
- Navigation: `App\Support\SiteNavigation` holds the header and Tools menu (`tools()`) and the search dialog's items (`paletteItems()`, cached per locale; bump the cache key when the item shape changes). The header's last link is the VAT history; updates, the MCP server and popular calculations live in the Tools menu. The search dialog matches every typed word against the title, subtitle and keywords (each country's name in the current language through PHP intl) and offers a VAT number check when the query looks like one.
- Alpine cost: Alpine walks every element on start, so keep long lists out of `x-for` and per-row directives. Render the rows in Blade and drive them from one `x-effect` (the calculator's country list, under `wire:ignore`, and the home rates table do this). Lists below the first screen carry `app-deferred` with `[--deferred-size:…]` set to their usual height.
- Preload hints: `AddLinkHeadersForPreloadedAssets` sends the Vite CSS and JS as `Link` headers (for Cloudflare Early Hints); `AddLinkHeaders` adds the discovery links on `/` without replacing them.
- Scripts: production runs behind Cloudflare with Rocket Loader, which defers every script it can rewrite. Every executable `<script>` carries `data-cfasync="false"` (Vite and Livewire add it through `useScriptTagAttributes` in `AppServiceProvider`; write it on inline scripts). `tests/Feature/PageDeliveryTest.php` checks it.
- API errors: everything under `/api` answers errors in JSON, whatever the caller's `Accept` header says (`bootstrap/app.php`). `tests/Feature/ApiErrorsTest.php` covers it.
- Legacy hosts: `RedirectLegacySeoHost` sends web requests on a `SEO_LEGACY_HOSTS` host to the canonical host (301, or 308 for a POST so the method survives). API routes answer on every host without a redirect, so apps and integrations built on the old host keep working.
- Ads: `ADSENSE_ID` (the `ca-pub-…` ID) turns on Google AdSense through `App\Support\AdSense`: `/ads.txt` (sessionless), the `google-adsense-account` meta tag, the ad script on `layouts.app` pages in production only when `AdSense::shouldLoadScriptForRequest()` allows it (never on the embed widget, AMP, `ga`/`mt` unsupported AdSense locales, `noindex` pages, non-VIES validator warnings, or `AdSense::NO_ADS_ROUTES` such as `/about`, `/contact`, `/terms`, `/privacy`, `/donate`, `/oss-vat-return`, `/sitemap`, `/tools`, `/styleguide`, `/brand`, `/entity-map`, `/changelog`, `/vat-calculation/*`, `/top-vat-calculations*`, or error pages setting `@section('ads', 'off')`), the CSP opening for Google's hosts (including `style-src` and `font-src` for Google's CMP), and the advertising sections of the privacy policy. `tests/Feature/AdSenseTest.php` covers it. Publisher trust pages (`/about`, `/contact`, `/terms`) identify UAB BusinessPress as the independent publisher.
- Caching: Livewire marks pages `no-store`; `AllowBackForwardCache` turns that into `no-cache, private` for guests outside the admin, so back and forward navigation restores pages instantly.
- Page cache: with `PAGE_CACHE=true` in production (off by default), `CacheGuestPages` keeps the rendered HTML of the routes in its `ROUTES` list (`pages` store, `storage/framework/cache/pages`) and serves it to visitors without personal state. It sits inside the session, CSRF, locale and header middleware, so only the Livewire and Blade render is skipped; the visitor's own CSRF token is put into the stored page. `PageCacheVersion` works out on every request whether a page is still good: the deploy (asset manifest, cached config, `.env`), the five tables the pages read, the day, and an entry in the default cache store that `cache:clear` drops. After any change nothing is stored for 65 minutes, because the caches inside a page live up to an hour. So never let one live longer, and add a table to `PageCacheVersion::data()` when a listed page starts to read it.
- Pages with personal state: a new session key makes every page of that visitor render as before until it is listed in `CacheGuestPages::PERSONAL_SESSION_KEYS` with the pages that show it. A listed page that starts to read a cookie, the IP address or a request header needs its own check there, or leaves `ROUTES`. `mount()` does not run on a stored page; only `trackCountryView()` is repeated.
- Links that open a new tab end with `<x-ui.new-tab />` (or add `({{ __('ui.opens_new_tab') }})` to their `aria-label`). The language switcher links straight to the current page in each language (`locale_switch_path()`); `/lang/{locale}` stays for old links.
- Structured data: `<x-json-ld :data="[…]">` (never write `@context` in Blade). The visible breadcrumbs (`<x-site-breadcrumbs>`, also through `<x-page-header>`) add their own BreadcrumbList unless the page already rendered one with `<x-json-ld>`, so do not write a second one. The rates Dataset node comes from `App\Support\Seo\DatasetSchema::rates()`; the WebSite node is always `{host}/#website` named "EU VAT Info".
- Freshness: every rate shows its date and source with `<x-rate-freshness :updated="…" :checked="Country::ratesCheckedAt([…])" :eu="…">` (European Commission for members, the open vat-rates dataset otherwise). With a check date it says "Rates checked …", otherwise "Rates updated …". Questions use `<x-faq-list>` with FAQPage JSON-LD built from the same list; country calculator questions come from `App\Support\Vat\CountryFaq`, worked out from the country's data.
- The standard rate on a day: `App\Support\Vat\StandardRateHistory` reads the synced history, the country's current rate and the confirmed changes ahead, up to 12 months. The calculator's date choice, the API's and MCP server's `date`, the `history` endpoint and "In force since" all use it, so do not query `vat_rates` for a period: the dataset splits some in two and ends others a day early. `HistoryCorrections` adds periods the dataset leaves out, with the national source; the seeder applies it after every sync. There is no date for reduced rates, because their history is not recorded.
- Calculator state: `vatCalculator` in `app.js` owns the amount, direction, rate and date after the first load, and the root element carries `wire:ignore.self` so a Livewire render cannot restart it. A new server value reaches the page through `$wire`, never through the `x-data` config; anything the visitor chooses raises `choice`, and an answer that arrives after a newer choice is dropped.
- Reduced, super-reduced and parking rates are not in the synced rate history (it has standard rates only). `App\Support\Vat\RateCorrections` lists the ones that changed after the January 2024 snapshot, checked against the Commission's TEDB (`https://ec.europa.eu/taxation_customs/tedb/ws/`, SOAP `retrieveVatRates`; skip `REGION` and `TEMPORARY_EXEMPTION_RATE` entries) and the Commission's Your Europe rates table, which wins where they disagree. A data migration applies it, guarded so hand-corrected values stay.
- Scheduled changes: `App\Support\Vat\ScheduledChanges` lists the confirmed future changes that move some goods or services to another rate while the country's list of rates stays the same. Add an entry only when it is in an adopted law, with the official link, and call `apply()` from a new migration. `category` is a key of `ui.change_category` in all 24 languages, and every place that words a change must name it (`VatRateChange::categoryLabel()`), because "the reduced rate changes from 21% to 12%" would be wrong. These rows are left out of the stability and comparison counts (`inForce()`) and of the subscriber emails (`wholeRate()`).
- Rates by goods and services: `vat:import-goods-rates` (Mondays 05:20) reads TEDB and `GoodsRateImporter` writes one `VatRateRule` per country, category, rate and note. `App\Support\Vat\GoodsCategories` maps TEDB headings to the categories (names under `ui.goods.names` in all 24 languages), leaves out headings that would mislead (`LEFT_OUT`) holds the goods TEDB does not name, with their national source (`SUPPLEMENTS`), and ends rates whose note names a last day (`ENDINGS`, with the next rate when it is already law). `data/goods-rates.json` seeds a new database; refresh it with `--write-snapshot`. Never edit `vat_rate_rules` by hand: the next import replaces it. What is missing from one answer stays until a second one confirms it. A rate can cover only part of its category, so every surface shows the note with it. A country without a listed rate applies the standard rate *unless* the goods are exempt or listed under another heading; never drop that condition. `VatCategorySeoService` reads the rules for every surface.
- Consultation numbers: `ViesValidationService::validate()` takes an optional `requester` (the caller's own VAT number). With one it always asks VIES, never reads the caches and never puts the consultation number in the shared cache; the requester's number is not stored. The validator page keeps it out of the URL.
- Several items: `vatLines` in `resources/js/app.js` sits inside `vatCalculator` and reuses `calculateVat`; each line is rounded on its own and the totals add the lines, so no new maths exists outside `App\Support\Vat` and `vat.js`.
- Commission check: `vat:check-commission` (Mondays 05:15) reads TEDB through `App\Services\Tedb\TedbClient` for today and 60 days ahead and compares it with every member state's rates (`App\Support\Vat\CommissionComparison`: the figures, not their labels; without regional rates). It never changes a rate. A difference becomes a `RateReport` with origin `commission`, closed by the next check once the rates agree and not filed again after someone dismissed it. A country without a difference today gets `last_verified_at`, written past the model so `updated_at` (sitemap, "last updated") stays the day the rate changed. An answer that is empty or differs for more than nine countries changes nothing and fails; one that leaves out a country fails after recording the others. `Country::ratesCheckedAt()` ignores a check older than the country's last change.
- Rate reports: `RateReportForm` stores a `RateReport` (country, rate type, shown and reported rate, optional source link) for the admin list at `/admin/rate-reports`; it never changes a rate. Keep it free of personal data, or the privacy policy needs a new section.
- Blade: do not open a `@php … @endphp` block after an inline `@php(…)` in the same file; Blade pairs the inline one with the later `@endphp` and swallows the markup between them.
- Print: the header, footer and tab bar carry `print:hidden` and `app.js` prints in the light theme. A page that offers printing hides everything but the result with `print:hidden`.
- VAT number formats: `config/vat-number-formats.php` holds each member state's masks in the Commission's notation (9 digit, L letter, X letter or digit) and a pattern; `App\Support\Vat\VatNumberFormat` describes them and feeds the validator's non-blocking format hint. VIES stays the authority.

### Site archive (`/v1`)
- `public/v1/` is a frozen, static English snapshot of the site as it was before the 5.0 redesign (`main` at `d1670fc`, captured on 29 September 2026). The web server serves its 246 pages directly as `…/index.html`; no Laravel route is involved, so never add a `v1` route.
- Each page is `noindex, nofollow`, shows the archive bar (`public/v1/archive.css`) and loads `public/v1/archive.js`, which answers the old Livewire 3 runtime in the browser: calculations work, picking a calculator country opens that country's archived page, and server actions (VIES checks, filters, sign-ups) show a read-only notice instead of calling a server.
- Links to pages that were not archived (other languages, shared calculations, the API) point to the live site. The footer ("Older version") and the changelog link to `/v1/`.
- It sits outside the design system: do not edit, restyle or reformat it. `tests/Feature/SiteArchiveTest.php` guards that it stays complete, unindexed, self-contained and free of server calls.

### Site archive (`/v2`)
- `public/v2/` is a frozen, static English snapshot of the 5.0 site (`main` at `cf5c6f7`, captured on 10 October 2026): 290 pages served directly as `…/index.html`, so never add a `v2` route. `scripts/archive-site.mjs` made it from a local server of that commit; rerun it only to rebuild the snapshot of that same commit.
- Each page is `noindex, nofollow`, carries the archive bar (`public/v2/archive.css`), links the bar to the same page on the live site and loads `public/v2/archive.js`, which answers the Livewire 4 runtime in the browser: calculations work, picking a calculator country opens that country's archived page, search reads `public/v2/search-index.json`, and every other request (VIES checks, filters, sign-ups, the API and MCP testers) shows a read-only notice instead of reaching a server.
- Assets (the build, fonts, images, flags and `livewire.min.js`) are copies inside `public/v2/`. Links to pages that were not archived (other languages, shared calculations, the API, downloads) point to the live site. The footer ("Previous version" for `/v2/`, "Older version" for `/v1/`) and the changelog link to both archives; `robots.txt` keeps AI crawlers out of both.
- It sits outside the design system: do not edit, restyle or reformat it. `tests/Feature/SiteArchiveV2Test.php` guards that it stays complete, unindexed, self-contained and free of server calls.

### AI discoverability
- `llms.txt` and `llms-full.txt` (`LlmsController`) list every rate type, each member state's VAT number format and the primary sources, built from the database; describe the update schedule as it is (the rate dataset is synced every week).
- Any HTML page answers `Accept: text/markdown` (`MarkdownNegotiation`): the `<main>` content without hidden UI (`x-cloak`, `hidden`, `aria-hidden`) or buttons, with tables, questions as headings and absolute links.
- `/api/v1/countries` and the MCP country tools return `vat_number` (`VatNumberFormat::forCountry`) next to the rates.

### Cross-border sales
- `App\Support\Vat\CrossBorderVat::decide()` holds the rules once, for the page, the API and the MCP tool: a pure decision from seller, customer, business or consumer, what is sold and the yearly limit to a case, an outcome (`charge`, `customer`, `none`, `import`), the country whose VAT applies and the articles of the VAT Directive. Read the articles in the consolidated Directive before changing a case, and change its row in `tests/Feature/CrossBorderVatTest.php` with it.
- It covers the general rules only. What it leaves out is written in `ui.cross.limits` and `ui.cross.exceptions`, which every surface shows; never answer such a case as if it were covered.
- `config/reverse-charge-wording.php` holds the invoice mention in each member state's languages. National law decides the words; its comment names the countries whose words still come from the Directive only.

### OSS return
- A visitor's sales never leave the browser: `/oss-vat-return` is worked out by the Alpine component `ossReturn` in `app.js` and `resources/js/oss.js` (loaded on first use). Never bind the list to Livewire, put it in the address or send it to analytics; the page says "Your sales stay in your browser."
- `App\Support\Vat\OssReturn::summarize()` does the same for the API and the MCP tool `prepare_oss_return`, which store nothing. Change both sides together: `tests/Feature/OssReturnTest.php` runs `tests/fixtures/oss-return.json` through PHP and, with `node --test tests/js/oss.test.mjs`, through JavaScript.
- A sale that cannot be placed is never dropped silently or guessed: it goes to `left_out` with a reason from `OssReturn::REASONS`, which has a text under `ui.oss.reasons`.
- Rates come from `StandardRateHistory` and `ReducedRateHistory` (periods read from TEDB; add one when a reduced rate changes) for the day of the sale; a rate the sale names must be one the country had. The rules are Articles 369f to 369h of the VAT Directive.

### MCP server
- `App\Support\Mcp\VatMcpServer` defines the public MCP server once: name, protocol versions, instructions, rate limits and every tool with its schema and annotations. `Api\McpController` serves it at `POST /api/mcp` (Streamable HTTP, stateless JSON, `throttle:mcp`).
- The discovery documents, the OAuth protected-resource metadata, `llms.txt` and the `/mcp-server` page all read from it, so a new tool needs three changes only: its definition in `VatMcpServer::tools()`, its handler in `McpController`, and its page copy under `ui.mcp_page.tools` in all 24 locales. `tests/Feature/McpServerTest.php` checks that they stay in step.
- Discovery follows the Server Card extension (SEP-2127, `modelcontextprotocol/ext-server-card`: `schema.ts`, `docs/discovery.md`): `VatMcpServer::card()` is served at `/api/mcp/server-card` and `VatMcpServer::aiCatalog()` at `/.well-known/ai-catalog.json`, each with its media type, CORS (`config/cors.php` answers the preflight), a one-hour public cache and an ETag. The card lists no tools or capabilities and its `description` is at most 100 characters (`SUMMARY`). `CATALOG_SPEC_VERSION` follows the published AI Catalog specification, which is `0.9`; the extension's examples already write `1.0`. `/.well-known/mcp/server-card.json` still answers in the older SEP-1649 draft shape for existing clients; point nothing new at it. `tests/Feature/McpDiscoveryTest.php` covers all of it, including the homepage `Link` header.

### Testing
- Framework: **Pest 4** (preferred) with PHPUnit 12 underneath
- Test location: `tests/Feature/` and `tests/Unit/`
- Run tests: `php artisan test` or `./vendor/bin/pest`
- Lint: `./vendor/bin/pint` (Laravel Pint)
- There is no GitHub CI. Run `composer check` (Pint, the full test suite, the Vite and Storybook build) before pushing or merging, and report its result as the test evidence.
- `composer check` clears the cached config, then `scripts/check.php` runs the four checks side by side and prints the whole output of each one that fails. A check must not write a file another one reads. `yarn build` lets a deploy go on without Storybook; the check runs `build:storybook` on its own, so a broken story fails it.

### Admin Panel
- **Filament 5** at `/admin`
- Resources: Country, CountryAnalytic, Banner
- Widgets: Dashboard stats, charts
- Auditing: `owen-it/laravel-auditing` on Country model

## Development Workflow

### Common Commands

```bash
# New worktree: clones vendor and node_modules, makes its own .env and SQLite file, builds the assets
sh scripts/setup-worktree.sh         # Run it once, first; without the built assets the tests fail

# Development (without yarn on the machine, `npm run <script>` does the same)
php artisan serve                    # Start dev server
yarn dev                             # Vite HMR
yarn build                           # Production build
yarn storybook                       # Storybook at http://localhost:6006
php artisan design-system:storybook  # Regenerate the stories after changing an example or app.css

# Testing (clear cached config first: with it, tests run against the real database and refresh it)
composer check                       # Everything before a push: Pint, all tests, the asset and Storybook build
composer check:fast                  # While you work, never as evidence: Pint on uncommitted files, tests outside the `slow` group (tests/Pest.php), no builds
php artisan optimize:clear
php artisan test                     # Run all tests
./vendor/bin/pest                    # Run Pest tests
./vendor/bin/pest --filter=ClassName # Run specific test
./vendor/bin/pint                    # Code style fix
php scripts/heavy.php composer check # The check in the shared queue, see "Working next to other agents"

# Database
php artisan migrate                  # Run migrations
php artisan db:seed                  # Seed data (then applies vat:verify --fix, RateCorrections: current standard, reduced, super-reduced and parking rates, and ScheduledChanges)

# Sitemap
php artisan sitemap:generate         # Or visit /sitemap/generate

# Performance: counts CPU instructions, so it is right on a busy machine and needs no queue or lock
php scripts/measure.php /vat-calculator/germany                    # One warm request: instructions, CPU time, queries
php scripts/measure.php --against=<checkout> /vat-calculator       # Before and after, in this and another checkout

# Cache
php artisan cache:clear
php artisan config:clear
php artisan view:clear

# Queues
php artisan queue:work               # Process jobs
```

### Working next to other agents

Several agents often work here at the same time, each in its own worktree, on one machine.

- Run every heavy command (`composer check`, the full tests, a build with Storybook, headless Chrome) through `php scripts/heavy.php <command>`. It lets two run at once across all worktrees and prints what it waits for; `--status` lists the queue. Use `--alone` for measurements only: it stops everybody else.
- Start it once, in the background, and end your turn: Claude Code wakes you with the result, subagents too. Never look at the queue or a log file in a `sleep` loop. Without background jobs, use one call with the longest timeout.
- While you work, run only the test files of what you change (`./vendor/bin/pest tests/Feature/NameTest.php`), outside the queue. Run `composer check` once, when the change is ready.
- Stop the servers and browsers you started, by process ID. `pkill -f` also hits the other agents' processes.

### Adding a New Feature

**New Livewire page:**
1. Create component: `php artisan make:livewire PageName`
2. Add route in `routes/web.php` inside the `$registerRoutes` closure (so it works for all locales)
3. Create Blade view in `resources/views/livewire/`
4. Add translations to all 24 `lang/{locale}/ui.php` files (or use TranslationService)

**New country tab:**
1. Add tab slug to the `where('tab', '...')` regex in `routes/web.php`
2. Add tab component/partial in the `CountryPage` Livewire component
3. Update sitemap generator to include new tab URLs

**New API endpoint:**
1. Add route to `routes/api.php`
2. Create controller in `app/Http/Controllers/Api/`
3. Create API resource in `app/Http/Resources/`

**New translation key:**
1. Add to `lang/en/ui.php`
2. Run translation job or manually add to all 24 locales
3. Use `__('ui.key_name')` in Blade templates

### Deployment
- Hosted on **Laravel Forge** (auto-deploy on push to `main`)
- Build: Vite compiles assets during deploy
- Queue worker managed by Forge/Supervisor
