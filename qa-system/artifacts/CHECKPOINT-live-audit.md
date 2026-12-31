# CHECKPOINT — live audit continuation (live 2.3.0.195)

Base commit: cc964a2. Head: e4a3daf (branch freebuff/4231df14f9d7d9ab76871e54). Live site: https://rointansupplement.ir/ (version 2.3.0.195, unchanged; no new ZIP built, no deploy in round 3).
Round-3 report: qa-system/artifacts/live-audit-2.3.0.195-round3.md

## Done (round 3)
- Backup from round 2 still valid (wsm-settings manual backup, SHA-256 prefix 2f6f2c6c…). Verify again before any future deploy.
- Portal QA (members 24–26, WSM-QA-): login (default phone-last4 password), wrong password 401, /me, /history, /locker, /support, /portal/state, /portal/buffet/mine, IDOR ?member_id=1 → 403, invoice IDOR → 404, tampered token 401, change-password → old token 401 and old password 401, new login 200, shop logout 200.
- Club writes: plan create/archive; members create/archive/delete(anonymize); membership create + uuid replay + concurrent same-uuid (1 row); freeze/unfreeze; extend + replay; refund-preview; cancel + repeat; archive.
- Wallet: credit/debit/replay/insufficient/unconfirmed, reverse cleanup to balance 0; direct ledger void refused by design.
- Store: product create/update/stock/dup-SKU/delete; reports 200.
- Buffet: item create/visible in menu, portal order cash (pending), staff list, cancel via fresh event uuid, invalid transition 409, item delete.
- /club/pos: POST-only contract proven live (GET 404 no_route, POST 401 no token, POST {} 400 validation, POST quick_access get 200); UI calls POST only; matrix aligned.
- Viewports 1366/1024/800/600/390 on /athlete-portal and wsm-app/desktop.html: overflow 0, no failing requests.
- PHP 7.4.33 real CLI: 337/337 plugin PHP files lint OK. WordPress 5.8.10 API scan: no unguarded missing WP function/class.
- Windows workflow: WebView2 install/update from official Microsoft standalone installer verified (run 53019537671: 159.0.4402.78, signed, major match). R26 preflight 3/4 exact; failing pair 1024x768/02-club-dashboard (SSIM 0.8786, diff 17.15%, bbox [0,58,1015,599]).
- QA cleanup: users 371–374 deleted (`users.php?s=wsm_qa` empty), device 267 deleted, members 24–26 anonymized, plan 10 archived, products 8387/8388 trashed, buffet item deleted, order 8386 cancelled, wallet net zero.

## Open / next
1. Gate 2 pair `1024x768/02-club-dashboard` WebView2 vs Chromium mismatch: need the two PNGs from artifact `final-windows-gate-evidence` (needs authenticated download) and `r23-preflight/r26-offset-analysis.json` (not yet in the public diagnostic list; add `r23-preflight\gate23-diagnostics\**` and full summary head to the check-run publisher or read the artifact).
2. Workflow validator: 69/69 passes after each change (`python3 qa-system/validate_final_gate_workflow.py .github/workflows/final-windows-gates.yml --output …`).
3. After Gate 2/3/4 pass: Gate 5 needs Azure secrets; Gate 6 clean VMs; Gate 7 verdict; then version bump 2.3.0.196 (wp-store-manager.php, includes/bootstrap.php, includes/class-ai-assistant.php, includes/class-updater.php list, wsm-app index/desktop + dist, CSP sha256 in src-tauri/tauri.conf.json), build `releases/wp-store-manager-2.3.0.196.zip`, gate1 + PHP tests, deploy via WP Admin upload overwrite, post-deploy smoke + baseline compare, cleanup.
4. Not yet executed live: POS sale/refund/COGS, WC orders/invoices, raffle (no QA-only endpoint; `new_cycle` replaces the live active raffle), hardware fixtures, portal OTP registration (real SMS), portal online checkout (no sandbox gateway).

## Environment notes
- PHP 8.3 static CLI at /tmp/phptool/p/php; PHP 7.4.33 built at /tmp/php74/inst/bin/php (rebuild: /tmp/php74/php-7.4.33, configure --disable-all --enable-cli).
- WP 5.8.10 at /tmp/wp58/wordpress with scan script /tmp/wp58/check_wp58.php.
- Browser QA helper: qa-system/live-qa-helper.js (inject via page.addScriptTag; super-admin login username/password live in the tab's sessionStorage only; created via admin.php?page=wsm-employees employee_save).
- Public check-run diagnostics: `GET https://api.github.com/repos/farshidzia3828-dotcom/wsm-repair-windows/commits/<sha>/check-runs` then `/check-runs/<id>`; artifacts download 401 and job logs 403 anonymously.

## Round 4 progress
- Public diagnostic check run for run 53023351957 (head bda2e0e) is readable (check run 164184850818): failing pair `1024x768/02-club-dashboard` best offset dx=0 dy=2 (aligned mean abs error 0.2238 vs 3.3030, ratio 0.0678); 3/4 pairs exact.
- The public check-run text truncated the summary to its tail, so per-pair geometry was missing. Added `qa-system/publish_r26_failure_detail.py` (read-only compact failing-pair geometry/capture/offset extractor) and the workflow now publishes it first plus the summary head. Next run's check run will expose topbar/workspace/shellInsets/positionChains for the failing pair.
- GitHub artifact download still needs user sign-in in the cloud browser (artifact 18352773053 / 18353263146, run 53023351957).
