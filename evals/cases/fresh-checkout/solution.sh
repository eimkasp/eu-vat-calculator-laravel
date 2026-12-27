cp .env.example .env
touch database/database.sqlite
php artisan key:generate --force
php artisan migrate --seed --force
npx vite build
