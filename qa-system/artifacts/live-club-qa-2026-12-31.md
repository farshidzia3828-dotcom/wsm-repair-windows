# Live Club / Portal / Buffet / Raffle QA — 2026-12-31

Environment: https://rointansupplement.ir, plugin 2.3.0.192, WooCommerce store, WP 7.1.4.
Access: cloud browser, signed app session (wp-admin user) + athlete portal HTTP API.
No source code changes were needed. No new build or deployment. No real records were written.

## Baseline (read-only)
- club/overview counts: members 5, current_memberships 2, debtors 1, today_entries 0, expiring_7_days 2, active_staff 0.
- Active plans: 1 آقایان ماهانه 150000, 4 آقایان ماهانه 1000, 2 تست 10000.
- Active raffle: raffle_3dad7e44467065094eba «قرعه‌کشی تمدید عضویت 2026», status active, start 2026-10-31, draw 2026-12-31, 3 participants, 3 prizes (50/30/20%).
- Portal shop catalog: 3 real products (7950, 7949, 7942).
- Available gateways: fanava, pa_samankish. Wallet bank gateway: none.

## Test records created (all WSM-QA marked)
- Plans: ids 5,6 (duplicate-name / XSS probes, deleted), 7 WSM-QA-PLAN-monthly (archived), 8,9 (probes, deleted).
- Members: 11 «WSM-QA xss», 12 «WSM-QA Athlete-One», 13 «WSM-QA dupuid» (phones 0999000001x, sms_consent=false → no SMS sent).
- Memberships: 37 (plan 7), 38 (plan 7, paid 120000).
- Payments: 30 (50,000 cash), 31 (20,000 cash), 32 (120,000 cash) → finance rows 100, 101, 102.
- Orders: 8370 (membership checkout, pending), 8372 (product wallet checkout), 8374 (product bank checkout).
- Product: 8371 WSM-QA-BUFFET-Item / SKU WSM-QA-SKU-1, stock 5.
- Staff users: 342 wsm_qa_cashier (cashier), 343 wsm_qa_reception (reception), 344 wsm_qa_finance (finance), 345 wsm_qa_buffet (buffet_seller).

## Scenarios and results
### Plans
- Empty name → 400 wsm_club_plan_name_required PASS
- Negative price → 400 wsm_club_amount_invalid PASS
- Duration 0 / 3651 → 400 wsm_club_plan_duration_invalid PASS
- Huge price 99999999999999 → 400 wsm_club_amount_invalid PASS
- Decimal price 1000.5 → stored 1001 (IRT has 0 decimals) PASS (rounded)
- max_visits -1 → 400 wsm_club_plan_visits_invalid PASS
- Invalid collection/sport → 400 wsm_club_reference_invalid PASS
- XSS name → stripped to «WSM-QA-PLAN-xss» PASS
- Extra payload fields (is_active, role) ignored PASS
- Edit price 100000 → 120000 PASS
- Archive → delete: unused archived plan deleted (5,6,8,9) PASS; archived plan with membership history → 409 wsm_club_plan_in_use PASS
- Duplicate plan name allowed (pre-existing live data already has duplicate names) — observed, not treated as defect.

### Members
- Missing last name / bad phone / bad email / bad gender / bad birth date → 400 with specific codes PASS
- XSS in first name → stripped PASS
- Create + edit name/phone + read-back PASS
- Duplicate phone allowed (no unique-phone rule in code) — observed.
- Delete: member archived + anonymized (phone/email/uid/card cleared, name kept as «WSM-QA …»), portal login afterwards → 401 PASS.
- Performance note: the 3 DELETE /club/members/{id} calls each exceeded the app client timeout (wsm_timeout ~15s) but completed server-side; verify in admin if this is expected on this host.

### Memberships / payments / freeze / extend / cancel
- Create membership → active, 2026-12-31..2027-01-29 PASS
- Overlapping membership → 409 wsm_club_membership_overlap PASS
- Overpay → 409 wsm_club_payment_overpay; invalid method → 400 PASS
- Partial payments 50k + 20k, balance 120k → 70k → 50k PASS
- Freeze 0 days → 400; freeze 5 days → frozen; freeze again → 409; unfreeze → active PASS
- Extend without request_id → 400; extend 2 days with v4 UUID → end 2027-01-30 → 2027-02-01; replay same UUID → already_applied, no double extension PASS
- Cancel without reason → 400; cancel with reason → cancelled PASS
- Refund preview after cancel → 200 PASS

