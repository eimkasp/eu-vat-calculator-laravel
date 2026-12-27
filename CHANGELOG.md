# Changelog

All notable changes to EU VAT Info are documented here.

---

## [6.8.0] — 2026-12-27 — Finding the MCP server from the domain

### New
- **MCP Server Card** — `/api/mcp/server-card` describes the MCP server the way the final Server Card specification (SEP-2127) does, and `/.well-known/ai-catalog.json` leads clients to it from the domain alone. The earlier card at `/.well-known/mcp/server-card.json` keeps working.

---

## [6.7.2] — 2026-12-25 — Corrected rates, claims and API answers

### Fixed
- **AMP pages** — every reduced rate of a country is listed (Austria has 10% and 13%, not only 10%), the 0% "zero rate" that no country has is gone, and the date is the day the rates were checked instead of today.
- **VAT calculator page** — the heading above "Adding VAT to a net amount" showed a placeholder instead of a text. In all 24 languages.
- **Updates every week** — the footer, the home page, the sitemap and the donate page said the rates are updated daily. They are updated every week.
- **Amounts on the popular calculations pages** — written the way each language does: 1.000 € in German instead of €1,000.
- **VAT number checks** — a very long browser or company name no longer turns a good answer into "service unavailable", and company names in Greek and Cyrillic letters can now be matched, also against Latin letters.
- **Validation API documentation** — says what the API answers when VIES is down (`error_code` is set and `valid` is `false`, so the number may still be valid) and names the fields it really returns, also in the OpenAPI description.
- **x402 payments** — an error is no longer charged, the answer says whether the payment went through, and an encoded address no longer skips the payment.
- **MCP server page** — counts its tools itself: there are nine, not seven.
- **Moving figures behind the headings** — start again after you scroll back to them.

---

## [6.7.1] — 2026-12-22 — API errors in JSON

### Fixed
- **API errors** — a wrong or missing parameter, an unknown country and a wrong path now always get a JSON answer that says what is wrong. Callers that did not ask for JSON were sent to the home page or got an HTML page.
- **No ads on the OSS return** — the ad script no longer loads on the page where you open your sales.

---

## [6.7.0] — 2026-12-22 — VAT per country for the OSS return

### New
- **VAT per country for your OSS return** — `/oss-vat-return` takes a list of sales, pasted from a spreadsheet or opened as a CSV file from a shop, and gives the taxable amount and the VAT per EU country and rate for the quarter's One Stop Shop return. It uses the rate that applied on the day of each sale, converts other currencies, lists the sales that do not belong in the return and why, and saves the result as a CSV file. The sales stay in the browser. In all 24 languages.
- **Due dates** — the page shows the day each quarter's return and payment are due.
- **API and MCP** — `/api/v1/oss-return` and the MCP tool `prepare_oss_return` give the same figures.

### Fixed
- **A cent in the calculator** — amounts that end on exactly half a cent, such as €3.51 including 4% VAT, now give the same figures in the calculator as in the API.

---

## [6.6.0] — 2026-12-22 — Which VAT applies to a sale

### New
- **Which VAT applies to your sale?** — `/cross-border-vat` answers it for any seller and customer inside or outside the EU: whose VAT, at what rate, who pays it, and the words the invoice needs, such as "Autoliquidation" for a French customer. It covers goods, digital services and other services, the €10,000 limit for sales to consumers and the One Stop Shop, and names the articles of the VAT Directive behind each answer. In all 24 languages.
- **API and MCP** — `/api/v1/cross-border` and the MCP tool `get_vat_treatment` give the same answer.

---

## [6.5.0] — 2026-12-22 — The standard VAT rate on any date

