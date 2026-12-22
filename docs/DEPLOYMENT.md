# نشر INSIDE Backend على خادم إنتاج

**الجمهور:** من يجهّز خادم الإنتاج ويرفع النسخ عليه.
**يكمّل:** `DEVELOPMENT_SETUP.md` (التشغيل المحلي) و `SECURITY.md` (متطلبات الأمان قبل الإطلاق). هذا الدليل لا يكرر ما فيهما.

كل خطوة هنا مأخوذة من الكود الحالي ومتحقق منها على نسخة نظيفة: التطبيق يعمل دون حزم التطوير (`--no-dev`)، وأوامر `optimize` تبني كل ذاكرات الإنتاج، والترحيلات تعمل وتتراجع كاملة على MySQL/MariaDB، والبذور التسع تعمل.

---

## 1. المتطلبات على الخادم

| المكوّن | المطلوب | ملاحظة |
| --- | --- | --- |
| PHP | 8.3 مع الامتدادات: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip` | `gd` لعلامة الصور المائية، و`bcmath` للحساب المالي الدقيق |
| قاعدة البيانات | MySQL 8.4 | CI يشغّل كل الاختبارات عليها. انظر صلاحيات المشغّلات في §3 |
| خادم ويب | nginx مع PHP-FPM | الجذر هو مجلد `public/` فقط |
| مدير عمليات | supervisor (أو systemd) | لعامل الطوابير |
| cron | سطر واحد للمجدول | §5 |
| SMTP | حساب بريد للإرسال | لدعوات الموظفين بالبريد |
| TLS | شهادة سارية | كل اتصال خارجي عبر HTTPS (NFR-SEC-01) |
| Redis | اختياري | انظر §2.3 |

---

## 2. متغيرات البيئة

ابدأ من `.env.example` وغيّر ما يلي. لا تضع ملف `.env` في المستودع.

### 2.1 إلزامي قبل الإطلاق

| المتغير | القيمة في الإنتاج | لماذا |
| --- | --- | --- |
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | لا تُعرض تفاصيل الأخطاء أبداً |
| `APP_KEY` | يُولَّد مرة واحدة: `php artisan key:generate` | تغييره لاحقاً يُبطل البيانات المشفرة (رقم السجل التجاري) |
| `APP_URL` | `https://<نطاق الـ API>` | |
| `IDENTITY_OTP_SECRET` | سر عشوائي 64 حرفاً أو أكثر، مختلف عن `APP_KEY`: `openssl rand -hex 64` | تجزئة رموز الدخول |
| `IDENTITY_PRIVACY_POLICY_VERSION`، `IDENTITY_PRIVACY_POLICY_URL`، `IDENTITY_TERMS_VERSION`، `IDENTITY_TERMS_URL` | رقم الإصدار المنشور ورابطه | **إن نقص أيٌّ منها، أو كان الرابط ليس `https` في الإنتاج، يرفض تسجيل أي عميل جديد بـ 503** |
| `DB_*` | حساب قاعدة الإنتاج | انظر §3 |
| `CORS_ALLOWED_ORIGINS` | نطاقات الويب التي تستدعي الـ API، مفصولة بفواصل: لوحة التحكم، ولوحة المكتب على الويب عند إطلاقها (FR-OFC-10)، مثل `https://dashboard.example,https://office.example` | لا تستخدم `*`. لوحة المكتب على الويب تستخدم مسارات التطبيق نفسها ودخول الهاتف ورمز التحقق نفسه، فلا يلزمها إلا إضافة نطاقها هنا |
| `INSIDE_DASHBOARD_URL` | نفس نطاق لوحة التحكم | روابط دعوات الموظفين تُبنى منه |
| `TRUSTED_PROXIES` | عنوان أو نطاق الموازن/الوكيل الذي يُنهي TLS، أو `*` إن كان الـ API لا يُصل إليه إلا عبره | دونه يرى التطبيق عنوان الوكيل بدل عنوان العميل، فتنهار حدود رموز الدخول لكل عنوان، وتُسجَّل عناوين خاطئة في التدقيق، وتخرج الروابط `http://`. اتركه فارغاً إن كان PHP يُصل إليه مباشرة |
| `INSIDE_SHARE_BASE_URL` | نطاق صفحات المشاركة (الويب/التطبيق) | **غير موجود في `.env.example`**. دونه تشير روابط مشاركة العقارات إلى نطاق الـ API |
| `INSIDE_CONTACT_PHONE`، `INSIDE_CONTACT_WHATSAPP` | أرقام فريق INSIDE بصيغة دولية | **غير موجودين في `.env.example`**. يظهران على المحتوى المنشور باسم INSIDE، و`null` إن لم يُضبطا |
| `LOG_LEVEL` | `warning` | |
| `MAIL_MAILER` و `MAIL_*` | `smtp` وبيانات الحساب، و`MAIL_FROM_ADDRESS` حقيقي | القيمة الافتراضية `log` لا ترسل شيئاً |
| `SESSION_SECURE_COOKIE` | `true` | |

