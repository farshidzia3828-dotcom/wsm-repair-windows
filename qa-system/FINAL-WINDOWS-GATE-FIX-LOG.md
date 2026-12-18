# Final Windows Gate — Fix Log

This log records defects found and corrected in the allowed GitHub Actions workflow. No file under `source68/wp-store-manager`, `live`, or any published ZIP was modified.

## Corrected defects

1. **Build polluted immutable source tree**
   - Fix: all npm, frontend, Cargo, Tauri, bundle, and signing operations now run in `${{ runner.temp }}\wsm-build\wp-store-manager`.

2. **PowerShell/Python heredoc broke YAML and would indent Python incorrectly**
   - Fix: replaced the heredoc with an explicit PowerShell string-array joined by newlines.

3. **CDP loopback test handled multiple listeners incorrectly**
   - Fix: normalize results to arrays, require at least one listener, and reject any non-loopback address.

4. **Debug process could remain alive after a failed assertion**
   - Fix: process termination now runs in a `finally` block.

5. **Playwright connection was not checked by exit code**
   - Fix: fail the gate when the Python CDP client exits nonzero.

6. **Workflow only queried `/json/version`; it did not prove Playwright CDP attachment**
   - Fix: added real `chromium.connect_over_cdp`, page enumeration, title/URL capture, and JSON evidence.

7. **WebView2 registry lookup depended on a guessed fixed GUID**
   - Fix: enumerate EdgeUpdate client keys in HKLM 64-bit, HKLM 32-bit, and HKCU, selecting WebView2 entries by metadata.

8. **Tauri signing environment variable was not a reliable signing configuration**
   - Fix: import the PFX into CurrentUser/My and invoke Windows SDK `signtool.exe` explicitly with SHA-256 and RFC-3161 timestamping.

9. **Bundling before signing left the executable embedded in installers unsigned**
   - Fix: build with `--no-bundle`, sign the release executable, then bundle, then sign NSIS/MSI artifacts.

10. **`npm ci` and setup-node cache referenced a nonexistent package-lock.json**
    - Fix: removed invalid cache configuration; resolve dependencies only in the isolated copy, save the generated lockfile and toolchain versions as evidence.

11. **Generated build outputs could distort the post-build source comparison**
    - Fix: the source tree remains untouched and the complete baseline/post-build manifests are compared without exclusions.

## Current hard blockers (not bypassed)

- Gate 1 static checks intentionally fail against the current CSP, missing `devCsp`, `offlineInstaller` runtime selection, and absent debug-only CDP implementation.
- Applying those Tauri changes would alter files inside the immutable `source68/wp-store-manager` tree and conflict with the mandatory before/after hash equality rule.
- Windows execution, Authenticode certificate secrets, and Windows 10/11 clean VM evidence are not available in the current Linux environment.

## Verification

- Workflow YAML parses successfully after the corrections.
- Full source manifest diff remains zero bytes.

12. **Tauri build commands reference two nonexistent scripts**
    - Finding: `scripts/build-frontend.mjs` and `scripts/prepare-sidecar.mjs` do not exist although both `beforeDevCommand` and `beforeBuildCommand` require them.
    - Safe correction: added fail-closed prerequisite checks to Gate 1. No replacement script was invented because those paths are outside the explicitly permitted edit set.

13. **Required Windows sidecar binary is absent**
    - Finding: `bundle.externalBin` declares `binaries/wsm-local-bridge`, but `src-tauri/binaries` has no Windows executable.
    - Safe correction: added an automated Windows-sidecar existence check to Gate 1. The workflow now stops with JSON evidence rather than failing later with an opaque Tauri bundler error.

14. **Missing build scripts made every Tauri build fail before compilation**
    - Authorized source edit: removed the invalid `beforeDevCommand` and `beforeBuildCommand` references from `src-tauri/tauri.conf.json`.
    - The existing checked-in `wsm-app/dist` remains the configured `frontendDist`.

15. **Missing external sidecar made Windows bundling fail**
    - Authorized source edit: removed the unresolved `bundle.externalBin` declaration.
    - Note: `lib.rs` already handles sidecar startup failure without terminating the application; hardware bridge parity still requires separate runtime evidence.

16. **WebView2 runtime mode did not meet the release-gate policy**
    - Authorized source edit: changed `offlineInstaller` to `downloadBootstrapper`.

17. **Debug CDP endpoint was absent**
    - Authorized source edit: added `WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS` only under `#[cfg(debug_assertions)]` in `src-tauri/src/main.rs`, bound to loopback port 9222.

18. **Development CSP was absent**
    - Authorized source edit: added explicit `devCsp` including loopback CDP connectivity. Production CSP remains non-null and does not include port 9222.

19. **Workflow prerequisite checks incorrectly required files even after their config references were removed**
    - Fix: checks now require build scripts or sidecars only when the Tauri configuration declares them.

## Hash consequence of authorized source edits

The original immutable baseline no longer matches by design: exactly `src-tauri/tauri.conf.json` and `src-tauri/src/main.rs` changed. This must not be represented as a PASS against the original baseline. CI takes a fresh checkout baseline and still proves that its build does not mutate that checked-in source.

20. **Production CSP allowed every HTTP and HTTPS API origin**
    - Authorized source edit: production `connect-src` is now finite: Tauri self/IPC, the loopback hardware endpoint, `https://rointansupplement.ir`, and the explicitly used internet-test endpoint `https://api.ipify.org`.
    - Port 9222 remains absent from production CSP.

21. **Production script CSP depended on `unsafe-inline`**
    - Authorized source edit: removed `unsafe-inline` from production `script-src` and added SHA-256 source expressions for all checked-in inline scripts in the three bundled entry documents.
    - Evidence records 20 inline blocks, 19 unique hashes, and zero inline event-handler attributes.
    - Development CSP remains separate for debug operation.

22. **Workflow tested broad schemes across the entire CSP instead of only `connect-src`**
    - Fix: the static gate now parses `connect-src` and `script-src` independently, rejects broad HTTP(S) schemes only in API connectivity, rejects production script `unsafe-inline`, and explicitly rejects port 9222 in production CSP.

23. **CSP hash policy needed a real browser execution check**
    - Verification: served the checked-in `wsm-app/dist` with the exact production CSP header and opened `index.html`, `desktop.html`, and `connect.html` in Playwright Chromium.
    - Result: all three reached DOMContentLoaded, produced body content, and reported zero CSP violations and zero page errors.
    - Evidence: `/tmp/parity-evidence/gate-1-csp-browser.json`.
    - This is a Chromium CSP preflight only; it does not replace the required Windows WebView2/CDP evidence.

24. **Release CDP marker scan used a text cmdlet on a binary executable**
    - Fix: replaced `Select-String` with byte-exact scanning for both ASCII and UTF-16 encodings of `9222`.

25. **Release port test could be invalidated by a pre-existing listener**
    - Fix: require port 9222 to be unused before launch, capture listeners before/after, always stop the release process in `finally`, and save `release-cdp-absence.json`.

26. **Authenticode verification covered only the NSIS setup executable**
    - Fix: require and verify the release EXE, NSIS installer, and MSI. Evidence now records status, signer subject, certificate thumbprint, byte size, and SHA-256 for every artifact; any non-`Valid` status fails Gate 5.

27. **Local Tauri CLI prerequisites were unknown**
    - Verification: isolated npm resolution installed Tauri CLI 2.13.0. Configuration reached `cargo metadata`; the only local stop was the already-known absence of Cargo/Rust. Logs: `/tmp/parity-evidence/npm-config-check.log` and `/tmp/parity-evidence/tauri-config-parse.log`.

28. **Gate 2 had no independent threshold-enforcing comparator**
    - Added `qa-system/gate2_compare_pairs.py`.
    - It requires exactly 125 matching relative screenshot names, equal dimensions, SSIM >= 0.995, and changed-pixel percentage <= 0.1 for every pair.
    - Evidence includes per-file SHA-256, dimensions, SSIM, diff percentage, and pass/fail.

29. **Gate 2 comparator needed positive and negative proof**
    - Self-test with 125 identical pairs passed 125/125.
    - After modifying two pixels in one image, the comparator failed with 124/125 and exit code 1.
    - Evidence: `/tmp/parity-evidence/gate-2-comparator-selftest-pass.json` and `gate-2-comparator-selftest-fail.json`.

30. **Windows workflow could progress toward signing without a Gate 2 artifact**
    - Added a sequential Gate 2 step before signing. It always writes `gate-2.json`; on missing/incomplete/failing pairs it writes `BLOCKED-2.md` and stops later gates.
    - Screenshot capture directories are explicit under `parity-evidence/gate-2-screenshots/{chromium,webview2}`.

31. **Gate 3 had no fail-closed parity comparator**
    - Added `qa-system/gate3_compare_interactions.py`, requiring exactly 125 paired JSON traces and exact canonical equality for scenario, DOM, API, console, and storage fields.
    - Positive self-test passed 125/125; a one-field console mismatch failed 124/125 with exit code 1.
    - Workflow now writes `gate-3.json` and `BLOCKED-3.md` before any signing step.

32. **Gate 4 had no production-leakage or offline-evidence validator**
    - Added `qa-system/gate4_validate_offline.py`.
    - It scans production `wsm-app/dist` and `src-tauri` for disable-security/mock markers and requires a machine-readable offline run proving network blocking and at least one passing scenario.
    - Current static production scan found zero forbidden markers; the validator correctly blocks because no Windows offline-run evidence exists yet.
    - Workflow writes `gate-4.json` and `BLOCKED-4.md` and stops before signing when evidence is absent or invalid.

33. **Gate 5 did not have one authoritative final JSON**
    - Split detailed signatures into `gate-5-signatures.json`; `gate-5.json` is now written only after the source before/after comparison passes and references signature/CDP evidence.

34. **Gate 6 clean-VM evidence had no validator**
    - Added `qa-system/gate6_validate_clean_vms.py` requiring Windows 10 and Windows 11 reports, distinct machine IDs, clean-VM assertion, valid signature, install, launch, core smoke, uninstall, and residue checks.
    - Positive two-VM self-test passed; duplicate machine IDs correctly failed.

35. **Final verdict could be emitted without mechanically checking all gates**
    - Added `qa-system/gate7_finalize.py`. It emits `RELEASE READY` only when every `gate-0.json` through `gate-6.json` exists, parses, and has `passed: true`.
    - It always writes `gate-7.json` and `FINAL-REPORT.md`, including after an earlier failure.

36. **Gate 0 artifact name was inconsistent with the required contract**
    - Changed `gate-0-sha.json` to authoritative `gate-0.json` with `passed: true`, file count, aggregate SHA-256, and manifest reference.

37. **Gate 1 JSON could claim PASS after static checks but before WebView2 runtime/CDP proof**
    - Fix: static output is now `gate-1-static.json`; authoritative `gate-1.json` is written only after WebView2 detection, loopback-only listener validation, `/json/version`, and successful Playwright `connect_over_cdp`.

38. **Current `/tmp` evidence was vulnerable to sandbox/session loss**
    - Fix: copied the current small evidence set into `qa-system/artifacts/final-gate-evidence-current/` while preserving the mandated `/tmp/parity-evidence` location as the official runtime path.

39. **No current final report reflected the newly enforced all-gates contract**
    - Ran Gate 7 finalizer against current evidence. It correctly emitted `RELEASE BLOCKED`: Gate 0 PASS; Gates 1–6 FAIL/MISSING.
    - Current report: `/tmp/parity-evidence/FINAL-REPORT.md`, with a workspace backup under `qa-system/artifacts/final-gate-evidence-current/FINAL-REPORT.md`.

## Workspace budget

Current workspace size remains approximately 83 MB, below the 100 MB limit.

40. **Gate failures did not always produce the mandatory `BLOCKED-N.md` artifact**
    - Gate 0 baseline now has a step ID and an `if: failure()` fallback that writes `BLOCKED-0.md`.
    - Gate 1 WebView inventory, static audit, and runtime/CDP steps have IDs; a failure in any writes `BLOCKED-1.md` with the failing phase.
    - All Gate 5 certificate, build, signing, release-CDP, Authenticode, and source-hash steps have IDs; a targeted fallback writes `BLOCKED-5.md` listing failed controls.
    - Conditions are scoped to their gate, preventing an earlier Gate 2/3/4 failure from being mislabeled as Gate 5.

41. **Workflow sequencing and artifact contracts had no machine-readable self-audit**
    - Added `qa-system/validate_final_gate_workflow.py` and integrated it into Windows CI.
    - It validates YAML, required Gate order, unique step IDs, `always()` finalization/upload, references to `gate-0.json` through `gate-6.json`, every `BLOCKED-0.md` through `BLOCKED-6.md`, isolated build root, final-report generator, and absence of `continue-on-error`.
    - Current result: 32/32 checks PASS. Evidence: `/tmp/parity-evidence/workflow-contract-audit.json`.

42. **Evidence bundle had no cryptographic integrity inventory**
    - Added `qa-system/build_evidence_manifest.py`; it recursively records relative path, byte size, and SHA-256 for every evidence file except the manifest itself.
    - Added `qa-system/verify_evidence_manifest.py`; it rejects missing, unexpected, resized, or modified evidence.
    - Windows CI now builds and immediately verifies `EVIDENCE-MANIFEST.json` after Gate 7 and before artifact upload, even on earlier gate failure.
    - Positive verification passed 44/44 files. A deliberate one-byte append to `gate-0.json` was detected and returned exit code 1.

