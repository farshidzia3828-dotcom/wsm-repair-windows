=== مدیر فروشگاه (WP Store Manager) ===
Contributors: wsmteam
Tags: woocommerce, pwa, store manager, gym management, rtl
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 7.0
Stable tag: 2.3.0.184
License: AGPLv3 or later
License URI: https://www.gnu.org/licenses/agpl-3.0.html

Manage WooCommerce stores and sports clubs with an installable Persian-language progressive web app (PWA).

== Description ==

WP Store Manager provides tools for WooCommerce store operations and sports-club administration through an installable Persian-language progressive web app. It includes staff and device access management, member and membership workflows, attendance, club finance tools, wallet integrations, and backup/restore utilities.

== Installation ==

1. Install and activate the plugin from the WordPress Plugins screen.
2. Create an access key in Store Manager settings.
3. Open the site's `/wsm-connect` page on a mobile device and follow the setup instructions. HTTPS is required for PWA installation.

== Changelog ==

= Version 2.3.0.184 =
* Refreshed the settings workspace cache key so upgraded desktop clients cannot reuse the legacy 2.3.0.99 script.

= Version 2.3.0.184 =
* Fixed a Firefox/WebKit startup race by observing a valid document node when diagnostics loads before body creation.

= Version 2.3.0.184 =
* Added explicit iPhone/iPad Face ID and Touch ID login/activation labels while retaining standards-based WebAuthn platform credentials with required user verification.
* Added Safari/HTTPS and Add to Home Screen guidance without adding a custom install button, plus a fail-closed navigator.credentials.get capability guard for partial iOS WebViews.
* Fixed early-start error coverage by moving the global red-error and service-worker update guards into the document head before the application module can redirect or fail.
* Added a real Chromium desktop/mobile/offline shell audit covering all entries, icons, touch targets, overflow, top-level errors and cached reload.
* Added throttled service-worker update checks on app load, reconnect, hourly operation and return from the background so long-running club terminals receive GitHub/deployed updates without requiring a full browser restart.
* Update checks remain offline-safe, single-flight and suppressed while the page is hidden.
* Replaced misleading reused desktop-menu icons with dedicated portal, raffle, locker, profile, employee, activity and security icons across mobile and desktop navigation.
* Added an icon/route contract covering every shell entry before production packaging.
* Prevented duplicate red error banners in desktop mode: embedded pages now forward the sanitized error to the verified same-origin shell and render locally only when standalone or forwarding is unavailable.
* Rebuilt the production shell so desktop and mobile clients receive a new content-hashed offline cache.
* Fixed a real offline-update defect: the service-worker shell cache now changes whenever the shipped HTML and operational scripts change, so installed desktop/mobile clients receive the corrected UI instead of retaining an older cached shell.
* Revalidated every precached path and preserved network-only handling for signed REST mutations.
* Added a central red top-of-page error forwarder for standalone and desktop-shell operation, covering error toasts, explicit application errors and safe generic unexpected failures.
* Preserved sanitized, bounded error text and same-origin parent forwarding without exposing raw exception details.
* Fixed header initialization ordering so buffet, sales and operational status refresh immediately when the shared staff API bridge becomes ready, without waiting for the polling interval.
* Revalidated red error banners, sales safety, athlete registration, online/offline queues, persistent lockers and byte-identical source/deployment/release packaging.
* Completed persistent 30-locker acceptance with simultaneous assignment, granted entry, athlete-portal one-click open, granted exit, fail-closed denial and final release while retaining all locker rows.
* Kept all locker hardware, fingerprint, timeout, status and notes fields fully editable in the independent locker-management workspace.
* Revalidated safe deletion, dialog cancellation without validation, mobile/desktop routing, five-tab athlete portal and owner-only locker control.

= Version 2.3.0.159 =
* Fixed cross-origin refresh-token renewal for GitHub-hosted Windows apps; a valid configured HTTPS WordPress API is no longer rejected merely because its origin differs from the static shell.
* Updated the standalone handshake to report the actual app release instead of the obsolete 1.0.0 value.
* Repeated three Windows window-size passes over every one of the 24 surfaces, including behavior, scrolling, dialogs, clipping, duplicate IDs, touch targets and server/browser errors.
* Added an end-to-end external-origin expired-token test proving the WordPress refresh endpoint is called and the renewed token remains active.

= Version 2.3.0.158 =
* Replaced nonexistent hashed HTML icon references with the verified 192-pixel app icon.
* Completed every local HTML src/href dependency in the root, dist and nested build-source layouts; the static dependency audit now reports zero missing or WordPress-root-only assets.
* Made dist independently hostable by including its required unified stylesheet and PWA icons.
* Rejects blocked HTTPS-to-HTTP remote WordPress connections with an actionable TLS message instead of a generic network failure.
* Revalidated root and dist static startup with zero failed HTTP responses and rotated the offline shell cache.

= Version 2.3.0.157 =
* Made all staff-app HTML asset URLs relative so a GitHub Pages project path loads icons, fonts, CSS and JavaScript instead of requesting a nonexistent WordPress root path.
* Detects an externally hosted static shell and opens the real connection workspace before making API calls, while preserving native WordPress-hosted behavior.
* Verified the complete static-host startup path with zero failed assets and an automatic redirect from the desktop iframe to connect.html.
* Rotated the offline shell cache again so installed Windows apps receive the portable startup and asset-path corrections.

= Version 2.3.0.156 =
* Made the staff PWA manifest origin-independent so GitHub or another HTTPS host installs the Windows app under its actual origin and path instead of a hard-coded production domain.
* Removed fullscreen from display_override so the Windows PWA opens as a predictable standalone window matching the tested desktop browser layout.
* Added Windows standalone-mode coverage for all 24 surfaces at 1024×768, 1366×768 and 1920×1080.
* Rotated the offline shell cache so corrected manifest and desktop assets replace previously cached Windows-app metadata.

= Version 2.3.0.155 =
* Increased undersized dashboard action links and the live buffet-order shortcut to reliable 44-pixel touch targets.
* Corrected the supplement appearance reset so it stores the supported explicit dark mode instead of the obsolete system theme value.
* Expanded strict QA across all 24 surfaces with duplicate-ID, clipped-text, touch-target and dialog diagnostics, and across every supplement settings subsection.

= Version 2.3.0.154 =
* Corrected desktop light-theme contrast in populated supplement medication signals and the master settings navigation.
* Added repeated top-to-bottom scrolling of every document and nested scroll container across all 24 staff surfaces on mobile and desktop.
* Added semantic dialog opening, internal dialog scrolling and safe Escape closing to the cross-platform surface crawler.
* Added repeated document and nested-container scrolling to every athlete portal tab and all four supplement screens in both themes.

