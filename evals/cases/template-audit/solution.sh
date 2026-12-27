join() { sort -f | paste -sd, - | sed 's/,/, /g'; }
views=(-r --include='*.blade.php' resources/views)

echo "A: $(for name in bg-brand-soft shadow-key shadow-card shadow-workflow shadow-floating bg-code on-brand text-success; do
    grep -lE "(^|[^a-zA-Z0-9-])$name([^a-zA-Z0-9-]|\$)" "${views[@]}" | grep -qvE '^resources/views/(livewire/styleguide\.blade\.php|styleguide/)' || echo "$name"; done | join)"
echo "B: $(for name in arrow-down-right building external keyboard server rss table; do
    grep -rlE --include='*.php' "['\"]$name['\"]" resources/views app | grep -qv 'ui/icon.blade.php' || echo "$name"; done | join)"
echo "C: $(for name in breadcrumbs banner-display compare-picker toasts goods-country-links useful-vat-links; do
    grep -qE "<x-$name([^a-zA-Z0-9.-]|\$)" "${views[@]}" || echo "$name"; done | join)"
