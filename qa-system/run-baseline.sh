#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WP=/home/user/.cache/wsm-live/wp
CLI=/home/user/.cache/wsm-live/wp-cli.phar
PHP85=/home/user/.cache/wsm-live/php85
PLUGIN="$ROOT/source68/wp-store-manager"

mkdir -p "$ROOT/qa-system/artifacts"
find "$PLUGIN" -name '*.php' -print0 | xargs -0 -n1 "$PHP85" -l > "$ROOT/qa-system/artifacts/php85-lint.log"
! grep -v 'No syntax errors detected' "$ROOT/qa-system/artifacts/php85-lint.log"
[[ "$(php "$CLI" --path="$WP" core version)" == 7.0* ]]
php "$CLI" --path="$WP" plugin is-active woocommerce
php "$CLI" --path="$WP" plugin is-active wp-store-manager
python3 "$ROOT/tools/run_pos_four_methods_two_stores.py"
php "$CLI" --path="$WP" eval-file "$ROOT/tools/test_pos_zero_stock_sale_runtime.php"
php "$CLI" --path="$WP" eval-file "$ROOT/tools/test_pos_out_of_stock_setting_runtime.php"
php "$CLI" --path="$WP" eval-file "$ROOT/tools/test_attendance_portal_runtime.php"
php "$CLI" --path="$WP" eval-file "$ROOT/tools/test_attendance_athlete_portal_sync_runtime.php"
NODE_PATH=/home/user/.cache/wsm-vp-e2e/node_modules node "$ROOT/tools/test_attendance_live_search_ui.js"
python3 "$ROOT/tests/test_connect_fresh_desktop_redirect.py"
python3 "$ROOT/tests/test_credit_sale_transaction_fail_closed.py"
printf 'PASS baseline release gate\n'
