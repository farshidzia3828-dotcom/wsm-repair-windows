# WP Store Manager — live audit, round 3 (2026-12-31, live 2.3.0.195)

Base commit: e559b42. Live version: 2.3.0.195 (no plugin production code changed in round 3; no new ZIP built, no deploy).
Head at end of round: e4a3daf (workflow + QA harness only).

## 1. Athlete Portal (WSM-QA- data)
QA member ids 24–26 (`WSM-QA-*`, phones 09990000001–3) created via signed super-admin API, then deleted/archived.
Portal login uses the member's default password (last 4 digits of the phone) until a custom password is set.

| Probe | Result |
|---|---|
| POST /athlete-portal/auth/login default password | 200, token prefix `wsma_`, member 24 |
| login wrong password | 401 `wsm_athlete_login_failed` |
| GET /athlete-portal/me | 200, profile id 24, `needs_password_change=true` |
| GET /athlete-portal/me?member_id=1 | 403 `wsm_athlete_history_forbidden` |
| GET /athlete-portal/history | 200 |
| GET /athlete-portal/history?member_id=1 | 403 `wsm_athlete_history_forbidden` |
| GET /athlete-portal/history/invoices/1 (not owned) | 404 `wsm_athlete_invoice_not_found` |
| GET /athlete-portal/locker, /support, /portal/state, /portal/buffet/mine | 200 |
| tampered token | 401 `wsm_athlete_token_invalid` |
| POST /athlete-portal/auth/change-password | 200 |
| old token after password change | 401 (session invalidated) |
| login with old password | 401; login with new password 200 |
| POST /portal/shop/logout | 200 |
| POST /portal/buffet/order with empty body | 400 `rest_missing_callback_param` |

Not executed: portal OTP registration/recovery (sends a real SMS; forbidden), online payment/checkout (no sandbox gateway), membership purchase through portal.

## 2. Live write tests (WSM-QA- data only)
Club:
- Plan 10 `WSM-QA-Plan-*` created (200), archived (200); delete refused 409 `wsm_club_plan_in_use` (membership history kept).
- Member 24 (`WSM-QA-Portal-*`), 25 (`WSM-QA-Conc-*`), 26 (`WSM-QA-Buffet-*`) created; 25 archive 200; all three later anonymized via DELETE /club/members/<id>/delete (200).
- Membership 39 (member 24) create 200; replay with same `membership_uuid` returns same id 39.
- Concurrent create with same uuid on member 25: both responses 200 id 40, exactly one row in DB (idempotent under race).
- Freeze 400 without `days` (validation), freeze with days=3 200, unfreeze 200.
- Extend 200 and replay of same `request_id` 200 (idempotent).
- Refund preview 200 (`total_days`, `unused_days`, `paid_total`, `refund_amount` present).
- Cancel 200 → status cancelled, end_date unchanged; second cancel 200 (idempotent).
- Wallet adjustment on member 24: credit 10000 → finance 103, balance 10000; replay same `request_uuid` returns 103 (no double credit); debit 4000 → finance 104, balance 6000; debit 999999999 → 409 `wsm_wallet_adjustment_insufficient`; missing confirmation → 400 `wsm_wallet_adjustment_unconfirmed`; reverse cleanup debit 6000 → finance 105, balance 0. Direct void of wallet ledger rows refused 409 `wsm_wallet_source_action_required` (by design).
Store:
- Product 8387/8388 `WSM-QA-Product-*` created (draft), stock 7 → update 9, duplicate SKU 409 `wsm_sku_exists`, DELETE 200 (trash).
- Note: product price field is `price` (not `regular_price`); a probe with `regular_price` is ignored by design.
- Reports: GET /reports/sales, /reports/stock, /club/reports all 200.
Buffet:
- Item created (200), shown in portal menu with QA id, portal order 8386 created with `payment_method=cash` (200, pending), staff list found it, PATCH status `cancelled` with fresh event uuid 200, reopen 409 `wsm_portal_status_transition`, order history shows 1 order, item deleted 200.
- Portal order without enabled payment method returns 403 `wsm_portal_payment_disabled` (validation).

Not executed: POS sale/refund/COGS (creates real cash-session orders), WooCommerce order/invoice flows, raffle create/draw (the only create path `new_cycle` replaces the live active raffle cycle for real members; no safe QA-only endpoint), hardware fixtures (no device).

## 3. Permission matrix — /club/pos (the 404 from round 2)
- Source: `class-rest-api.php` registers `/club/pos` only with `POST` (line 252). `class-permissions.php` line 690 also maps a `GET` branch that no registered route serves.
- UI: `wsm-app/assets/index-CGULLPG5.js` calls `club/pos` only with POST (`quick_access_action=get|save|authorize_discount` and sale create). No GET usage.
- Live proof: `GET /club/pos` → 404 `rest_no_route`; `POST /club/pos` without token → 401 `wsm_no_token`; `POST /club/pos {}` with QA super admin → 400 `wsm_club_pos_items`; `POST /club/pos {quick_access_action:'get'}` → 200.
- Conclusion: `/club/pos` is POST-only by contract. The matrix probe was aligned to POST; no endpoint was added. The dead GET branch in the permission map is cosmetic (no registered route reaches it).