### New
- **"Another date" in the calculator** — choose a day and the calculator uses the standard rate a country applied then, with the first and last day of that rate: Germany's 16% in October 2020, or Estonia's 22% in June 2025. A day up to 12 months ahead uses the changes already confirmed. In all 24 languages, and as a link: `/vat-calculator/germany?amount=100&date=2020-10-01`.
- **API and MCP** — `/api/v1/calculate` and the MCP tool `calculate_vat` take a `date`. `/api/v1/countries/{slug}/history` lists every recorded standard rate with its dates, and so does the MCP tool `get_country_vat_rate`.

### Fixed
- **Changing the country** — the calculator keeps the amount and the direction you entered.
- **Ireland's 21%** — the rate history left out the temporary cut from 1 September 2020 to 28 February 2021.
- **"In force since"** — Croatia's 25% was shown as in force since 2023, replacing 25%. It has applied since 1 March 2012, replacing 23%.
- **Rate history for France, Greece, Cyprus and the United Kingdom** — it was in the source data but not on the site.

---

## [6.4.0] — 2026-12-22 — VAT rates by goods and services

### New
- **VAT rates by goods and services** — `/vat-rates/categories` lists food, restaurants, hotels, books, medicines and more than 20 other categories, each with a page that compares the EU countries. `/vat-rates/{country}` lists one country's categories, with what each rate covers. In all 24 languages; the notes on what a rate covers are the Commission's own, in English. The Commission lists Spain's 4% rate without its goods, so those come from the Spanish tax agency.
- **Real goods on the calculators** — under a country's reduced rates, the calculator names what they cover there instead of a general description.
- **API and MCP** — `/api/v1/categories`, `/api/v1/categories/{slug}` and `/api/v1/countries/{slug}/categories`, and the MCP tool `get_vat_rates_by_category`. The list is read from the Commission's database every Monday.

---

## [6.3.0] — 2026-12-22 — Rates checked against the Commission every week

### New
- **Weekly check** — every Monday the rates of all 27 member states are compared with the European Commission's Taxes in Europe Database, for today and for 60 days ahead. A difference goes to a person to review; the check itself changes no rate.
- **"Rates checked"** — the calculators, the map, comparisons and shared results show the day the rates last matched the Commission's, in all 24 languages. The API (`last_checked`), the MCP server and `llms.txt` carry the same date.

---

## [6.2.4] — 2026-12-21 — The publisher's name in the header

### New
- **"Powered by BusinessPress"** — the header names the publisher under the logo on every page and in all 24 languages. EU VAT Info is an independent service and is not affiliated with the European Union.

### Improved
- **Header search** — the search field shrinks when space is short, so it stays visible on desktop in more languages.

---

## [6.2.3] — 2026-12-21 — See which countries change rates in 2027

### New
- **"Changes in 2027" label** — the rates table on the home page marks the countries with a confirmed rate change in 2027 (Croatia, Czech Republic, Denmark, Greece and Latvia) and links each to its changes and their sources.

---

## [6.2.2] — 2026-12-21 — Three more rate changes and a full recheck of the 2027 tracker

### New
- **Three more scheduled rate changes** — `/vat-changes` now lists period products and adult incontinence nappies in Greece from 24% to 13% (1 January 2027), books in Denmark from 25% to 0% (1 July 2027) and balloon flights in the Netherlands from 9% to 21% (1 January 2028), each with a link to the official gazette. The rate type filter offers the zero rate.

### Fixed
- **2027 tracker** — every entry still ahead was checked again on 21 December 2026. Belgium, Denmark, Greece, Italy, the Netherlands and Slovakia have new or updated entries, Germany's tax act has passed the Bundesrat, and France's higher rate on TV subscriptions has passed parliament but is not law yet.

---

## [6.2.1] — 2026-12-21 — The confirmed rate changes for 2027

### New
- **Scheduled rate changes** — `/vat-changes` and its Atom feed and calendar now list the confirmed changes ahead: non-alcoholic drinks in Czech restaurants from 21% to 12% (1 January 2027), heating energy in Croatia from 5% to 13% (1 April 2027), staple foods in Latvia from 12% to 21% (1 July 2027) and food in Sweden from 6% to 12% (1 January 2028). Each names the goods it covers and links to the law or the official notice. They have their own page at `/vat-changes/upcoming`.
- **`applies_to` in the API** — `/api/vat-changes` and the MCP rate changes tool name the goods or services when a change does not cover the whole rate.

