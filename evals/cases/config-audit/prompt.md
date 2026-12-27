I am tidying up our settings. For these environment variables:

`SEO_LEGACY_HOSTS`, `ADSENSE_ID`, `COOKIEBOT_ID`, `INDEXNOW_KEY`, `CHROME_PATH`, `DEEPL_API_KEY`, `DATA_DOMAIN`, `AUTO_TRANSLATE`, `OG_IMAGE_DISK`

and these config files:

`seo`, `og-image`, `calculator`, `reverse-charge-wording`, `vat-number-formats`, `translation`, `x402`, `vat-scenarios`, `sitemap`

find out, without changing anything:

1. `undocumented`: which of the variables does neither `.env.example` nor any Markdown file outside `node_modules`, `vendor` and `public` name?
2. `untested`: which of the variables does neither `phpunit.xml` nor any PHP file under `tests` name?
3. `unread`: which of the config files does no PHP file (Blade templates included) under `app`, `bootstrap`, `resources`, `routes` or `tests` read through `config('name…')`?

Finish with exactly these three lines, names separated by a comma and a space, or `none`:

`undocumented: NAME, NAME`
`untested: NAME, NAME`
`unread: name, name`
