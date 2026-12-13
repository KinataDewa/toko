#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/html"
cd "${APP_DIR}"

# Ensure required writable directories exist (important on fresh volume mounts)
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache
fi

# Ensure public/storage symlink points to storage/app/public
ln -sfn "${APP_DIR}/storage/app/public" "${APP_DIR}/public/storage"

run_as_app() {
    if [ "$(id -u)" = "0" ]; then
        su-exec www-data "$@"
    else
        "$@"
    fi
}

# Ensure APP_KEY is available (persisted in storage volume if not supplied externally)
if [ -z "${APP_KEY:-}" ]; then
    ENV_APP_KEY=""
    if [ -f "${APP_DIR}/.env" ]; then
        ENV_APP_KEY="$(grep -E '^APP_KEY=' "${APP_DIR}/.env" | tail -n 1 | cut -d '=' -f 2- || true)"
    fi

    if [ -z "${ENV_APP_KEY}" ]; then
        KEY_FILE="${APP_DIR}/storage/app/.app_key"
        if [ ! -s "${KEY_FILE}" ]; then
            echo "[entrypoint] APP_KEY is not set; generating a persistent key in storage/app/.app_key." >&2
            echo "[entrypoint] For production deployments, set APP_KEY explicitly via environment variables." >&2
            GENERATED_KEY="$(php -r 'echo "base64:" . base64_encode(random_bytes(32));')"
            printf '%s\n' "${GENERATED_KEY}" > "${KEY_FILE}"
            chmod 600 "${KEY_FILE}"
            if [ "$(id -u)" = "0" ]; then
                chown www-data:www-data "${KEY_FILE}"
            fi
        fi
        APP_KEY="$(tr -d '\r\n' < "${KEY_FILE}")"
        export APP_KEY
    fi
fi

# Ensure SQLite file exists if SQLite driver is selected
DB_CONN="${DB_CONNECTION:-sqlite}"
if [ "${DB_CONN}" = "sqlite" ]; then
    SQLITE_PATH="${DB_DATABASE:-${APP_DIR}/database/database.sqlite}"
    if [ "${SQLITE_PATH}" != ":memory:" ]; then
        mkdir -p "$(dirname "${SQLITE_PATH}")"
        if [ ! -f "${SQLITE_PATH}" ]; then
            touch "${SQLITE_PATH}"
        fi
        if [ "$(id -u)" = "0" ]; then
            chown www-data:www-data "${SQLITE_PATH}"
        fi
    fi
fi

# Wait for network database when migrations are enabled
if [ "${RUN_MIGRATIONS:-false}" = "true" ] && [ "${DB_CONN}" != "sqlite" ]; then
    echo "[entrypoint] Waiting for ${DB_CONN} database at ${DB_HOST:-db}:${DB_PORT:-3306}..."
    php -r '
        $driver = getenv("DB_CONNECTION") ?: "mysql";
        $host = getenv("DB_HOST") ?: "db";
        $port = getenv("DB_PORT") ?: ($driver === "pgsql" ? "5432" : "3306");
        $db = getenv("DB_DATABASE") ?: "toko";
        $user = getenv("DB_USERNAME") ?: "root";
        $pass = getenv("DB_PASSWORD") ?: "";
        $pdoDriver = $driver === "mariadb" ? "mysql" : $driver;
        $dsn = "{$pdoDriver}:host={$host};port={$port};dbname={$db}";

        for ($i = 1; $i <= 30; $i++) {
            try {
                new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
                exit(0);
            } catch (Throwable $e) {
                if ($i === 30) {
                    fwrite(STDERR, "[entrypoint] Database connection failed: " . $e->getMessage() . PHP_EOL);
                    exit(1);
                }
                sleep(1);
            }
        }
    '
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "[entrypoint] Running database migrations..."
    run_as_app php artisan migrate --force --no-interaction
fi

# Cache or clear Laravel configuration when starting the web server
if [ "${1:-}" = "/usr/bin/supervisord" ] || [ "${1:-}" = "supervisord" ]; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "[entrypoint] Caching Laravel configuration, routes, and views..."
        run_as_app php artisan optimize --no-interaction
    else
        run_as_app php artisan optimize:clear --no-interaction
    fi
    exec "$@"
fi

exec_cmd() {
    if [ "$(id -u)" = "0" ]; then
        exec su-exec www-data "$@"
    else
        exec "$@"
    fi
}

exec_cmd "$@"