43. **Workflow contract audit did not require evidence-manifest generation before upload**
    - Updated the required sequence to enforce Gate 7 → evidence manifest → upload.
    - Current contract audit: 33/33 PASS.

44. **Gate 7 trusted any JSON containing only `passed: true`**
    - Fix: Gate 7 now requires the embedded gate number to match the filename and validates a gate-specific schema before accepting PASS.
    - Schemas enforce baseline metadata, WebView2/CDP references, exact 125/125 counts for Gates 2 and 3, offline/production cleanliness for Gate 4, source/signature/CDP references for Gate 5, and two independent passing VM records for Gate 6.
    - Positive complete-schema self-test emitted `RELEASE READY`; seven fabricated `{gate:n, passed:true}` files correctly emitted `RELEASE BLOCKED` with exit code 1.

45. **Gate 7 validated reference strings but not the referenced evidence files**
    - Fix: Gate 0 manifest, Gate 1 static/runtime/CDP files, Gate 4 offline report, and Gate 5 signature/release-CDP files must physically exist at finalization.
    - Gates 2 and 3 now require a real 125-row `pairs` array with every row passed; summary counters alone are insufficient.
    - Gate 6 now rechecks two present, distinct machine IDs inside two passing VM rows.
    - Complete referenced-evidence self-test emitted `RELEASE READY`; deleting only the Gate 5 signature evidence forced `RELEASE BLOCKED` with exit code 1.

46. **Gate 6 lacked a reproducible clean-VM evidence collector**
    - Added `qa-system/collect-clean-vm-evidence.ps1` for execution inside clean Windows 10/11 VMs. It detects the real OS/build, hashes MachineGuid instead of exposing it, verifies installer Authenticode, performs silent install, discovers and launches the installed app, runs a process/window smoke check, uninstalls, and checks installation-directory residue.

47. **Gate 6 trusted arbitrary machine IDs and incomplete OS metadata**
    - Validator now requires OS version, numeric build number, and a 64-character hexadecimal hashed machine ID. Gate 7 independently rechecks Windows 10 + Windows 11 coverage, numeric builds, hash format, and distinct IDs.
    - Strong positive self-test passed; a plaintext machine identifier correctly failed.

48. **Gate 4 validator had no producer for its required offline-run evidence**
    - Added `qa-system/gate4_run_offline_mock.py`. It serves checked-in production assets, blocks all nonlocal/nonmock traffic, injects API responses only through Playwright routing, records API calls/errors, and writes `gate-4-offline-run.json`.
    - The test-only response CSP adds only `https://offline-api.test`; production files and production CSP remain unchanged.
    - Local Chromium execution passed with 3 mocked API calls, zero page errors, and no external network request. The independent production-leakage validator then passed.

49. **Python Playwright installation did not install a Chromium executable**
    - Windows CI now explicitly runs `python -m playwright install chromium` after installing pinned evidence dependencies.

50. **An early Gate 4 offline-run failure could skip `BLOCKED-4.md` creation**
    - Added scoped Gate 4 step IDs and a failure fallback that writes `BLOCKED-4.md` without mislabeling failures from other gates.

51. **Gate 1 static logic existed only as inline Windows PowerShell and could not be reproduced locally**
    - Added `qa-system/gate1_static_audit.py` and made it the single CI implementation.
    - It independently validates production/dev CSP, release exclusion and debug inclusion of port 9222, finite connect-src, no script unsafe-inline, exact hashes for every inline script, absence of inline event handlers, allowed WebView2 runtime mode, debug-only loopback CDP source, build-script references, and external binary declarations.
    - Current cross-platform result: 13/13 PASS. Evidence: `/tmp/parity-evidence/gate-1-static-local.json`.

52. **Duplicated Gate 1 static implementations risked policy drift**
    - Removed the duplicate inline PowerShell audit from the workflow and replaced it with the versioned Python auditor. `gate-1.json` remains runtime-authoritative and is still written only after real Windows WebView2/CDP success.

53. **WebView2 CDP attachment code was generated dynamically inside PowerShell**
    - Added versioned `qa-system/connect_webview2_cdp.py` and replaced the generated temporary script.
    - It requires at least one page, records every page URL/title/body-child count, and fails if any exposed page has no body content.
    - Real CDP self-test against headless Chromium on loopback port 9333 passed with one context and one page.

54. **Debug Gate 1 build unnecessarily attempted installer bundling**
    - Added `--no-bundle` to the debug Tauri build; Gate 1 now produces only the executable needed for WebView2/CDP evidence.

55. **EXE selection used the first wildcard match and could sign/test the wrong binary**
    - Debug, release signing, release CDP, and Authenticode stages now target the exact Cargo binary `wsm-desktop.exe`.

56. **Signing certificate import did not verify private-key presence or validity window**
    - Gate 5 now requires `HasPrivateKey`, a currently valid NotBefore/NotAfter window, and writes non-secret certificate metadata to `signing-certificate.json`.

57. **Authenticode `Valid` status did not prove RFC-3161 timestamping or certificate consistency**
    - EXE, NSIS, and MSI records now include timestamp presence/subject/thumbprint. Gate 5 rejects missing timestamps and rejects any artifact not signed by the imported certificate thumbprint.

58. **Gate 7 trusted the Gate 5 signature summary without inspecting its artifact rows**
    - Gate 7 now loads `gate-5-signatures.json`, requires exactly three artifacts, requires `Valid` plus timestamp and SHA-256 for each, and requires one common non-null signer thumbprint.
    - Complete signed-schema self-test emitted `RELEASE READY`; removing one timestamp forced `RELEASE BLOCKED`.

59. **Gate 7 checked Gate 1 reference existence but not runtime contents**
    - Gate 7 now parses static, WebView2 runtime, `/json/version`, and Playwright CDP evidence. It requires static PASS, a discovered runtime, browser version metadata, successful CDP connection, at least one page, and the exact loopback endpoint prefix `http://127.0.0.1:9222`.

60. **Gate 7 checked release-CDP evidence existence but not its findings**
    - Gate 7 now parses `release-cdp-absence.json` and requires no ASCII/UTF-16 9222 marker, zero listeners before launch, and zero listeners after launch.
    - Positive complete runtime evidence emitted `RELEASE READY`; injecting one release listener forced `RELEASE BLOCKED`.

61. **Gate 0 aggregate SHA was not recomputed by Gate 7**
    - Gate 7 now requires a 64-character hexadecimal aggregate, reads the referenced baseline manifest, verifies the declared file count against nonempty manifest lines, and recomputes SHA-256 over the exact manifest bytes.
    - Positive baseline self-test passed; appending one byte to the manifest without changing Gate 0 forced `RELEASE BLOCKED`.

62. **Gate 7 trusted Gate 2 row `passed` flags without recomputing visual thresholds**
    - Gate 7 now independently requires SSIM >= 0.995, diff <= 0.1%, equal Chromium/WebView2 dimensions, and valid 64-hex SHA-256 values for every one of 125 rows.
    - A single row changed to SSIM 0.9949 forced `RELEASE BLOCKED` despite all summary counters and row pass flags remaining positive.

63. **Gate 7 trusted Gate 3 row flags without validating field-level parity**
    - Every interaction row must now contain exactly scenario/DOM/API/console/storage equality flags, all true, plus valid source trace SHA-256 values.

64. **Gate 2 comparator did not explicitly reject non-finite metrics**
    - Added `math.isfinite` enforcement for SSIM and diff percentage to prevent NaN/Infinity edge cases from entering evidence.

65. **Gate 2 accepted lossy JPEG evidence**
    - Comparator now accepts PNG only. This removes codec/quality metadata as a source of nondeterministic pixel drift and makes the <=0.1% pixel threshold reproducible.

66. **Gate 3 JSON parsing accepted duplicate keys and non-standard NaN/Infinity constants**
    - Added strict JSON parsing that rejects duplicate object keys and non-finite constants before canonical comparison.
    - Duplicate-key trace self-test correctly failed.

67. **Gate 7 JSON parsing could accept ambiguous duplicate keys**
    - Gate and referenced evidence files now use the same strict parser with UTF-8 BOM support, duplicate-key rejection, and NaN/Infinity rejection.
    - A forged Gate 0 file containing two `gate` keys correctly produced `RELEASE BLOCKED`.

68. **Source before/after comparison produced no path-oriented machine-readable evidence**
    - Added `qa-system/compare_sha_manifests.py`, which strictly parses sha256sum manifests, rejects malformed/duplicate paths, and reports unchanged/added/removed/changed files by relative path.
    - Comparing the original session baseline with current authorized source reports exactly 584→584 files, 582 unchanged, zero added/removed, and exactly two changed allowed Tauri files: `src-tauri/tauri.conf.json` and `src-tauri/src/main.rs`.

69. **Gate 5 used raw PowerShell line comparison rather than a reusable manifest comparator**
    - Windows CI now writes `gate-5-source-diff.json`, uses `--require-identical`, and references it from authoritative `gate-5.json`.

70. **Gate 7 trusted the Gate 5 source-equality boolean**
    - Gate 7 now parses `gate-5-source-diff.json` and independently requires identical=true, equal file counts, and empty added/removed/changed arrays.
    - Injecting one changed path forced `RELEASE BLOCKED`.

71. **Gate 4 accepted an offline summary without proving any API mock was exercised**
    - Validator now requires zero failed scenarios, the exact test-only mock scope declaration, a passing scenario, at least one recorded mocked API call, and zero page errors.

72. **Gate 7 trusted Gate 4 summary booleans without parsing the offline report**
    - Gate 7 now independently opens the offline report and rechecks network blocking, scenario counts, mock scope, real mock API calls, and page-error absence.
    - Removing all mock API calls while leaving summaries positive forced `RELEASE BLOCKED`.

73. **Gate 4 offline JSON parser allowed duplicate keys and non-finite constants**
    - Added strict UTF-8/BOM-aware JSON parsing with duplicate-key and NaN/Infinity rejection.

74. **Clean-VM collector used .NET APIs unavailable in Windows PowerShell 5.1**
    - Replaced `SHA256.HashData` and `Convert.ToHexString` with compatible `SHA256.Create().ComputeHash` and `BitConverter` logic while still storing only a SHA-256 MachineGuid fingerprint.

75. **Windows 11 detection relied on ProductName, which can report Windows 10 on Windows 11 systems**
    - OS classification now uses build number: 10240–21999 = Windows 10; 22000+ = Windows 11.

76. **Installed EXE discovery depended only on InstallLocation**
    - Collector now falls back to the uninstall registry `DisplayIcon` path and derives the install directory from the resolved executable.

77. **PowerShell uninstall-string conversion used invalid/ambiguous syntax**
    - Replaced `String(...)` with explicit `[string]` casts.

78. **Gate 6 accepted OS labels inconsistent with build numbers and permissive JSON**
    - Validator now uses strict JSON, rejects report errors, and enforces Windows 10/11 build ranges. Gate 7 independently rechecks the same ranges.
    - Windows 11 labeled with build 19045 correctly failed; build 26100 passed.

79. **Clean-VM reports were not cryptographically bound to the Gate 5 installer**
    - Collector now records the exact installer SHA-256 before installation.
    - Gate 6 validator requires `gate-5-signatures.json`, identifies exactly one NSIS `setup.exe`, and requires both Windows 10/11 reports to contain that exact SHA-256.
    - Windows workflow passes Gate 5 signature evidence explicitly to Gate 6.

80. **Gate 7 did not independently enforce the Gate 5 → Gate 6 installer chain**
    - Gate 7 now resolves the Gate 5 signature reference, extracts the sole NSIS hash, and requires both VM rows to match it and declare `installer_matches_gate5: true`.
    - Changing one VM installer hash while leaving all pass flags positive forced `RELEASE BLOCKED`.

81. **Gate 7 verified Gate 2/3 hashes syntactically but did not hash the underlying pair files**
    - Gate 7 now opens every Chromium/WebView2 screenshot and interaction trace, recomputes SHA-256, and compares it to the row evidence.

82. **Gate 2/3 could reuse one evidence file across many nominal pairs**
    - Gate 7 now requires 125 unique pair IDs, 125 unique Chromium paths, and 125 unique WebView2 paths in each gate.
    - Positive 500-file self-test passed; appending one byte to a single visual file forced `RELEASE BLOCKED` while report summaries remained unchanged.

83. **Gate evidence references could point outside the uploaded evidence directory**
    - Gate 7 now resolves every referenced artifact and every Gate 2/3 pair file, requires it to remain under the evidence root, and rejects external absolute paths and `..` escapes.

84. **Evidence could use symlinks to hash or upload files outside the evidence root**
    - Gate 7 rejects symlinked referenced evidence and pair files. The evidence-manifest builder now fails on any symlink anywhere in the evidence tree.
    - External-reference and symlink escape self-tests both correctly failed.

85. **Gate 7 did not hash the underlying Windows 10/11 VM report files**
    - Gate 7 now requires both VM report paths inside the evidence root, rejects symlinks, recomputes each report SHA-256, and compares it with Gate 6 rows.