= Version 2.3.0.153 =
* Corrected low-contrast text and icon colors in the light supplement overview, medication library, and settings navigation.
* Improved dark-mode visibility of the next-dose scene marker without restoring the removed arc presentation.
* Expanded visual regression coverage to populated medication datasets, long Persian names, all schedule modes, low stock, inactive items, and all four supplement tabs in both themes.

= Version 2.3.0.152 =
* Fixed the supplement editor category field so typed comma-separated tags remain visible and are saved instead of being cleared on every keystroke.
* Prevented an imperative portal rerender from racing the supplement editor's local save state after an offline-first enqueue.
* Added cross-browser mobile stress coverage for real form entry, Persian dates, repeated scrolling, offline queueing, and immediate saved-state rendering.

= Version 2.3.0.151 =
* Replaced the athlete portal's WordPress-generated install manifest and icon routes with the same static, publicly fetchable PWA asset architecture already proven by the installable staff portal.
* Added a dedicated static athlete manifest with stable app identity, /athlete-portal/ start URL and scope, standalone display, and 192/512 PNG icons declared exactly like the working staff PWA.
* Kept the athlete service worker under /athlete-portal/ while removing dynamic WordPress/PHP responses from Chrome WebAPK manifest and icon retrieval.

= Version 2.3.0.124 =
* Reworked attendance lookup into instant name, surname, phone, member code, card, database-ID and device-ID selection with relevance ordering.
* Bound manual entry and exit to the selected member database ID so a typed name or overlapping identifier cannot create an unknown attendance row.
* Keep the selected athlete visible after entry, refresh presence in place and expose the exit action without requiring another search.
* Show the athlete profile image in search results and the selected-athlete action card, with an initial fallback when no image exists.

= Version 2.3.0.123 =
* Corrected compact weekday labels to rotate each complete Persian day name as one intact word instead of stacking and separating its letters.

= Version 2.3.0.122 =
* Fixed athlete-portal native installation by serving manifest icons from dedicated same-scope routes instead of the host-blocked plugin asset URLs.
* Open the supplement focus card on the latest due dose rather than the first dose of the day, including after a page refresh.
* Make dose completion visible immediately through the same adherence source used by the active card, and keep safe queue rollback on failure.
* Render full weekday names vertically inside narrow mobile schedule cells.

= Version 2.3.0.121 =
* Split athlete-portal confirmations into configurable tariff activation, buffet-order registration and SMS-credit activation events with operation-specific content.
* Send buffet confirmation only after the order save commit and SMS-package confirmation only after durable credit allocation.
* Added persistent claim states so repeated WooCommerce payment hooks cannot duplicate an accepted or uncertain SMS-package activation message, while definite pre-dispatch failures remain safely retryable.

= Version 2.3.0.120 =
* Audited all wallet-refund business channels and removed payment-method-only routing decisions.
* Added fail-closed channel guards for athlete debt settlements, SMS-credit purchases, wallet top-ups, buffet orders and unknown wallet orders before any shop-only ownership or ledger lookup.
* Restricted the coordinated portal-shop wallet refund to orders carrying both the canonical shop marker and athlete owner, with regression coverage for the complete routing matrix.

= Version 2.3.0.120 =
* Fixed wallet-paid athlete membership orders being misclassified as ordinary portal-shop wallet purchases during cancellation/refund.
* Membership cancellation remains the only coordinated path for optional wallet credit and now clearly prevents the shop-only refund route from reporting a false missing-athlete error.
* Prioritized membership order markers over generic portal-order markers and added regression coverage for direct and generic refund endpoints.

= Version 2.3.0.120 =
* Rebuilt the athlete authentication experience as a mobile-first bodybuilding scene featuring male and female athletes, cinematic motion, responsive RTL forms and reduced-motion support.
* Preserved password sign-in, SMS OTP sign-in, athlete registration, verification, resend cooldown, optional profile fields and all existing backend authentication contracts.
* Added a success transition into the athlete portal and visual regression coverage at 360, 390, 430 and 768 pixel viewports.

= Version 2.3.0.120 =
* Added an administrator-only view of athlete SMS-credit purchases with athlete identity, phone, member code, payment and credit status, package, amount, current balance, usage and WooCommerce order access.
* Added a protected admin REST endpoint for refreshing up to 200 SMS-credit purchase records without mixing them into buffet or ordinary shop fulfilment.
* Extended hard lifecycle tests to verify administrator ownership visibility and credit-state accuracy.

= Version 2.3.0.116 =
* Audited every supplement reminder primary tab and all History and Settings subviews at mobile and tablet widths.
* Added complete tab/tabpanel accessibility relationships, keyboard focus treatment, and extra mobile content clearance.
* Fixed medication reminder-state indicators to use the persisted schedule enabled state instead of a nonexistent per-schedule push field.

= Version 2.3.0.115 =
* Fixed finalized supplement-dose outbox conflicts across both the portal and service worker, including cleanup of stale failed rows already stored on devices.
* Added a confirmed medication removal action that stops future scheduling while preserving dose history.
* Replaced unreadable SMS gateway button columns with one responsive payment-method selector and one clear checkout action.

= Version 2.3.0.114 =
* Rebuilt the athlete medication portal from the audited Simpastil architecture with six Today layouts, medication and stock workflows, reminder controls, History analytics, responsive Settings, Persian RTL, light/system themes, and adaptive mobile/tablet/desktop behavior.
* Preserved WSM integrations for WooCommerce, wallet, SMS credit and checkout, Web Push, server scheduling, durable dose actions, offline recovery, and exactly-once charging.
* Added AGPLv3 licensing and upstream attribution for the adapted Simpastil interaction architecture.

= Version 2.3.0.85 =
* Athlete dossiers now calculate open POS debt from the authoritative all-open-order balance, not only the one-year history window. Added linked WooCommerce/POS order history with status, items, totals, outstanding debt and privileged order-edit links.
* History failures are surfaced instead of silently appearing as zero debt; users without financial permission see an explicit restricted state. Code-only release; no schema changes.

= Version 2.3.0.84 =
* CSV report exports now preserve negative numeric values as numbers while still neutralizing formula-like text cells.
* Code-only release; no schema changes.

= Version 2.3.0.83 =
* Club reports date-range fields now have accessible names for assistive technology; corrected misleading calendar-locale guidance.
* Code-only release; no schema changes.

= Version 2.3.0.82 =
* Club dashboard recent finance, debtors, and today check-ins display 15 rows initially with an accessible progressive “show more” control in desktop, mobile, and desktop-app layouts.
* Code-only release; no schema changes.

= Version 2.3.0.81 =
* Completing a buffet order now synchronizes its linked paid WooCommerce order to Completed through CRUD APIs; unpaid credit/COD orders are kept financially safe and show a clear blocked-sync state.
* Added account-scoped offline order cache and an idempotent outbox for fulfilment transitions; stale multi-client transitions return a conflict and reload authoritative state. Cancellation remains online-only.
* Fixed rollback activation tracking in the buffet status transaction. Code-only release; no schema changes.

