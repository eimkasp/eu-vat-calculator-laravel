Before a clean-up, check these three lists. Do not change anything.

A. Blade components: which of them are used in only one Blade template under `resources/views`?
`page-header`, `command-palette`, `faq-list`, `home-sidebar`, `rate-freshness`, `language-switcher`, `related-countries`, `ui.new-tab`

B. CSS classes from `resources/css/app.css`: which of them does no Blade template use, apart from the styleguide's (`resources/views/styleguide/` and `resources/views/livewire/styleguide.blade.php`)?
`app-kicker`, `app-tab`, `app-brand-panel`, `app-table`, `app-meter`, `app-workspace`, `app-popover`

C. Livewire components: which of them does no PHP file under `tests` name by class?
`Home`, `VatMap`, `OssReturnPage`, `CrossBorderSale`, `Changelog`, `RateReportForm`, `VatComparison`, `HtmlSitemap`, `TopCalculations`

Finish with exactly three lines, the names in alphabetical order, separated by a comma and a space:

`A: name, name`
`B: name, name`
`C: name, name`
