# مشخصات زیرساخت و آزمون فوق‌سنگین WSM

## هدف
اعتبارسنجی افزونه روی WordPress واقعی، PHP-FPM چندپردازشی، MariaDB، Redis اختیاری، سه موتور مرورگر و شبیه‌ساز سخت‌افزار؛ با سناریوهای concurrency، قطع شبکه، crash، retry، replay، lock contention و بازیابی.

## زیرساخت الزامی پیشنهادی

### حداقل staging معتبر
- 8 vCPU اختصاصی
- 16GB RAM
- 120GB NVMe SSD
- Ubuntu 24.04 LTS
- Nginx یا Apache production
- PHP 8.2 و 8.3 در poolهای جداگانه PHP-FPM
- MariaDB 10.11 یا MySQL 8.0
- WordPress جاری و WooCommerce جاری
- HTTPS با دامنه staging واقعی
- Chromium، Firefox و WebKit/Playwright
- یک iPhone واقعی دارای Face ID و یک iPhone/iPad دارای Touch ID در صورت امکان
- Windows 11 برای Tauri/desktop، bridge و popupهای مستقل

### پیشنهاد برای تست فشار سنگین
- Application node: 8 vCPU و 16GB RAM
- Database node: 8 vCPU و 16GB RAM، NVMe مستقل
- Load-generator node: 8 تا 16 vCPU و 16GB RAM
- Browser-worker node: 16 vCPU و 32GB RAM
- شبکه داخلی با latency قابل‌کنترل
- Redis 7 فقط در صورتی که object cache در production واقعاً استفاده می‌شود

Load generator و مرورگرها نباید روی همان ماشین PHP-FPM/DB اجرا شوند؛ وگرنه ظرفیت واقعی قابل استناد نیست.

## تنظیمات اولیه PHP-FPM
- pm = dynamic
- pm.max_children = 8 به‌عنوان نقطه شروع، سپس تنظیم بر اساس RSS واقعی
- pm.max_requests = 500
- request_slowlog_timeout = 5s
- request_terminate_timeout = 120s
- slowlog فعال
- OPcache فعال

این اعداد تضمین ظرفیت نیستند و باید با اندازه‌گیری اصلاح شوند.

## ابزارهای لازم
- k6 یا Locust برای API load
- Playwright برای Chromium/Firefox/WebKit
- WP-CLI و PHP CLI
- MariaDB client
- toxiproxy یا tc/netem برای latency، packet loss و disconnect
- Prometheus + Grafana یا ابزار معادل
- Nginx access log شامل request_time و upstream_response_time
- PHP-FPM status و slowlog
- MariaDB slow query log و performance_schema
- ثبت CPU، RSS، disk latency، DB waits و max-children-reached

## داده آزمایشی
- حداقل 100,000 ورزشکار
- 250,000 سفارش WooCommerce
- 1,000,000 رخداد حضور و خروج
- 1,000,000 تراکنش مالی/کیف پول
- 500,000 پیام/رخداد SMS
- 10,000 عملیات بوفه
- 30 کمد واقعی ثابت به‌علاوه کمدهای synthetic جداگانه
- داده‌های production هرگز حذف یا overwrite نشوند؛ seed تست namespace مستقل داشته باشد.

## ماتریس سناریو

### 1. Auth و امنیت
- 1,000 ورود هم‌زمان عادی و OTP
- rate-limit روی IP، کاربر و device
- replay challenge، OTP و passkey
- logout هنگام درخواست در حال اجرا
- token expiry و refresh overlap
- clock skew ±10 دقیقه
- Face ID/Touch ID روی HTTPS واقعی و Add to Home Screen

### 2. مالی
- 500 فروش هم‌زمان نقدی، POS، انتقالی و نسیه
- duplicate request و idempotency key
- deadlock و lock timeout DB
- crash بعد از commit و قبل از response
- خطای audit بعد از commit
- refund هم‌زمان با cancel
- wallet adjustment هم‌زمان روی یک ورزشکار
- reconciliation پس از قطع اتصال
- هیچ موفقیت جعلی و هیچ double debit/credit مجاز نیست.

