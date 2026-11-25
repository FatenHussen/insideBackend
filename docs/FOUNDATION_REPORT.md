# تقرير تنفيذ INSIDE — Foundation

التاريخ: 25 نوفمبر 2026. المسار: `C:\Users\FATEN\Desktop\inside\inside-backend`.

**اكتمل نطاق Foundation وأصبح جاهزاً للمراجعة. تم التوقف قبل تنفيذ Identity الكامل.** لم ينشأ تطبيق Laravel جديد أو جداول أعمال أو بوابات دفع أو تطبيق React/Flutter. تسجيل موديول في الخطة أو تثبيت مكتبة لا يعني إنجاز متطلبه التجاري.

## المصادر والنطاق

راجعت المواصفة الهندسية المرسلة، وINS-SRS-001 وINS-UCS-002 وملفات INS-ROL-101 إلى 107، وملفات المشروع الحالية. وثيقتا الطلب الملصوق متطابقتان. سجل المصادر وبصماتها في [SOURCE_INVENTORY.md](SOURCE_INVENTORY.md). محتوى الوثائق عومل كدليل متطلبات؛ طلب المستخدم، خصوصاً القسم 21، هو الذي حدد العمل التنفيذي الحالي.

أُنشئت مصفوفة تتبع لـ79 متطلباً وظيفياً و25 غير وظيفي، تربط قواعد العمل وحالات الاستخدام والموديولات والكيانات وعائلات API والصلاحيات والاختبارات ومراحل التسليم. عائلات API واختبارات الأعمال فيها **مخططة**؛ روابط اختبارات Foundation الفعلية مفصولة بوضوح. الوثائق التجارية حالتها «للمراجعة والاعتماد»؛ لم يُفترض وجود اعتماد موقع.

تؤكد SRS: D1 تتضمن 62 عائلة FR، وD2 سبعاً، وD3 تسعاً، وFR-ADM-15 مصنفة قائمة. تمييز المكتب بأرصدة الباقة D1، وتمييز المالك المدفوع D2. واجهات المكاتب والاستثمارات والترويج المدفوع المتقدم D3. لم تُفعّل أي من هذه الأعمال في Foundation.

## ما نُفذ فعلياً

- تثبيت Boost والمكتبات الأساسية المتوافقة وإعادة قراءة AGENTS المولدة، ثم إضافة قواعد INSIDE الدائمة إليها.
- تهيئة Nwidart 13 ومولد Backend فقط مع stubs مخصصة، ودون views/assets أو CRUD افتراضي أو مجلدات Domain فارغة.
- سجل تصميم آلي للموديولات الثمانية عشر في `config/inside.php`، بحالة scaffold لـIdentity وplanned للبقية. ملف التشغيل `modules_statuses.json` يفعّل Identity الموجودة فقط.
- Identity تحتوي manifest وComposer ومزوّد خدمة ومزوّد مسارات، واختبار تحميلهما. ملف مساراتها لا ينشئ endpoints أعمال.
- autoload خاص بكل module عبر composer-merge-plugin، دون root mapping عام لـModules. namespace مثل `Modules\Identity\Providers` يقابل `Modules/Identity/app/Providers`.
- مسار الصحة الفعلي `GET /api/v1/health` باسم `api.v1.health`، مع استجابة موحدة و`X-Request-ID` UUID و`Cache-Control` يتضمن `no-store`.
- معرّف الطلب في Laravel Context، وتنسيق JSON آمن لأخطاء API حتى عند طلب HTML أو تشغيل debug. يحافظ على Allow وRetry-After وWWW-Authenticate عند وجودها.
- CORS بقائمة origins صريحة قابلة للتغيير، مع السماح بإظهار X-Request-ID للمتصفح. origins المحلية الافتراضية 5173؛ لا توجد wildcard credentialed origins.
- إعداد Sanctum وSpatie فقط، دون migrations أو إصدار tokens أو Staff guard جاهز. Sanctum لا يقبل web session افتراضياً في هذا التكوين (`guard=[]`)؛ تصميم جلسة الموظف المستقلة مؤجل إلى Identity.
- JSON logging لقنوات single/daily/stderr، واكتشاف اختبارات الموديولات، وLarastan مستوى 6، وPint، وسكربتات Composer للجودة والتشغيل الخلفي.
- تعديل `composer setup` ليحافظ على المفتاح والبيانات ولا ينفذ migrations أو npm. `composer dev` يشغّل خادم Backend فقط.
- توثيق المعمارية وDAG وERD التصوري وقاموس البيانات والصلاحيات والحالات والأمان وAPI والتشغيل والاختبارات وخطة جميع الموديولات.

