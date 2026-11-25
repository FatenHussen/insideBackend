# تشغيل INSIDE Backend

الحالة الحالية: Foundation؛ Identity هيكل مسجل فقط. لا تعاد تهيئة Laravel أو قاعدة البيانات.

## البيئة المتحقق منها

Windows / PowerShell، PHP 8.3.31 عبر `C:\xampp\php\php.exe`، Composer 2.10.1، Laravel 13.44.1. إضافات `pdo_sqlite`, `pdo_mysql`, `openssl`, `fileinfo`, `mbstring`, `intl`, `gd`, `zip`, `bcmath` موجودة. راجع `composer check-platform-reqs` للمتطلبات الفعلية.

SQLite الحالية تحتوي فقط migrations الافتراضية للمستخدمين والجلسات والكاش والمهام. لم تُنشأ أو تُشغّل migrations جديدة ضمن Foundation. XAMPP يتضمن MariaDB 10.4.32؛ ليست بديلاً عن اختبارات MySQL 8.4 LTS المستهدفة. المنفذ المحلي `127.0.0.1:6379` لم يقبل الاتصال وقت الفحص؛ Redis ليس شرطاً للتشغيل الحالي.

## التشغيل في النسخة الحالية

```powershell
Set-Location 'C:\Users\FATEN\Desktop\inside\inside-backend'
composer install --no-interaction
php artisan serve --host=127.0.0.1 --port=8000
```

لا تغيّر `.env` أو `APP_KEY` القائمة. في نافذة أخرى:

أصبح `composer dev` اختصاراً لخادم Backend فقط. `composer setup` يثبت الاعتمادات وينسخ `.env.example` عند غياب `.env` ويعرض البيئة والموديولات؛ لا يولّد مفتاحاً جديداً ولا ينفّذ migrations أو بناء frontend. توليد المفتاح للنسخة الجديدة فقط كما في القسم التالي.

```powershell
Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/health'
```

استجابة 200:

```json
{
  "success": true,
  "data": {"status": "ok", "service": "inside-backend", "api_version": "v1"},
  "meta": {"request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441"}
}
```

قيمة request_id مثال UUID؛ تولّد لكل طلب أو تستعمل القيمة الصحيحة الواردة في `X-Request-ID`. المسار فحص liveness لا يختبر DB/Redis/queues/storage، ولا يثبت الجاهزية للإنتاج.

## إعداد نسخة جديدة فقط

```powershell
if (-not (Test-Path -LiteralPath '.env')) {
    Copy-Item -LiteralPath '.env.example' -Destination '.env'
    php artisan key:generate --no-interaction
}
```

التشغيل الافتراضي يستخدم SQLite وdatabase cache/queue/session دون Redis. فحص الصحة لا يحتاج أيّاً منها. قبل تشغيل أي مسار مستقبلي يعتمد قاعدة البيانات، أنشئ ملف SQLite عند غيابه وراجع migrations أولاً. لا تستخدم `migrate:fresh`, `db:wipe` أو seeders إنتاجية دون مراجعة النطاق. لا توجد migrations أعمال في هذه المرحلة.

## اتصال React Dashboard

المسموح افتراضياً `http://localhost:5173` و`http://127.0.0.1:5173`. اضبط `.env` لتطابق منفذ واجهتك بدقة، مثلاً:

```dotenv
CORS_ALLOWED_ORIGINS=http://localhost:3000,http://127.0.0.1:3000
```

ثم `php artisan config:clear --no-interaction`. لا تستخدم wildcard مع credentials. طلب بسيط من React:

```javascript
const response = await fetch('http://127.0.0.1:8000/api/v1/health', {
  headers: { Accept: 'application/json' },
});
const result = await response.json();
if (!response.ok || !result.success) throw new Error('Backend unavailable');
```

لا يحتاج health تسجيل دخول أو cookies. إعداد CORS الداعم للـcredentials يمهد لجلسة الموظف مستقبلاً؛ لا توجد حالياً admin login أو MFA endpoints. لا ترسل Mobile bearer token إلى Admin API. قبل تنفيذ Identity، يضاف guard الموظف وجلسة CSRF/MFA مع اختبارات العزل.