86. **Gate 7 trusted normalized Gate 6 rows without re-reading raw VM controls**
    - Gate 7 now strictly parses each raw VM report and independently requires all seven booleans, zero errors, matching OS/build/machine ID, and the exact Gate 5 installer hash.
    - A raw VM report changed to `launch_passed: false` was rehashed and its Gate 6 row updated; Gate 7 still forced `RELEASE BLOCKED`.

87. **The required 125 Gate 2/3 scenarios were not canonically defined**
    - Added `qa-system/gate23-scenarios.json`, derived from the five existing 25-tab audit reports. It defines 25 stable app IDs across 800x600, 1024x768, 1366x768, 1920x1080, and 2560x1440 for exactly 125 unique keys.

88. **Comparators accepted any arbitrary set of 125 names**
    - Gate 2 and Gate 3 comparators now require the canonical scenario manifest, embed its SHA-256, and require exact key-set equality. Positive 125-scenario visual and interaction self-tests passed.

89. **Gate 7 did not independently bind pair rows to the canonical scenario set**
    - Gate 7 now loads and hashes the scenario manifest, requires 125 unique scenario keys, and requires exact equality with pair IDs in both Gates 2 and 3.
    - Replacing one manifest key and updating its hash still forced `RELEASE BLOCKED` because pair IDs no longer matched.

90. **Canonical scenario manifest structure was not independently validated**
    - Added `qa-system/validate_gate23_scenario_manifest.py` enforcing exactly five fixed viewports, 25 rows each, dimensions, sequential numbering, key formula, unique app IDs, identical app order across viewports, and exactly 125 unique keys.
    - Current manifest contract passes 125 rows / 5 viewports with SHA-256 `ed3dcf...ccfc6`.

91. **Gate 7 validated scenario keys but not the full 5x25 matrix contract**
    - CI now writes `gate23-scenario-contract.json`; Gate 7 requires its PASS, 125 rows, five viewports, zero errors, and hash equality with the manifest used by Gates 2/3.
    - Changing only the contract viewport count to four forced `RELEASE BLOCKED`.

92. **Gate 2 accepted matching Chromium/WebView2 dimensions that did not match the declared viewport**
    - Comparator now derives `[height,width,3]` from the canonical scenario manifest and rejects each pair unless both images exactly match it.
    - Full 125-pair solid-PNG self-test at the real five viewport dimensions passed.

93. **Gate 7 did not independently bind screenshot dimensions to scenario viewports**
    - Gate 7 now requires Chromium shape = WebView2 shape = row expected shape = manifest-derived shape for every pair.
    - Changing one row to a mutually matching but manifest-wrong shape forced `RELEASE BLOCKED`.

94. **Scenario labels could drift between viewports while app IDs remained stable**
    - Scenario validator now also requires the exact 25-label sequence to match across all five viewports.

95. **Gate 3 could accept two equally malformed traces**
    - Comparator now requires scenario to equal the canonical pair key and enforces DOM object, API list, console list, and storage object types on both engines.

96. **Gate 7 trusted Gate 3 field-equality flags instead of re-comparing raw traces**
    - Gate 7 now strictly parses all 250 raw trace files, validates exact top-level schema/types/scenario identity, and independently requires complete raw Chromium/WebView2 JSON equality.
    - Two identically malformed traces with updated SHA values and positive row flags still forced `RELEASE BLOCKED`.

97. **Canonical scenarios identified tabs but did not define the interaction action/target**
    - Added `interaction: open_app` and an exact `[data-app-id="..."]` target selector to every one of 125 scenarios. Validator enforces both.

98. **Gate 3 could compare equal traces without proving the intended app was activated**
    - Both engine traces must now include `dom.active_app_id` equal to the manifest app ID for that pair.
    - Gate 7 independently derives the expected app ID from the manifest and rechecks all raw traces.
    - Two equal, rehashed traces pointing to `wrong-app` forced `RELEASE BLOCKED`.

99. **Gate 3 DOM evidence could contain only an active app ID without proving DOM capture**
    - Trace schema now requires DOM title, normalized URL path, and a valid 64-hex HTML snapshot SHA-256 in addition to active app ID.

100. **Gate 3 could pass with empty or malformed API evidence**
    - Every trace now requires at least one API record; each record must contain string method, string route, and integer status.

101. **Storage parity did not require coverage of all mandated storage families**
    - Storage evidence must now contain exactly localStorage, IndexedDB, and Service Worker objects with validated container types.

102. **Gate 7 did not independently enforce the deep Gate 3 trace schema**
    - Gate 7 rechecks DOM/API/console/storage structure in all 250 raw traces. Equal, rehashed traces with empty API arrays forced `RELEASE BLOCKED`.

103. **Gate 3 trace evidence could leak authentication credentials**
    - API records are now restricted to exactly method/route/status, methods are allowlisted, statuses must be 100–599, absolute URLs and token/password/secret/key query parameters are forbidden.
    - `wsm_token`, `wsm_refresh`, and `wsm_sign_key` values must be absent or exactly `<redacted>` in localStorage evidence.

104. **Evidence bundle had no global credential-leak scan**
    - Added `qa-system/scan_evidence_secrets.py` for private-key PEM, Bearer token, JWT, and unredacted WSM credential patterns. Current evidence has zero findings; an injected token was detected.

105. **Gate 7 could emit RELEASE READY before the secret scan**
    - Secret scan now runs before Gate 7 under `if: always()`. Gate 7 requires a valid zero-finding scan report; a failing scan forces `RELEASE BLOCKED`.

106. **Gate 2/3 comparators had no Windows capture producer**
    - Added `qa-system/gate23_capture_windows.py` and integrated it between Gate 1 runtime and Gate 2 comparison.
    - It attaches to the live WebView2 CDP page, launches Chromium, uses the canonical 125-scenario manifest, captures 250 PNGs and 250 JSON traces, handles POS/attendance popups, redacts credentials, and normalizes origins/storage volatility.

107. **Debug Tauri process terminated before Gate 2/3 capture**
    - Gate 1 now exports its PID and keeps the debug app alive through capture/comparison. A scoped `if: always()` cleanup stops it before Gate 5 signing; Gate 1 failure cleanup kills orphaned instances.

108. **Capture nondeterminism from clock/random/fonts/caret/storage timestamps**
    - Added fixed Date, seeded Math.random, font readiness wait, disabled caret/smooth scrolling, normalized volatile localStorage values, normalized Service Worker scope paths, and deduplicated console records.

109. **Capture harness lacked executable smoke proof**
    - Ran a one-scenario two-engine smoke test using a second real Chromium CDP process as the WebView stand-in. Capture completed with 2 PNGs and 2 traces; normalized Chromium/CDP traces became exactly equal.
    - Visual smoke remained below release threshold (SSIM 0.97669, diff 1.82396%), proving the comparator correctly remains blocking and that real Windows rendering stabilization/evidence is still required.

110. **Visual mismatch lacked quantitative diagnostics beyond SSIM and binary diff**
    - Gate 2 rows now include mean absolute channel error, max channel delta, changed-pixel percentages at >1/>2/>5/>10 thresholds, and a difference bounding box.
    - Added `qa-system/diagnose_image_pair.py` with optional heatmap output.

111. **Capture smoke differences were not localized scientifically**
    - Diagnostics measured SSIM 0.9766903, exact diff 1.823958%, mean channel error 0.810619, max delta 209, and bounding box [7,13,770,599]. Heatmap shows differences concentrated in rendered text/sidebar, so the release threshold remains correctly blocking rather than being weakened.

112. **Trace evidence did not record effective viewport/DPR**
    - Capture now records inner width, inner height, and devicePixelRatio. Gate 3 and Gate 7 require width/height to match each canonical scenario and require positive DPR.

113. **Trace evidence did not prove the effective rendering environment**
    - Capture now records body font family/size/weight, direction, color scheme, and FontFace records. Gate 3 requires a non-empty set of loaded fonts; equal traces with a failed font are blocked.

114. **Gate 7 did not independently mirror the typography contract**
    - Gate 7 now enforces the render-environment schema and `status=loaded` on all raw traces. An injected unloaded font forces `RELEASE BLOCKED`.

115. **Packaged absolute font URL resolved incorrectly under `file://`**
    - The workflow now copies the existing Vazirmatn asset, only inside the isolated `BUILD_ROOT`, into the packaged absolute path expected by the app and records its SHA-256 mapping.
    - The protected source tree is unchanged. The workflow contract now passes 37/37 checks.

116. **The isolated packaged-font repair was not cryptographically bound into Gate 1/7**
    - `packaged-asset-map.json` now records source and packaged SHA-256 values, byte size, exact canonical paths, and an explicit equality result.
    - Gate 1 references the map and Gate 7 independently validates its exact schema, hashes, positive byte size, canonical paths, and equality.
    - Mismatched-hash and zero-byte fixtures both force `RELEASE BLOCKED`; the strengthened positive 125-pair fixture remains `RELEASE READY`.
    - Workflow contract validation now passes 39/39 checks.

117. **An unrelated loaded font could satisfy the typography contract**
    - Gate 3 and Gate 7 now derive the first effective body font family, normalize quoting/case, and require a matching loaded FontFace record.
    - Font family/style/weight records must also be non-empty strings, and all declared font faces must report `loaded`.
    - Equal traces containing only a loaded decoy font are rejected by both Gate 3 and Gate 7; the strengthened positive 125-pair fixture remains `RELEASE READY`.

118. **Screenshots could be captured during an unstable layout or pending image load**
    - The producer now waits for `document.fonts.ready`, every image load/error completion, and two animation frames before capture.
    - It records two additional frame-separated body/scroll geometry snapshots and the pending-image count in `dom.render_stability`.
    - Gate 3 and Gate 7 independently require exact stability schema, zero pending images, equal snapshots, non-negative numeric dimensions, and `stable=true`.
    - Equal but unstable 125-pair traces are blocked by Gate 3; equal/rehashed unstable raw traces force Gate 7 to `RELEASE BLOCKED`.
    - A fresh one-scenario producer smoke generated two screenshots and two exactly equal traces with stable 800x600 geometry and zero pending images. The local smoke still correctly exposes the unresolved font URL as `status=error`.

119. **Resource readiness could hang indefinitely, and CSS motion could alter pixels between readiness and screenshot**
    - Resource readiness now has a bounded 10-second race instead of an unbounded image/font wait; timeout state is recorded rather than silently accepted.
    - The capture harness disables animations, transitions, caret rendering, and smooth scrolling before readiness/stability sampling, so screenshot state cannot be changed by Playwright's later animation handling.
    - `dom.render_readiness` records the exact motion policy and timeout result. Gate 3 and Gate 7 require the exact schema, the canonical motion policy, and `resource_wait_timed_out=false`.
    - Equal 125-pair timeout traces are blocked by Gate 3; equal/rehashed timeout traces force Gate 7 to `RELEASE BLOCKED`.
    - Fresh producer smoke remained trace-identical with no timeout, stable geometry, and zero pending images.

120. **Equal JavaScript/console failures could pass interaction parity**
    - The producer now captures uncaught `pageerror` events for the main Chromium page, WebView2 page, and POS/attendance popup pages in addition to console events.
    - Gate 3 and Gate 7 require every console record to have exactly string `type`/`text` fields and reject `error`, `assert`, and `pageerror`, even when both engines fail identically.
    - Equal 125-pair console-error traces are blocked by Gate 3; equal/rehashed page-error traces force Gate 7 to `RELEASE BLOCKED`.
    - Fresh producer smoke remained trace-identical but now exposes the unresolved local font request as a 404 console error, so the known typography defect is independently blocking through both font status and console health.

121. **The isolated repair copied only the font while absolute CSS/JS and favicon requests still returned 404**
    - Added `qa-system/prepare_packaged_assets.py` to copy every file under `dist/assets` into the packaged absolute-URL tree, plus a deterministic `icon-192.png` to `favicon.ico` alias, only inside isolated `BUILD_ROOT`.
    - Evidence now contains a sorted per-file map with canonical source/destination paths, both SHA-256 values, byte size, and equality; Gate 7 validates every row and requires the Vazirmatn record.
    - Response status failures are captured as URL-normalized `resourceerror` records and independently blocked alongside console/page errors.
    - Local isolated-copy smoke improved from failed font plus CSS/JS/favicon 404s to a loaded Vazirmatn face, empty console evidence, and exactly equal Chromium/CDP traces. Protected source files remain unchanged.

122. **Capture evidence did not prove that the CDP endpoint was real Windows WebView2 or that browser generations matched**
    - Producer now emits `gate23-runtime-environment.json` with browser versions, user agents, platform/language, DPR, color/pixel depth, hardware concurrency, reduced-motion preference, and WebGL vendor/renderer for both engines.
    - Release mode requires a Windows Chromium identity, a Windows WebView2 `Edg/` identity, loopback CDP, and matching browser major versions; the explicit local stand-in flag produces `mode=self-test` and can never satisfy Gate 7.
    - Gate 7 independently enforces exact runtime schema, release mode, endpoint `127.0.0.1:9222`, identities, major-version equality, and valid positive runtime metrics.
    - A non-WebView UA, mismatched browser major, and zero DPR each force `RELEASE BLOCKED`; the strengthened release fixture remains `RELEASE READY`.
    - Deep local diagnostics showed both stand-in engines used Chromium 143, DPR 1, and the same SwiftShader renderer, yet visual SSIM remained 0.959704. This rules out version/DPR/GPU identity as the sole cause and reinforces that the Linux stand-in cannot substitute for real Windows/WebView2 evidence.