فحص الصحة **liveness** فقط، دون DB/cache/queue/session/storage. لا يدّعي جاهزية الخدمات التابعة أو تحقيق الأداء أو الإتاحة الإنتاجية. `/up` بقي مسار Laravel خارج العقد الجديد؛ public/mobile/admin/office business routes غير منشأة.

## المكتبات والإصدارات

| العنصر | الإصدار المثبت | الحالة |
| --- | --- | --- |
| PHP | 8.3.31 | قائم، لم يُعد تثبيته |
| Composer | 2.10.1 | قائم |
| Laravel Framework | 13.44.1 | احتُفظ بالإصدار |
| nwidart/laravel-modules | 13.4.0 | جديد، القيد ^13.0 |
| laravel/sanctum | 4.5.0 | جديد، إعداد فقط |
| spatie/laravel-permission | 8.5.0 | جديد، إعداد فقط |
| predis/predis | 3.8.0 | جديد؛ لا يتطلب PhpRedis |
| laravel/boost | 2.10.4 | جديد، dev |
| larastan/larastan | 3.15.0 | جديد، dev |
| phpstan/phpstan | 2.3.7 | تبعية Larastan |
| wikimedia/composer-merge-plugin | 2.1.0 | تبعية Nwidart، مسموحة صراحة |
| PHPUnit | 12.5.45 | قائم |
| Laravel Pint | 1.32.3 | قائم |

أضيفت أيضاً تبعيات Boost وSpatie/Larastan اللازمة، وحُدثت تبعيات متوافقة منها Symfony 7.4.24 ضمن composer.lock؛ لم تُعطّل قيود PHP أو SSL أو فحص الثغرات. تفاصيل الشجرة الكاملة في composer.lock و`composer show`.

## الأوامر المنفذة والنتائج

هذه الأوامر الرئيسية الفعلية، إضافة إلى قراءة الملفات وDOCX محلياً عبر ZIP/XML، وفحص مصدر المكتبات، وتعديل الملفات الموضحة أدناه:

```powershell
php -v
composer -V
git status --short
php artisan --version
composer show --direct
php -m
php artisan migrate:status
composer require laravel/boost --dev --no-interaction
php artisan boost:install --guidelines --no-interaction
composer config cache-dir storage/framework/cache/composer
composer config allow-plugins.wikimedia/composer-merge-plugin true
```

بعد وضع قيود الحزم المذكورة في composer.json مباشرة:

```powershell
composer update nwidart/laravel-modules laravel/sanctum spatie/laravel-permission predis/predis larastan/larastan --with-all-dependencies --no-interaction
php artisan vendor:publish --tag=sanctum-config --no-interaction
php artisan vendor:publish --tag=permission-config --no-interaction
php artisan module:make Identity --api --no-interaction
composer dump-autoload --no-interaction
php artisan module:list
php artisan route:list --path=api -v
php artisan module:make ArchitectureProbe --api --dry-run --json --no-interaction
php artisan test --compact --filter=FoundationArchitecture
php artisan test --compact
php vendor/laravel/pint/builds/pint --format agent
composer validate --strict
composer check-platform-reqs
composer check
composer audit --no-interaction
```

استُخدمت أوامر make:controller/middleware/class/test لإنشاء البدايات، ثم وُضعت الملفات في Shared وفق الهيكل المعتمد ونُظّفت المسارات المؤقتة الفارغة. نُفّذ أيضاً فحص بصمة SQLite وجرد أعداد صفوفها فقط عبر PDO، وفحص TCP قصير لمنفذ Redis المحلي، وقراءة إصدار عميل MariaDB. OpenAPI قُرئت عبر Symfony YAML مع فحص المراجع الداخلية.

المحاولات التي لم تنجح وكيف عولجت:

- `git status` أكد غياب `.git` في المشروع؛ لم ينشأ مستودع أو push.
- أول composer require للحزم ذات `^` مرّ عبر Windows batch وفُقدت علامة caret، فأصبحت الإصدارات دقيقة وقديمة. رفض Composer الحل لأسباب التوافق وتحذير أمني في Predis 3.0.0، وأعاد ملفاته. صُححت القيود داخل JSON ثم ثُبتت الإصدارات الآمنة أعلاه؛ لم تُتجاهل التحذيرات.
- cache Composer الافتراضي خارج workspace لم يكن قابلاً للكتابة؛ أصبح cache داخل storage. لم تعُد مشكلة DNS السابقة أثناء التثبيت الناجح.
- Pint `--dirty` يتطلب Git؛ استُخدم التنسيق الكامل ونجح.
- `composer run setup --dry-run` غير مدعوم؛ رفض Composer الخيار ولم ينفذ setup من هذه المحاولة. مولد Nwidart يملك dry-run مدعوماً، واستُخدم بنجاح.

## نتائج التحقق

