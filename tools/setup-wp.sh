#!/usr/bin/env bash
set -euo pipefail
# Dedicated disposable database only. This script never resets an existing installation.
WP_PATH=${WP_PATH:-/tmp/bil-wordpress}
WP_VERSION=${WP_VERSION:-7.1.5}
WP_DB_NAME=${WP_DB_NAME:-bil_test}
case "$WP_DB_NAME" in
  bil_test|bil_package_*) ;;
  *) echo 'Only dedicated bil_test/bil_package_* databases are allowed.' >&2; exit 1 ;;
esac
mkdir -p "$WP_PATH"
if [ ! -f /tmp/bil-wp-cli.phar ]; then
  curl -fsSL https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar -o /tmp/bil-wp-cli.phar
fi
echo '9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161  /tmp/bil-wp-cli.phar' | sha256sum -c -
wp() { php /tmp/bil-wp-cli.phar --allow-root --path="$WP_PATH" "$@"; }
if [ ! -f "$WP_PATH/wp-load.php" ]; then
  wp core download --version="$WP_VERSION" --skip-content
fi
wp core verify-checksums --version="$WP_VERSION"
if [ ! -f "$WP_PATH/wp-config.php" ]; then
  wp config create --dbname="$WP_DB_NAME" --dbuser=root --dbpass="${WP_DB_PASSWORD:-test}" --dbhost="${WP_DB_HOST:-127.0.0.1}" --skip-check
fi
if ! wp core is-installed; then
  wp core install --url=http://bil.test --title='BIL synthetic tests' --admin_user=bil_test --admin_password=local-test-only --admin_email=synthetic@example.test --skip-email
fi