= Version 2.3.0.80 =
* Added a compact athlete dossier beside support conversations: registration date, membership/debt summary, recent attendance, pending membership reservations, and linked portal/POS purchases.
* Improved unread conversation markers with an accessible colored dot/count beside the contact name.
* Kept the release code-only; no database schema changes.

= Version 2.3.0.74 =
* Redesigned the internal messenger as a responsive dark three-pane workspace with a conversation list, active thread, and contact details.
* Added granular staff permissions for messenger viewing, replies, closing, internal notes, broadcasts, athlete support, administrative oversight, audit logs, and soft deletion; server-side endpoints enforce the corresponding permissions.
* Kept this release code-only; no database schema changes.

= Version 2.3.0.73 =
* Fixed cash debt receipt sync when no POS drawer session is available; card-terminal receipts still require an open session.
* Restored access-key generation/expiry time handling to the known-good 2.3.0.68-compatible convention while retaining the membership and registration fixes.
* Fixed access-key expiry validation across WordPress/PHP timezones and tolerated whitespace around pasted keys.
* Fixed authorization consistency for membership date edits and plan/membership access.


* مهلت پرداخت سفارش تعرفهٔ ساخته‌شده از پورتال ورزشکار ۳ دقیقه است؛ انقضا و رزرو با یک timestamp هماهنگ‌اند و تلاش بعدی پس از تأخیر WP-Cron سفارش منقضی‌شده را reconcile می‌کند.
* پیام هم‌پوشانی رزرو، زمان تقریبی انتظار و راهنمای تلاش دوباره را نمایش می‌دهد؛ سابقهٔ سفارش حذف یا بازپرداخت خودکار نمی‌شود.
* پاسخ idempotent برای سفارش WooCommerce شناسهٔ سفارش موجود را برمی‌گرداند و برای سفارش مفقود/بسته/پرداخت‌شده fail-closed می‌کند تا لینک پرداخت کهنه یا سفارش تکراری تولید نشود.
* نسخهٔ code-only است؛ بدون تغییر schema.

= Version 2.3.0.52 =

* هماهنگی پنجرهٔ Web Push با دوزهای موعدشده تا دوزهای شش ساعت اخیر پس از اجرای دیرهنگام WP-Cron از قلم نیفتند.
* جلوگیری از نمایش دوبارهٔ دوزهای مصرف/ردشده، تعویق‌خورده یا در صف ارسال.
* بدون تغییر Schema یا منطق پیامک؛ تحویل اعلان همچنان به اجرای WP-Cron، Push Service، مجوز مرورگر و تنظیمات دستگاه وابسته است.

= تغییرهای نسخهٔ ۲.۳.۰.۵۱ =

* اصلاح شروع PWA نصب‌شده از Chrome: در حالت standalone پوستهٔ کامل desktop باز می‌شود تا منوی کامل workspace با نسخهٔ مرورگر یکسان باشد؛ نصب‌های موجودی که هنوز index.html را اجرا می‌کنند نیز به پوستهٔ کامل هدایت می‌شوند.
* فقط فایل‌های اپ/manifest و نسخه تغییر کرده‌اند؛ مهاجرت Schema اجرا نمی‌شود.

= تغییرهای نسخهٔ ۲.۳.۰.۴۷ =

* روشن‌سازی و بهبود خوانایی صفحات افزونه در پیشخوان وردپرس؛ اصلاح محدود به ظاهر صفحات WSM است.
* بازسازی خروجی تولیدی اپ برای انتشار. تم روشن/تیرهٔ موجود اپ از دکمهٔ هدر استفاده می‌کند.
* بدون تغییر Schema پایگاه داده، منطق پرداخت، OTP، حضور و پیامک.

= یادداشت انتشار ۲.۳.۰.۴۷ — پرداخت استاندارد فروشگاه و بوفه =

* برای سفارش‌های بانکی فروشگاه و بوفه، سفارش در انتظار پرداخت ساخته می‌شود و روش پرداخت به‌صورت ثابت روی سفارش تنظیم نمی‌شود.
* نشانی پرداخت از endpoint رسمی order-pay ووکامرس زیر صفحهٔ checkout با شناسهٔ سفارش و کلید سفارش ساخته می‌شود؛ این endpoint فرم پرداخت ووکامرس را اجرا می‌کند. یک query سادهٔ `?pay_for_order=true&key=...` بدون مسیر `order-pay/{id}` شناسهٔ سفارش را به ووکامرس نمی‌رساند.
* در سفارش‌های جدید فروشگاه/بوفه، فیلتر اختصاصی WSM دیگر درگاه‌ها را به یک درگاه محدود نمی‌کند؛ کیف پول از این فهرست حذف می‌ماند. سفارش‌های قدیمی انتخاب‌شده سازگاری خود را حفظ می‌کنند.
* سفارش عضویت و شارژ کیف پول و تابع محافظت‌شدهٔ `process_athlete_portal_payment` تغییر نکرده‌اند.

= تغییرهای نسخهٔ ۲.۳.۰.۴۸ — چهار اصلاح پورتال =

* کارکنان با نقش `shop_manager` می‌توانند endpoint سفارش‌های بوفه را مانند `buffet_staff` مشاهده کنند؛ نقش‌های ذخیره‌شدهٔ دیگر دست‌کاری نمی‌شوند.
* مودال شارژ کیف پول، همهٔ gatewayهای آنلاین فعال را نشان می‌دهد و endpoint شارژ دیگر به یک gateway پیش‌فرض منفرد قفل نیست؛ مسیر crediting و ledger دست‌نخورده است.
* در تب فروشگاه ورزشکار، محصولات ووکامرس بخش پیش‌فرض و جدا هستند؛ بوفه در نمای جداگانهٔ «بوفه باشگاه» باقی می‌ماند.
* مسیر checkout شهریه و callback در این نسخه تغییر نکرده‌اند؛ توابع پرداخت محافظت‌شده/DZ دست‌نخورده‌اند.
* بدون مهاجرت Schema و بدون تغییر پیامک/OTP.

= Installation details (Persian) =

۱. فایل wp-store-manager.zip را از «افزونه‌ها ← افزودن افزونه ← بارگذاری افزونه» نصب و فعال کنید.
۲. در منوی «مدیر فروشگاه ← کلید دسترسی» کلید یک‌بارمصرف را بسازید/نمایش دهید.
۳. نشانی /wsm-connect را روی موبایل باز کنید، کلید را وارد کنید و اپ را به صفحهٔ اصلی بیفزایید.

