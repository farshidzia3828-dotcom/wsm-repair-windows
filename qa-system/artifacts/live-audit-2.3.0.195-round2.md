# WP Store Manager — live audit, round 2 (2026-12-31, live 2.3.0.195)

Base commit: cc964a253f67e1e4a457eb98c9c89730fbfb6aee
Live version: 2.3.0.195 (unchanged; no plugin production code change was needed in round 2)

## 1. Backup / rollback
- Official plugin backup tool (`admin.php?page=wsm-settings` → «پشتیبان‌گیری و بازیابی» → «ساخت بکاپ اکنون») ran a fresh manual backup covering all 28 club tables + plugin settings (users/roles/passwords are explicitly not part of plugin backup).
- Result row in history: time 1405/10/10 20:02, type manual, status «موفق», 28 tables / 365 rows, SHA-256 prefix `2f6f2c6c…`, size shown 29 KB.
- Readability check (in-browser fetch with admin session, nothing stored): HTTP 200, `application/octet-stream`, 1,533,253 bytes, ZIP magic `PK`.
- Rollback procedure: (a) WP Admin → Plugins → upload `releases/wp-store-manager-2.3.0.194.zip` (or keep 2.3.0.195) with «جایگزینی افزونه با نسخهٔ بارگذاری‌شده»; (b) if data must be restored: wp-admin `page=wsm-settings` → choose backup file → «بررسی فایل و انتخاب بخش‌ها» → «پیش‌نمایش انتخاب‌شده» (read-only preview) → «اجرای بازیابی» (the plugin creates a pre-restore backup first and rolls back on failure). Existing earlier manual backups (1405/08/01, 1405/07/29, 1405/07/24) remain available.
- Limitation: no host/DB dump tool (cPanel/phpMyAdmin) is reachable from this environment and no general backup plugin is installed; the plugin's own backup is the verified backup that exists.

## 2. Technical debt fixed
- `qa-system/staff-payroll-flow-test.php`: fixture users 5/7/8 were plain `editor` users while production `is_app_employee()` only accepts plugin employees. Fixture now marks 5/7/8 as `wsm_staff` app employees, adds `sanitize_key()` and `WSM_Permissions::presets()` stubs, and adds a real negative assertion that a non-employee WP user (id 9) is rejected with `wsm_emp_manager_invalid`. Production validation and permission checks were not changed.
- Result: `PASSES=79 FAILS=0`.

## 3. QA data cleanup
- Deleted QA accounts with certain test markers: 342 `wsm_qa_cashier`, 343 `wsm_qa_reception`, 344 `wsm_qa_finance`, 345 `wsm_qa_buffet` (hard-deleted via wp-admin users.php; all had 0 posts).
- 348 `wsm_qa_recep` was already absent (user-edit.php → «شناسه کاربر نامعتبر است»).
- All QA accounts created during round 2 (ids 349–373) were deleted; `users.php?s=wsm_qa` returns «کاربری پیدا نشد».
- Deleted 23 QA devices 244–266 (device name `WSM-QA-Device`) via wp-admin device delete; search `s=WSM-QA-Device&tab=all` now returns none.
- Live health after cleanup: home 200, wp-admin 200, plugins.php shows 2.3.0.195.

## 4. Permission matrix (live, signed WSM API, 48 probes per role)
Probes: GET/POST/PUT/DELETE across dashboard, club (members, plans, memberships, payments, finance, attendance, staff, payroll, reports, phonebook + bulk, sms log + send with empty body, settings, lockers), store (products, expiring, orders, statuses, invoices, customers, store-customers), reports (sales, stock), users (GET, POST, self-escalation PUT, DELETE admin id 1), devices, activity, security, settings, settings/runtime, staff-payroll overview + rules (callback-level), ai-assistant/status, me.

| Role | Perms | Result |
|---|---|---|
| Super Admin (preset super_admin) | 160 | 37/37 GET allowed; 9/9 safe write probes passed permission gate and stopped at validation (400/404/422); API granular create (1 perm) → dashboard 200, members 403, finance 403; revoke → dashboard 403; DELETE → login refused |
| Administrator (WP role via user-new.php) | 160 | login OK, is_super_admin true, 13/13 representative GETs 200; invalid POST /users 400 |
| Store Manager | 58 | 48/48 |
| Club Manager (club-all custom) | 65 | 48/48 |
| Registration Staff | 34 | 47/48 (only `GET /club/pos` → 404 rest_no_route; route is not registered at all, not an exposure) |
| Reception Staff | 34 | 47/48 (same `/club/pos` 404) |
| POS Cashier | 14 | 48/48 |
| Buffet Staff | 8 | 48/48 |
| Coach | 5 | 47/48 (same `/club/pos` 404) |
| Payroll Staff | 6 | 47/48 (same `/club/pos` 404) |
| Reports-only Staff | 8 | 47/48 (same `/club/pos` 404) |
| Read-only Staff | 7 | 47/48 (same `/club/pos` 404) |
| Device Manager | 9 | 47/48 (same `/club/pos` 404) |
| SMS Operator | 10 | 47/48 (same `/club/pos` 404) |
| Security Manager | 24 | 47/48 (same `/club/pos` 404) |
| Unauthenticated | – | 401 on /club/overview, /users, /security, /athlete-portal/me, /athlete-portal/history, /ai-assistant/status; `/athlete-portal/bootstrap` 200 (intended public bootstrap) |
| Athlete Portal User | – | NOT EXECUTED in round 2: portal login is phone+password for a club member; no QA member with portal password was created yet |

Observed security invariants (all roles except super/admin): `POST /users` 403, `PUT /users/<self>` with `preset=super_admin` payload 403 (no self-escalation), `DELETE /users/1` 403, `/activity` and `/security` 403, `/staff-payroll/*` callback-level checks enforced (403 `wsm_emp_forbidden`), bad HMAC signature 401.

## 5. Not executed in round 2 (still open)
- Athlete Portal user session tests (login, ownership/IDOR, logout cache, portal registration checkout with sandbox payment).
- Write/lifecycle live tests with `WSM-QA-*` data for: store product/order/invoice/POS, club athlete CRUD/concurrency, plans & registration lifecycle (freeze/extend/cancel/refund preview), buffet cart/checkout/queue, wallet/ledger charge/debit/refund/reconcile, raffle create/entry/draw, reports reconciliation, hardware fixtures.
- Viewport checks (1366×768, 1024×768, 800×768, 600×768, 390×844) and WebView2/Tauri Windows build artifacts.
- PHP 7.4 lint (only PHP 8.3.32 CLI is available here) and WordPress 5.8 compatibility run.
- GitHub Actions Windows workflow run/artifact (this round adds a push trigger to the branch so the existing `final-windows-gates.yml` can run on GitHub's Windows runner; it needs the repo's Azure/secrets configured for full release gates).

## 6. Files changed in round 2
- `qa-system/staff-payroll-flow-test.php` (fixture fix + negative test)
- `.github/workflows/final-windows-gates.yml` (push trigger on the working branch, in addition to workflow_dispatch)
- `qa-system/artifacts/live-audit-2.3.0.195-round2.md`, `qa-system/artifacts/CHECKPOINT-live-audit.md`
