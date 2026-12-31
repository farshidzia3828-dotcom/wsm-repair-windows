# CHECKPOINT — live audit continuation (live 2.3.0.195)

Base commit: cc964a253f67e1e4a457eb98c9c89730fbfb6aee. Live site: https://rointansupplement.ir/ (version 2.3.0.195).
Round-2 report: qa-system/artifacts/live-audit-2.3.0.195-round2.md

## Done
- DB/plugin backup created and verified (wsm-settings backup panel, manual, 1405/10/10 20:02, checksum 2f6f2c6c…, ZIP 1,533,253 bytes HTTP 200).
- staff-payroll-flow-test fixture fixed → 79/79 PASS.
- QA users 342–345 hard-deleted; 348 absent; all round-2 QA users deleted; QA devices 244–266 deleted; `users.php?s=wsm_qa` empty.
- Permission matrix: 15 of 17 states executed (super admin, WP administrator, store_manager, club_manager, registration, reception, cashier, buffet_seller, coach, payroll_staff, reports_only, read_only, device_manager, sms_operator, security_manager, unauthenticated). 0 real mismatches; only `GET /club/pos` 404 rest_no_route artifact (route not registered).
- Unauthenticated 401 verified on protected REST routes; bootstrap 200 by design.
- Granular grant/revoke/delete by super admin via API verified.

## Next steps
1. Athlete portal: create member with marker `WSM-QA-` + phone `099900000xx`, set portal password, login `/wp-json/wsm/v1/athlete-portal/auth/login` {phone, password}, then test `/athlete-portal/me|locker|history|support|checkout` ownership/IDOR, logout, session expiry; cleanup member/orders afterwards.
2. Live write tests with `WSM-QA-*` data: store product/order/invoice/POS/refund; club member CRUD/archive/delete + concurrency; plan & membership lifecycle (freeze/extend/cancel/refund preview); buffet cart/checkout queue; wallet charge/debit/refund/reconcile; raffle create/entry/draw; reports reconciliation. API access recipe: in browser tab on `https://rointansupplement.ir/wp-admin/admin.php?page=wsm-employees` signed HMAC (see report / previous chat) or wsm-app desktop.html `WSM_APP_API`; wp-admin employee_save form creates QA users (POST `permissions[]`, `preset=custom`); delete QA users via `users.php` delete-link POST `action=delete&user=<id>&delete=1&_wpnonce=<link nonce>`; delete QA devices via `admin.php?page=wsm-devices&tab=all&s=WSM-QA-Device` links.
3. Viewport checks (1366×768, 1024×768, 800×768, 600×768, 390×844) on wsm-app desktop.html with Playwright.
4. Windows workflow: push trigger added to `.github/workflows/final-windows-gates.yml`; check GitHub API `https://api.github.com/repos/farshidzia3828-dotcom/wsm-repair-windows/actions/runs?branch=freebuff/4231df14f9d7d9ab76871e54` for run id/status/artifacts (public repo; unauthenticated read).
5. PHP 7.4 lint: download a PHP 7.4 CLI build or use a container (not available here; only PHP 8.3.32 static CLI at /tmp/phptool/p/php).
6. If any plugin code change is made: bump to 2.3.0.196 (wp-store-manager.php, includes/bootstrap.php, includes/class-ai-assistant.php, includes/class-updater.php list, wsm-app index/desktop + dist, CSP sha256 in src-tauri/tauri.conf.json), build `releases/wp-store-manager-2.3.0.196.zip`, gate1, deploy via WP Admin upload/overwrite, verify, commit/push branch.