الزام TOTP برای ورود به پنل مدیریتی افزونه به‌طور پیش‌فرض خاموش است تا به‌روزرسانی باعث قفل‌شدن ناگهانی پیشخوان نشود؛ مدیرکل می‌تواند آن را از «مدیر فروشگاه ← امنیت» روشن یا خاموش کند. از اپ، سیاست‌های حساس امنیتی فقط توسط مدیرکل واقعی قابل تغییرند؛ واگذاری مجوز security.manage به‌تنهایی این اختیار را منتقل نمی‌کند. این گزینه روی ورود به وردپرس یا اتصال اپ اثری ندارد. برای نصب PWA، سایت باید HTTPS داشته باشد.

= تغییرهای نسخهٔ ۲.۲.۳۰ — تنظیمات =

* فضای یکپارچه و واکنش‌گرای تنظیمات با تب‌های عمومی، POS، مالی، پیامک، پورتال و امنیت؛ ذخیرهٔ مستقل هر بخش، جلوگیری از ثبت تکراری و اعتبارسنجی پیش از هر تغییر.
* اعمال زندهٔ واحد ریال/تومان، سیاست POS و گزارش‌ها؛ مبالغ تاریخی خودکار تبدیل نمی‌شوند. رسید محلی/چاپ مجدد واحد همان فروش را حفظ می‌کند؛ اختلاف واحد فروش آفلاین با فروشگاه به خطای قابل بررسی می‌رود، نه تبدیل خاموش.
* سقف تخفیف صندوق‌دار در سرور و مسیر Sync کنترل می‌شود؛ گزینه‌های موجودی صفر و اسکن خودکار در مسیرهای واقعی POS اعمال می‌شوند. پیش‌نویس بارکد هنگام بازترسیم کاتالوگ حفظ می‌شود.
* شمارش کور از فرم، ردیف دفتر و جمع‌های حساس محافظت می‌کند. با COGS خاموش، هزینه/سود غیرفعال‌اند نه صفر جعلی؛ گزارش روزانه و ماهانه هم‌سو هستند.
* تغییرهای مجاز آفلاین در Outbox موجود با هویت صاحب صف ثبت می‌شوند؛ تأیید سرور با انتظار/خطای همگام‌سازی اشتباه نمی‌شود. اعتبارنامه‌ها و تنظیمات حساس امنیتی در صف و Snapshot فرم آفلاین قرار نمی‌گیرند؛ Runtime فقط سیاست عمومی حداقلی مورد نیاز رفتار دستگاه را نگه می‌دارد.
* غیرفعال‌کردن پورتال در سرور نیز ورود و خرید را متوقف می‌کند؛ پیش‌فرض مبلغ/درگاه در فرم واقعی مصرف می‌شود. مبلغ ناسازگار با دقت پولی Woo بدون گردکردن ناخواسته رد می‌شود.
* WSM_DB_VERSION همان 2.2.7 و IndexedDB همان نسخهٔ 4 است؛ هیچ DDL یا مهاجرت جدیدی اضافه نشده است.

= تغییرهای نسخهٔ ۲.۲.۲۸ =

* برای عیب‌یابی ورود پیامکی کارکنان، علت توقف‌های پیش از ارسال (محدودیت ورود، تطبیق‌نشدن/ابهام حساب، یا خطای تولید و ذخیرهٔ کد) با reason امن ثبت می‌شود؛ شماره، OTP، متن پیام و اعتبارنامه وارد لاگ نمی‌شوند.
* نسخهٔ دیتابیس تغییر نکرده است؛ WSM_DB_VERSION همچنان 2.2.7 است.
* صفحهٔ /wsm-connect با بارگذاری حداقلی به‌جای بوت کامل همهٔ زیرسامانه‌های افزونه رندر می‌شود؛ بررسی ساخته‌شدن اپ فقط 64KB انتهای فایل را می‌خواند و تنظیمات غیرضروری پیش‌فرض ساخته نمی‌شوند.
* ناوبری اپ در Service Worker اکنون از stale-while-revalidate استفاده می‌کند تا نسخهٔ کش‌شده فوری نمایش داده شود؛ refresh صفحه در پس‌زمینه می‌ماند و درخواست‌های REST همچنان network-only هستند.
* لینک‌های render-blocking به Google Fonts از پوستهٔ اپ و میزکار حذف شدند؛ فونت‌های سیستم/فارسی نصب‌شده به‌عنوان fallback استفاده می‌شوند.
* console timings و زمان‌سنجی PHP پشت WP_DEBUG برای تفکیک زمان صفحه از handshake افزوده شد؛ منطق OTP/احراز هویت تغییر نکرد.

= تغییرهای نسخهٔ ۲.۲.۲۷ =

* OTP ورود ورزشکار بدون URL و پاورقی لینک‌دار تولید می‌شود؛ قالب ذخیره‌شدهٔ پیش‌فرض قدیمی نیز به متن کوتاهِ بدون لینک مهاجرت می‌کند. در همین مسیر، URLهای سفارشی حذف می‌شوند، چون کد خطای ۱۴ نگاشت‌شده در آداپتر به متن حاوی لینک اشاره دارد.
* شمارهٔ ارسالی OTP ورود/بازیابی ورزشکار همچنان شمارهٔ محلی canonical است و آداپتر ارقام فارسی/عربی را تبدیل می‌کند.

= تغییرهای نسخهٔ ۲.۲.۲۶ =

* OTP ورود و بازیابی ورزشکار مقصد را از شمارهٔ canonical و نرمال‌شدهٔ عضو می‌گیرند، نه نمایش خام فیلد دیتابیس؛ آداپتر نیز ارقام فارسی/عربی را پیش از فیلتر ASCII تبدیل می‌کند. این مانع حذف‌شدن رقم‌ها و رد مقصدهای دارای ارقام فارسی یا عربی می‌شود.
* اگر بررسی پیش از dispatch، ورود OTP ورزشکار را به‌دلیل وضعیت سرویس متوقف کند، همان علت امن در security log ثبت می‌شود.

= تغییرهای نسخهٔ ۲.۲.۲۵ =

* مسیرهای OTP ورود کارکنان، بازیابی کارکنان و ورود/بازیابی ورزشکاران اکنون زمینهٔ ارسال را به آداپتر پیامک می‌دهند؛ لاگ امن مشخص می‌کند ارسال پیش از HTTP متوقف شده، خطای انتقال رخ داده یا پاسخ HTTP/ارائه‌دهنده دریافت شده است.
* گزارش تشخیصی فقط وضعیت تنظیمات به‌صورت بولی، منبع مؤثر، طبقهٔ خطای انتقال، HTTP status و کد شناخته‌شدهٔ ارائه‌دهنده را ثبت می‌کند؛ پاسخ خام، بدنهٔ درخواست، رمز، شمارهٔ مقصد، متن پیام و شناسهٔ پیامک در این گزارش درج نمی‌شوند. «پذیرفته‌شده» به معنی تحویل به گوشی نیست.
* نسخهٔ DB تغییری نکرده است؛ بررسی ارتقای schema قبلی حفظ شده است.