### Fixed
- **2027 tracker** — Hungary keeps 5% on new homes with no end date, Croatia's heating energy returns to 13%, and Ireland's vaccine change is still waiting for its bill to be signed.

---

## [6.2.0] — 2026-12-19 — Several numbers, several items and a feed of rate changes

### New
- **Check several VAT numbers at once** — the validator has a "Several numbers" mode: paste up to 10 numbers, one per line with their country prefix, and get each one's status and company name in a table you can download as CSV.
- **Consultation number** — add your own VAT number to a check and VIES returns a consultation number, the official proof that you made the check. The result shows it with your number and prints as a clean one-page record.
- **Several items** — under the calculator, add up amounts at different rates (standard, reduced, 0%) and see the net, VAT and gross totals. It follows the calculator's Add VAT / Remove VAT switch.
- **Rate changes as a feed and a calendar** — `/vat-changes/feed.xml` is an Atom feed of recorded and upcoming changes, and `/vat-changes/calendar.ics` puts them in your calendar. Both are linked from the VAT changes page and `llms.txt`.
- **Report a wrong rate** — every country calculator has a short form to flag a rate, with the figure you believe is right and a source link. Reports store no name, email or IP address.

### Improved
- **Printing** — pages print in the light theme without the header, footer and tab bar.

---

## [6.1.1] — 2026-11-27 — Ireland's rates and the app's privacy section

### Fixed
- **Ireland** — the super-reduced rate (4.8%) and parking rate (13.5%) are gone, because the European Commission's rates table and its TEDB database no longer list them. Ireland shows 23% standard and 9% and 13.5% reduced.
- **Privacy policy** — the section on the mobile app now says what the iOS app does: no analytics, advertising, tracking or device identifiers; favourites and recent calculations stay on the device; a VAT number check sends the number to our server, which logs it with the result, the IP address and the user agent.

---

## [6.1.0] — 2026-11-24 — An entity map for people and AI assistants

### New
- **Entity map** — one page, `/entity-map`, defines EU VAT Info, its tools, prices, terms, rate types and sources once, each with a passage quoted from the site and structured data for every entity. It lists every member state's standard rate and is built from the database, so it follows the rates.
- **`php artisan entity-map:verify`** — checks every passage against the page it quotes (add `--live` to read the live site), so a definition cannot drift from the site unnoticed.

---

## [6.0.0] — 2026-10-23 — A new look, built around the numbers

### Improved
- **A new look across the whole site** — cool paper, blue-grey ink and fine rules replace the navy and gold, with one cobalt colour for everything you can press. Headings are set in Familjen Grotesk, text in IBM Plex Sans and VAT numbers, codes and API paths in JetBrains Mono, all served from this site.
- **Pages open on the rates themselves** — behind the calculator and validator headings, a field of characters rises into one column per member state, each as tall as its standard rate. It replaces the mountain photograph, stays still if you prefer reduced motion and pauses when you scroll past it.
- **The answer reads at a glance** — the calculator's total is set larger, with a strip of fifty cells under it showing how much of the total is VAT.
- **Buttons that feel like keys** — buttons and options press in when you choose them, and the chosen rate or amount stays pressed.
- **Calmer headings** — headings and their introductions line up on the left, the small capital labels above headings are gone, and details that were run together with dots now sit on their own.
- **Easier to see where you are** — the current section has a cobalt underline, the keyboard focus ring is cobalt everywhere, and the edges of input fields are darker so they stand out from the page.
- **Dark mode to match** — every page has a graphite dark theme built from the same colours.
- **Design system** — the style guide, the brand page, Storybook and the social preview image show the new system, and `DESIGN.md` documents it.

