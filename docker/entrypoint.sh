#!/bin/sh
set -e

cd /app

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

echo "Waiting for MySQL at ${DB_HOST:-db}:${DB_PORT:-3306} ..."
php -r '
$host = getenv("DB_HOST") ?: "db";
$port = getenv("DB_PORT") ?: "3306";
$db = getenv("DB_DATABASE") ?: "invoice_extractor";
$user = getenv("DB_USERNAME") ?: "extractor";
$pass = getenv("DB_PASSWORD") ?: "secret";
for ($i = 0; $i < 60; $i++) {
    try {
        new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass);
        exit(0);
    } catch (PDOException $e) {
        sleep(2);
    }
}
fwrite(STDERR, "MySQL did not become reachable in time.\n");
exit(1);
'

php artisan migrate --force

exec "$@"