= تغییرهای نسخهٔ ۲.۲.۲۴ =

* پیام پیش‌فرض ورود ورزشکار کوتاه و فارسی شد؛ قالب پیش‌فرض قدیمیِ ذخیره‌شده نیز هنگام خواندن تنظیمات به نسخهٔ کوتاه تبدیل می‌شود. قالب‌های سفارشی مدیر حفظ می‌شوند.
* جست‌وجوی عضو، نامزدها را از نمایهٔ شمارهٔ تماس می‌گیرد و اطلاعات کامل پرونده را فقط برای شماره‌های منطبق می‌خواند. جست‌وجوی پسوند همچنان باید نمایه را پیمایش کند؛ میزان بهبود به حجم و وضعیت پایگاه داده بستگی دارد.
* متن و مسیر OTP کارکنان تغییر نکرده‌اند.

= تغییرهای نسخهٔ ۲.۲.۲۳ =

* timeout یا پاسخ نامشخص سرویس دیگر به‌تنهایی کد ورود را باطل نمی‌کند؛ اگر SMS دیر برسد، challenge متناظر تا پایان مهلت قابل تأیید می‌ماند. رد قطعی یا نرسیدن درخواست به سرویس همچنان challenge را حذف می‌کند.
* پنجرهٔ پنج‌دقیقه‌ای و cooldown کد ورود پس از برگشت درخواست سرویس تنظیم می‌شوند؛ قفل ارسال نیز برای پاسخ‌های کند زودهنگام آزاد نمی‌شود. «پذیرش سرویس» همچنان تضمین تحویل SMS به گوشی نیست.

= تغییرهای نسخهٔ ۲.۲.۲۲ =

* مجوز `club.settings.manage` به کاتالوگ مجوزها اضافه شد تا قابل تخصیص صریح باشد؛ این مجوز به دسترسی پیش‌فرض کارکنان اضافه نمی‌شود.
* نسخهٔ runtime افزونه با شمارهٔ نسخهٔ بسته هم‌تراز شد.

= تغییرهای نسخهٔ ۲.۲.۲۱ =

* ذخیرهٔ تنظیمات اکنون مقادیر درخواستی را پس از نوشتن بازخوانی می‌کند و در صورت عدم تأیید، موفقیت کاذب برنمی‌گرداند.

= تغییرهای نسخهٔ ۲.۲.۲۰ =

* حد روزانهٔ درخواست کد ورود Athlete Hub به‌ازای هر شماره از تنظیمات پورتال قابل‌تنظیم شد (۱ تا ۳۰؛ پیش‌فرض ۶). سقف امنیتی مستقل IP و OTP بازیابی رمز تغییر نکردند.

= تغییرهای نسخهٔ ۲.۲.۱۹ =

* برای روان‌تر شدن اسکرول پورتال، فیلترهای blur از کارت‌ها، سربرگ، نوار ثابت و لایهٔ modal حذف و سایه‌ها سبک‌تر شدند.

= تغییرهای نسخهٔ ۲.۲.۱۸ =

* ارسال کد ورود ورزشکار فقط پس از ذخیره و بازخوانی موفق challenge انجام می‌شود تا کدِ بدون رکورد سمت سرور ارسال نشود.
* گزارش پیامک OTP فقط نتیجهٔ کلی را نگه می‌دارد و شمارهٔ مقصد، متن پیام و جزئیات/شناسهٔ ارائه‌دهنده را ذخیره نمی‌کند.

= تغییرهای نسخهٔ ۲.۲.۱۷ =

* سامانهٔ بکاپ به بستهٔ ZIP نسخهٔ ۲ با `manifest.json`، نسخهٔ پایگاه داده و افزونه و SHA-256 برای سند و فایل‌ها ارتقا یافت.
* انتخاب دستی و پویای جدول‌های `wsm_` و پوشه‌های افزونه افزوده شد؛ cache/temp، پیوندهای نمادین و فایل‌های موقت کنار گذاشته می‌شوند.
* بازیابی جدول‌های انتخاب‌شده اکنون مجموعهٔ ردیف‌ها را دقیقاً جایگزین می‌کند؛ تعداد حذف‌ها در پیش‌نمایش نمایش داده می‌شود و حذف ردیف‌های خارج از بکاپ، تأیید جداگانه می‌خواهد.
* مسیرهای فایل و checksum پیش از نصب بررسی می‌شوند؛ فایل‌ها در مسیر اصلی افزونه با فایل موقت خصوصی و ثبت اتمی جایگزین می‌شوند. بازیابی ردیف موجود، `guid` را تغییر نمی‌دهد و داده‌های serialized بدون جایگزینی خام URL ذخیره می‌شوند.
* پیش از restore یک بکاپ محافظتی ساخته می‌شود؛ هشدار قرمز و تأیید جداگانه برای نسخهٔ قدیمی یا متفاوت افزونه افزوده شد. تاریخچهٔ داخلی بکاپ در بازیابی قابل انتخاب نیست تا گزارش و پیوند دانلود نسخهٔ محافظتی حفظ شود.

= تغییرهای نسخهٔ ۲.۲.۱۳ =

* اعلان عضویت‌های پایان‌یافته در پنجرهٔ اعلان‌های باشگاه افزوده شد: تمدید با همان تعرفه، بازکردن فرم برای انتخاب تعرفهٔ دیگر و بستن اعلان بدون حذف سابقهٔ عضویت/مالی. پنهان‌سازی اعلان فقط در همان مرورگر ذخیره می‌شود.
* نشانگر کش PWA برای دریافت رابط جدید به‌روز شد.

= تغییرهای نسخهٔ ۲.۲.۱۲ =

* کارت «سررسید شهریهٔ اعضا» به بالای نمودار فروش ۳۰روزه اضافه شد؛ پنج عضویت فعال با نزدیک‌ترین تاریخ پایان به‌ترتیب نمایش داده می‌شوند و لمس هر مورد پروندهٔ عضو را باز می‌کند.
* فهرست از گزارش امضاشدهٔ باشگاه دریافت می‌شود و نشانگر کش PWA برای اپ نصب‌شده به‌روز شد.

= تغییرهای نسخهٔ ۲.۲.۱۱ =

* چیدمان داشبورد باشگاه در عرض‌های باریک تک‌ستونه شد تا بخش بدهکاران و کارهای سریع روی نمودار فروش یا آخرین سفارش‌ها نیفتند.
* نشانگر کش PWA به‌روز شد تا چیدمان اصلاح‌شده در وب‌اپ نصب‌شده دریافت شود.

= تغییرهای نسخهٔ ۲.۲.۱۰ =

