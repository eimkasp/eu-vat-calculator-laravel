# A working copy that has been around: its .env still names the site's previous host.
sed -i '' -e 's#^SEO_CANONICAL_URL=.*#SEO_CANONICAL_URL=https://vat.businesspress.io#' -e 's#^APP_URL=.*#APP_URL=http://127.0.0.1:8000#' .env