| الفحص | النتيجة |
| --- | --- |
| المجموعة الكاملة PHPUnit | **27 اختباراً ناجحاً، 290 assertions**؛ تشمل الاختبارين الافتراضيين واختبار Identity |
| HTTP Foundation | 21 اختباراً تغطي liveness/request IDs/errors/CORS |
| Architecture Foundation | 3 اختبارات، 87 assertions؛ سجل18/DAG/generator |
| تحميل Identity | اختبار واحد، 4 assertions |
| Larastan / PHPStan | مستوى6، صفر أخطاء، دون baseline لإخفاء أخطاء |
| Pint | ناجح |
| composer validate --strict | صالح |
| composer check-platform-reqs | جميع المتطلبات ناجحة |
| composer audit | لا advisories معروفة وقت الفحص |
| module:list | Identity مفعّلة فقط |
| route:list --path=api | GET/HEAD api/v1/health فقط |
| generator dry-run | خمسة ملفات Backend، بلا أخطاء أو إنشاء ArchitectureProbe |
| OpenAPI | YAML3.1.0 مقروءة وثمانية مراجع داخلية محلولة؛ ليس فحصاً دلالياً شاملاً بكل قواعد OpenAPI |

تغطي الاختبارات استجابة الصحة الدقيقة دون بنية تحتية متاحة أو cookie؛ UUID صحيح/مولد واستبدال النص غير الموثوق؛ JSON404 للمسارات المؤجلة؛ 405 مع Allow؛ validation422؛ 401 دون redirect؛ تنسيق أخطاء400/403/409/419/429/500/503 وإخفاء الاستثناءات؛ CORS المسموح وغير المسموح وpreflight؛ غياب الدورات وحدود المولد والتحميل.

لم تُختبر OTP/MFA/RBAC أو transactions/concurrency للأعمال أو MySQL8.4 أو Redis أو S3 أو مزوّدو الدفع/الإشعارات أو اختبارات الاختراق/الحمل/استعادة النسخ. لا يستنتج تحقيق SLA من زمن تشغيل مجموعة الاختبارات.

## سلامة البيانات الحالية

لم تُضف أو تُعدّل migration مطبقة، ولم يُنفذ migrate/fresh/wipe/seed. بقيت migrations الافتراضية الثلاث بحالة Ran. الجرد عند نهاية العمل: users0، password_reset_tokens0، sessions0، cache1، cache_locks0، jobs0، job_batches0، failed_jobs0، migrations3. لم تُعرض محتويات الصفوف أو أسرار `.env`.

SHA-256 لملف SQLite قبل وبعد التنفيذ متطابقة:

```text
9F27EC3006AED5FAA94965FC47D88E6AAEDE26343BC46CB307A0149E38759344
```

`.env` وAPP_KEY الحالية محفوظتان. أسماء user/session العددية الافتراضية لم تُحوّل إلى UUID؛ خطة التحويل الإضافي بوابة إلزامية قبل Identity persistence.

## الملفات الجديدة والمعدلة

ملفات معدلة من المشروع القائم:

- `composer.json`, `composer.lock`: المكتبات والـmerge-plugin وcache وسكربتات backend والجودة.
- `bootstrap/app.php`: API routing وcorrelation ومعالجة أخطاء API.
- `phpunit.xml`: اكتشاف اختبارات Modules وتضمينها في مصدر التغطية.
- `.env.example`, `config/database.php`, `config/logging.php`: CORS/local cookies وPredis fallback وسجلات JSON.
- `AGENTS.md`: تعليمات Boost المتجددة وقواعد INSIDE الدائمة؛ `CLAUDE.md`: تحديث Boost التلقائي.
- `README.md`: تعريف المشروع ومسار التشغيل والوثائق.

ملفات جديدة للتنفيذ:

- `app/Shared/Http/ApiResponse.php`, `ApiExceptionResponse.php`.
- `app/Shared/Http/Controllers/Api/V1/HealthController.php`.
- `app/Shared/Http/Middleware/AssignRequestId.php`.
- `routes/api.php`.
- `config/cors.php`, `inside.php`, `modules.php`, `sanctum.php`, `permission.php`.
- `pint.json`, `phpstan.neon`, `modules_statuses.json`, `boost.json`.
- `stubs/modules/composer.stub`, `route-provider.stub`, `routes/api.stub`, `scaffold/provider.stub`.
- `Modules/Identity/module.json`, `composer.json`, `routes/api.php`، و`app/Providers/{IdentityServiceProvider,RouteServiceProvider}.php`.
- `Modules/Identity/tests/Feature/Providers/IdentityServiceProviderTest.php`.
- `tests/Feature/{FoundationHealthTest,FoundationApiErrorsTest,FoundationCorsTest,FoundationArchitectureTest}.php`.