### 2.2 يُضبط حين يتوفر

| المتغير | متى |
| --- | --- |
| `INSIDE_LAUNCH_AT` | حين يُعتمد تاريخ الإطلاق (BR-14: التجارب قبله تبدأ يوم الإطلاق). يُترك فارغاً حتى ذلك |
| `SMS_DRIVER=http` و `SMS_HTTP_*` | حين تصل وثيقة API الموقعة من المشغّل. حتى ذلك يُرفض إرسال رمز الدخول ولا يُدّعى إرساله |
| `PUSH_DRIVER=fcm` و `FCM_PROJECT_ID` و `FCM_CREDENTIALS` | حين يتوفر حساب خدمة Firebase |
| `PAYMENT_SHAM_CASH_DRIVER` و `PAYMENT_PAYMERA_ENABLED`/`_DRIVER` و `PAYMENT_RETURN_URL` | حين يُكتب مشغّل البوابة من وثيقتها الرسمية. حتى ذلك يعيد فتح الدفع 503 ولا يُسجَّل شيء |
| `INSIDE_SEED_*` | لإنشاء أول مدير وفريق عند البذر (§4). احذف كلمات المرور من الملف بعد التشغيل الأول |

### 2.3 الذاكرة المؤقتة والطوابير والجلسات

القيم الافتراضية `database` تعمل في الإنتاج على خادم واحد. Redis مفضّل عند الحمل أو تعدد الخوادم:

```
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
REDIS_HOST=...
REDIS_PASSWORD=...
```

`predis` مثبت مع المشروع، فلا يلزم امتداد `phpredis`. تحقق من الاتصال بـ `php artisan tinker --execute 'Cache::put("x",1,5); echo Cache::get("x");'` قبل التبديل.

### 2.4 الملفات

الصور والوثائق تُحفظ على قرص الخادم: الخاصة في `storage/app/private` والعامة في `storage/app/public`. **كل ملف يُخدم عبر التطبيق نفسه مع فحص الصلاحية**، فلا يلزم `php artisan storage:link` ولا يجوز كشف هذه المجلدات للويب مباشرة. ضع `storage/` على قرص دائم مشمول بالنسخ الاحتياطي.

**S3 لاحقاً:** الكود جاهز له؛ لا يقرأ أي مسار ملف محلي، ومعالجة الصور تعمل على المحتوى نفسه. المطلوب: تثبيت الحزمة `league/flysystem-aws-s3-v3` (إضافة تبعية تحتاج موافقة)، وتحويل القرصين `local` و `public` في `config/filesystems.php` إلى المشغّل `s3` على حاويتين خاصتين، ونقل الملفات الحالية إليهما. القرار وتفاصيل الحاوية مفتوحان في GAP-008.

---

## 3. قاعدة البيانات

