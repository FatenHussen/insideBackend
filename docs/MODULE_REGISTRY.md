# سجل الموديولات

هذا سجل تصميم جميع الموديولات الثمانية عشر، وليس إعلاناً عن اكتمالها. المصدر الآلي هو `config/inside.php:module_registry`. ملف `modules_statuses.json` يفعّل Identity وAccessControl وAudit وSettings وCatalog وOrganizations المنفذة فعلياً حتى Phase 02.

مصادر النطاق: المواصفة الهندسية §8 و§17 و§21، وINS-SRS-001 الإصدار 1.0، خصوصاً الملحقين ب ود، وINS-UCS-002. حالة وثيقة SRS نفسها «للمراجعة والاعتماد». التفاصيل والمتطلبات مرتبة في `REQUIREMENTS_TRACEABILITY.md` و`IMPLEMENTATION_ROADMAP.md`.

| المعرف | الموديول | الملكية والمسؤولية | التسليم | الحالة الفعلية |
| --- | --- | --- | --- | --- |
| M01 | Identity | هوية العملاء والموظفين، الهاتف/OTP، MFA، الأجهزة والجلسات والموافقات | D1 | تنفيذ Phase 01؛ SMS الإنتاجي وتكامل حذف الأعمال مؤجلان |
| M02 | AccessControl | الصلاحيات والأدوار والسياسات ونطاق السجل والتكليف | D1 | IAM وStaff Administration وسياسات وحدود التفويض منفذة؛ صلاحيات بقية الأعمال مخططة |
| M03 | Organizations | المكاتب وبيانات الجهات ووثائق التوثيق الخاصة؛ المطورون والشركات في D3 | D1، D3 | D1 office core منفذ؛ قدرات D3 غير مفعلة |
| M04 | Catalog | المواقع والأنواع والخصائص الديناميكية وتعريف المرشحات | D1 | منفذ Phase 02 |
| M05 | Listings | الإعلان ومراجعاته وصوره وحالة الإتاحة والظهور وسجل السعر | D1؛ تمييز المالك المدفوع D2 | مخطط |
| M06 | Search | قراءة الإعلانات المؤهلة، البحث والمفضلة ومكاتب عامة؛ محتوى الاستثمار D3 | D1، D3 | مخطط |
| M07 | Moderation | طابور المراجعة وأقفالها وقراراتها والتكرار والبلاغات | D1؛ مشاريع وفرص D3 | مخطط |
| M08 | PropertyRequests | طلبات الباحثين الخاصة، التكليف والقبول والمطابقات والعروض | D1 | مخطط |
| M09 | Brokerage | شروط الوساطة وموافقاتها، الاستفسارات والمتابعة والصفقات والعمولات | D1 | مخطط |
| M10 | Subscriptions | إصدارات الباقات والتجربة والاستحقاقات والأرصدة والاشتراكات | D1؛ شراء/تجديد إلكتروني واجتماعي D2؛ أدوات المكاتب والترويج D3 | مخطط |
| M11 | Payments | قيد منع تحصيل الاستثمار/الخدمات/العمولات D1؛ بوابات موثقة وإيصالات وتسوية D2 | D1 قيد نطاق فقط، D2 تنفيذ الدفع | مخطط؛ لا بوابة أو مسار دفع |
| M12 | Services | كتالوج الخدمات وطلباتها وتكليف الدعم ومتابعتها؛ التحصيل خارج التطبيق | D1 | مخطط |
| M13 | Investments | المشاريع والفرص وتحديث الإنجاز والاهتمام والتنبيه الإلزامي | D3 | مخطط |
| M14 | Notifications | تفضيلات وقوالب وإرسال إشعارات وحملات مع منع التكرار؛ SMS للـOTP فقط | D1 | مخطط |
| M15 | Content | البانرات والمحتوى والمواضع والجدولة والترجمات | FR-ADM-15 «قائم»؛ ربط الترويج المتقدم D3 | مخطط؛ السلوك القديم غير متاح للاختبار |
| M16 | Analytics | أحداث ومقاييس وقراءات وتقارير مرخصة، دون بيانات إنتاج وهمية | D1 ثم توسع D2/D3 | مخطط |
| M17 | Audit | أثر إداري وأمني وإطلاع حساس مع إخفاء الأسرار وكتابة تراكمية | D1 | Core Phase 01 للمصادقة والصلاحيات |
| M18 | Settings | إعدادات محددة النوع وإصدارات وسعر صرف وتاريخ سريان | D1 ثم توسع D2/D3 | إعدادات المصادقة وأسعار الصرف التاريخية منفذة |