### Fixed
- The VAT map now shows a focus ring on the country you reach with the keyboard.
- Long button labels on country pages no longer wrap onto two lines on small phones.

---

## [5.4.0] — 2026-10-13 — Quicker to answer, easier to find your way

### Improved
- **The calculator is ready sooner** — the country list is part of the page instead of being built in the browser, and the rates table filters with one check instead of one per row, so the calculator and the home page react about a third sooner on a mid-range phone (blocking time 448 → 310 ms on a country calculator, 497 → about 360 ms on the home page).
- **The total on a phone's first screen** — on phones the calculator shows the total right under the amount, so you see the answer without scrolling.
- **Search finds more** — the search dialog matches every word you type, finds countries by their name in your language, opens each country's validator and rate history, and checks a VAT number when you type one, such as DE123456789.
- **Clearer navigation** — the header links to the VAT history, the Tools menu holds updates, the MCP server and popular calculations, and the tools page lists the VAT guides.
- **For developers** — the API page documents the rates and calculator API with sample responses, and the dataset page links the REST API and the MCP server.
- **A validator result you can act on** — a valid number shows the date VIES checked it, with links to that country's calculator and the B2B services guide; each country's validator shows its own number format as the example.
- **Calmer pages** — one main button per page, tighter rows in the rates and format tables, tables that fit a phone on comparisons and shared calculations, the rate change filter only offers rate types that have changes, and the date line above the map, the comparison and the popular calculations no longer touches the card below it.
- **Numbers in your language** — rates and multipliers in the country questions are written the way each language writes them (5,5 % in French).
- **Honest freshness** — the home page and the footer say the rates are checked every week, which is how often the dataset is synced.

### Fixed
- The rate change pages lead back to the VAT history in their breadcrumbs, and the comparison breadcrumbs no longer link to the home page twice.
- The footer no longer lists the PDF tools link twice.
- Pages send their stylesheet and script as preload hints, so a CDN with Early Hints can start fetching them before the page arrives.

---

## [5.3.0] — 2026-10-12 — Faster, steadier and easier to use with a keyboard

### Improved
- **The calculator responds sooner** — the page scripts no longer wait for Cloudflare's script loader, so the calculator, the theme and dark mode are ready as soon as the page is.
- **Back and forward are instant** — going back to a page you just left restores it straight away instead of loading it again.
- **No jump when the font arrives** — text first shows in a font sized like Inter, so headings and paragraphs no longer move when it loads (on the Maltese calculator this layout shift drops from 0.11 to none).
- **A lighter map** — the Europe map is 40% smaller with the same shapes, so the map and calculator pages load less.
- **The header fits every language** — in Bulgarian, Estonian, Maltese, Spanish, Greek, Lithuanian and Portuguese the desktop header no longer pushes the page sideways; below 1280px the menu button holds the navigation and the search field stays visible.
- **Language links open the same page** — choosing a language opens the page you are on in that language, with ordinary links instead of a list that switches as you scroll it.
- **Keyboard and screen reader fixes** — the country picker and the search dialog give focus back where it was, the search dialog keeps focus inside it, the add or remove VAT switch works with the arrow keys, wide tables scroll with the keyboard, validator errors are read with their field, results are announced briefly instead of in full, links that open a new tab say so, and the clear buttons are easier to tap.
- **Clearer pages in search and social previews** — each rate change has a dated title and a full description, every page names its language and translations for social previews, the share image follows the current design, and breadcrumbs, the dataset and the site name are described the same way everywhere.
- **More for AI assistants** — llms.txt lists the VAT guides and the country comparisons, and llms-full.txt lists the rate changes of the last 24 months; every page links its Markdown version.

### Fixed
- Translated pages no longer point to AMP pages in English, pages with no translation or with noindex no longer list other languages, and the 404 page no longer names a canonical address.
- The sitemap lists the changelog, privacy, donation and Chrome extension pages, leaves out the empty categories section, and dates pages by their last release instead of the last deploy.
- Percentage points in the rate history are written the way each language writes them.

