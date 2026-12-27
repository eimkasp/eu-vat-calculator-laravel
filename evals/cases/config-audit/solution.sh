join() { sort -f | paste -sd, - | sed 's/,/, /g' | grep . || echo none; }
variables='SEO_LEGACY_HOSTS ADSENSE_ID COOKIEBOT_ID INDEXNOW_KEY CHROME_PATH DEEPL_API_KEY DATA_DOMAIN AUTO_TRANSLATE OG_IMAGE_DISK'

echo "undocumented: $(for name in $variables; do
    grep -qw "$name" .env.example || grep -rqw --include='*.md' --exclude-dir={node_modules,vendor,public,evals,.git} "$name" . || echo "$name"; done | join)"
echo "untested: $(for name in $variables; do
    grep -qw "$name" phpunit.xml || grep -rqw --include='*.php' "$name" tests || echo "$name"; done | join)"
echo "unread: $(for name in seo og-image calculator reverse-charge-wording vat-number-formats translation x402 vat-scenarios sitemap; do
    grep -rqE --include='*.php' "config\(['\"]${name}['\".]" app bootstrap resources routes tests || echo "$name"; done | join)"