### Athlete portal
- Login member 12 with default password (last 4 digits) → 200 token; wrong password → 401 PASS
- /me without token and with bogus token → 401 PASS
- /me returns only own profile, membership, plans, wallet, history PASS
- Archived member login after cleanup → 401 PASS
- Checkout validations: no gateway → 400 wsm_athlete_gateway_choice_required; unknown plan 999999 → 404; custom start_date → 400; bad start_mode → 400; overlap for member with active membership → 409 PASS
- Bank checkout (fanava) → order 8370 pending + payment_url; replay same request_uuid → same order + idempotent_replay; second checkout with new UUID → reuses pending order 8370 (no duplicate) PASS
- Replay/forgery of callback not tested (no paid callback without a real payment; real gateway payment forbidden).

### Portal buffet / shop
- Catalog: products with _wsm_sales_channel in portal channels only; QA product became visible after setting athlete_portal_only PASS
- Over-stock quantity 99 → 409; tampered quoted_total 1000 → 409 wsm_portal_product_quote_changed; bad item id → 409 PASS
- Wallet checkout with zero balance created pending order 8372 + payment_url (debit happens on the order-pay page, not at order creation) — observed, no wallet debit recorded.
- Bank checkout → order 8374 pending + payment_url; replay same UUID → same order, replayed=true PASS
- Stock quantity of QA product stayed 5 while orders were pending; orders were then cancelled/deleted in cleanup PASS
- Buffet staff endpoints: buffet_seller GET portal/buffet/pending → 200; PATCH /portal/buffet/orders/1 with missing order → 404 (permission ok, no IDOR); cashier/reception/finance → 403 wsm_portal_buffet_role PASS
- Full staff buffet lifecycle (confirm/prepare/deliver/refund) not executed: no safe way to pay a test order without a sandbox gateway.

### Wallet / ledger
- Admin wallet adjustment not executed (would need a real wallet credit on a QA account; wallet checkout with 0 balance not debited).
- QA receipts 100-102 voided after test → status void; ledger impact neutralized.

### Raffle (read-only + non-mutating validations only)
- GET /club/raffles: active raffle read PASS
- Invalid saves on active raffle: empty title, reversed dates, winners_count 99, time 25:00, bad expiry mode, non-boolean sms_enabled, zero total winners → all 400 with specific codes PASS
- Nonexistent raffle save → 404; draw nonexistent → 404; participant add nonexistent → 404 PASS
- Active raffle snapshot (title/status/dates/prizes) identical before and after PASS
- Creation, participation, draw, redraw, winner delivery: NOT TESTED. Only one live active raffle exists; the API creates a new cycle only by closing the live active raffle (forbidden).

### Permissions (device sessions via app login)
- cashier: club members/plans/payments/memberships/finance/reports/raffles/users/activity/member get → 403 wsm_device_permission_denied; orders → 200; club/settings (public settings) → 200; buffet pending → 403 PASS
- reception: members/plans/member get/raffles → 200; create plan/member/payment/membership reach validation (authorized); finance/reports/users/orders/activity/buffet → 403 PASS
- finance: payment create reaches validation; finance/reports/orders → 200; members/plans/memberships/settings/raffles/users/member get/buffet/activity → 403 PASS
- buffet_seller: portal/buffet/pending → 200; everything else except public settings → 403 PASS
- Privilege escalation: POST /users with preset super_admin by all 4 roles → 403 PASS
- Deleted staff login after cleanup → 401 PASS

### Web / mobile
- Athlete portal login page loaded at 313px viewport: title/heading/login form present, no horizontal overflow (scrollWidth == clientWidth) PASS.

## Cleanup (verified)
- Plans 5,6,8,9 deleted; plan 7 archived (hidden from active list; delete refused 409 because membership history exists).
- Members 11,12,13 anonymized/archived; phones and device IDs cleared.
- Memberships 37,38 cancelled. Finance rows 100,101,102 voided. Orders 8370,8372,8374 cancelled + deleted.
- Product 8371 moved to trash (WP auto-purge after 30 days; REST API has no force-purge).
- Staff users 342-345 soft-deleted (status inactive, deleted_at set).
- club/overview counts after cleanup: members 5, current_memberships 2, debtors 1, today_entries 0, expiring_7_days 2, active_staff 0 — equal to baseline.
- Real plans (1,2,4), real members, real raffle (snapshot identical), real products 7950/7949/7942 unchanged.
- No SMS/email sent (QA members had sms_consent=0; checkout suppresses new-order SMS).