```sql
CREATE DATABASE inside CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**مشغّلات سجل التدقيق.** الترحيل الأول يحمي `audit_logs` و `sensitive_access_logs` بمشغّلات تمنع التعديل والحذف. MySQL 8 يُفعّل السجل الثنائي افتراضياً، ومعه لا يستطيع حساب بلا صلاحية `SUPER` إنشاء مشغّل إلا إذا ضُبط:

```sql
SET PERSIST log_bin_trust_function_creators = 1;
```

أو شغّل الترحيلات بحساب يملك الصلاحية. الأمر نفسه مطلوب عند استعادة نسخة احتياطية تحتوي المشغّلات.

**فصل الحسابات (موصى به، SECURITY.md و AUTHENTICATION_SETTINGS.md):** حساب للترحيلات يملك `CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER`، وحساب للتشغيل اليومي يملك `SELECT, INSERT, UPDATE, DELETE` فقط. يبقى سجل التدقيق محمياً بالمشغّلات حتى من حساب التشغيل.

---

## 4. التثبيت لأول مرة

```bash
git clone <repo> /var/www/inside-backend && cd /var/www/inside-backend
composer install --no-dev --optimize-autoloader --no-interaction
cp .env.example .env            # ثم عدّل القيم وفق §2
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force     # البيانات المرجعية + الأدوار + حسابات INSIDE_SEED_* إن ضُبطت
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache
```

البذور كلها آمنة لإعادة التشغيل ولا تنشئ بيانات تجريبية: الأدوار والصلاحيات، المحافظات والمناطق، أنواع العقار وأغراضه وخصائصه، أنواع الخدمات، متطلبات وثائق القدرات، ونص تنبيه الاستثمار.

**أول مدير:** إما عبر `INSIDE_SEED_ADMIN_EMAIL` و `INSIDE_SEED_ADMIN_PASSWORD` قبل `db:seed` (ثم احذف كلمة المرور من `.env`)، أو تفاعلياً:

```bash
php artisan inside:staff:create-admin
```

الأمر يرفض التشغيل غير التفاعلي. عند أول دخول يُطلب من المدير تفعيل المصادقة الثنائية (TOTP).

---

## 5. خادم الويب والعمليات الخلفية

### nginx

```nginx
server {
    listen 443 ssl http2;
    server_name api.example;
    root /var/www/inside-backend/public;
    index index.php;

    # أكبر طلب حالياً: تحديث إنجاز مشروع (D3) بعشر صور حتى 8 MB لكل منها.
    client_max_body_size 100m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

في `php.ini`: `upload_max_filesize = 12M` (أكبر ملف منفرد 10 MB) و `post_max_size = 100M`.

### عامل الطوابير (supervisor)

يحمل حالياً إرسال الإشعارات الفورية. شغّله دائماً حتى لا تتراكم المهام عند تفعيل المزوّد.

```ini
[program:inside-worker]
command=php /var/www/inside-backend/artisan queue:work --sleep=3 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=600
redirect_stderr=true
stdout_logfile=/var/www/inside-backend/storage/logs/worker.log
```

المهمة نفسها تحدد ثلاث محاولات بفواصل 30 ثانية ثم دقيقتين ثم عشر دقائق. المهام الفاشلة نهائياً تظهر في `php artisan queue:failed`.

### المجدول (cron)

```cron
* * * * * www-data cd /var/www/inside-backend && php artisan schedule:run >> /dev/null 2>&1
```

ما يشغّله (توقيت التطبيق UTC، ودمشق UTC+3):

| الأمر | التوقيت (UTC) | العمل |
| --- | --- | --- |
| `notifications:dispatch-campaigns` | كل دقيقة | إرسال الحملات المجدولة |
| `identity:process-deletions` | كل 5 دقائق | تنفيذ طلبات حذف الحسابات المستحقة |
| `listings:run-lifecycle` | كل 15 دقيقة | دورة الإتاحة والانتهاء والتمييز |
| `subscriptions:process-lifecycle` | كل ساعة | بدء وانتهاء الاشتراكات وتذكيرات 7 أيام ويوم |
| `property-requests:ask-continuation` | 08:00 | سؤال الباحثين عن الطلبات الخاملة |
| `property-requests:refresh-matches` | 16:30 | تحديث المطابقات |
| `property-requests:send-match-digests` | 17:00 | ملخص المطابقات اليومي |
| `sanctum:prune-expired` | يومياً 00:00 | حذف رموز الدخول المنتهية |

القائمة الحالية دائماً: `php artisan schedule:list`.

---

## 6. رفع نسخة جديدة

```bash
cd /var/www/inside-backend
php artisan down --retry=60
git pull
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan db:seed --class="Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder" --force
php artisan optimize
php artisan queue:restart
php artisan up
```

- **الصلاحيات في كل رفع:** سطر `db:seed` أعلاه يُنشئ الصلاحيات الجديدة ويمنحها لأدوارها الافتراضية. لا يلغي تعديلاً أجراه المدير على دور مدمج من اللوحة: الدور المعدّل يحتفظ بصلاحياته ويضاف إليه فقط ما استجد في هذه النسخة. الدور الذي لم يُعدَّل يعود إلى الافتراضي. كل تغيير يُسجَّل في التدقيق بالحدث `role.permissions_seeded`.
- لا تشغّل `php artisan db:seed --force` الكامل عند كل رفع. بذور الكتالوج تعيد الأسماء والترتيب التي عدّلها المدير، وبذرة الخدمات تعيد إنشاء نوع خدمة حذفه المدير. الكامل للتثبيت الأول فقط (§4).
- لا ترفع نسخة لم تنجح في CI (التنسيق، التحليل الساكن، الاختبارات على SQLite وعلى MySQL 8.4).
- **التراجع:** خذ نسخة احتياطية من قاعدة البيانات قبل `migrate`. إن فشلت نسخة، أعد الكود السابق واستعد النسخة الاحتياطية. `migrate:rollback` مختبر في CI، لكنه يحذف أعمدة وجداول ببياناتها، فلا تعتمد عليه في الإنتاج بعد دخول بيانات حقيقية.
- لا تشغّل `migrate:fresh` أو `db:wipe` على قاعدة الإنتاج أبداً.

---

## 7. النسخ الاحتياطي والاستعادة

NFR-REL-01 يتطلب نسخاً يومياً لقاعدة البيانات والصور مع اختبار استعادة دوري.

```bash
# قاعدة البيانات، مع المشغّلات (افتراضية في mysqldump)
mysqldump --single-transaction --routines --triggers inside | gzip > /backups/inside-$(date +%F).sql.gz
# الملفات
tar -czf /backups/inside-storage-$(date +%F).tar.gz -C /var/www/inside-backend storage/app
```

احفظ النسخ خارج الخادم، واحتفظ بها مدة لا تقل عن مدة الاحتفاظ بسجل التدقيق (سنة على الأقل، NFR-SEC-06). احفظ `APP_KEY` بأمان منفصل: دونه لا يُقرأ رقم السجل التجاري المشفّر من أي نسخة.

**تمرين الاستعادة (شهرياً على خادم منفصل):** أنشئ قاعدة فارغة، اضبط `log_bin_trust_function_creators` (§3)، استورد الملف، فك ملفات `storage/app`، ضع `.env` بنفس `APP_KEY`، ثم تحقق من `/api/v1/health/ready` ومن فتح وثيقة مكتب من لوحة التحكم.

---

## 8. المراقبة

| الفحص | المسار | المعنى |
| --- | --- | --- |
| حياة التطبيق | `GET /api/v1/health` | التطبيق يستجيب فقط |
| الجاهزية | `GET /api/v1/health/ready` | يفحص قاعدة البيانات والذاكرة المؤقتة وقابلية الكتابة على قرصي الملفات. يعيد 503 `NOT_READY` مع اسم الفحص الفاشل. اربطه بالموازن والتنبيهات |

- السجلات بصيغة JSON في `storage/logs` وتحمل `request_id` نفسه الذي يعود في ترويسة `X-Request-ID`. يُفضّل `LOG_STACK=daily` لتدويرها.
- راقب `php artisan queue:failed` وحجم الطابور (`php artisan queue:monitor database:default --max=100`).
- لا أحد من الفحصين يثبت هدف الأداء أو الإتاحة (NFR-PERF-02، NFR-REL-02)؛ يلزم قياسهما تحت حمل متفق عليه (GAP-015).

---

## 9. بوابات المراحل

| المتغير | ما يفتحه | متى |
| --- | --- | --- |
| `INSIDE_FEATURE_SOCIAL_PUBLICATION` | النشر على حسابات INSIDE | مع D2 |
| `INSIDE_FEATURE_SUBSCRIPTION_CHANGES` | ترقية وتخفيض الباقة | مع D2 |
| `INSIDE_FEATURE_PAYMENTS` | الدفع الإلكتروني والإيصالات وحركات الحسابات (`PAYMENT_*` في `.env.example`) | مع D2، بعد كتابة مشغّل بوابة حقيقي |
| `INSIDE_FEATURE_PAID_PROMOTIONS` | شراء المكتب ظهوراً مروّجاً في الرئيسية وأعلى البحث (FR-OFC-09) | مع D3، ولا يعمل إلا مع فتح `INSIDE_FEATURE_PAYMENTS` أيضاً |
| `INSIDE_FEATURE_INVESTMENTS` | المشاريع والفرص الاستثمارية | مع D3 |

القيمة الافتراضية `false` لكلها: المسارات مسجلة وتعيد 404. بعد تغيير أي بوابة: `php artisan optimize`. أقسام البوابات المغلقة تختفي من قائمة لوحة التحكم تلقائياً.

---

## 10. قائمة تحقق قبل الإطلاق

- [ ] `APP_ENV=production` و `APP_DEBUG=false`، و `APP_KEY` و `IDENTITY_OTP_SECRET` مولّدان ومحفوظان بأمان.
- [ ] نسخ وروابط سياسة الخصوصية والشروط مضبوطة بروابط `https`. جرّب تسجيل عميل جديد.
- [ ] `CORS_ALLOWED_ORIGINS` و `INSIDE_DASHBOARD_URL` على نطاق لوحة التحكم الفعلي.
- [ ] `TRUSTED_PROXIES` مضبوط إن كان أمام الـ API وكيل أو موازن.
- [ ] `INSIDE_SHARE_BASE_URL` و `INSIDE_CONTACT_PHONE` و `INSIDE_CONTACT_WHATSAPP` مضبوطة.
- [ ] SMTP يعمل: أرسل دعوة موظف تجريبية.
- [ ] الترحيلات نجحت، والمشغّلات موجودة: `SHOW TRIGGERS LIKE 'audit_logs';` يعيد مشغّلين.
- [ ] عامل الطوابير يعمل تحت supervisor، وسطر cron مضاف، و `php artisan schedule:list` يعرض المهام.
- [ ] `GET /api/v1/health/ready` يعيد `ready` عبر HTTPS ومن خلف الموازن.
- [ ] نسخة احتياطية أولى أُخذت، وتمرين استعادة نجح.
- [ ] بوابات D2 و D3 مغلقة.
- [ ] المدير الأول دخل وفعّل المصادقة الثنائية، وحُذفت كلمات مرور `INSIDE_SEED_*` من `.env`.

## ما يتوقف على جهات خارجية

| البند | الحالة في الكود | المطلوب |
| --- | --- | --- |
| رسائل رمز الدخول (SMS) | محوّل HTTP جاهز | وثيقة API موقعة من المشغّل واسم مرسل (GAP-008) |
| الإشعارات الفورية | محوّل FCM HTTP v1 جاهز؛ يبقى `unavailable` حتى تُضبط المفاتيح | حساب خدمة Firebase (`FCM_PROJECT_ID`، `FCM_CREDENTIALS`) |
| الدفع الإلكتروني (D2) | مبني خلف البوابة المغلقة `INSIDE_FEATURE_PAYMENTS`: الدفع والإيصالات وحركات الحسابات والمطابقة. كل وسيلة بالمشغّل `unavailable` (فتح الدفع يعيد 503) | وثيقة شام كاش/Paymera وحساب تجريبي لكتابة المشغّل، واعتماد قواعد التسعير (GAP-011، GAP-012) |
| التخزين على S3 | الكود جاهز، والحزمة غير مثبتة (§2.4) | موافقة على الحزمة، وحاوية وصلاحيات (GAP-008) |
