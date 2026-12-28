cp .env.example .env
touch database/database.sqlite
php artisan key:generate --force
php artisan migrate --seed --force
npx vite build
sed -i '' 's/REPORTS_PER_HOUR = 5/REPORTS_PER_HOUR = 3/' app/Livewire/RateReportForm.php
