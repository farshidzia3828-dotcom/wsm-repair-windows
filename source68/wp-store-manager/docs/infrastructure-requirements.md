# نیازمندی‌های زیرساخت بوفه

Endpointهای مدیریت بوفه، به‌ویژه `/wp-json/wsm/v1/portal/buffet/orders`، باید پشت یک وب‌سرور production مانند Nginx یا Apache و یک pool چندپردازشی PHP-FPM اجرا شوند. PHP CLI development server برای سنجش ظرفیت یا production مناسب نیست.

## حداقل پایهٔ پیشنهادی برای بار متوسط

- CPU: حداقل ۴ هسته
- RAM: حداقل ۴ گیگابایت
- PHP-FPM: حداقل `pm.max_children = 4`، پس از اندازه‌گیری RSS واقعی هر child
- Nginx یا Apache با timeoutها و upstream logging مشخص
- پایگاه داده و browser/load generators نباید بدون resource accounting با worker pool رقابت کنند

این اعداد تضمین ظرفیت نیستند. worker count باید با حافظهٔ واقعی، concurrency، slowlog و saturation تنظیم شود.

## پایش

برای `/portal/buffet/orders` موارد زیر ثبت شوند:

- correlation/request ID از ingress تا response
- Nginx `$request_time` و `$upstream_response_time`
- PHP-FPM active/idle/max-active و `max children reached`
- FPM slowlog
- هشدار latency بیش از ۵ ثانیه
- CPU، RSS، memory pressure و database waits

## اعتبارسنجی پیش از production

روی staging با حداقل ۴ vCPU و ۸GB RAM، workload هم‌بسته و actorهای اصلی اجرا شود. موفقیت functional در sandbox، اثبات production capacity نیست.

مرجع داخلی اجرای staging: `/tmp/r17-evidence/STAGING-SPEC.md` در evidence جلسهٔ تعمیر. این مسیر بخشی از بستهٔ افزونه نیست و صرفاً provenance آزمون است.

## محدودیت شواهد

آزمون‌های محلی نشان دادند queue-before-ingress با تک‌worker افزایش می‌یابد و چند worker رفتار functional را بهبود می‌دهد؛ با این حال مجموعهٔ رسمی non-censored کافی برای ادعای «رفع قطعی» یا ظرفیت production تولید نشد. timeoutهای desktop و portal نیز جداگانه باز هستند.