## حدود التحميل والتوليد

أمر الإنشاء المعتمد: `php artisan module:make <Name> --api --no-interaction`. يقرأ Nwidart 13.4.0 `config/modules.php` و`stubs/modules/`. ينشئ manifest وComposer ومزوّد الموديول ومزوّد المسارات وملف مسارات API فقط، دون CRUD أو موارد واجهة أو مجلدات فارغة. يضاف الكود الفعلي باستخدام أوامر `module:make-*` عند بدء حالة الاستخدام.

| المولد | المسار الذي سيستخدمه |
| --- | --- |
| actions / services / class | `app/Application/Actions` / `app/Application/Services` / `app/Application` |
| event / enums / rules / exceptions / interfaces | `app/Domain/Events` / `Enums` / `Rules` / `Exceptions` / `Contracts` |
| model / repository | `app/Infrastructure/Persistence/Models` / `Repositories` |
| controller / request / resource | `app/Http/Controllers/Api/V1` / `Requests` / `Resources` |
| policies / provider / jobs / listener | `app/Policies` / `Providers` / `Jobs` / `Listeners` |
| factory / migration / seeder | `database/factories` / `migrations` / `seeders` |
| test-feature / test-unit | `tests/Feature` / `tests/Unit` |

DTOs وQueries وValueObjects وEntities وIntegration Tests تنشأ عندما يكون لها كود، عبر namespace واضح تحت الطبقة المناسبة. لا توجد طبقة أعمال عامة داخل `app/Domain`. `app/Shared` للبنية المشتركة المحدودة فقط.

## عقد Autoload وProviders

كل `Modules/<Name>/composer.json` يربط `Modules\\<Name>\\` بالمجلد `app/`، ويربط factories/seeders/tests بمساراتها الخاصة. يستورد Composer الجذري manifests عبر `wikimedia/composer-merge-plugin` و`Modules/*/composer.json`. لا يضاف ربط شامل `Modules\\` في الجذر. بعد تعديل manifest: `composer dump-autoload`.

Nwidart يسجل مزوّد الموديول من `module.json` إذا كان مفعلاً. مزوّد Identity يسجل مزوّد مساراته؛ المسارات المستقبلية تحت `/api/v1` واسم `api.v1.*`. لا تسجل المزوّد نفسه مرة ثانية داخل `bootstrap/providers.php`. يثبت اختبار `Modules/Identity/tests/Feature/Providers/IdentityServiceProviderTest.php` أن Manifest وAutoload والمزوّدين يعملون معاً.

الاختلاف عن stub Nwidart الافتراضي مقصود: مزوّد Laravel خفيف بدلاً من تسجيل Views/Translations/Config/Migrations غير موجودة. تكتشف Nwidart migrations الموديولات المفعلة تلقائياً عند إضافتها؛ تسجّل إعدادات وأحداث وتكاملات الموديول صراحة عند تنفيذها. لا يتضمن هذا الهيكل أي schema أعمال أو حسابات أو أسرار.

## شروط الاكتمال

الهيكل لا يحقق Definition of Done للموديول. الانتقال إلى «مكتمل» يحتاج نطاقاً وتتبعاً وتصميم بيانات وتدفقات فعلية وAuthorization وAudit واختبارات وعقد OpenAPI ومراجعة الجودة وعدم تراجع الموديولات السابقة. يبقى باقي السجل مخططاً عند نقطة مراجعة Foundation.