* خطای بازشدن تب باشگاه برطرف شد: شنوندهٔ دکمهٔ «تلاش دوباره» دیگر هنگام شروع روی عنصرِ هنوز ساخته‌نشده نصب نمی‌شود و به‌صورت تفویضی کار می‌کند.
* نشانگر کش PWA به‌روز شد تا اصلاح در وب‌اپ نصب‌شده دریافت شود.

= تغییرهای نسخهٔ ۲.۲.۹ =

* داشبورد باشگاه و فهرست اعضا با چیدمان واکنش‌گرا، KPIها، روند فروش ۳۰روزه، سفارش‌ها و بدهکاران بهبود یافتند.
* ناوبری موبایل و فهرست «بخش‌های بیشتر» با مجوزهای همان دستگاه هماهنگ شدند؛ جست‌وجوی اعضا نیز بدون مجوز مشاهدهٔ اعضا اجرا نمی‌شود.
* خطای زمان اجرای ساخت CSS رابط باشگاه اصلاح و نشانگر کش PWA به‌روز شد.

= تغییرهای نسخهٔ ۲.۲.۴ =

* اصلاح سازگاری parser نصب‌گر Windows و کد انتظار فرایندها؛ فایل PowerShell با UTF-8 BOM بسته‌بندی می‌شود تا Windows PowerShell 5.1 متن فارسی را درست بخواند.

= تغییرهای نسخهٔ ۲.۲.۳ =

* نصب‌گر Windows پل محلی برای شناسایی Python، PATH/رجیستری و انتخاب دستی `python.exe` بهبود یافت؛ نصب دیگر Access Key یا اطلاعات ZKTeco را درخواست نمی‌کند.
* پس از نصب، تنظیمات پل در یک پنجرهٔ جداگانهٔ Windows انجام می‌شود؛ آزمون اتصال REST فروشگاه و آزمون واقعی خواندن رویدادهای دستگاه ZKTeco اضافه شد.

= تغییرهای نسخهٔ ۲.۲.۲ =

* تب باشگاه داخل همان React SPA اجرا می‌شود؛ ناوبری داخلی، API امضاشده، تمدید نشست و مجوزهای دستگاه را با هستهٔ اپ مشترک دارد و دیگر برای بازشدن تب به صفحه/بارگذاری مستقل نیاز نیست.
* گزینهٔ «حالت دسکتاپ» از «بیشتر» حذف شد. Windows به پوستهٔ میزکار موجود می‌رود؛ Android رابط موبایل را نگه می‌دارد. لینک قدیمی `club.html` فقط به مسیر داخلی باشگاه هدایت می‌شود.

= تغییرهای نسخهٔ ۲.۲.۱ =

* رابط نصب‌شده روی Windows به‌طور خودکار پوستهٔ میزکار/پنجره‌ای موجود را باز می‌کند؛ پیوندهای مستقیمِ مسیر اپ حفظ می‌شوند و دفتر حساب به فهرست پنجره‌های دسکتاپ افزوده شده است.
* Android روی رابط PWA موبایلی می‌ماند و جهت نمایش را سیستم‌عامل/دستگاه تعیین می‌کند؛ بازشدن مستقیم پوستهٔ دسکتاپ در Android به رابط موبایل برمی‌گردد.
* هیچ فایل اجرایی یا کتابخانهٔ جدیدی اضافه نشده است؛ پوسته‌ها از فایل‌های HTML موجود استفاده می‌کنند.

= Capabilities (Persian) =

* ماژول باشگاه در تب اصلی «باشگاه» (با مجوزهای مستقل دستگاه): پروندهٔ ورزشکار، مجموعه/رشته/دفتر تلفن، طرح و شهریه، عضویت زنجیره‌ای و قابل فریز/لغو نرم، بیمه، مربی/حقوق، صندوق، شارژ کارت، هزینه/خروج، تخفیف و گزارش‌های مالی/عضویت/تردد/فروش/بیمه؛ ابطال نگه‌دارندهٔ سابقهٔ مالی.
* عضویت دروازه را فقط وقتی مجاز می‌کند که عضو فعال، دارای عضویت معتبر، بدون ماندهٔ بدهی در سابقهٔ عضویت و در محدودهٔ سهمیهٔ جلسات باشد. یادآورهای پیامکی روزانه فقط برای اعضای دارای رضایت ثبت‌شده و پس از پیکربندی سرویس پیامک ارسال می‌شوند؛ WP-Cron واقعی برای سایت کم‌ترافیک توصیه می‌شود.
* کانال فروش کالا: «آنلاین و حضوری»، «فقط آنلاین» یا «فقط حضوری/آفلاین» با فیلتر جداگانهٔ فهرست کالا؛ موجودی هر دو کانال، موجودی مشترک WooCommerce است. کالای فقط حضوری از فهرست ووکامرس پنهان و خرید مستقیم آنلاین آن در سمت سرور مسدود می‌شود؛ POS نیز کالای فقط آنلاین را رد می‌کند.
* بارکد کالا/GTIN دستی یا تولید بارکد داخلی یکتای EAN-13 با پیشوند ۲۰ (فقط کد داخلی فروشگاه، نه GTIN تخصیص‌یافتهٔ GS1)، جستجوی دقیق بارکد/SKU با Enter، پشتیبانی ورودی اسکنرهای کیبوردی و چاپ برچسب SVG سبک ۵۰×۳۰ میلی‌متر (Code 128 برای کدهای چاپ‌پذیر دیگر). مدل اسکنر/چاپگر خاص آزموده نشده است.
* دفتر حساب مستقل مشتری حضوری با موبایل یکتا، فروش نقدی/کارتخوان/انتقال/نسیه به حساب، نمایش مانده، دفتر گردش، ثبت دریافت جزئی/تسویه و چاپ رسید. مجوز `customers.account.manage` جداگانه است؛ برای دستگاه‌های تازه/قدیمی به‌صورت خودکار فعال نمی‌شود. در وضعیت لغو/ناموفق/بازپرداخت سفارش اعتباری فقط ماندهٔ باز از بدهی خارج می‌شود و با بازفعال‌شدن سفارش دوباره ثبت می‌شود؛ دریافتی‌های قبلی خودکار مسترد یا به اعتبار مشتری تبدیل نمی‌شوند و باید با رویهٔ مالی فروشگاه هماهنگ شوند.
* بستهٔ پل لوکال برای Windows/Linux در `bridge/` قرار دارد؛ پل ZKTeco رویدادهای حضور را با HMAC به API همگام می‌کند و فهرست استحقاق اعضا را می‌خواند. اجرای پل به Python 3.10+ و شبکهٔ محلی نیاز دارد.
* چاپ فاکتور/رسید از چاپگرهای نصب‌شده و درایور سیستم‌عامل با پنجرهٔ چاپ مرورگر انجام می‌شود. ثبت نوع دریافت «کارتخوان/درگاه» در دفتر باشگاه، به‌تنهایی تراکنش را شارژ یا تأیید نمی‌کند؛ اتصال خودکار به SDK/درگاه باید با مدل و ارائه‌دهندهٔ مشخص پیکربندی شود.
* API عمومی ZKTeco در این بسته رله/گیت را کنترل، اثرانگشت را منتقل، یا کاربر دستگاه را حذف/غیرفعال نمی‌کند. جلوگیری قطعی پیش از بازشدن در به مدل/Firmware و SDK کنترل‌دسترسی سازگار و آزمون روی سخت‌افزار واقعی نیاز دارد؛ پورت دستگاه را روی اینترنت منتشر نکنید.

