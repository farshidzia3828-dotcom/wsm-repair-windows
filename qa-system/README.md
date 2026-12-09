# WSM Autonomous Release Qualification System

This directory is the active release gate for converting the WordPress plugin into a Windows app and shipping the athlete portal to phones.

## Engines

1. `cross-platform-e2e`: Chromium, Firefox and WebKit; desktop 1366×768, mobile 390×844 and tablet 820×1180.
2. `offline-convergence`: browser contexts go offline independently, enqueue writes, reconnect in adversarial order, and prove server/client convergence and idempotency.
3. `multi-client`: two staff clients plus two athlete clients act on the same member/order/quota while checking stale-response and race protection.
4. `visual-a11y`: screenshots, pixel diffs, overflow/clipping checks, keyboard navigation, focus visibility, RTL, accessible names and axe-core WCAG scans.
5. `compatibility`: PHP 8.5, WordPress 7.0, WooCommerce CPT and HPOS, activation/migration/lint/runtime checks.
6. `wordpress-security`: REST permission callbacks, capability/device permission mapping, nonce/token/signature rules, SQL preparation, output escaping, CSRF/SSRF/path traversal and secret-storage contracts.
7. `root-cause`: every failure captures route, console, network, DOM, screenshot, server log tail, database evidence and a minimized reproduction.

## Release gate

A release can be delivered only when every critical flow passes in all required engines/storage modes, no high-impact accessibility/security defect remains, offline queues converge without duplicate side effects, and the generated ZIP is byte-bound to the tested source/install.

Generated evidence belongs under `qa-system/artifacts/`; disposable databases, browser profiles and synthetic records must be removed after each run.