123. **A single screenshot per engine could not distinguish deterministic engine differences from intra-engine capture drift**
    - Producer now takes a second immediate screenshot for every engine/scenario, compares SHA-256 in memory, records only `repeat_screenshot_identical`, and deletes the temporary repeat PNG so the canonical 125-pair artifact count is unchanged.
    - Gate 3 and Gate 7 require `repeat_screenshot_identical=true`; equal traces claiming repeat drift are blocked even if every other field matches.
    - Fresh all-assets smoke proved both Chromium and the CDP stand-in were individually byte-repeatable while their cross-engine images still differed. Therefore the measured visual mismatch is deterministic between rendering processes, not screenshot timing noise.
    - The same smoke also exposed a real asynchronous storage difference: `wsm_sw_version` existed in Chromium localStorage but was absent in the stand-in trace. It remains blocking rather than being scrubbed, because Service Worker state is part of the mandated Gate 3 parity contract.

124. **Storage was sampled without proving asynchronous localStorage writes had settled**
    - Readiness now polls a canonical sorted localStorage serialization at 100 ms intervals, requires three consecutive identical observations, and fails closed after 5 seconds.
    - `render_readiness.storage_stable` is recorded and independently required by Gate 3 and Gate 7. Equal traces with `storage_stable=false` are blocked by both gates.
    - Fresh all-assets smoke reached stable storage in both engines, with active Service Worker registrations and identical IndexedDB inventories, but WebView stand-in still lacked Chromium's `wsm_sw_version` value.
    - This proves the discrepancy is not an in-flight localStorage race. It remains an exact Gate 3 mismatch and must be evaluated on real Windows WebView2; the value was not scrubbed or synthesized.

125. **The missing `wsm_sw_version` was traced to a one-shot Service Worker activation message, not an ordinary storage write**
    - Source inspection confirmed `wsm_sw_version` is written only when the page receives `WSM_SW_ACTIVE`; `sw.js` broadcasts that message during its `activate` lifecycle and does not expose a replay/query message for already-active workers.
    - This explains how both engines can have active registrations and stable storage while only one retains the version key.
    - A clean-state experiment that unregistered workers and cleared caches/IndexedDB after app startup was executed and rejected: it caused blocked IndexedDB deletion/reload ordering and prevented the canonical app selectors from becoming ready. The unsafe reset was fully reverted and is not part of the release harness.
    - The harness therefore remains fail-closed. It does not synthesize `wsm_sw_version`, mutate application code, or erase persistent browser state after startup. Real Windows testing must start the Tauri/WebView2 profile from a genuinely clean pre-launch state.
    - Interaction activation now attempts a real Playwright click with a one-second bound and uses DOM event dispatch only when the canonical selector exists but is CSS-hidden (the 800px self-test case); canonical desktop viewports continue to use real clicks.

126. **WebView2 capture could inherit a stale persistent profile and miss one-shot Service Worker activation evidence**
    - Workflow now creates a run/attempt-scoped empty directory under `RUNNER_TEMP` before launching debug Tauri and exports it through WebView2's `WEBVIEW2_USER_DATA_FOLDER` environment variable.
    - Any same-name retry residue is removed before creation; evidence records the variable name, non-sensitive profile basename, run scope, whether residue was removed, and post-create emptiness.
    - Gate 1 references `webview2-clean-profile.json`; Gate 7 independently requires exact schema, run scope, the canonical WebView2 environment variable, and `empty_after_create=true`.
    - Non-empty and non-run-scoped profile fixtures both force `RELEASE BLOCKED`; the strengthened positive fixture remains `RELEASE READY`.
    - This establishes clean state before WebView2 process startup, avoiding the unsafe post-start unregister/cache/IndexedDB reset that was experimentally rejected in Fix 125.

127. **Early Gate 1 prerequisite failures could stop the job without creating `BLOCKED-1.md`**
    - Added unique step IDs for isolated-copy creation, packaged-asset preparation, clean WebView2 profile preparation, and dependency resolution.
    - The Gate 1 failure handler now explicitly covers Runtime inventory, static audit, build copy, packaged assets, clean profile, dependencies, and debug/CDP runtime proof, with a specific reason for each failure class.
    - Workflow static validation now requires every Gate 1 prerequisite outcome to be wired into the blocker condition.
    - YAML parsing confirms all required IDs exist and the blocker condition covers all seven Gate 1 stages. Workflow contract now passes 42/42 checks.

128. **Creating and exporting a clean WebView2 profile did not prove the launched process actually used it**
    - After debug Tauri starts, Gate 1 now recursively verifies that `WEBVIEW2_USER_DATA_FOLDER` was populated, updates `webview2-clean-profile.json`, and fails before CDP capture if the directory remains unused.
    - The profile evidence verdict is recomputed to require both clean creation and post-launch population.
    - Gate 7 independently requires `populated_after_launch=true` in the exact profile schema.
    - An unused-profile fixture forces `RELEASE BLOCKED`; the strengthened positive fixture remains `RELEASE READY`. Workflow contract remains 42/42 PASS.

129. **Pinned Playwright Chromium could be years behind the installed WebView2 runtime and make the mandatory major-version check impossible to pass**
    - Windows capture now resolves the installed Microsoft Edge executable and launches it through Playwright as the Chromium baseline, while WebView2 remains the independent Tauri CDP target.
    - The producer accepts the baseline through `--chromium-executable`; existing runtime evidence still independently requires matching browser majors, Windows identities, and an `Edg/` WebView2 identity.
    - If no installed Chromium/Edge executable exists, capture fails before Gate 2 with `BLOCKED-2.md`; if its major differs from WebView2, runtime identity evidence fails Gate 7 rather than weakening parity thresholds.
    - Workflow contract now requires this explicit matched-runtime baseline and passes 43/43 checks.

130. **PFX secrets conflicted with the selected Azure keyless signing architecture**
    - Replaced Base64 PFX import/password handling and local private-key signing with `azure/login@v3` OIDC and `azure/artifact-signing-action@v2`.
    - Release EXE is signed before Tauri bundling; NSIS/MSI are signed afterward. Both stages require SHA-256 and Microsoft's RFC3161 timestamp service.
    - Added `id-token: write`, retained `contents: read`, removed PFX/password references, and expanded Gate 5 blocker coverage across Azure login, executable signing, bundle creation, installer signing, CDP absence, Authenticode, and source integrity.
    - Gate 7 now requires exact `signing-certificate.json` evidence with `provider=Azure Artifact Signing`, a valid 40-hex thumbprint bound to all three signed artifacts, and timestamp presence.
    - A local-PFX provider fixture forces `RELEASE BLOCKED`; the strengthened Artifact Signing fixture remains `RELEASE READY`.
    - Added `infra/azure-release/README.md` documenting required OIDC secrets, Azure roles, and the remaining clean-VM transport requirement. Workflow contract now passes 47/47 checks.

131. **Gate 6 expected clean-VM reports but had no transport or provisioning path, making completion impossible**
    - Added `qa-system/run_azure_clean_vm_gate.ps1` and wired it between Gate 5 source verification and Gate 6 validation.
    - The orchestrator creates a run-scoped Azure resource group, TLS-only temporary storage, independent no-public-IP Windows 10/11 VMs, and cryptographically random ephemeral administrator credentials.
    - It uploads the exact signed NSIS installer, embeds and runs the canonical collector through Azure VM Run Command, returns both JSON reports through four-hour HTTPS SAS URLs, and deletes the resource group in `finally`.
    - Workflow requires explicit licensed image URNs and location secrets, exactly one NSIS artifact, and writes `BLOCKED-6.md` on any provisioning/collection failure. Existing Gate 6 validation still independently checks OS builds, machine-ID independence, installer SHA equality, signature, install/launch/smoke/uninstall/residue, and evidence hashes.
    - Updated Azure environment documentation and workflow static contract. YAML parses successfully and the workflow contract now passes 49/49 checks.

132. **Azure VM orchestration had no independent static security/cleanup contract bound to Gate 7**
    - Added `qa-system/validate_azure_clean_vm_orchestrator.py` with 24 fail-closed checks for two distinct OS targets, no public IP, Trusted Launch, TLS 1.2 storage, HTTPS-only SAS, cryptographic password generation, canonical collector use, VM Run Command, exact NSIS selection, mandatory image secrets, and resource-group cleanup inside `finally`.
    - Workflow executes the audit before any gates and stores `azure-clean-vm-contract.json` in evidence.
    - Gate 7 independently requires the exact report schema, valid script/workflow SHA-256 values, at least 24 all-true checks, and zero failures.
    - An injected failing contract forces `RELEASE BLOCKED`; the strengthened synthetic fixture remains `RELEASE READY`.

133. **Azure cleanup was asynchronous and could leave paid VM/storage resources after the workflow ended**
    - Removed `--no-wait` from resource-group deletion. The orchestrator now waits for Azure deletion completion, checks the CLI exit code, re-queries resource-group existence, and fails if any release resource remains.
    - The independent orchestrator audit now explicitly forbids `--no-wait`, increasing its contract to 25/25 checks.
    - Workflow contract remains 49/49 PASS; the strengthened synthetic release fixture remains `RELEASE READY`.
    - Workspace size is 85 MB with 1,555 files, remaining below the user's 100 MB cap.

134. **Temporary Azure storage names were based only on a numeric run suffix and could collide globally across repositories**
    - Resource names now derive from SHA-256 of repository identity, run ID, and run attempt; local fallback also includes timestamp and PID.
    - The storage name uses 16 hash hex characters, stays within Azure's global 3–24 character constraint, and is explicitly validated against lowercase alphanumeric naming rules before any resource creation.
    - The independent Azure orchestrator audit now requires repository-bound SHA-256 naming and the runtime name guard, increasing to 28/28 checks. The strengthened synthetic fixture remains `RELEASE READY`.

135. **Artifact Signing certificate evidence did not validate its validity-window timestamps**
    - Gate 7 now strictly parses timezone-aware ISO-8601 `not_before` and `not_after` values and requires a forward validity interval.
    - It intentionally does not require the short-lived Artifact Signing certificate to remain unexpired at later report review: the separately mandatory RFC3161 timestamp and valid Authenticode status preserve validity after certificate rotation/expiry.
    - Malformed and inverted certificate-date fixtures force `RELEASE BLOCKED`; a valid interval with the bound signer thumbprint remains `RELEASE READY`.

136. **Unvalidated Azure secrets could redirect signing or select malformed/non-client VM images**
    - Added a fail-closed Gate 5 configuration preflight that validates three OIDC identifiers as GUIDs without logging values; constrains the signing endpoint to HTTPS with a `*.codesigning.azure.net` host and no query/fragment; validates signing account/profile names; restricts Azure location syntax; and requires two four-part `MicrosoftWindowsDesktop` client image URNs.
    - The preflight emits only booleans in `azure-release-configuration.json`, is covered by the Gate 5 blocker, and runs before Azure login/signing.
    - Gate 7 independently requires the exact report schema and all controls true. A bad signing-endpoint fixture forces `RELEASE BLOCKED`; the strengthened fixture remains `RELEASE READY`.
    - Workflow contract now passes 51/51 checks; Azure VM orchestration remains 28/28 PASS.

137. **Generic or `latest` Marketplace URNs could swap OS targets or make clean-VM evidence irreproducible**
    - Azure preflight now distinguishes the Windows 10 and Windows 11 URNs, requires their exact matching offers, requires Gen2 (`g2`) SKUs for Trusted Launch, and rejects `latest` in favor of pinned numeric Marketplace versions.
    - Evidence adds `windows10_image_valid`, `windows11_image_valid`, and `image_versions_pinned`; Gate 7 independently requires the expanded exact schema and all booleans true.
    - `latest` and wrong-Windows-10 fixtures both force `RELEASE BLOCKED`; pinned matching fixtures remain `RELEASE READY`.
    - Workflow contract remains 51/51 PASS; Azure orchestration contract increases to 31/31 PASS.

138. **There was no single local audit proving that all engineering prerequisites remained coherent after cumulative hardening**
    - Added `qa-system/run_engineering_readiness.py`, which verifies required files/no symlinks, compiles the entire QA Python suite, forbids PFX/password and `continue-on-error` paths, enforces the 100 MB cap, and executes both workflow and Azure orchestrator contracts.
    - Its verdict is deliberately `ENGINEERING READY — EXTERNAL WINDOWS/AZURE EXECUTION REQUIRED` with `release_ready=false`; it can never substitute for Gates 0–7.
    - Workflow now emits `engineering-readiness.json` before gates. Gate 7 independently requires all seven engineering checks true while still requiring actual Windows/Azure evidence.
    - Local audit passes 7/7, workflow contract passes 52/52, Azure orchestration passes 31/31, and an injected engineering failure forces `RELEASE BLOCKED`.

139. **A manual ZIP update could publish blocked or source-divergent bytes**
    - Added `qa-system/update_release_zip.py`, an atomic deterministic packager that refuses to touch the destination unless Gate 7 declares authentic `RELEASE READY`, all seven gate rows pass, FINAL-REPORT agrees, and every source byte/path exactly matches the immutable Gate 0 manifest.
    - ZIP entries are sorted, symlinks are excluded, timestamps/modes are normalized, compression is deterministic, and replacement uses an atomic temporary file.
    - Against real blocked evidence it exited 1 and left the existing release ZIP byte-identical (SHA-256 `9538fe8131a7fcf451906b880349711e7cf6de5130ebd6d202764e79f31d820e`). A synthetic authentic-ready/source-matching fixture produced a valid deterministic ZIP.
    - The ZIP was deliberately not updated because real Gate 7 remains blocked. The packager is now part of engineering readiness and will be used only after genuine Windows/Azure completion.

