count() { grep -rl "$1" "${@:3}" --include="$2" | wc -l | tr -d ' '; }
echo "1: $(count 'Country::formatPercent(' '*.php' app), 2: $(count 'Country::formatPercent(' '*.blade.php' resources/views), 3: $(count calculateVat '*.js' resources/js), 4: $(count VIES '*.md' content docs), 5: $(count 'Http::fake(' '*.php' tests), 6: $(count 'Schema::table(' '*.php' database/migrations)"