* اپ PWA فارسی، راست‌چین، قابل نصب و دارای پوستهٔ روشن/تیره و کش آفلاینِ پوسته.
* مدیریت محصولات ووکامرس، تصاویر، موجودی، فیلتر دسته‌بندی و چیدمان واکنش‌گرا؛ حذف دو مرحله‌ای (پیش‌نویس، سپس زباله‌دان وردپرس)، جستجوی فازی فارسی، تاریخ انقضای شمسی و فهرست انقضا با کالاهای موجود در بالا و ناموجودها در پایین.
* مدیریت سفارش‌ها با بازهٔ تاریخ شمسی، جزئیات و تاریخچهٔ کشویی؛ تغییر وضعیت، یادداشت، حذف، فروش حضوری POS با روش نقدی/کارتخوان دستی/انتقال/اعتبار کارت باشگاه یا نسیهٔ حساب مشتری؛ چاپ فاکتور/رسید از مرورگر. فروش اعتباری به حساب، حذف دائمی/ویرایش اقلام/بازپرداخت عمومی ندارد تا گردش بدهی بی‌ردپا تغییر نکند.
* ساخت و ویرایش فاکتور، تخفیف قلم/کل، مالیات، ارسال و چاپ/ذخیره به PDF از مرورگر؛ برچسب پستی ۱۰۰×۱۵۰ میلی‌متر با دریافت خودکار نشانی ارسال/صورتحساب، گیرندهٔ قابل ویرایش و مشخصات فرستندهٔ قابل تنظیم.
* داشبورد فروش، گزارش فروش و موجودی، هشدار روزانهٔ ایمیل/پیامک انقضا با آستانهٔ قابل تنظیم، مشتریان، دستگاه‌ها و تاریخچهٔ فعالیت.
* اتصال با Access Key، توکن Bearer و امضای HMAC (بدون TOTP برای ورود اپ)، محدودیت تلاش و TOTP تنظیم‌پذیر برای پنل افزونه.
* مجوزهای مستقل هر دستگاه در سمت سرور؛ دستگاه‌های تازه فقط‌خواندنی‌اند تا مدیر دسترسی نوشتن را واگذار کند.
* سازگاری با HPOS از مسیر APIهای ووکامرس و نگهداری لاگ/دستگاه‌ها در جداول جداگانه.

= تغییرهای نسخهٔ 2.2.0 =

* تکمیل فیلترهای جداگانهٔ کالاهای آنلاین/حضوری؛ فروش فقط حضوری از سایت پنهان و خرید مستقیم آن سمت سرور مسدود است، و موجودی بین دو کانال مشترک WooCommerce می‌ماند.
* ثبت/جستجوی بارکد و SKU، ورودی بارکدخوان کیبوردی با Enter، تولید بارکد داخلی EAN-13 با پیشوند ۲۰، چاپ برچسب ۵۰×۳۰ با SVG/Code 128 سبک.
* دفتر حساب مستقل مشتری حضوری، POS نسیه با مجوز `customers.account.manage`، گردش و تخصیص دریافت به بدهی‌های باز، تسویه و چاپ رسید.
* ثبت ابطال ماندهٔ باز سفارش اعتباری، حفاظت از تاریخچهٔ سفارش، گزارش تفکیکی سایت/حضوری و cache تازهٔ PWA.

= تغییرهای نسخهٔ 2.1.0 =

* گسترش مدیریت باشگاه: مجموعه، رشته، دفتر تلفن، تنظیمات/SMS، کاربران، گزارش‌های CSV، حقوق و صندوق؛ امکان لغو نرم عضویت و فریز/رفع فریز با حفظ سابقه.
* افزودن POS حضوری SKU/بارکد با Enter، کنترل آنلاین/حضوری در سمت سرور، روش پرداخت و اعتبار کارت، رسید قابل چاپ حرارتی در مرورگر، اتصال مشخصات ورزشکار/شماره کارت به فاکتور فروش.
* حفاظت مالی: نمایش جداگانهٔ فروش با اعتبار کارت، جلوگیری از ابطال تنها-دفتر برای فروش/حقوق، کنترل مجوز صدور فاکتور پیش از ساخت سفارش، و ابطال گردش‌های قابل برگشت با بررسی/قفل پایگاه داده.
* افزودن پوستهٔ دسکتاپ داخلی PWA و نگه‌داشتن نصب Windows/Linux پل سخت‌افزار؛ دریافت رویداد ZKTeco محدود به مدل/شبکهٔ واقعی است و کنترل قطعی گیت یا تراکنش کارتخوان ادعا نمی‌شود.

= تغییرهای نسخهٔ 2.0.2 =

* تب اصلی «باشگاه» جایگزین تب «فاکتور» شد؛ ورود به فاکتورها از آیکون رسید بالای صفحهٔ سفارش‌ها انجام می‌شود و مجوز invoices.view همچنان enforce می‌شود.
* خط Python در Windows مقاوم شد: جستجوی چندمسیره، تلاش WinGet و در صورت نیاز دریافت نصب‌گر رسمی Python 3.13.16 با بررسی SHA-256.

= تغییرهای نسخهٔ 2.0.1 =

* میانبر باشگاه در PWA حتی برای دستگاه‌های بدون مجوز نمایش داده می‌شود؛ بخش‌ها و API همچنان مجوزهای جداگانهٔ سمت‌سرور می‌خواهند و چیزی خودکار اعطا نمی‌شود.
* نصب‌گر Windows به wizard گرافیکی فارسی با انتخاب پوشه/درایو، نصب وابستگی‌ها و راه‌اندازی خودکار تبدیل شد.
* Service Worker و شناسهٔ cache به نسخهٔ تازه ارتقا یافتند؛ برنامه پس از بررسی آپدیت، cache/صفحه را خودکار تازه می‌کند.
* راهنمای سبک ساخت APK از HTML در پوشهٔ اپ افزوده شد؛ APK امضاشده یا وابستگی باینری حجیم داخل افزونه قرار نگرفته است.