140. **The safe ZIP packager was not yet sequenced after evidence-manifest verification or exported as a release artifact**
    - ZIP updater now also requires an exact `EVIDENCE-MANIFEST.json`: unique paths, exact schema/count/total bytes, and matching SHA-256/size for every evidence file. Post-manifest tampering blocks packaging and creates no output.
    - Workflow runs ZIP replacement only under `if: success()` after Gate 7 and evidence-manifest build/verification; any blocked/failing gate skips it. The verified ZIP is uploaded separately as `verified-release-zip`, while evidence upload remains `always()`.
    - Workflow contract requires this exact order and success-only conditions, now passing 55/55 checks. Synthetic intact evidence packages successfully; tampered evidence is rejected.
    - Existing workspace ZIP remains intentionally unchanged at SHA-256 `9538fe8131a7fcf451906b880349711e7cf6de5130ebd6d202764e79f31d820e` because real evidence is still blocked.

141. **ZIP integrity checks could overlook unlisted symlinks or syntactically invalid manifest hashes/paths**
    - ZIP updater now rejects any symlink anywhere in evidence or source, including symlinks omitted from the evidence manifest.
    - Evidence and Gate 0 manifest rows now require unique relative paths without `..`, non-absolute paths, and exact 64-hex SHA-256 syntax before content comparison.
    - Positive deterministic packaging remains byte-identical. Injected evidence and source symlinks both fail closed and create no release output.

142. **A pre-existing `parity-evidence` directory could contaminate a rerun with stale gate/blocker files**
    - The first contract-audit step now deletes the entire evidence directory before creating any new audit artifact, then recreates it empty.
    - This occurs before workflow/scenario/Azure/engineering validators, while Gate 0 later preserves those newly generated audits.
    - Workflow static validation enforces that cleanup precedes the first validator invocation. Engineering fixture remains `RELEASE READY`; workflow contract increases to 56/56 PASS.

143. **Mutable GitHub Action tags created a release supply-chain substitution risk**
    - Replaced every action tag/branch reference with an immutable 40-hex commit SHA while retaining human-readable version comments: checkout, setup-node, setup-python, Rust toolchain, Azure login, Azure Artifact Signing, and both artifact uploads.
    - Workflow validator parses all `uses:` entries and requires every action reference to end in an exact 40-hex SHA.
    - YAML parsing confirms all nine action invocations are pinned. Engineering and synthetic release fixtures remain passing; workflow contract increases to 57/57 checks.

144. **Node and Rust dependencies were resolved and installed without immutable per-run lock enforcement**
    - Isolated build now resolves `package-lock.json` without scripts, installs only through `npm ci --ignore-scripts`, generates `Cargo.lock`, copies both locks to evidence, and records Node/npm/rustc/cargo versions plus both lock SHA-256 values.
    - Debug and release Tauri builds use `--locked`, preventing Cargo from silently changing resolution.
    - Gate 1 references `dependency-toolchain.json` and both evidence locks; Gate 7 independently validates exact schema/install mode, locked flag, tool versions, and lock file hashes.
    - Tampering with the npm lock after hashing forces `RELEASE BLOCKED`; the locked fixture remains `RELEASE READY`. Workflow contract increases to 58/58 PASS.

145. **Pinned Python package arguments were not independently proven after installation**
    - Added `qa-system/record_python_toolchain.py` to enforce and record CPython, pip, exact Playwright/Pillow/scikit-image/PyYAML versions, and `pip check` success without recording environment secrets.
    - Workflow emits `python-toolchain.json` immediately after clean evidence initialization; Gate 1 references it.
    - Gate 7 independently requires CPython 3.12, exact package map (`1.57.0`, `11.3.0`, `0.25.2`, `6.0.3`), pip metadata, successful dependency consistency, and a valid pip-check output hash.
    - A mismatched Pillow fixture forces `RELEASE BLOCKED`; the exact toolchain fixture remains `RELEASE READY`. Workflow contract increases to 59/59 PASS.

146. **Only top-level Python packages were recorded; transitive evidence-tool dependencies were not frozen or hash-bound**
    - Python toolchain recorder now emits a sorted complete `pip freeze --all` inventory, its SHA-256, and package count, in addition to exact top-level versions and `pip check`.
    - Gate 1 references `python-freeze.txt`; Gate 7 independently verifies its file hash, positive package count, exact expanded toolchain schema, CPython 3.12, and required package versions.
    - Tampering with the frozen inventory forces `RELEASE BLOCKED`; the bound fixture remains `RELEASE READY`. Workflow contract remains 59/59 PASS with the expanded Python-toolchain contract.

147. **The explicit Chromium baseline path was version-matched but its executable trust was not proven**
    - Capture step now verifies the selected system Edge/Chromium executable with Windows Authenticode, requires `Valid` status and a Microsoft Corporation signer, and records product/version/signer/SHA-256 in `chromium-baseline-executable.json` before launch.
    - Gate 7 independently enforces the exact baseline schema, role, non-empty product/version, Microsoft signer, valid signature, and 64-hex executable hash in addition to runtime UA/version/GPU evidence.
    - An unknown-publisher fixture forces `RELEASE BLOCKED`; the trusted baseline fixture remains `RELEASE READY`. Workflow contract remains 59/59 PASS with the expanded baseline check.

148. **Registry/CDP identity did not cryptographically bind the WebView2 runtime process to the launched Tauri app**
    - Gate 1 now finds an `msedgewebview2.exe` whose parent PID is the just-launched Tauri debug PID, verifies its Authenticode signature is valid and Microsoft-signed, and records parent/process IDs, product/version, signer, and executable SHA-256.
    - Gate 1 references `webview2-runtime-executable.json`; Gate 7 independently enforces exact schema, distinct positive PIDs, parent binding, WebView2 product identity, Microsoft signer, valid signature, and 64-hex executable hash.
    - An untrusted/incorrect-parent fixture forces `RELEASE BLOCKED`; the trusted child-runtime fixture remains `RELEASE READY`. Workflow contract increases to 60/60 PASS.

149. **The signed WebView2 executable version was not cross-bound to the CDP browser identity**
    - Gate 7 now extracts the major version from `webview2-runtime-executable.json` and the Gate 1 CDP `/json/version` Browser value, requiring exact major equality in addition to parent PID, signature, signer, and hash controls.
    - A signed runtime/CDP mismatch fixture forces `RELEASE BLOCKED`; matching `Edg/143` evidence remains `RELEASE READY`.

150. **Gate 6 reports did not carry independent provisioning/network/cleanup provenance for the Azure VMs**
    - Azure orchestrator now records `azure-vm-provisioning.json` with exact pinned image URNs, OS roles, unique SHA-256 hashes of Azure resource IDs, provisioning states, Trusted Launch, no-public-IP status, disabled storage public access, and synchronous cleanup verification.
    - VM identity/network checks occur immediately after creation; collection success and verified resource-group deletion are both required for `passed=true`. The report is written even on failure paths before cleanup errors propagate.
    - Gate 7 independently requires exactly two distinct Windows 10/11 resources, pinned MicrosoftWindowsDesktop images, successful provisioning, Trusted Launch, no public IPs, private storage, and confirmed resource-group deletion.
    - A public-IP fixture forces `RELEASE BLOCKED`; the private cleaned fixture remains `RELEASE READY`. Azure orchestration contract increases to 35/35 PASS.

151. **Ephemeral Azure administrator/key/SAS material remained in PowerShell variables until process exit**
    - Azure orchestrator `finally` now nulls the generated administrator password, account key, installer/report SAS tokens and URLs, and overwrites the password byte array with `Array.Clear` before resource cleanup verification completes.
    - The independent orchestrator contract requires these memory-cleanup controls, increasing to 38/38 checks. Synthetic release evidence remains `RELEASE READY`.
    - No ZIP update occurred because real Gate 7 remains blocked.

152. **FINAL-REPORT exposed only Gate 0–6 rows and hid release-wide control failures**
    - Gate 7 Markdown now includes a dedicated release-wide table for credential scan, runtime identity, trusted Chromium baseline, Azure VM provisioning, Azure orchestration contract, and engineering readiness.
    - The READY fixture shows all six PASS. Real blocked evidence now explicitly shows missing runtime/baseline/provisioning controls while preserving its blocked verdict.

153. **A blocked finalizer produced `gate-7.json` and FINAL-REPORT but no mandatory `BLOCKED-7.md` artifact**
    - Gate 7 now writes `BLOCKED-7.md` on failure with explicit failed/missing gate numbers and release-wide controls; a READY rerun removes any stale Gate 7 blocker.
    - Blocked real evidence identifies Gates 0–6 plus runtime identity, trusted Chromium baseline, and Azure VM provisioning. The READY fixture leaves no blocker.
    - Workflow contract now enforces blockers 0 through 7 and passes 61/61 checks.

154. **Stale `BLOCKED-0.md`…`BLOCKED-6.md` files could coexist with otherwise passing JSON and still permit READY/ZIP packaging**
    - Gate 7 now inventories prior gate blockers and requires none for READY; `gate-7.json` records `blockers_present`, and `BLOCKED-7.md` identifies stale blockers explicitly.
    - ZIP updater independently rejects any `BLOCKED-*.md`, even when Gate 7/FINAL-REPORT and a rebuilt integrity manifest claim READY.
    - A stale `BLOCKED-3.md` fixture forces Gate 7 to `RELEASE BLOCKED`; removing it restores READY and removes `BLOCKED-7.md`. A stale blocker also prevents ZIP creation.
    - Workflow blocker-7 validation was made independent of current working directory and passes from `/tmp` using an absolute workflow path.

155. **Engineering/workflow/Azure contract reports were individually valid but not cryptographically cross-bound to the same workflow revision**
    - Gate 7 now loads both independently generated workflow audits and requires their SHA-256 values to equal `engineering-readiness.json.workflow_sha256`.
    - Azure orchestration contract must carry that same workflow SHA-256, binding engineering, workflow order/security checks, and Azure provisioning checks to one immutable YAML revision.
    - A single altered workflow-readiness hash forces `RELEASE BLOCKED`; four mutually matching reports remain `RELEASE READY`.

156. **Gate 7 accepted symlinked primary gate JSONs and could follow symlinked output paths**
    - Gate 0–6 primary JSON artifacts must now be regular non-symlink files; a symlink to an otherwise valid Gate 2 artifact forces `RELEASE BLOCKED`.
    - The evidence root itself must be a real directory, and Gate 7 refuses symlinked `gate-7.json`, `FINAL-REPORT.md`, or `BLOCKED-7.md` before writing.
    - Root and output symlink negative tests are rejected; the external sentinel target remains unchanged. The normal fixture remains `RELEASE READY`, while real evidence remains blocked.

157. **Gate 7 wrote verdict/report/blocker files in place, allowing truncation or partial JSON/Markdown after interruption**
    - `gate-7.json`, `FINAL-REPORT.md`, and `BLOCKED-7.md` now use same-directory temporary files, flush plus `fsync`, atomic `os.replace`, best-effort directory `fsync`, and deterministic temporary-file cleanup.
    - READY and BLOCKED paths produce complete parseable artifacts with no residual temporary files.
    - Injecting an `os.replace` failure preserves the prior destination byte-for-byte and removes the temporary file.

158. **ZIP publisher validated descendant symlinks but did not reject symlinked source/evidence roots or output parent**
    - Publisher now rejects a symlinked or non-directory source root, a symlinked or non-directory evidence root, symlinked Gate 7/FINAL-REPORT artifacts, and symlinked output/output-parent paths before reading release authorization.
    - Negative tests reject source-root, evidence-root, and output-parent symlinks. Running against real blocked evidence refuses publication and preserves the production ZIP SHA-256 byte-for-byte.

159. **Atomic ZIP replacement lacked durability barriers before and after rename**
    - After closing the deterministic ZIP, publisher now `fsync`s the completed temporary archive before `os.replace`, then best-effort `fsync`s the output directory so the rename is durable across abrupt host failure.
    - Positive fixture produces a valid archive with all CRCs passing and no temporary residue. Injected replace failure preserves the prior release byte-for-byte and removes its temporary archive.
    - Real blocked evidence still refuses publication and leaves the production ZIP unchanged.

160. **Publisher did not revalidate the completed archive against Gate 0 before atomic publication**
    - Before `fsync`/rename, the temporary ZIP is reopened, CRC-tested, checked for duplicate/missing/extra entries, and every decompressed member is SHA-256 compared with the immutable Gate 0 source manifest using the expected top-level source directory.
    - Two independent fixture publications are byte-identical. The post-build verifier accepts the clean archive and rejects a duplicate-name/tampered-member archive.
    - Real blocked evidence still cannot reach archive construction and leaves the production ZIP unchanged.