## الجودة والموديولات

```powershell
composer validate --strict
composer check-platform-reqs
composer test
composer analyse
composer format
php artisan module:list
php artisan route:list --path=api -v
```

`composer check` يجمع التحقق من Composer والاختبارات والتحليل. التحليل Larastan/PHPStan مستوى 6 يشمل app وModules وbootstrap/routes. PHPUnit يكتشف أيضاً `Modules/*/tests` ويستعمل SQLite in-memory وarray cache/session وsync queues. لا تشغّل اختبارات معاملات/تزامن مستقبلية على قاعدة تطوير أو إنتاج؛ استخدم قاعدة MySQL 8.4 منفصلة مع بيانات اختبار وصلاحيات محدودة.

لإنشاء الموديول التالي بعد نقطة المراجعة وفي ترتيب التبعيات الموثق:

```powershell
php artisan module:make AccessControl --no-interaction
composer dump-autoload --no-interaction
```

لا تنفّذ المثال الآن لإتمام هيكل نظري. راجع `config/inside.php` وسجل المرحلة والحالة بعد التنفيذ الحقيقي. Nwidart يستخدم module.json/provider واكتشاف migrations؛ composer-merge-plugin يدمج PSR-4 لكل module، دون root mapping عام. مولد المشروع ينتج PHP backend فقط ولا يولّد نماذج أو جداول أو endpoints CRUD افتراضية.

## Redis والتخزين والـqueues لاحقاً

Predis مثبت؛ امتداد PhpRedis غير موجود في PHP المفحوصة. لا يكفي تثبيت العميل لإثبات وجود Redis server. عندما تتوفر الخدمة، اضبط `REDIS_CLIENT=predis` في `.env` القائمة إن كانت لا تزال تحدد phpredis، واختبر الاتصال قبل تغيير `CACHE_STORE` أو `QUEUE_CONNECTION`. احتفظ بوظائف DB transactions عند استخدام locks. لا توجد jobs أعمال أو scheduler workflows في Foundation.

عند إضافة jobs، اضبط retries/backoff/timeouts وfailed job monitoring ثم شغّل worker و`php artisan schedule:work` محلياً؛ سياسة الإنتاج تحدد قبل النشر. لا توجد أعمال وهمية مجدولة حالياً.

التخزين المحلي الافتراضي خاص في `storage/app/private`. إعداد S3 القياسي قائم لكن adapter/credentials/bucket وسياسة authorized URLs تؤجل إلى مرحلة الوسائط/Organizations. إعداد `s3` لا يعني أن التكامل جاهز. لا تنشئ رابطاً عاماً لوثائق التوثيق.

## TLS وComposer والسجلات

لم يُعطّل SSL أو تدقيق ثغرات Composer. مشكلة صلاحيات cache الافتراضية عولجت بتوجيه `cache-dir` إلى `storage/framework/cache/composer` داخل المشروع. إذا فشل DNS مستقبلاً، أصلح الشبكة/DNS أو أعد المحاولة؛ لا تستخدم `disable-tls`, `secure-http=false` أو تجاهل platform requirements.

السجلات single/daily/stderr تستخدم JSON مع `request_id` عبر Laravel Context. هذه سجلات تقنية وليست audit append-only. لا تضف كلمات مرور أو OTP أو secrets أو bearer tokens أو وثائق/أرقام خاصة إلى الرسائل أو context. خدمة Audit وسياسات الاحتفاظ ستبنى في المرحلة التالية.

قبل الإنتاج: `APP_DEBUG=false`، `SESSION_SECURE_COOKIE=true`، TLS، origins محددة، الأسرار خارج المستودع، إعداد MySQL 8.4 وRedis والنسخ الاحتياطي والمراقبة وتجربة الاستعادة. هذه متطلبات تهيئة لاحقة وليست ادعاء تنفيذ أو نشر.

لا يوجد `.git` في مجلد المشروع المفحوص؛ لذلك لا تعمل أوامر Git أو Pint `--dirty` هنا. استخدم `composer format`؛ لم ينشأ repo أو push تلقائياً.