---

## [5.2.0] — 2026-10-12 — The design system and brand, in one place

### Added
- **The country calculator pieces in the design system** — the [design system reference](/styleguide) now shows the country heading, the rate reference, VAT on common amounts, the questions list and the VAT number format hint, with code you can copy.
- **Brand guidelines** — [/brand](/brand) shows the mark (with an SVG to download), the colours, the type and the voice of EU VAT Info, and how to credit our VAT data.
- **A Storybook for developers** — every component and pattern is also a story at [/storybook](/storybook/), built from the same templates as the site, with a light and dark switch and an accessibility check on each one.

### Improved
- **Clearer design system figures** — the reference counts its live examples and components, and lists how the stories are made and how to run them.

---

## [5.1.1] — 2026-10-11 — A calmer calculator heading

### Improved
- **Everything on one line** — on each country calculator, the heading, the rates, the calculator and the sections below now start and end on the same edges, and the country's flag sits beside "EU member" instead of pushing the heading in.
- **Common amounts in an even row** — the five amounts fill one row under the amount field at every screen size.
- **Reduced rates read clearly on phones** — two reduced rates stack one above the other instead of breaking across lines.

---

## [5.1.0] — 2026-10-11 — A calculator and validator you can check

### Added
- **The date and the source next to every rate** — the calculator, each country's rate table, shared calculations, comparisons, the VAT map and the popular calculations now say when the rates were last updated and link to where they come from: the European Commission for EU countries.
- **Common amounts in one tap** — choose 100, 500, 1,000, 5,000 or 10,000 under the amount field instead of typing it.
- **Since when a rate applies** — each country's standard rate shows the date it took effect and the rate it replaced, with a link to the full rate history.
- **VAT on common amounts for every country** — a table of €100 to €10,000 with VAT added and removed, each figure opening its full calculation.
- **Answers to the common questions** — every country calculator answers what the rate is, how to add and remove VAT, when the rate last changed and what a VAT number looks like, worked out from that country's own figures.
- **Real VAT number formats** — the validator shows each country's exact format, such as DE999999999 or NL999999999B99, with a table of all 27 member states, and points out a number that does not fit its country's format before you check it.

### Improved
- **Clearer search results in every language** — page titles and descriptions now fit what search engines show, in all 24 languages.
- **The rate history in the site map** — the year pages before 2000 open again, and the popular calculations are listed for search engines.
- **Better answers in AI assistants** — the AI guide (llms.txt), the API and the MCP server now give every rate type, each country's VAT number format and the sources behind them, and any page can be read as clean Markdown with its tables and questions intact.
- **Faster first view** — pages send less markup, and the sections further down, such as the questions, the format table and the footer, are laid out only as you scroll to them, while staying fully readable for search engines and screen readers.
- **Easier on phones and keyboards** — the comparison table can be scrolled with the keyboard, page regions have unique names for screen readers, long translated site names no longer push the header off the screen, and on phones the country flag sits beside the calculator heading so the text lines up with the rest of the page.

### Fixed
- Reduced rates now match the European Commission's tax database: Estonia 9% and 13%, Finland 10% and 13.5%, Lithuania 5% and 12%, Romania 11% and Slovakia 5% and 19%. Austria's 4.9% rate on basic foods from 1 July 2026, Cyprus's 3% rate, Greece's 4% rate and Malta's 12% rate are listed too.
- A fresh installation showed outdated standard rates for Estonia, Finland, Romania and Slovakia until the rates were refreshed.

---

## [5.0.3] — 2026-10-10 — The 5.0 site, preserved

### Added
- **A second archive** — EU VAT Info 5.0 as it looked on 10 October 2026 stays online as a read-only archive at [/v2](/v2/), next to the [/v1](/v1/) archive of the site before the redesign. Calculations, the country picker and search still work there; VAT number checks, filters and sign-ups point you to the current site.