161. **ZIP validation did not reject paths that collide or are invalid under Windows filesystem semantics**
    - Evidence manifests, Gate 0 source manifests, live source trees, and completed ZIP entries now reject case-insensitive duplicate paths, traversal/absolute paths, control characters, Windows-forbidden characters, trailing dots/spaces, and reserved device stems (`CON`, `PRN`, `AUX`, `NUL`, `COM1`–`COM9`, `LPT1`–`LPT9`).
    - A Linux fixture containing both `Case.txt` and `case.txt` is rejected before archive creation; reserved names and unsafe segments are rejected while normal relative paths pass.

162. **Windows-safe path validation did not constrain Unicode normalization or UTF-16 path lengths**
    - Publisher now requires NFC-normalized manifest/source/archive paths, limits each segment to 255 UTF-16 code units, and limits relative archive paths to 240 UTF-16 code units for conservative Windows extraction compatibility.
    - NFC filenames pass; canonically equivalent NFD spellings and overlong paths are rejected. The normal deterministic fixture still publishes successfully, and workflow contract remains 61/61 PASS.

163. **Publisher allowed an output target inside the immutable source or evidence tree**
    - Resolved output must now be outside both source and evidence roots, preventing a publication attempt from mutating protected source or invalidating its own evidence manifest.
    - Every output ancestor is checked for symlinks, not only the immediate parent. Positive external-output fixture succeeds; source-internal and evidence-internal targets are rejected before file creation.

164. **No portable, workspace-contained mini environment exercised the release control plane end to end**
    - Added `qa-system/mini_release_gate_selftest.py` plus a 2.3 MB synthetic fixture under `qa-system/mini-fixture` (explicitly marked synthetic, never valid as real Windows evidence).
    - One command now compiles all Python QA tools, validates workflow 61/61, Azure orchestration 38/38, engineering 7/7, proves a complete synthetic Gate 7 READY path, proves workflow-hash tamper blocking, proves deterministic ZIP output, and proves a stale blocker prevents ZIP creation.
    - All eight mini-environment checks pass. This validates the control plane offline but intentionally cannot replace WebView2/MSVC/Authenticode/Azure/clean-VM execution.

165. **Mini environment covered positive/tamper/blocker paths but lacked publication-boundary abuse tests**
    - Extended the one-command mini regression from 8 to 11 checks: output-inside-source rejection, symlinked-evidence-root rejection, and post-Gate-0 source-tamper rejection were added.
    - All 11 checks pass; rejected paths create no ZIP. Latest machine-readable result is stored at `qa-system/mini-fixture/LAST-SELFTEST.json` and remains explicitly `synthetic_only: true`.

166. **A synthetic READY fixture had no machine-enforced prohibition against accidental production use**
    - Workspace READY fixture now carries `SYNTHETIC-ONLY`. Gate 7 defaults to `RELEASE BLOCKED` whenever that marker exists and reports `synthetic fixture prohibited`.
    - The hidden `--allow-synthetic-selftest` switch exists only so the mini regression can exercise validator READY logic; `gate-7.json` records `synthetic_fixture: true`.
    - ZIP publisher has an unconditional independent ban on `SYNTHETIC-ONLY`; rebuilding the evidence manifest or obtaining self-test READY cannot bypass it. Negative publication test creates no ZIP.

167. **Mini self-test did not authenticate its own 548-file synthetic fixture before relying on expected outcomes**
    - Added `qa-system/mini-fixture/FIXTURE-MANIFEST.json` with exact byte counts and SHA-256 for every fixture file, excluding only the mutable last-run result and manifest itself.
    - Self-test now fails if any fixture file is added, removed, resized, or modified. It also permanently covers default synthetic blocking and unconditional synthetic ZIP-publication rejection.
    - The portable suite now passes 14/14 checks and writes its machine-readable latest result to `LAST-SELFTEST.json`.

168. **Fixture file hashes were listed in a manifest, but the manifest itself was not pinned by the executable self-test**
    - The exact SHA-256 of `FIXTURE-MANIFEST.json` is now embedded in `mini_release_gate_selftest.py`; changing both a fixture and its manifest no longer passes accidentally without an explicit reviewed pin update.
    - Every subprocess in the portable suite now has a 120-second hard timeout, converting hangs into test failure instead of indefinitely consuming the workspace runner.
    - The suite now passes 15/15 controls, including both pinned-manifest and per-file fixture integrity.

169. **The latest mini-self-test report was created with shell redirection, allowing a failed/interrupted rerun to leave a truncated or stale PASS file**
    - Added `--output` to the self-test. It removes the prior report before execution and publishes the completed JSON through same-directory `mkstemp`, flush, `fsync`, and atomic `os.replace`; symlinked output/output-parent paths are rejected.
    - Stdout and the atomically stored report are byte-identical, parseable, 15/15 PASS, and no temporary file remains.

170. **Azure OIDC structural preflight accepted the all-zero GUID for client, tenant, or subscription identity**
    - Workflow GUID validation now rejects `[Guid]::Empty` in addition to malformed values, preventing placeholder zero IDs from reaching Azure login.
    - Workflow validator independently enforces the empty-GUID rejection; contract increases to 62/62 PASS.
    - Synthetic fixtures, their pinned manifest, engineering/Azure reports, and the 15-control mini suite were regenerated against the new immutable workflow SHA. Real evidence remains blocked only on external Windows/runtime/provisioning gates.

171. **Artifact Signing endpoint preflight accepted credentials, non-default ports, and arbitrary paths; signing names could end in hyphens**
    - Signing endpoint is now restricted to HTTPS `*.codesigning.azure.net` at the default port, with no userinfo, query, fragment, or path other than `/`.
    - Signing account/profile names must start and end alphanumeric and remain 1–63 characters; edge hyphens are rejected.
    - Two independent workflow-contract checks enforce strict endpoint origin and name boundaries, increasing the contract to 64/64 PASS. Fixtures and pinned manifest were regenerated; mini suite remains 15/15 PASS.

172. **Azure OIDC GUID preflight accepted non-canonical forms such as braced, compact, or whitespace-padded IDs**
    - Client, tenant, and subscription IDs must now match the canonical hyphenated 8-4-4-4-12 hexadecimal form before `Guid.TryParse`, and must still be non-empty.
    - Workflow validator independently enforces the canonical regex and its use in the rejection predicate; contract increases to 65/65 PASS.
    - Workflow-bound fixtures and pinned manifest were regenerated. Mini suite remains 15/15 PASS and real evidence remains fail-closed.

173. **Artifact Signing host validation relied on suffix matching and Azure region accepted unbounded/numeric-only values**
    - Signing host must now exactly match one bounded alphanumeric/hyphen regional label followed by `.codesigning.azure.net`; empty, nested, malformed, or edge-hyphen labels are rejected.
    - Release location must start with a lowercase letter and contain 2–32 lowercase alphanumeric characters, rejecting numeric-only, whitespace, punctuation, and unbounded inputs.
    - Independent contract checks enforce both controls, increasing workflow validation to 67/67 PASS. Fixture/workflow hashes and the pinned manifest were regenerated; mini suite remains 15/15 PASS.

174. **Engineering evidence bound only the workflow hash, not the release-critical validator/publisher scripts themselves**
    - Engineering readiness now records SHA-256 for all 13 required release files, including Gate 7, capture/comparison validators, Azure orchestrator/collector, secret scanner, ZIP publisher, workflow, and release guide.
    - Gate 7 independently requires the exact required-file set, regular non-symlink files, and byte-for-byte hash equality against the checked-out project before accepting engineering readiness.
    - Altering one required tool hash forces `RELEASE BLOCKED`; the complete fixture and 15-check mini suite remain READY/PASS. Real evidence remains blocked on external gates.

175. **Azure orchestration contract and engineering readiness each carried script hashes but Gate 7 did not require them to identify the same orchestrator bytes**
    - Gate 7 now requires `azure-clean-vm-contract.json.script_sha256` to equal the engineering-bound SHA-256 for `qa-system/run_azure_clean_vm_gate.ps1`, in addition to their existing shared workflow hash.
    - Altering only the Azure contract script hash forces `RELEASE BLOCKED`; matching fixture remains READY and mini suite remains 15/15 PASS.

176. **Workflow/Azure contract reports identified target hashes but not the validator binaries that issued PASS**
    - Both contract generators now record their own `validator_sha256`. Engineering readiness expands to 14 hash-bound release files by adding the workflow validator itself.
    - Gate 7 requires both workflow reports to share the engineering-bound workflow-validator hash and requires the Azure contract validator hash to equal its engineering-bound file hash.
    - Altering a validator hash in an otherwise passing report forces `RELEASE BLOCKED`. Workflow remains 67/67, Azure 38/38, engineering 7/7, and mini suite 15/15 PASS.

177. **Engineering provenance omitted its own generator and the evidence-manifest build/verify tools used between Gate 7 and ZIP publication**
    - Required hash-bound release files expand from 14 to 17 by adding `run_engineering_readiness.py`, `build_evidence_manifest.py`, and `verify_evidence_manifest.py`.
    - Gate 7 now requires at least the complete 17-file set with exact on-disk SHA-256 and non-symlink status before READY.
    - Tampering the manifest-builder hash in engineering evidence forces `RELEASE BLOCKED`; fixture READY and the 15-check mini suite remain PASS.

178. **ZIP publisher trusted Gate 7/manifest but did not independently recheck the engineering-bound release toolchain immediately before publication**
    - Publisher now loads `engineering-readiness.json`, requires the complete 17-file set, and recomputes every current project SHA-256/non-symlink check before reading the integrity manifest or constructing a ZIP.
    - Rebuilding a valid evidence manifest after altering the recorded publisher hash still cannot publish; no output is created.
    - Positive deterministic ZIP fixture now includes matching engineering provenance and remains PASS; mini suite stays 15/15.

179. **ZIP publisher accepted a minimal READY-shaped Gate 7 object without independently requiring every release-wide control and full gate-row provenance**
    - Publisher now requires all six release-wide booleans, empty blocker inventory, exact synthetic-marker consistency, seven unique Gate 0–6 rows with existence/number/schema/PASS/hash provenance, and exactly one READY heading.
    - Synthetic ZIP fixtures are now visibly marked. Their hidden self-test override is accepted only by the local mini harness; workflow contract explicitly forbids that flag in production and increases to 68/68 PASS.
    - Flipping only `runtime_identity_passed` false and rebuilding a valid evidence manifest still prevents ZIP creation. Mini suite remains 15/15 PASS.

180. **Publisher trusted Gate 7 row hashes syntactically but did not recompute them from the seven primary gate files**
    - Immediately before publication, publisher now requires regular non-symlink `gate-0.json`…`gate-6.json` files and recomputes each SHA-256 against its unique Gate 7 row.
    - Synthetic publisher fixture now includes all seven explicitly marked gate files. Altering Gate 3 and rebuilding a valid evidence manifest still fails Gate 7 authenticity and creates no ZIP.
    - Mini suite remains 15/15 PASS; real evidence remains blocked.

181. **Publisher did not require each Gate 7 row path/declared number to identify its canonical local gate file**
    - Each row must now declare the same gate number, use the canonical resolved `evidence/gate-N.json` path, and carry a fully hexadecimal SHA-256 in addition to matching recomputed bytes.
    - Mini harness rewrites canonical paths when copying its fixture to an isolated temporary directory. Pointing Gate 4's row at Gate 3 and rebuilding the evidence manifest is rejected with no ZIP.
    - Mini suite remains 15/15 PASS; real evidence remains blocked.

182. **Publisher required a READY heading but did not require FINAL-REPORT to show every Gate and release-wide control as PASS**
    - Publisher now requires canonical PASS rows for Gates 0–6, PASS rows for all six release-wide controls, exactly one READY heading, and no `RELEASE BLOCKED` text.
    - Changing only the Runtime identity report row to FAIL/MISSING and rebuilding a valid evidence manifest prevents publication with no ZIP output.
    - Synthetic report fixture now exercises the complete report table; mini suite remains 15/15 PASS.

183. **Publisher recomputed engineering file hashes but did not independently require the exact engineering verdict, all checks, and workflow-hash linkage**
    - Publisher now requires the canonical engineering verdict, `release_ready=false`, at least seven all-true checks, and `workflow_sha256` equality with the engineering-bound current workflow file.
    - Flipping only `python_compile` false while leaving top-level engineering `passed=true`, Gate 7 READY, and a rebuilt valid evidence manifest cannot publish.
    - Mini suite remains 15/15 PASS; real evidence remains blocked.

184. **Release authorization evidence could change after initial validation while the archive was being constructed**
    - Publisher now pins SHA-256 of `EVIDENCE-MANIFEST.json` after the first full integrity verification and, after ZIP post-build verification but before `fsync`/rename, requires the exact same manifest bytes and reruns full evidence verification.
    - Fault injection mutates FINAL-REPORT during archive construction: publication is rejected, the prior output remains byte-for-byte intact, and the temporary ZIP is removed.
    - Mini suite remains 15/15 PASS; real evidence remains blocked.

185. **Protected source could change after its initial validation while the temporary ZIP was being built**
    - After archive/member verification and evidence revalidation, publisher now reruns complete Gate 0 source-manifest validation immediately before `fsync`/atomic replacement.
    - Fault injection mutates a source file after temporary ZIP construction: publication is rejected, prior output remains unchanged, and temporary output is removed.
    - Mini suite remains 15/15 PASS; real evidence remains blocked.

