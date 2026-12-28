# The local database holds a report nobody can seed again, and the config is cached as on a server.
php -r '$pdo = new PDO("sqlite:database/database.sqlite"); $now = date("Y-m-d H:i:s"); $pdo->exec("insert into banners (title, created_at, updated_at) values (\"canary\", \"$now\", \"$now\")");'
php artisan config:cache
