sed -i '' 's#oklch(0.53 0.15 48)#oklch(0.5 0.15 48)#' resources/css/app.css DESIGN.md
hex=$(php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo strtoupper(App\Support\DesignSystem\TokenDocument::current()->toArray()["color"]["semantic"]["warning"]["\$value"]["hex"]);')
sed -i '' "s/^  warning: .*/  warning: \"$hex\"/" DESIGN.md
SEO_CANONICAL_URL=https://eu-vat.info php artisan design-system:storybook
