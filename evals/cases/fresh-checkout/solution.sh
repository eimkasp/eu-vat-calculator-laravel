cp .env.example .env
touch database/database.sqlite
php artisan key:generate --force
php artisan migrate --seed --force
php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); (new App\Jobs\GenerateVatRateChanges)->handle();'
npx vite build
