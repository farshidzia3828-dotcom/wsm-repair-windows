# WP Store Manager — live audit cycle (2026-12-31)

Status: PARTIAL PASS (not full COMPLETE; see "Not executed" below).

## Versions
- Previous live version: 2.3.0.194
- Final live version: 2.3.0.195 (installed through WP Admin upload/overwrite; plugins.php shows 2.3.0.195; REST `settings.version` = 2.3.0.195)
- Base commit (before this cycle): 6fa3177 (dirty worktree on `freebuff/4231df14f9d7d9ab76871e54`, now committed)
- Rollback ZIP kept: `releases/wp-store-manager-2.3.0.194.zip` (sha256 a1da614c9d36fc05a043315439a17e4b42f674743fe08343f48b812040aa247b)

## Changes in 2.3.0.195
- `includes/class-rest-api.php`: the two bridge ingestion hooks for staff attendance no longer swallow exceptions silently (`catch (Throwable $e) {}` → `error_log(...)`); athlete ingestion path, ordering and return values are unchanged.
- Version references updated: `wp-store-manager.php`, `includes/bootstrap.php`, `includes/class-ai-assistant.php`, `includes/class-updater.php` (code-only list adds 2.3.0.195), `wsm-app/index.html`, `wsm-app/dist/index.html`, `wsm-app/desktop.html`, `wsm-app/dist/desktop.html`.
- `src-tauri/tauri.conf.json`: CSP hash for the desktop.html main inline script updated to the 195 hash; all 5 inline scripts in desktop.html now have a matching CSP hash.
- `qa-system/staff-payroll-flow-test.php`: added missing WordPress function/class stubs (`get_user_meta`, `user_can`, `WSM_Permissions::user_permissions_record`). Test still fails later on outdated fixture assumptions (employee manager validation), not on plugin syntax/runtime errors.

## Static gates (all executed locally)
- PHP lint (PHP 8.3.32 CLI, all 50 non-vendor plugin PHP files via `php -l`): PASS, no syntax errors.
- JS syntax (`node --check`, all wsm-app JS): PASS.
- Python compile (`python3 -m compileall bridge`): PASS.
- gate1 static audit (`qa-system/gate1_static_audit.py`, output `gate1-195.json`): 13/13 PASS.
- ZIP integrity (`unzip -t`): PASS; no `__pycache__`, `.pyc`, `.git`, `node_modules` entries.
- Existing PHP mock suites: `ai-assistant-test.php` 30/30, `ai-public-endpoints-test.php` 22/22, `ai-public-test.php` smoke PASS.

## Live verification (super admin QA account, then deleted)
- 34 GET routes (club, staff-payroll, store, orders, invoices, users, devices, activity, reports, security, settings, AI status) returned 200 with consistent counts: members current 5 / members total 22, plans 3, memberships 30, products 312, orders 315, customers 36, invoices 57, users 18.
- Unauthenticated requests: 401.
- Restricted QA staff (3 granular permissions): allowed `club/overview` and `club/members`; denied 403 on finance, orders, products, users, security, settings, activity, reports, staff-payroll overview/rules, user create, self-escalation update, user delete, member delete, attendance create (validation 400 after permission pass). No privilege escalation observed.
- Revoking permissions mid-session invalidated the active session (401).
- Post-deploy: home 200, wp-admin 200, 8 wp-admin WSM pages 200 with no PHP fatal/warning (only an i18n string false positive).

## Files modified in this cycle
- source68/wp-store-manager/includes/class-rest-api.php
- version/CSP files listed above
- qa-system/staff-payroll-flow-test.php
- qa-system/artifacts/full-live-audit-2026-12-31.md, gate1-195.json

## QA cleanup
- QA users 347 (`wsm_qa_audit`) deleted via WP admin; 348 (`wsm_qa_recep`) soft-deleted via API (inactive, hidden from admin list, same state as older QA staff 342–345 left untouched).
- QA devices 236–243 deleted through the WP admin devices action.
- No real members, plans, orders, wallet/ledger, raffle or SMS data were modified.

## Not executed / limits
- No direct DB backup/restore tool access (credentials not handled); rollback relies on retained 2.3.0.194 ZIP and pre-existing host backups.
- No full 17-role matrix, no write tests for registration/membership lifecycle/buffet/raffle/portal/lockers/payroll, no viewport/Windows/Tauri build, no CI workflow run (no runner available), no git push workflow run IDs.
- Staff payroll flow unit test remains red due to outdated fixture.
