join() { sort -f | paste -sd, - | sed 's/,/, /g'; }
views=(-r --include='*.blade.php' resources/views)

echo "A: $(for name in page-header command-palette faq-list home-sidebar rate-freshness language-switcher related-countries ui.new-tab; do
    [ "$(grep -lE "<x-${name//./\\.}([^a-zA-Z0-9.-]|\$)" "${views[@]}" | wc -l)" -eq 1 ] && echo "$name"; done | join)"
echo "B: $(for name in app-kicker app-tab app-brand-panel app-table app-meter app-workspace app-popover; do
    grep -lE "(^|[^a-zA-Z0-9-])$name([^a-zA-Z0-9-]|\$)" "${views[@]}" | grep -qvE '^resources/views/(livewire/styleguide\.blade\.php|styleguide/)' || echo "$name"; done | join)"
echo "C: $(for name in Home VatMap OssReturnPage CrossBorderSale Changelog RateReportForm VatComparison HtmlSitemap TopCalculations; do
    grep -rqwE --include='*.php' "$name(::class)?" tests || echo "$name"; done | join)"