### 3. موجودی و سفارش
- رقابت 100 خریدار روی آخرین موجودی
- backorder مجاز و غیرمجاز
- تغییر قیمت حین checkout
- لغو و refund هم‌زمان
- HPOS و CPT هر دو

### 4. بوفه و آفلاین
- 100 تب و 500 کاربر هم‌زمان
- outbox چندتب، UUID مستقل و exactly-once
- قطع شبکه قبل/حین/بعد از commit
- reconnect storm
- queue capacity، quarantine و retry budget
- crash مرورگر و بازگشایی
- cold-start کاملاً آفلاین

### 5. حضور، گیت و اثر انگشت
- 1,000 رخداد در دقیقه
- duplicate scan و replay دستگاه
- دو گیت برای یک ورزشکار
- bridge restart و backlog
- ساعت دستگاه عقب/جلو
- missing device و permission failure
- ثبت به نام کاربر واردشده بدون درخواست دوباره رمز

### 6. کمد
- assign/release/unlock هم‌زمان
- فرمان تکراری UUID
- heartbeat منقضی
- کنترلر offline
- خروج ورزشکار هم‌زمان با unlock
- حذف کمد تخصیص‌یافته یا دارای فرمان pending باید fail-closed باشد
- 30 کمد ثابت نباید توسط cleanup تست حذف یا rollback شوند.

### 7. UI و مرورگر
- تمام 25 مسیر مدیریت و پنج تب پورتال
- viewportهای 320، 360، 390، 430، 768، 1024، 1366، 1440، 1920
- Chromium، Firefox و WebKit
- keyboard-only، focus trap، RTL search، zoom prevention
- overflow، clipping، duplicate ID و unlabeled controls
- popup blocked، storage denied، IndexedDB quota/full و service-worker update

### 8. Chaos
- kill کردن PHP-FPM worker
- restart دیتابیس
- 1%، 5% و 20% packet loss
- latencyهای 100ms، 500ms، 2s و 10s
- disk full و read-only filesystem در staging disposable
- Redis unavailable در صورت استفاده
- deploy نسخه جدید وسط عملیات

## حجم اجرای پیشنهادی
1. Smoke: 15 دقیقه، 20 کاربر
2. Baseline: 30 دقیقه، 100 کاربر
3. Load: 60 دقیقه، 500 کاربر
4. Stress: افزایش تا نقطه saturation
5. Spike: جهش 50 به 1,000 کاربر در 30 ثانیه
6. Soak: 8 تا 24 ساعت با 200 کاربر پایدار
7. Browser matrix: حداقل 25 مسیر × 9 viewport × 3 engine × 20 تکرار
8. Offline/chaos: حداقل 10,000 عملیات صف‌بندی‌شده

## معیار پذیرش
- صفر data loss
- صفر double charge/double refund
- صفر عملیات مالی موفق بدون commit قطعی
- صفر API write بازیابی‌شده از cache
- نرخ 5xx کمتر از 0.1% در load هدف
- p95 خواندن کمتر از 2s و p99 کمتر از 5s
- p95 نوشتن کمتر از 3s و p99 کمتر از 8s
- backlog پس از reconnect در زمان تعریف‌شده تخلیه شود
- هیچ permission bypass
- هیچ تاریخ میلادی در UI
- هیچ خطای قرمز JavaScript در ماتریس مرورگر
- source، deployed و ZIP بایت‌به‌بایت یکسان

## محدودیت محیط فعلی Arena
محیط فعلی 2 vCPU، حدود 2GB RAM و بدون swap است و PHP، WP-CLI، MariaDB و Nginx ندارد. برای آزمون‌های static، قرارداد، build و مرورگر مناسب است؛ اما نتیجه load/stress/soak یا DB concurrency آن قابل استناد به production نیست.