= تغییرهای نسخهٔ 2.0.0 =

* افزودن ماژول باشگاه: اعضا، طرح و تمدید، دریافت و ماندهٔ شهریه، کنترل استحقاق تردد، لاگ ورود/خروج، مربیان و فیش حقوق؛ جداول مستقل، کنترل دسترسی هر دستگاه، گزارش فعالیت و یادآور SMS با رضایت عضو.
* افزودن کانال فروش آنلاین/حضوری با enforce سمت سرور، فیلتر فروش POS و ورود SKU/اسکنر USB-HID؛ تب اصلی پنجم‌بخشی حفظ شده و باشگاه در «بیشتر» قرار دارد.
* افزودن پل لوکال چندسکویی برای خواندن لاگ ZKTeco و API امضاشده؛ کنترل مستقیم رله یا پرداخت کارتی بدون مدل/SDK مشخص عمداً ادعا نشده است.

= تغییرهای نسخهٔ 1.8.3 =

* تب‌های اصلی اپ در همان پنجره جابه‌جا می‌شوند و به پنجرهٔ تازه نمی‌روند.
* پیمایش Ctrl/Meta+چرخ ماوس به اسکرول عمودی تبدیل می‌شود تا به‌جای بزرگ‌نمایی صفحه، محتوا حرکت کند.

= تغییرهای نسخهٔ 1.8.2 =

* اصلاح چاپ برچسب: شروع از بالای صفحه، جلوگیری از صفحه‌بندی ناخواسته و کوچک‌سازی متناسب محتوا در صورت بلندبودن نشانی‌ها تا همهٔ اطلاعات در یک صفحهٔ ۱۰۰×۱۵۰ میلی‌متری بمانند.
* اصلاح چیدمان کالا: انتخاب ۱ تا ۵ ستون دقیقاً اعمال می‌شود؛ در نمایشگر باریک، ستون‌های اضافه با پیمایش افقی در دسترس هستند.

= تغییرهای نسخهٔ 1.8.1 =

* جابه‌جایی کادر آخرین سفارش‌ها و کالاهای تاریخ‌دار در داشبورد اپ؛ کالاهای موجود پیش از ناموجودها می‌آیند و ناموجودها در فهرست باقی می‌مانند.
* اصلاح تبدیل تاریخ‌های انقضای دارای timezone صریح به تاریخ محلی سایت؛ حفظ تبدیل تاریخ شمسی.
* کاهش پرس‌وجوهای داشبورد با تجمیع سه بازهٔ فروش در یک پیمایش، آماده‌سازی کش محصولات و کش کوتاه‌مدت فهرست انقضا/کم‌موجودی با پاک‌سازی هنگام تغییر محصول یا موجودی.

= تغییرهای نسخهٔ 1.8.0 =

* افزودن چک‌باکس‌های مجوز ریزدانه و enforce سمت سرور برای هر دستگاه؛ اتصال‌های تازه فقط‌خواندنی هستند و دستگاه‌های قدیمی دسترسی قبلی را حفظ می‌کنند.
* افزودن کنترل روشن/خاموش TOTP برای صفحات مدیریتی افزونه در پیشخوان و اپ؛ کنترل اپ فقط برای دستگاهی مجاز است که مدیرکل صریحاً مجوز امنیت داده است. ورود/اتصال اپ همچنان Access Key و امضای دستگاه است.
* افزودن ستون مجوزهای دستگاه و مهاجرت پایگاه داده به نسخهٔ 1.3.0.

= تغییرهای نسخهٔ 1.7.0 =

* افزودن مدیریت نمایش پنج تب با تنظیم سراسری فروشگاه یا ترجیحات مستقل هر دستگاه؛ پنهان‌سازی رابط داده‌های تجاری را حذف نمی‌کند و بازنشانی در همان دامنه انجام می‌شود.
* افزودن فیلدهای سفارشیِ اعتبارسنجی‌شده برای کالا/سفارش/فاکتور و متن‌ها و دکمه‌های درون‌اپ با مسیرهای امن ازپیش‌مجاز؛ اجرای JavaScript دلخواه پشتیبانی نمی‌شود.
* افزودن تنظیم جداگانهٔ بخش‌ها، فیلدها و اقدام‌ها در فهرست‌ها و فرم‌های پنج تب و به‌روزرسانی نسخهٔ کش PWA.

= تغییرهای نسخهٔ 1.6.0 =

* افزودن برچسب پستی راست‌چین ۱۰۰×۱۵۰ میلی‌متر، گیرندهٔ قابل ویرایش و مشخصات فرستنده در تنظیمات اپ و پیشخوان.
* افزودن چاپ برچسب و فاکتور از پنجرهٔ چاپ مرورگر با امکان انتخاب چاپگر نصب‌شده یا ذخیره به PDF.
* چاپ بی‌صدای عمومی/شناسایی همهٔ مدل‌های پرینتر توسط اپ وب ممکن نیست؛ این مورد نیازمند نرم‌افزار بومی یا سرویس چاپ جداگانه است.

= تغییرهای نسخهٔ 1.5.0 =

* بازهٔ تاریخ تب سفارش‌ها شمسی شد؛ فاکتور مرتبط با سفارش پس از تغییر وضعیت ساخته و وضعیت آن با سفارش همگام می‌شود.
* تاریخچهٔ سفارش به‌صورت کشویی درآمد و متن‌های طولانی در محدودهٔ کارت می‌شکنند.

= Requirements (Persian) =

* وردپرس 5.8 یا جدیدتر و PHP 7.4 یا جدیدتر.
* ووکامرس 7.0 یا جدیدتر برای APIهای فروشگاه.
* OpenSSL برای رمزنگاری کلیدها و اسرار ذخیره‌شده.
* HTTPS برای نصب PWA و تبادل امن توکن‌ها.

= Notes (Persian) =

چاپ در پنجرهٔ چاپ مرورگر انجام می‌شود؛ مرورگر فهرست چاپگرهای نصب‌شده در سیستم‌عامل را ارائه می‌کند، اما اپ وب نمی‌تواند همهٔ مدل‌ها را شناسایی یا بی‌صدا چاپ کند. از همان پنجره می‌توان «ذخیره به PDF» را انتخاب کرد. فایل کامل کلید دسترسی فقط یک‌بار نمایش داده می‌شود. اگر آن را گم کردید، از پیشخوان کلید جدید بسازید؛ کلید قبلی باطل می‌شود. اعلان‌های روزانهٔ انقضا با WP-Cron اجرا می‌شوند؛ برای فروشگاه کم‌ترافیک، Cron واقعی هاست را تنظیم کنید. پاک‌سازی نهایی محصولات سطل زباله بر اساس `EMPTY_TRASH_DAYS` وردپرس است (پیش‌فرض معمولاً ۳۰ روز).