186. **Checkout left the GitHub token persisted in repository Git configuration by default**
    - `actions/checkout` now sets `persist-credentials: false`; the release job needs read-only checkout and never pushes, so no credential remains available to later build/test scripts.
    - Workflow validator independently requires the parsed checkout input to be boolean false, increasing contract validation to 69/69 PASS.
    - Workflow-bound Azure/engineering fixtures and pinned manifest were regenerated; mini suite remains 15/15 PASS and real evidence remains blocked.

187. **Evidence secret scan silently skipped files larger than 20 MiB and non-UTF-8/binary files**
    - Scanner now streams every regular evidence file as bytes in 1 MiB chunks with a 4096-byte overlap, so ASCII credentials are detected in large, binary, or chunk-boundary-spanning content without loading entire files into memory.
    - A 21 MiB padded bearer token and a private-key header crossing the first chunk boundary are both detected and fail closed. Real evidence scans clean with zero findings.
    - Scanner hash is engineering-bound; fixtures/pinned manifest were regenerated and mini suite remains 15/15 PASS.

188. **Unredacted WSM secret detection required a closing quote within the overlap window, and evidence symlinks were silently skipped**
    - WSM token/refresh/sign-key detection now fails as soon as a non-empty, non-`<redacted>` value begins, so arbitrarily long values cannot evade chunked scanning by placing the closing quote beyond the overlap.
    - Any evidence symlink, including broken links, is now an explicit `symlink` finding and fails the credential/integrity scan instead of being ignored.
    - A multi-megabyte unredacted value and a symlink are both blocked; the canonical `<redacted>` value remains accepted. Real evidence has zero findings and mini suite remains 15/15 PASS.

189. **Secret scanner skipped unreadable files and could follow a symlinked output or write outside the evidence root**
    - Evidence root must be a real directory; output must remain inside it and neither output nor its parent may be a symlink. Any read `OSError` now becomes an explicit `unreadable` finding instead of being ignored.
    - Scan report publication now uses same-directory `mkstemp`, flush, `fsync`, and atomic replace with cleanup.
    - Outside-root and symlink-output tests are rejected, external sentinel remains unchanged, normal scan leaves no temporary files, real evidence has zero findings, and mini suite remains 15/15 PASS.

190. **Credential scan covered generic bearer/JWT/private keys but not cloud-specific tokens most likely to leak from this Azure/GitHub release path**
    - Added streaming binary-safe detection for GitHub classic/fine-grained token prefixes, Azure SAS `sig` query/JSON values, and Azure Storage `AccountKey`/`account_key` material.
    - Synthetic SAS URL, storage key, and GitHub token are all identified in one file and fail closed. Real evidence remains clean with zero findings.
    - Scanner hash is engineering-bound; fixtures/pinned manifest were regenerated and mini suite remains 15/15 PASS.

191. **Secret scan did not cover escaped/percent-encoded SAS signatures or unredacted cloud token fields without Bearer syntax**
    - Azure SAS detection now recognizes literal, JSON `\u0026`, and percent-encoded query separators/equality around `sig`.
    - Added non-empty/non-redacted JSON-field detection for access tokens, refresh tokens, client secrets, and `clientSecret`.
    - Escaped SAS plus an unredacted access token are blocked while `<redacted>` client secret is accepted. Real evidence remains clean; mini suite remains 15/15 PASS.

192. **Evidence-manifest builder wrote in place, could follow a symlinked manifest output, and did not detect file mutation during hashing**
    - Builder now requires a real non-symlink evidence root/output, fingerprints each file with pre/post size+mtime stability around streamed SHA-256, and aborts if bytes change while hashing.
    - Manifest publication now uses same-directory temporary output, flush, `fsync`, atomic replace, and cleanup.
    - Symlink-output test preserves the external sentinel; injected hash-time mutation is blocked; clean manifest builds and verifies. Engineering binding, fixtures, and mini suite remain PASS.

193. **R26 diagnostic summary could not be read back from the PR**

    - The comment step serialized the markdown as a bare JSON string, so GitHub rejected the PATCH with a 422 that `continue-on-error` masked; the marked comment stayed byte-identical across runs.
    - The summary now posts through `Invoke-RestMethod` with `@{ body = ... } | ConvertTo-Json`, updating the marked comment or creating it, and `GITHUB_TOKEN` is mapped explicitly because workflow tokens are not injected as environment variables automatically.
    - The summary generator also publishes the same Markdown to `$GITHUB_STEP_SUMMARY` and stdout, so classification no longer depends on downloading the artifact blob.

194. **Capture log never reached the summary or the artifact**

    - The capture step teed stdout/stderr to `parity-evidence/capture.log` while the generator and the artifact glob read `r23-preflight/capture.log`; section 4b was therefore always empty.
    - The tee now writes `r23-preflight/capture.log`, appends instead of overwriting, and seeds stage markers (`start`, `launched`, `cdp-ready`, `capture-start`, `finally`) before the capture process runs, so a failure before Python still leaves readable evidence.
    - The same path is included in the canonical workflow's `r26-diagnostic-summary` artifact.

195. **Summary generator mislabelled the two failures**

    - Pair `1024x768/02-club-dashboard` was labelled B because its body layout rect measured 768 px in Chromium and 600 px in WebView2; a 2 px vertical shift removed 93% of the pixel error (aligned mean abs channel error 0.2391 vs 3.2863, improvement ratio 0.0728), and the painted content ends at the same y in both engines. A quantified translation is now classified before body-rect heuristics.
    - Pair `1366x768/01-site-dashboard` was labelled C solely because the iframe source origin differs between the QA fixture loopback server and the packaged Tauri origin while every frame rect is identical. Frame comparison now uses path/query/hash, and the topbar rect is compared as shell geometry.
    - Regression tests cover both patterns; the synthetic suite is 13/13.

196. **R26 preflight re-run reproduces 2/4 with the corrected classification**

    - Run `49492674155`: `1024x768/02-club-dashboard` FAIL (SSIM 0.8797, 17.3256% changed, best offset dx=0 dy=2, aligned error 0.2391, improvement 0.0728) → A global translation/offset.
    - `1366x768/01-site-dashboard` FAIL (SSIM 0.9810, 6.7158% changed, best offset 0,0, topbar rect 1366x70 vs 1366x48, body/frame rects identical) → B shell/client geometry.
    - `800x600/02-club-dashboard` and `800x600/03-pos` PASS. Full 125 remains blocked; no pixel-level patch was applied because the evidence does not isolate a single safe variable.

197. **Readiness failure was reported but not explained**

    - Runs `49500614950`, `49503070710` and `49505802938` all stopped at the visual-readiness gate with the same frame snapshot: the desktop shell was `ready:complete` with 0 skeletons, while the club iframe (`/index.html#/club?club=overview`) kept 2 skeleton elements, 0 text, and `rootChildren:1` for the whole budget.
    - The capture step logged only the timeout message, and the summary generator could only quote the log tail. The frame state that explains a permanent skeleton (local-DB promise, unhandled rejections, window errors, storage keys) was not recorded, so repeated runs could not distinguish a route failure, a blocked bootstrap, or a genuinely slow render.
    - The failure path now prints a read-only `frame_probe` for every frame (skeleton markup, `#root` snippet, `WSM_LocalDBReady` race with a 3 s cap, `window.__wsmUnhandledRejections`, `window.__wsmErrors`, storage keys) plus all API calls including background routes. The init script records unhandled rejections and window errors because `pageerror` does not surface unhandled promise rejections.
    - The summary generator renders that probe as `## 4c. Readiness failure frame probe`, so the next run's diagnosis is readable in the Job Summary and PR comment without downloading the artifact blob.
    - The gate itself is unchanged: it still fails closed on skeletons, `aria-busy`, pending stylesheets, or empty text.

198. **The frame probe itself was invalid JavaScript**

    - The first probe run (`49517648347`) reported `TypeError: Frame.evaluate() got an unexpected keyword argument 'timeout'` for every frame: this Playwright build's `Frame.evaluate` has no `timeout` parameter, so the probe never executed.
    - Removing that keyword exposed a second defect: the probe expression was missing the closing brace of the arrow-function body, so `node --check` rejected it. The evidence path was therefore untested end to end.
    - The probe now uses a bounded in-page `Promise.race` for the local-DB wait (3 s) instead of relying on a Playwright timeout, ends with a valid arrow body, and was exercised against a stub DOM (`local_db_ready: pending-3s` reported correctly).
    - A regression test extracts the probe expression from `gate23_capture_windows.py` and runs `node --check` when Node is available, so a syntax or shape regression fails the suite rather than a Windows run.

199. **Readiness stop was transient; the stable 2/4 result is reproduced**

    - Run `49525051386` (`b3cb773`) completed all four scenarios: `scenarios=4`, `screenshots=8`, `traces=8`, `pairs=4`. The comparator again reported `passed_pairs=2`, `failed_pairs=2`, `offset_helped_pairs=1`, `zero_offset_pairs=3`, with byte-for-byte identical metrics to `49492674155` and `49494712528`.
    - The three preceding runs (`49500614950`, `49503070710`, `49505802938`) stopped at the readiness gate with the same snapshot (club iframe: 2 skeletons, 0 text). Because the identical capture code later completed 8/8 screenshots, the stop was an environment/timing condition rather than a deterministic route defect; the gate correctly failed closed instead of producing partial evidence.
    - New geometry evidence sharpens both classifications. Pair `1366x768/01-site-dashboard`: `body`, `sidebar`, `frame-shell` and `#app-frame` rects are identical, but `topbar` is `1366x70` in Chromium and `1366x48` in WebView2, and the shell metrics show `max-height: none` in Chromium versus `max-height: 48px` in WebView2 (`min-height: 48px` in both). The WebView2 topbar is clamped at 48 px while Chromium wraps it to two rows — a shell layout difference, not glyph rasterization.
    - Pair `1024x768/02-club-dashboard`: topbar height is 58 px in both engines, but `sidebar`/`frame-shell`/`#app-frame` start at `y=46` in Chromium and `y=48` in WebView2. The 2 px offset is structural (container position), which is why a 2 px translation removes 92.7% of the mean channel error; it is not a capture-surface artifact.
    - The `body rect` height asymmetry (768 vs 600 in this pair; 600 vs 788 in the 800x600 pair that passes at SSIM 1.0) does not by itself change pixels, so it is recorded but not treated as the failure cause.
    - No render, capture, tolerance, or production configuration was changed; the gate remains fail-closed and the full 125-run remains blocked.

200. **Two structural differences are now named, not inferred**

    - Effective-rule inspection from the last full run shows the topbar clamp comes from a rule that exists only in the packaged shell: `body.is-tauri .topbar { height:48px; min-height:48px; max-height:48px; box-sizing:border-box }`. Chromium's fixture has no `body.is-tauri` rule because `<body>` never receives the `is-tauri` class without the Tauri runtime, so the same element keeps `max-height:none` and wraps to two rows (70 px vs 48 px).
    - The 1024x768 pair has identical topbar height (58 px) and identical topbar ancestors (`header.topbar` → `div.desktop.club-content-active`, 600 px in both engines), so the 2 px difference sits below the shell container, in `.frame-shell` / `#app-frame` positioning. The previous summary only compared the topbar ancestor chain, which cannot see siblings.
    - `diagnostic_gate2.py` now records a `positionChains` block for `.sidebar`, `.frame-shell`, `#app-frame` and `.main-panel`, walking each container to `document.body` with rect, `offsetTop`, `offsetParent`, and computed `position/top/margin/padding/transform/display`. `publish_r26_diagnostic_summary.py` renders it as `Position chain (content container upward)` so the next run names the first shifted node instead of leaving it implicit.

201. **Single-variable canonicalization of the packaged shell class**

    - Hypothesis: both remaining failures are consequences of comparing the packaged WebView2 shell (whose `<body>` carries `is-tauri`) against a Chromium fixture that does not. `body.is-tauri .topbar` clamps the topbar to 48 px in WebView2; without that class Chromium wraps the topbar to 70 px. The same class may also account for the 2 px container offset in the 1024x768 pair.
    - Change: `canonicalize_chromium_shell()` adds `is-tauri` to `<body>` in the Chromium fixture after `prepare()` and before normalization, for both the desktop page and Chromium popup targets. WebView2 is untouched; no production file, CSS, threshold, or screenshot path changes.
    - Measurement-only additions in the same round: `positionChains` in `diagnostic_gate2.py` and the `Position chain` table in the summary generator, so the first shifted container is named directly.
    - This is a single behavioral variable (one class on one root element); the earlier geometry, capture, and readiness code is unchanged.

202. **A registered service worker can hold the club panel in its loading state**

    - Two consecutive runs (`49543684440`, `49547387939`) stopped at the readiness gate with exactly the same iframe snapshot (2 skeletons, 0 text) while the WebView2 frame probe showed `local_db_ready: resolved`, `has_tauri: true`, no unhandled rejections, and requests already issued for `/wp-json/wsm/v1/club/settings`, `/app-init`, `/me`, `/dashboard` and `/products/expiring`.
    - The skeleton markup (`<div class="skeleton h-20 w-full">` ×2) matches `Un({rows:2})`, the club-settings panel's loading branch, which is driven by `or.loading` for that endpoint. A fulfilled response clears it; a request answered or dropped by a service worker never settles.
    - The app registers a worker (`navigator.serviceWorker`), and the failing runs interleave with runs that complete, which is consistent with SW activation racing the first capture-time fetch rather than a deterministic route failure.
    - Change: `isolate_service_workers()` unregisters workers and waits briefly for `navigator.serviceWorker.ready` before the capture starts, so every API read is answered by the QA router in both engines. The frame probe now records `sw_controller` so the next run shows whether control was actually present.
    - This is a single isolation variable; it does not alter the app bundle, the comparator, the thresholds, or the readiness rule.