---

## [5.0.2] — 2026-10-01 — Every language and popular calculations in search

### Added
- **Every language is open to search engines** — translated pages in all 24 languages can now appear in Google, each linked to its translations. Pages that are still English-only point search engines to their English version.
- **Popular calculations can be found in search** — VAT on the top amounts, from €100 to €10,000, at each country's standard rate now has its own page in every language. Other amounts still work and can be shared, but stay out of search results.

### Improved
- **Tidier calculation links** — addresses such as `/vat-calculation/germany/1000.00/19.00/exclude` now redirect to `/vat-calculation/germany/1000/19/exclude`, and the share button builds the short form directly.
- **A fuller site map for search engines** — the top calculation pages and the MCP server page are listed, and each page is listed in exactly the languages it is translated into.

---

## [5.0.1] — 2026-09-29 — A more polished site and better AI connections

### Added
- **A public design system** — the [design system reference](/styleguide) shows every colour, type style, component and page pattern the site is built from, with code you can copy. The same tokens download as a Design Tokens file and the full guide reads as Markdown, so AI coding agents can build with it too.

### Improved
- **A clearer MCP server page** — step-by-step setup for Claude, Claude Code, VS Code and Cursor, a live request tester and a plain description of every tool, in all 24 languages.
- **A sixth MCP tool** — AI assistants can now list recorded and upcoming VAT rate changes, and every tool returns structured results that newer clients read directly.
- **Easier for AI assistants to find and use** — llms.txt, the API catalog, the MCP server card and the agent skill guides now point to the current API, its OpenAPI description and every tool.
- **Richer search results** — the VAT calculator, the API documentation and the MCP server page now describe themselves to search engines.
- **One consistent look on every page** — rate histories, yearly and upcoming VAT changes, category comparisons, scenario guides, the dataset, the API documentation, the donate page, the Chrome extension page and the privacy policy now share the same layout, icons and number formats as the rest of the site.
- **Calmer, more consistent wording** — menus, headings and buttons use sentence case throughout, and rates read 19% instead of 19.00%.
- **Better on phones** — the rates table on the home page fits the screen with each country's reduced rates underneath, and the end of every page scrolls clear of the tab bar.
- **A more useful site map** — pages and developer resources sit in two balanced columns, and link arrows no longer wrap onto a line of their own.

### Fixed
- The site map showed stray code next to each country flag.
- Links to the privacy policy in the site's machine-readable settings pointed to a page that does not exist.
- The "On this page" links in the API documentation went nowhere, and the example request was cut off.
- The VAT map table and the site map were labelled "EU" while also listing other European countries.
- The header search box cut off its own label.

---

## [5.0.0] — 2026-09-29 — A faster, clearer EU VAT Info

### Added
- **A new, more professional look** — a solid EU navy and gold identity with crisp, square-cornered controls, clean white cards and clear tables, so rates and totals are easier to read and feel more trustworthy.
- **Dark mode** — the site follows your device's light or dark setting, and you can switch it any time from the header.
- **Instant search** — press ⌘K, Ctrl K or / on any page to jump straight to a country calculator or tool.
- **Open a shared calculation in the calculator** — shared result pages now reopen in the full calculator with the same amount, rate and direction.
- **Widget builder** — choose a country and a vertical or horizontal layout, see a live preview and copy the embed code in one click.
- **Recent lookups** — the VAT number validator remembers your latest checks on your own device, so you can re-run them with one click.
- **The previous version, preserved** — the site as it looked before this redesign stays online as a read-only archive at [/v1](/v1/), so you can follow how EU VAT Info has evolved.

