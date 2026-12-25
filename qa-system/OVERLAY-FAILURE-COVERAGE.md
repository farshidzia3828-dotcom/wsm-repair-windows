# Overlay failure evidence: local coverage inventory

The overlay always runs on an isolated copy. Named `Oxx` codes identify the
operation being attempted, not completion of that operation. The error record
contains only fixed categories, a stage, allowlisted repository-relative frame
names and line numbers, bounded frame count, fixed process labels, exit codes,
and allowlisted version strings. Process streams are represented as `EMPTY`,
`REDACTED`, or an allowlisted version. Exception text, command arguments,
environment values, paths and traceback locals are not emitted.

| Operational failure | Fault-injection or integration test | Stage |
|---|---|---|
| Copy source / mkdir parent | `test_copy_failure`, `test_readonly_destination_and_sensitive_path` | O00 |
| Initial evidence mkdir / write fallback | `test_initial_evidence_mkdir_failure_is_safe` | O00 |
| Breadcrumb writer | `test_breadcrumb_write_failure_has_fallback`, `test_driver_breadcrumb_fallback_stops_without_rewriting` | O00 |
| File read | `test_file_read_failure` | O04 |
| File write | `test_rust_file_write_failure` | O08 |
| mkdir / permission denial | `test_mkdir_failure`, `test_readonly_destination_and_sensitive_path` | O10 / O00 |
| JSON parse with untrusted input | `test_json_parse_failure_contains_canary`, redaction audit | O06 |
| JSON output write | `test_json_write_failure` | O11 |
| TOML parse / edit / write | `test_toml_parse_failure_contains_canary`, `test_toml_anchor_missing`, `test_toml_write_failure` | O13 / O04 / O10 |
| Anchor lookup/replacement | `test_toml_anchor_missing`, each known category via `test_each_stage_and_code_is_preserved_without_exception_text` | O04 and all |
| Dependency discovery | `test_dependency_discovery_and_executable_missing` | O02 |
| Executable discovery | `test_dependency_discovery_and_executable_missing`, Windows simulations | O03 |
| Process spawn / timeout / nonzero | `test_spawn_timeout_and_nonzero_sanitized_locations` | O11 |
| Empty stream / invalid UTF-8 / long output | `test_empty_bundler_version_output`, `test_nonzero_missing_and_invalid_utf8_streams`, `test_spawn_timeout_and_nonzero_sanitized_locations` | O03 / O11 |
| Missing or malformed bundle | `test_bundle_output_missing_and_malformed` | O11 / O13 |
| Asset audit nonzero | `test_asset_audit_nonzero` | O12 |
| Final overlay verification | `test_final_verification` | O13 |
| Subprocess evidence write | `test_subprocess_evidence_write_failure_falls_back` | O03 |
| Overlay evidence / failure report write | `test_evidence_write_failure_has_fallback`, `test_primary_failure_report_write_falls_back`, `test_driver_report_write_failure_has_fallback` | O14 / O02 |
| All evidence paths unavailable | `test_primary_and_fallback_write_failure_stderr_is_safe` | O00 |

The 15 actual overlay stage calls are also individually injected by
`test_inject_each_actual_stage`. Tests use a disposable dependency layout for
missing-dependency/executable cases; actual installed dependencies are used only
for integration tests. The bundle regression is a real esbuild invocation, not a
production release build. No dependency directory belongs in Git or checkpoint.

Windows drive/UNC paths, case normalization, `.exe` and JS-entry selection,
`.cmd` rejection, Unicode/spaces, `os.name`, `sys.platform`, and shell-free
process construction are simulations. Native Windows compile/runtime remains
**PENDING AUTHORIZED WORKFLOW**, and is not represented as a local pass.