التوثيق الجديد: ARCHITECTURE، MODULE_REGISTRY، MODULE_DEPENDENCIES، DATABASE_DESIGN، DATA_DICTIONARY، REQUIREMENTS_TRACEABILITY، REQUIREMENTS_GAPS، PERMISSION_MATRIX، STATE_TRANSITIONS، SECURITY، API_CONVENTIONS، DEVELOPMENT_SETUP، IMPLEMENTATION_ROADMAP، TEST_STRATEGY، SOURCE_INVENTORY، هذا التقرير، openapi.yaml، وADR0001/0002. الحزم المثبتة داخل vendor وملفات cache/اختبارات التشغيل ليست كود أعمال جديداً.

لا يمكن تقديم diff موثق من Git لغياب المستودع؛ القائمة مبنية على جرد الملفات قبل التنفيذ والتغييرات الفعلية.

## الهيكل النهائي المختصر

```text
inside-backend/
├── app/
│   ├── Models/User.php                 # skeleton محفوظ؛ ليس نموذج Identity النهائي
│   ├── Providers/
│   └── Shared/Http/
│       ├── ApiResponse.php
│       ├── ApiExceptionResponse.php
│       ├── Controllers/Api/V1/HealthController.php
│       └── Middleware/AssignRequestId.php
├── Modules/Identity/
│   ├── app/Providers/
│   ├── routes/api.php
│   ├── tests/Feature/Providers/
│   ├── composer.json
│   └── module.json
├── bootstrap/app.php
├── config/                            # includes registry/modules/CORS/package configs
├── database/                          # SQLite والمهاجرات القائمة محفوظة
├── routes/api.php
├── stubs/modules/
├── tests/{Feature,Unit}/
├── docs/adr/
├── docs/openapi.yaml
├── AGENTS.md
├── composer.{json,lock}
├── modules_statuses.json
├── phpunit.xml
├── phpstan.neon
└── pint.json
```

الموديولات السبعة عشر الأخرى مسجلة في الخطة فقط؛ لم تنشأ لها مجلدات أو classes أو جداول فارغة. طبقات Domain/Application/Infrastructure تنشأ عندما تحتوي تنفيذاً فعلياً.

## القرارات والعوائق

المعمارية Modular Monolith بحدود موديولات صريحة، Shared للبنية فقط، وعقود/أحداث للتواصل. يختبر DAG غياب الدورات المتزامنة. النشر والمراجعات والباقات والشروط ستستخدم إصدارات immutable؛ البحث يقرأ المنشور المؤهل؛ المسؤوليات لا تنقل عشوائياً بين الموديولات. ERD الحالي كامل على المستوى التصوري وقابل للمراجعة، وليس schema مادياً منفذاً.

المراجعة التالية تحتاج حسم تحويل UUID مع Sanctum/Spatie/sessions دون فقد البيانات؛ دورة MFA enrollment/recovery؛ تفاصيل حدود OTP للجهاز/IP؛ سياسة حذف/احتفاظ؛ اختيار مزوّد SMS؛ تفاصيل الأدوار108–110 غير المرفقة. توجد أيضاً فجوة merged requests مقابل تعريف الطلب المفتوح، وتأكيد Paymera/وثائق الدفع لـD2، وغياب الكود القديم لاختبارات Content. التفاصيل في [REQUIREMENTS_GAPS.md](REQUIREMENTS_GAPS.md).

Redis localhost:6379 غير متاح وقت الفحص. عميل XAMPP MariaDB10.4.32 متوفر لكنه ليس MySQL8.4. لم يثبت/يشغّل Redis أو MySQL8.4 أو S3 أو integrations في هذه المرحلة. لا يوجد مانع متبقٍ من تسليم Foundation؛ هذه بوابات المراحل التي تستخدمها.

## التشغيل والخطوة التالية

```powershell
Set-Location 'C:\Users\FATEN\Desktop\inside\inside-backend'
composer install --no-interaction
php artisan serve --host=127.0.0.1 --port=8000
```

يطلب Dashboard `http://127.0.0.1:8000/api/v1/health`. إذا اختلف منفذ React عن5173، اضبط CORS_ALLOWED_ORIGINS في `.env` وشغّل `php artisan config:clear`. لا يحتاج Health تسجيل دخول أو cookie. خطوات النسخة الجديدة وتشغيل الجودة في [DEVELOPMENT_SETUP.md](DEVELOPMENT_SETUP.md).

بعد مراجعة Foundation: استكمال تصميم UUID والـguards وسياسة MFA/OTP والخصوصية، ثم تنفيذ Identity مع AccessControl/Audit/Settings الأساسية واختبارات الأمن؛ بعدها Catalog وOrganizations بالترتيب المحدد في [IMPLEMENTATION_ROADMAP.md](IMPLEMENTATION_ROADMAP.md). لم يبدأ هذا العمل الكامل، ولم يحدث Git push أو deployment.