### Improved
- Every page has been redesigned with one consistent, accessible look, including clearer tables, larger touch targets and visible keyboard focus.
- The VAT calculator updates results instantly as you type and understands both 1,234.56 and 1.234,56.
- The VAT map can be explored with a keyboard and screen reader, and every colour is backed by a ranked table.
- The VAT number validator detects the country from the prefix and explains results in plain language, including when a member state does not publish company details.
- Pages load faster: fonts and flags are served from our own servers and background images are three times smaller.
- All new interface text is available in the 24 official EU languages, including page navigation on the rate history.
- Code examples on the API and MCP pages can be scrolled with the keyboard, and their copy buttons are announced by screen readers.

### Fixed
- Countries with more than one reduced rate, such as Austria (10% and 13%), now show every rate instead of an average.
- Bulgaria now uses the euro.
- A valid VAT number is no longer shown as invalid when a member state's system is temporarily unavailable.
- Greek VAT numbers are checked with the EL prefix that VIES expects.
- Shared calculation pages now calculate "remove VAT" comparisons correctly and show each country's own currency.
- The embeddable widget can be placed on other websites again.
- Fixed a security issue on the VAT number validator page.
- Text on the donate page that was nearly invisible in light mode is readable again.

---

## [4.1.0] — 2026-04-29 — Shareable calculations

### Added
- **Shareable calculation links** — every VAT calculation gets its own unique URL. Copy and send it to your accountant, client, or colleague and they'll see the exact same breakdown — country, amount, rate, and direction all preserved.
- **Popular VAT calculations** — browse ready-made VAT breakdowns for the most common amounts (€100, €500, €1,000, €5,000…) across all 27 EU countries. No typing required, just click and see.
- **This changelog** — you can now track what's new without digging through anything.

### Improved
- Every country's VAT calculator page now shows a clearer title and description including the exact standard rate, making it much easier to find the right page in search results.
- The VAT rate change history page now surfaces in search results with richer information, so you can see at a glance that it covers all 27 EU countries.

---

## [4.0.0] — 2025-07-17 — Accessibility & Usability

### Improved
- Text on country hero images now has stronger contrast so it stays readable regardless of how dark or light the flag colours are.
- Animations and transitions now respect your operating system's "reduce motion" preference — no more spinning or sliding if you've asked your device to keep things still.

### Fixed
- "Skip to content" link now works correctly for keyboard and screen-reader users.
- Navigation focus rings are clearly visible again when using the keyboard to move through the site.

---

## [3.0.0] — 2026-04-01 — Trust & Transparency

### Added
- Trust badges on the homepage and calculator pages: **Official European Commission data**, **Always free**, **All 27 EU countries**, **No sign-up required** — so you know exactly what you're getting.

### Fixed
- VAT calculator pages in all 24 EU languages now correctly show translated titles and descriptions in search results, not English text.
- Country selector dropdowns now work correctly with screen readers and other assistive technology.

---

## [2.0.0] — 2026-04-01 — Homepage Refresh

### Added
- New headline and introduction on the homepage — first-time visitors can now immediately understand what EU VAT Info is and what it does.

### Improved
- Mobile layout across calculator pages — better spacing, larger tap targets, and improved readability on small screens.

---

## [1.0.0] — 2026-04-01 — Launch

### Added
- Full support for all 24 official EU languages — the entire site adapts to your preferred language automatically.
- VAT calculator for all 27 EU countries with standard, reduced, super-reduced, and parking rates.
- VIES VAT number validator to verify EU business VAT registrations instantly.
- Interactive Europe map showing current VAT rates at a glance.
- VAT rate change history going back to 2000.
- DaisyUI theme had placeholder test colors (`#ff00ff`, `#00ff00`) — replaced with brand palette
  (`secondary: #0EA5E9`, `neutral: #374151`, `warning: #F59E0B`)
- Country rates table heading hardcoded English — replaced with translation calls
- FAQ accordion on country page had no ARIA attributes — added full accordion ARIA pattern
  (`aria-expanded`, `aria-controls`, `role="region"`, `aria-hidden` on decorative SVG)
