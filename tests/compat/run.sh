#!/usr/bin/env bash
#
# Installs the committed plugin with the latest WooCommerce in a throwaway
# WordPress site and checks that order events send the expected SMS requests.
#
# Meant for CI or a disposable container: it needs root (or sudo) to point
# app.notify.lk at a local mock server, so no real SMS can be sent.
#
# Needs: php, wp, git, python3, openssl and a MySQL server.
# Env:   WP_VERSION (default latest), DB_HOST, DB_USER, DB_PASS, DB_NAME

set -euo pipefail

repo="$(cd "$(dirname "$0")/../.." && pwd)"
slug=notifylk-sms-for-woocommerce
work="$(mktemp -d)"
site="$work/site"
export MOCK_LOG="$work/requests.jsonl"
SUDO=""
[ "$(id -u)" -eq 0 ] || SUDO=sudo

wp_bin="$(command -v wp)"
wp() { php -d memory_limit=512M "$wp_bin" --allow-root --path="$site" "$@"; }

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=app.notify.lk" \
    -addext "subjectAltName=DNS:app.notify.lk" \
    -keyout "$work/key.pem" -out "$work/cert.pem" 2>/dev/null

echo "127.0.0.1 app.notify.lk" | $SUDO tee -a /etc/hosts >/dev/null
touch "$MOCK_LOG"
$SUDO python3 "$repo/tests/compat/mock-server.py" "$work/cert.pem" "$work/key.pem" "$MOCK_LOG" &
trap '$SUDO kill $! 2>/dev/null || true' EXIT

wp core download --version="${WP_VERSION:-latest}"
wp config create --dbhost="${DB_HOST:-127.0.0.1}" --dbuser="${DB_USER:-root}" \
    --dbpass="${DB_PASS:-root}" --dbname="${DB_NAME:-wordpress}" --skip-check
wp core install --url=http://example.test --title=Test --admin_user=admin \
    --admin_password=admin --admin_email=admin@example.com --skip-email
wp plugin install woocommerce --activate
# WooCommerce redirects the next admin request to its setup page, which would
# end the activation below early without an error.
wp transient delete _wc_activation_redirect

# Same file selection as the package published to WordPress.org.
mkdir "$site/wp-content/plugins/$slug"
git -c safe.directory="$repo" -C "$repo" archive HEAD | tar x -C "$site/wp-content/plugins/$slug"
wp plugin activate "$slug"
wp plugin is-active "$slug" || { echo "The plugin did not activate." >&2; exit 1; }

p=notifylk_sms_woo_
wp option update ${p}user_id test-user
wp option update ${p}api_key test-key
wp option update ${p}from_id TestSender
wp option update ${p}send_sms_processing yes
wp option update ${p}processing_sms_template \
    'Hi {{first_name}} {{last_name}}, #{{order_id}} is {{order_status}} ({{billing_city}}, {{customer_phone}})'
wp option update ${p}enable_admin_sms yes
wp option update ${p}admin_sms_recipients '0711111111, 0722222222'
wp option update ${p}admin_sms_template 'New order #{{order_id}}'
wp option update ${p}enable_notes_sms yes
wp option update ${p}note_sms_template 'Note: '

echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version), PHP $(php -r 'echo PHP_VERSION;')"

for HPOS in yes no; do
    export HPOS
    echo "== High-Performance Order Storage: $HPOS"
    wp option update woocommerce_custom_orders_table_enabled "$HPOS"
    php -d memory_limit=512M -d curl.cainfo="$work/cert.pem" "$wp_bin" --allow-root --path="$site" \
        eval-file "$repo/tests/compat/test-order-sms.php"
done

echo "== Settings page"
wp eval-file "$repo/tests/compat/test-settings.php"
