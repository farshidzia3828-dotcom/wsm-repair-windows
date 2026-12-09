# ممیزی استانداردهای جهانی 2026 — WSM 2.3.0.184

تاریخ: 2026-11-11

## مبنا
- OWASP ASVS 5.0.0 (آخرین نسخه پایدار)
- OWASP API Security Top 10: 2023 (نسخه رسمی جاری)
- WCAG 2.2
- W3C WebAuthn Level 3 Recommendation (25 August 2026)

## دامنه اجراشده

### Authentication / Session / WebAuthn
- HTTPS fail-closed
- platform authenticator
- userVerification=required در ثبت و ورود
- challenge یک‌بارمصرف
- counter replay defense
- ceremony rate limiting
- ذخیره فقط public key
- fallback رمز و OTP
- نتیجه: 14/14 PASS

### Registration abuse and privacy
- 20 کنترل امنیت ثبت‌نام ورزشکار PASS
- enrollment/delete نیازمند authentication
- permissionهای جزئی و action-only privacy PASS

### API authorization and origin
- Local API origin/key/Host guards PASS
- hostile origin، key و Host رد شدند
- URL validation پل: 9/9 PASS
- permission granularity و delete separation PASS

### Resource consumption / exactly-once
- SMS پیش از side effect به‌طور durable claim می‌شود
- حالت ambiguous fail-closed است
- عملیات offline بدون device مالک نمی‌تواند هویت drainer را قرض بگیرد
- credit sale و finance commit در خطا موفقیت جعلی گزارش نمی‌کنند

### WCAG 2.2 / Windows UI
- 25/25 صفحه Windows در 1366×768
- بدون horizontal overflow
- بدون duplicate ID
- بدون sidebar overlap
- بدون کنترل قابل‌تعامل بی‌نام
- POS و attendance در popup مستقل
- آزمون‌های بعدی باز: اندازه هدف 24×24 برای تمام کنترل‌های محتوای پویا، focus-not-obscured روی تمام مسیرهای scroll و contrast پیکسلی focus indicator

### Localization
- 10/10 کنترل تقویم شمسی PASS
- Gregorian در UI رد می‌شود و فقط در API/DB داخلی مجاز است

## محدودیت شواهد
این نتیجه جایگزین penetration test زنده، DAST روی WordPress واقعی، تست DB concurrency، یا تست سخت‌افزار Face ID/iPhone واقعی نیست. کنترل‌هایی که نیازمند PHP-FPM، MariaDB، HTTPS واقعی و دستگاه فیزیکی‌اند باید روی staging اجرا شوند.