## Not executed / blocked
- Real gateway payment, callback forgery/replay, paid order fulfillment, refunds: no sandbox payment provider; real money forbidden.
- Staff buffet order lifecycle (confirm/prepare/deliver/refund): needs a paid test order; no sandbox gateway.
- Wallet top-up / ledger reconciliation on a QA account: wallet adjustment requires finance manager session; not run because it would leave a real ledger entry (could be voided afterwards, but left out to keep the ledger clean).
- Raffle create/participate/draw/redeliver: would require closing the live active raffle or editing real option data.
- OTP/forgot-password/register-with-OTP flows and passkey: require real SMS/WebAuthn device.
- Real hardware/windows app: no Windows PC with devices in this VM.
- DB/files backup before test: no server shell/WP-CLI access; rollback reference is the installed plugin zip releases/wp-store-manager-2.3.0.192.zip. No plugin code was changed during this QA.

## Result
LIVE CLUB/PORTAL/BUFFET/RAFFLE QA: PARTIAL (no code defects found in executed scenarios; several write flows blocked by absence of payment sandbox and single live raffle)

## Follow-up: athlete delete timeout (2.3.0.193 / 2.3.0.194)

### Root cause
- `WSM_Club_Operations::anonymize_athlete_order_personal_data()` (called at the end of `WSM_Club::delete_member()`) used `wc_get_orders()` with a 4-key OR `meta_query` over all order statuses (orders table has 8300+ orders). That query scanned the order meta table and pushed DELETE /club/members/{id}/delete past the app client timeout (~15s, `wsm_timeout`). All other order lookups in the plugin already use `WSM_Util::order_ids_with_meta()`; this was the last remaining heavy meta_query.
- Concurrent double DELETE exposed a race: after COMMIT both requests ran the post-commit privacy cleanup; the second failed in `store_national_id()` and returned 503 `wsm_athlete_privacy_cleanup_failed` although the member was already anonymized.

### Fix (no change to anonymization scope or history)
- 2.3.0.193 `includes/class-club-operations.php`: replaced the OR meta_query with four indexed lookups via `WSM_Util::order_ids_with_meta()` for the same 4 meta keys; order IDs are de-duplicated, loaded with `wc_get_order()`, filtered to `shop_order` and registered WooCommerce statuses (same scope as before), then the same billing/shipping setters are cleared and saved. Same WP_Error codes/messages.
- 2.3.0.194 `includes/class-club.php`: `delete_member()` now takes a MySQL advisory lock `wsm_member_delete_{id}` (GET_LOCK 10s) and re-reads the row inside the lock. A concurrent second delete waits, then sees the anonymized row and returns the existing idempotent `already_anonymized` success; if the lock cannot be taken in 10s it returns 409 `wsm_club_member_delete_busy` (new code). Transaction, anonymized fields, history retention, activity log and order/portal cleanup are unchanged.

### Live verification (2.3.0.194, https://rointansupplement.ir)
- Delete member without orders: 2345 ms (was >15000 ms client timeout).
- Delete member with a linked pending portal order: 2329 ms; order billing phone 09990000037 → "" after delete (anonymization preserved); order/product cleaned up afterwards.
- Concurrent same-member delete (Promise.all of two DELETE calls): 2082 ms; both 200, one `already_anonymized:false`, one `already_anonymized:true`; member archived once, phone/uid empty.
- Concurrent delete of two different members: 2063 ms; both 200; both archived and anonymized.
- No finance rows, real members, real plans, or real orders touched. QA members 14–23 are anonymized/archived; QA orders deleted; QA products 8376/8378/8382 in trash.
- Temp QA super_admin `wsm_qa_runner` (id 346) created for testing was deleted (WP admin). App users 342–345 remain soft-deleted.
- club/overview after cleanup: members 5, current_memberships 2, debtors 1 (equal to baseline).
- Deploy: zip `releases/wp-store-manager-2.3.0.194.zip` installed through WP admin upload-overwrite; plugins page shows 2.3.0.194; gate1 static audit 13/13 passed (gate1-194.json).
- Note: client-side app requests are ~2s each on this path from the cloud browser; this is network latency, not the delete query.