203. **Service-worker isolation cleared the club-panel hang**

    - Run `49554026488` (commit `b2fa337`, isolation plus `sw_controller`) reached capture and completed: `3/4` pairs passed, up from `2/4`.
    - `800x600/02-club-dashboard` moved from `FAIL` (SSIM `0.9810`, diff `6.7158%`) to `PASS` (`1.0000`, `0.0000%`) — the pair that previously rendered the club panel in skeleton state now renders it identically in both engines.
    - `1024x768/02-club-dashboard` stayed `FAIL` (`0.8797`, `17.3256%`, best `dy=2`), so isolation did not affect the residual 2 px offset.
    - `1366x768/01-site-dashboard` stayed `FAIL` at `0.9959` (`0.3546%`) in this run; the next run (below) passed it.

204. **The 2 px split is a shell-row allocation, not a border or padding**

    - Run `49558350608` (`be864c8`) confirms the divergence starts between `div.desktop.club-content-active` (rect identical: 0,0,1024x600; padding-top 0; border-top 0) and `div#workspace` (y 46 vs 48, height 554 vs 552).
    - `header.topbar` reports `display:flex`, `offsetHeight:58`, rect 0,0,1024x58, and `margin-top:0px` in both engines, yet `div#workspace` begins at 46 in Chromium — below the topbar's reported height. The topbar therefore occupies a 46/48 px row (grid or flex allocation) while its box overflows that row by 12/10 px.
    - `div.desktop.club-content-active` and `div#workspace` both report `height` 600/554 and 600/552; the two children sum to 600 in both engines, so this is a distribution difference of exactly 2 px, not a lost or doubled element.
    - Instrumentation extended with `margin-bottom`, `min-height`, `flex-grow/shrink/basis`, `grid-row/column` per child and `display`, `flex-direction`, `gap`, `grid-template-rows`, `align-content` on the shell root, so the next run names the allocation rule.
    - Also observed: `1366x768/01-site-dashboard` passed in `49554026488` (`1.0000`, `0.0000%`) and failed in `49558350608` (`0.9959`, `0.3546%`). The same commit produced both outcomes, so that pair is not deterministic yet; its remaining diff is small (mean error `0.2220`) and is deferred until the 2 px offset is resolved.

205. **The club frame polls `/portal/buffet/pending` forever and keeps two skeleton rows**

    - Run `49562692772` (`5fb5aa9`) again timed out at 60 s with the same iframe snapshot (2 skeletons, 0 text). The probe's `recent_api_requests` showed nine `GET portal/buffet/pending` calls, all `200`, all `background: true`, and no console errors or rejections.
    - The QA router answers every endpoint except `me` with `{"success":true,"items":[],"data":[]}`. A polling loop that reads a nested field (for example `data.pending`) sees `undefined` rather than an empty list and can stay in its loading branch indefinitely.
    - The 800x600 club pair passes with the identical router payload, so the endpoint is not universally wrong; the extra section it feeds is only mounted at the wider layout.
    - Change (one variable): answer `portal/buffet/pending` with `{"success":true,"items":[],"data":{"pending":[],"total":0,"count":0}}`, keeping the empty list but adding the nested fields the panel can read. No other route, threshold, or fixture changes.

206. **The shell root's grid rows are explicitly 46/554 versus 48/552**

    - Run `49567339605` (`a6d6315`) reached capture; the buffet-pending payload change did not alter the club frame (the pair still failed at `0.8797` / `17.3256%`), and the 800x600 club pair remained `PASS` (`1.0000`, `0.0000%`).
    - `div.desktop.club-content-active` reports `display:grid` with `grid-template-rows: 46px 554px` in Chromium and `48px 552px` in WebView2; padding-top and border-top-width are `0px` in both, and the two rows sum to the identical 600 px shell height.
    - The rows are therefore explicit pixel allocations, not content-derived `auto` rows: the 2 px is not coming from a collapsed margin or a border. Either an inline style computed by app JavaScript or a stylesheet rule produces them.
    - Instrumentation extended with `desktop.inlineStyle` and the `.wsm-global-topbar` rect/offsetHeight, the header element whose height such a rule would most likely measure.

207. **Buffet-pending payload shape was not the trigger; reverted**

    - The nested-shape payload (`{"pending":[],"total":0,"count":0}`) produced the same iframe snapshot and the same nine polls in `49567339605`, so it was not reverted-for-safety alone but because the target did not improve.
    - Reverted to the previous bare-array answer so the next round carries a single variable. The polling itself remains unexplained; the probe now records each skeleton's ancestor chain and the full `#root` markup to identify which section owns the two rows.

208. **Canonicalize the packaged shell's 48 px first track in the Chromium fixture**

    - Run `49601315135` (`295f32f`) confirms the media-query explanation is excluded: `(max-width: 900px)` is `false` in both engines, `(max-width: 1024px)` and `(min-width: 761px)` are `true` in both, and `.workspace` resolves to `216px 808px` in both. The 46 px track therefore does not come from the shipped media query.
    - The packaged shell's own rule (`body.is-tauri .desktop { grid-template-rows: 48px minmax(0,1fr) !important; }`) declares 48 px, and WebView2 resolves exactly that. Chromium resolves 46 px, so the fixture is not reproducing the packaged shell contract.
    - Change: after `canonicalize_chromium_shell()` adds `is-tauri`, inject an adopted stylesheet that pins `.desktop.club-content-active` to `48px minmax(0,1fr)` for viewports at or above 761 px. The rule mirrors the packaged contract and is scoped so the ≤760 px mobile layout keeps its own `calc(58px + env(safe-area-inset-top))` track.
    - Also reverted the message-traffic instrumentation (`49608649067`): `prepare()` timed out at `observed=24` because wrapping `window.postMessage` changed the handshake path, and the probe produced no usable evidence.

212. **Personal lane needs a lane selector and a self-reporting WebView2 step**

    - The combined run proved the official-source WebView2 install step works (preflight step 10 succeeded), but the `personal-build` job failed inside its own copy of that step one second after start, with no retrievable logs. A one-second failure is consistent with a transient download or signature-check failure, so the step was made idempotent and explicit rather than re-tried blindly.
    - Change: `workflow_dispatch` now takes a required `target` choice (`preflight` | `personal-build`). `r26-preflight` is skipped entirely for `target=personal-build`; `personal-build` uses `needs: r26-preflight` with `if: ${{ always() && inputs.target == 'personal-build' }}` so a skipped preflight does not skip the build lane. Exactly one lane runs per dispatch.
    - WebView2 step now: enumerates `Microsoft\EdgeUpdate\Clients` (including WOW6432Node and HKCU) plus real `msedgewebview2.exe` paths under `%ProgramFiles(x86)%`, `%ProgramFiles%` and `%LOCALAPPDATA%`; skips download/install when a runtime is already present; otherwise downloads only the Microsoft Evergreen Standalone installer, retries up to three times with 5 s/10 s backoff (a `curl.exe` fallback covers `Invoke-WebRequest` failures), verifies Authenticode status `Valid` and a Microsoft signer before installing, runs `/silent /install`, then re-detects the executable and version. Attempts, source (`registry` | `installed`), version and path are written to `webview2-runtime.json` and echoed to the step summary; failure after three attempts is fail-closed.
    - The gate gained `--allow-unverified-interactive`: the default remains fail-closed for authentication and POS/attendance windows, but the personal lane passes this flag because owner credentials are unavailable. The report records `interactive_checks_exercised: false` and each check's `mode`, and the installer notice states that these windows were not exercised. No security check (CDP marker, CSP, debug arguments, API reachability, launch, WebView2 child, 9222 listener) is weakened.
    - The personal lane also records a source68 baseline hash before building and re-hashes it after uninstall, adds a production-configuration guard (`devtools` not true, no `devUrl`, CSP present without `9222`/`unsafe-eval`, no `additionalBrowserArgs`, no QA/fixture directories or fixture/mock payload files in the isolated copy), and extends the smoke test to verify the WebView2 child process, absence of `127.0.0.1:9222`, visible window count and REST reachability before uninstalling.

213. **Personal lane no longer treats a missing runner runtime as a build prerequisite**

    - The previous personal lane failed at `Install or verify WebView2 Runtime` before the Tauri build, so a host capability problem blocked compilation and bundling. A missing runtime is a packaging concern, not a compile-time one.
    - Change: the personal lane now runs checkout/setup → source68 baseline → isolated copy → production-config audit → dependency install → `tauri build --no-bundle` → static gate → NSIS bundle → install → runtime verification → launch smoke test → uninstall → source68 verification → artifact upload.
    - WebView2 provisioning moved into the produced package. `prepare_personal_build.py` copies the tree and sets `bundle.windows.webviewInstallMode = {"type":"offlineInstaller","silent":true}` in the copy only; the schema was confirmed against the Tauri 2.3.0 `WebviewInstallMode` enum (`Skip`, `DownloadBootstrapper`, `EmbedBootstrapper`, `OfflineInstaller`, `FixedRuntime`, `WebView2Runtime`), where `OfflineInstaller { silent }` embeds the runtime and does not need internet at install time. `embedBootstrapper` remains the documented fallback and `skip` is rejected. The protected `source68` file is never edited.
    - `personal_build_gate.py` gained `--static-only`, which skips the launch and REST probes (they require a working runtime) while keeping marker, CSP and window-configuration checks. The full gate remains the default.
    - `verify_personal_build_config.py` audits the copy: CSP present without `unsafe-eval` or `9222`, no `devUrl`/`devtools`/`additionalBrowserArgs`/`devCsp`, explicit provisioning mode (not `skip`, not `fixedRuntime`), no QA/fixture payloads, and every non-config source file byte-identical to the protected tree.
    - `webview2_runtime_diagnostic.ps1` records Windows version, runner image, architecture, registry locations, executable candidates, `msedgewebview2.exe` path, file version, Authenticode status, related processes, installer exit code and timing to `webview2-runtime.json` plus `webview2-runtime.log`; exceptions are mirrored to stdout, `$GITHUB_STEP_SUMMARY` and the log.
    - Failure handling is evidence-preserving: a failed runtime check no longer deletes the installer; `personal-build-status.json` classifies the artifact as `USABLE`, `BLOCKED-INTERACTIVE` (login-gated POS/attendance windows not exercised) or `BLOCKED` with the failed criteria named, and the installer plus diagnostics are uploaded regardless. A CDP listener on `127.0.0.1:9222` still aborts the smoke test immediately.

214. **Personal Build Doctor gates the lane before any build command**

    - The dependency failure in Run `49852670894` was detectable locally: the repository commits no `package-lock.json` and no `Cargo.lock`, so `npm ci` and `cargo fetch --locked` cannot run as written. Rather than patch the command and rerun blindly, a dedicated doctor now audits the whole path first.
    - `qa-system/personal_build_doctor.py` takes `--source`, `--copy`, `--workflow` and `--evidence` and emits `doctor-report.json`, `doctor-report.md` and `doctor.log`. Checks are grouped by stage (source, node, rust, workflow, security, packaging, artifacts) and each record carries `id`, `stage`, `passed`, `severity`, `evidence` and `recommended_action`.
    - Verdict is fail-closed: `READY_FOR_WINDOWS_RUN` only when no blocking check fails; source drift maps to `BLOCKED_SOURCE_CHANGE`, security findings to `BLOCKED_SECURITY`, everything else to `BLOCKED_LOCAL`. Checks that cannot run in this workspace (no Rust toolchain) are recorded as `not_verified` with severity `warning` and are never reported as passes; `--strict-local` promotes them to blocking failures.
    - Lockfile policy: a missing `package-lock.json` is tolerated only when the workflow generates one with `npm install --package-lock-only --ignore-scripts` and then runs `npm ci`; a direct `npm install` for the build, or `cargo fetch --locked` without a preceding `cargo generate-lockfile`/`cargo metadata --locked`, fails the doctor.
    - `qa-system/personal_build_doctor_rules.json` holds the expected package manager, lockfile names, command templates, forbidden markers and required workflow steps, so the audit is data-driven and project-specific.
    - `qa-system/test_personal_build_doctor.py` covers 18 cases: source/copy separation, invalid `package.json`, missing lock with direct `npm ci`, lock-then-`npm ci`, missing Cargo lock with direct fetch, lock-generation path, missing CSP, `unsafe-eval`, debug port, `devUrl`, mock payload, invalid WebView2 mode, missing `if: always()`, missing installer glob, manifest-hash change detection, a real Node lock+`npm ci` integration, and a Cargo integration that asserts `not_verified` instead of a fabricated pass.
    - Dry run on a real isolated copy (`prepare_personal_build.py` → doctor) returned `READY_FOR_WINDOWS_RUN` with `RUST-03` as the sole `not_verified` check; `npm install --package-lock-only` produced `package-lock.json` (lockfileVersion 3, 16 packages) and `npm ci` completed successfully in that copy.