## 4. Viewports (live, browser)
1366×768, 1024×768, 800×768, 600×768, 390×844 on `/athlete-portal` (public portal login) and `/wp-content/plugins/wp-store-manager/wsm-app/desktop.html`: horizontal overflow = 0 px at every size; portal login form renders. No console error on the portal page in the final pass.
Not covered: authenticated admin screens and the desktop app inside iframes at those widths (Windows WebView2 gate covers those).

## 5. PHP 7.4 and WordPress 5.8 compatibility (real runs)
- PHP 7.4.33 CLI built from source in this environment; `php -l` on all 337 plugin PHP files: 337 OK, 0 syntax errors.
- WordPress 5.8.10 source downloaded; tokenizer scan of all plugin PHP files against WP 5.8 function and class definitions: no unguarded WP-core function or class missing from 5.8. The only unmatched names are WooCommerce functions (plugin requires WC 7.0) and `wp_cache_flush_group` (guarded by `function_exists` in `uninstall.php`).
- No unguarded PHP 8-only string/array helpers found (`mb_str_split` is PHP 7.4+ and guarded).

## 6. Windows Tauri release gate (GitHub Actions, repo farshidzia3828-dotcom/wsm-repair-windows)
Root cause of the round-2 failure: the `windows-2025` runner has no WebView2 runtime in the registry (the runtime directory exists but the old inventory only read registry keys), and later the preinstalled runtime was stale.
Fixes pushed on the working branch:
1. `2c67bbe` — inventory now checks registry and `EdgeWebView\Application` directories; when missing, installs Microsoft's Evergreen Standalone Installer x64 (`https://go.microsoft.com/fwlink/?linkid=2124701`), verifies Microsoft signature + timestamp + exit code 0/3010, re-inventories, records exe SHA-256 and signer.
2. `b5e03ce` — on failure the workflow publishes diagnostics as a check run (`WSM QA gate diagnostics`) readable from the public checks API (job logs 403, artifacts 401 anonymously).
3. `1c54838` — Edge headless baseline UA `HeadlessEdg/` accepted; UA/versions added to the failure message.
4. `e4a3daf` — runtime major is compared with installed Edge major; when stale, the official installer updates it.

Runs:
| Run | Head | Result |
|---|---|---|
| 53010858213 | e559b42 | failed at old WebView2 inventory (step 11) |
| 53014873085 | 2c67bbe | WebView2 install + Gate 1 passed; failed Gate 2/3 identity check |
| 53017029400 | b5e03ce | same; diagnostic check run 164163367015 readable |
| 53018429510 | 1c54838 | identity values: Edge 159.0.4402.55 vs WebView2 158.0.4370.61 (major 159 vs 158) |
| 53019537671 | e4a3daf | WebView2 updated to 159.0.4402.78 (official, signed, major match true); Gate 1 passed; R26 preflight 3/4 pairs exact (SSIM 1.0), pair 1024x768/02-club-dashboard failed: SSIM 0.8786, diff 17.15%, bbox [0,58,1015,599] |

Artifacts of run 53019537671: `final-windows-gate-evidence` id 18352773053 (1,287,866 bytes), `r26-diagnostic-summary` id 18353071750 (54,926 bytes). Diagnostic check run: 164173052258.
Artifact download: HTTP 401 `Requires authentication`. Job logs: HTTP 403 `Must have admin rights to Repository`. Because the failing pair's two PNGs are inside the evidence artifact, the visual difference cannot be inspected from this environment.

Not reached: full 125-scenario Gate 2/3, Gate 4, Gate 5 (Azure Artifact Signing), Gate 6 (Azure clean VMs), Gate 7 release verdict, new version build/deploy.

## 7. Cleanup
- QA users 371–373 (left from round 2) and 374 (`wsm_qa_audit_*`) hard-deleted; `users.php?s=wsm_qa` shows "کاربری پیدا نشد".
- QA device 267 deleted; device search `WSM-QA-Device` empty.
- QA members 24–26 anonymized (archived); plan 10 archived; QA products 8387/8388 trashed; buffet item deleted; buffet order 8386 left as `cancelled` (API allows cancel, not delete); wallet ledger 103–105 net zero on member 24.
- Live health: home 200, /athlete-portal 200, wp-admin 302→login, plugins.php shows 2.3.0.195.

## 8. External blockers (proven)
- GitHub Actions job logs: `403 Must have admin rights to Repository`; artifacts: `401 Requires authentication`. Needed to retrieve the failing pair PNGs and continue the WebView2 visual-parity fix.
- Azure Artifact Signing and Azure clean-VM gates (Gate 5/6) need repository secrets (`AZURE_CLIENT_ID`, `AZURE_TENANT_ID`, `AZURE_SUBSCRIPTION_ID`, `AZURE_ARTIFACT_SIGNING_*`, `AZURE_RELEASE_LOCATION`, `AZURE_WINDOWS10_IMAGE_URN`, `AZURE_WINDOWS11_IMAGE_URN`); the run has not reached those steps yet.
