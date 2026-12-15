# BLOCKED-R26-EVIDENCE

## وضعیت
- Repository: `wsm-repair-windows`
- Branch: `arena/d2e7a341-wsm-repair-windows`
- PR: `#1`
- Windows run ID: `49449979745`
- Run URL: https://github.com/farshidzia3828-dotcom/wsm-repair-windows/actions/runs/49449979745
- Head SHA: `64fe7466b65336b3304986a93b4b8fa496202bfe`
- Run conclusion: `failure`
- Failed step: `Capture canonical Gate 2 and Gate 3 evidence` — R26 preflight comparator rejected the 4-pair set and intentionally blocked the full 125 run.

## خلاصه‌ی خروجی‌های گزارش‌شده در run
این خطوط همان خروجی‌هایی هستند که run گزارش کرد؛ آن‌ها بدون خواندن JSON/تصاویر per-pair فقط خلاصه‌اند:

```text
{"passed": true, "scenarios": 4, "screenshots": 8, "traces": 8}
{"pairs": 4, "offset_helped_pairs": 1, "zero_offset_pairs": 3}
{"passed": false, "expected_pairs": 4, "actual_pair_names": 4, "passed_pairs": 2, "failed_pairs": 2}
R26 preflight failed: exact visual parity was not 4/4; full 125 run intentionally blocked
```

نتیجه‌ی معتبر بر اساس این خلاصه:

- Capture سالم بوده و چهار pair وجود دارد.
- فقط یک pair با offset بهتر شده است.
- سه pair بهترین offset صفر دارند.
- فقط دو pair از thresholdهای اصلی عبور کرده‌اند.
- `shadow=false` به‌تنهایی مشکل را حل نکرده است.
- full-run ۱۲۵ عمداً اجرا نشده است.
- `DEP0169` به‌عنوان علت failure ثبت نشده است.

## چرا analysis کامل انجام نشد
برای دانلود artifact اقدام شد، اما در این محیط egress به blob host آزمایش‌ها بسته است:

- Artifact: `final-windows-gate-evidence`
- Artifact ID: `16837694988`
- اندازه: `1,255,076` bytes
- وضعیت انقضا: `false`

تلاش‌ها:

1. `gh run download 49449979745 --name final-windows-gate-evidence --dir /tmp/r26-evidence`
   - نتیجه: `EOF` و ساختن zip ناقص/صفر.
2. دریافت مستقیم از `https://api.github.com/repos/farshidzia3828-dotcom/wsm-repair-windows/actions/artifacts/16837694988/zip`
   - GitHub یک redirect به `https://productionresultssa3.blob.core.windows.net/...` برمی‌گرداند.
   - اتصال TLS به آن host با `SSL_ERROR_SYSCALL` شکست خورد.
3. دریافت لاگ run با `gh run view 49449979745 --log`
   - دریافت از `results-receiver.actions.githubusercontent.com` با `EOF` شکست خورد.

بنابراین در این محیط نه zip artifact و نه لاگ کامل run خواندنی بود. بدون دسترسی به `gate-2-preflight.json`، `r26-offset-analysis.json`، اسکرین‌شات‌ها و diagnostics، دسته‌بندی A–F برای هر failure انجام نشده است و هیچ patch حدسی اعمال نشده.

## فایل‌هایی که برای تحلیل لازم است
برای بازسازی همان تحلیل، این فایل‌ها را از artifact دانلود کنید:

```text
parity-evidence/r23-preflight/r26-offset-analysis.json
parity-evidence/r23-preflight/gate-2-preflight.json
parity-evidence/r23-preflight/gate-2-screenshots/chromium/**/*.png
parity-evidence/r23-preflight/gate-2-screenshots/webview2/**/*.png
parity-evidence/r23-preflight/gate23-diagnostics/**/*.json
parity-evidence/r23-preflight/gate2-runtime-diagnostics/chromium/**/*.json
parity-evidence/r23-preflight/gate2-runtime-diagnostics/webview2/**/*.json
parity-evidence/r23-preflight/gate-3-traces/chromium/**/*.json
parity-evidence/r23-preflight/gate-3-traces/webview2/**/*.json
parity-evidence/BLOCKED-2.md
```

دستور پیشنهادی روی دستگاهی که به blob host دسترسی دارد:

```text
gh run download 49449979745 --name final-windows-gate-evidence --dir parity-evidence
```

یا از صفحه‌ی Actions، بخش Artifacts در run بالا، همان artifact را دانلود کنید.

## تصمیم فعلی
- هیچ تغییر source68، CSP production، CDP release یا threshold Gate 2 انجام نشده است.
- هیچ crop/shift/normalize روی screenshot انجام نشده است.
- هیچ font/GPU/no-sandbox flag جدیدی اضافه نشده است.
- هیچ patch A–F حدسی روی PR اعمال نشده است.
- برای ادامه، ابتدا artifact را دانلود و سپس برای هر failure جداگانه classification انجام دهید؛ اگر artifact ناقص یا مخدوش باشد، همان run را دوباره اجرا کنید.

## Hashهای بازبینی
- source68 manifest قبل از این مرحله: `7048ae25216273ba2b38305ab99ffbc166a7d6bd423f46abc5788d979151a654` (۵۶۷ فایل)
- source68 manifest پس از این مرحله: `7048ae25216273ba2b38305ab99ffbc166a7d6bd423f46abc5788d979151a654` — یکسان.
