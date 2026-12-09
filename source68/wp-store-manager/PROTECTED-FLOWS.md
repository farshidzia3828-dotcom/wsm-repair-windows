# Protected behavior — do not casually modify

**Owner instruction (persistent):** The SMS sign-in flows for staff and athletes, and the current athlete check-in/check-out behavior, are working and must remain unchanged. Do not “clean up,” refactor, rename settings, change defaults, or alter provider/credential configuration in these flows. Prefer a separate additive hook/helper/setting that preserves existing behavior. If a change to a protected implementation is truly necessary, stop and get explicit owner approval first, explain the dependency, add regression tests, and update the approved fingerprints only after the owner accepts the additive change.

**Instruction for any future chat/agent receiving this plugin:** Read this file before editing authentication, SMS, athlete portal, or attendance code. Run `php scripts/verify-protected-flows.php` before and after work. A mismatch is a stop signal; do not refresh the fingerprints just to make the check pass.

## Protected and verified flows

1. Staff passwordless SMS sign-in code request and verification/session issuance (`includes/class-auth.php`).
2. Athlete-portal SMS sign-in code request, verification, and OTP key (`includes/class-club-operations.php`).
3. The authentication OTP context policy that keeps these established sign-in messages independent of the ordinary alert toggle when valid provider credentials exist (`includes/class-sms.php`).
4. Existing member check-in/check-out direction, event classification, and current `attendance_update` SMS trigger (`includes/class-club.php`). This lock is on the current behavior, not permission to send real messages during QA.
5. SMS provider configuration code: credential-source resolution, enabled/configured decisions, and config save handling (`includes/class-sms.php`). No live credentials or runtime setting values are stored in the manifest.
6. OTP configuration invariants currently in source: the staff OTP validity constant, athlete OTP daily-limit default, and athlete OTP default message template.

The exact protected method fingerprints and setting invariants are stored in `PROTECTED-FLOWS.json`. The verifier fingerprints method bodies, not whole files, so unrelated edits elsewhere in those source files do not automatically invalidate the guard. Runtime configuration values are not hashed or modified by this guard; it prevents code defaults/handling from being casually changed.

## Not yet verified — keep changeable

The owner has **not yet tested** the athlete SMS notifications for registration, membership validity/expiry date, or birthday. These must not be described as verified or frozen. Changes/additions to those notification events, their templates and scheduling can be considered after the owner tests them. Direct athlete-portal messaging and other athlete notifications are also outside the protected login/check-in scope unless the owner later says otherwise.

## Safe extension policy

- Add a separate event/hook/helper or setting; preserve current sign-in and check-in/out call contracts and defaults.
- Do not alter live provider credentials/settings, send real SMS, or test against Live without separate permission.
- Test with mocks/local WordPress first. Report Mock as Mock; it is not proof of provider delivery.
- If an approved additive feature truly requires modifying a protected method, preserve backward behavior and document the approved reason. The verifier will fail until regression tests pass and the owner-approved baseline is deliberately refreshed.

## Guard command

```sh
php scripts/verify-protected-flows.php
```

`--show-hashes` only displays candidate hashes; it does not update the manifest. Never auto-accept a new baseline.


## Owner-authorized portability extension
The owner explicitly requested auditing all tabs and executing changes so theme integrations survive theme replacement. Only `WSM_SMS::resolve_config` is extended, after the unchanged explicit manual-mode branch: an explicitly saved, encrypted plugin-owned text-provider profile wins over discovery. A selected unreadable profile fails closed. No profile means the previous discovery behavior is byte-preserved; no enable/consent flag is changed. The exact allowed insertion and before/after method digests are recorded in the local regression fixture `tests/portability_protected_patch.json`. The protected manifest digest for this method is refreshed; the other 21 methods are unchanged against the preceding theme-pattern release. This is not blanket authorization for future changes.

## Owner-authorized retirement of temporary test quotas
The owner explicitly requested complete removal of the temporary athlete test tool. The only protected-method change is the exact inverse of the original quota extension in `athlete_portal_otp_request_rest`: the normal daily IP/phone counter branch is restored byte-for-byte. OTP generation, hashing, verification, lockouts, consent and SMS configuration are unchanged. The verifier checks this exact inverse against the immediately preceding theme-independent ZIP; its digest alone is refreshed. Registration/login helper overrides, route, class and UI are removed outside protected methods. Cleanup deletes only the two retired policy/lock options on an authorized WordPress admin visit; normal rate counters and historical reports are retained.
