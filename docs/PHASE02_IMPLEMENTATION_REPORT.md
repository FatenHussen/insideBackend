# تقرير تنفيذ Phase 02 — Catalog & Organizations

تاريخ المراجعة: 28 تشرين الثاني 2026.

## النتيجة

اكتمل نطاق Phase 02 المعتمد: M04 Catalog، وD1 من M03 Organizations،
وامتدادات AccessControl/Audit/Settings اللازمة. بقيت Listings وSearch وModeration
الكامل وPropertyRequests وSubscriptions وPayments وInvestments خارج النطاق ولم
تُنشأ لها مسارات وهمية.

## Catalog

- مناطق بهرمية اختيارية وأحياء ذات فرادة ضمن المنطقة.
- أنواع وأغراض عقارات ديناميكية دون enum أو قائمة مفترضة.
- تعريفات خصائص numeric/text/select/boolean مع وحدات وحدود وخيارات ديناميكية.
- mapping قابل لإعادة الاستخدام يحمل required/filterable/order/overrides.
- API عام يعيد العناصر النشطة وschema ديناميكي لReact/Flutter.
- إدارة محمية بـ`catalog.view/manage`، تدقيق كامل، وتعطيل بدلاً من الحذف.
- منع تغيير `value_type` بعد ربط الخاصية لحماية القيم المستقبلية.

القرار المعماري هو hybrid typed relational مع JSON immutable revision snapshot
مستقبلاً، موثق في `DYNAMIC_ATTRIBUTES_DESIGN.md` وADR 0003.

## Organizations

- تحويل نفس هوية العميل إلى مكتب دون إنشاء مستخدم مكرر.
- Organization منفصل عن Identity مع capability مستقلة للمكتب؛ developer وinvestment
  جاهزتان بنيوياً لكن غير مفعّلتين قبل D3.
- رقم السجل الرسمي مشفر، ومفتاح كشف التكرار SHA-256 بعد trim/case/whitespace
  محافظ لا يحذف علامات رسمية.
- وثائق خاصة بإصدارات واستبدال وMIME/size/hash، ولا تستخدم public storage.
- كل تنزيل وثيقة يتطلب staff session + MFA + permission ويسجل sensitive access.
- submission snapshot يثبت profile/document versions. القرار داخل transaction
  مع row locks وقرار فريد، ويدعم approve/reject/request changes/resubmit.
- الصفحة العامة لا تعرض السجل أو الوثائق أو metadata المراجعة، ولا تمنح badge
  دون entitlement مستقبلي من Subscriptions.

## Settings / Access / Audit

- `exchange_rates` تاريخية append-only عبر API، decimal(20,10)، بتاريخ سريان
  وسبب وactor؛ لا float ولا قيمة صرف افتراضية وهمية.
- أضيفت صلاحيات catalog/organizations/documents/exchange_rates. admin يملك كامل
  الكتالوج؛ reviewer يملك مراجعة الجهات ووثائقها فقط.
- أحداث الإنشاء والتعديل والتعطيل والmapping والتسجيل والوثائق والإرسال والقرار
  وأسعار الصرف تدخل سجل Audit المنقّح.

## قاعدة البيانات

أضيفت migrations التالية:

- `2026_11_25_010000_create_catalog_tables`
- `2026_11_25_011000_create_organization_tables`
- `2026_11_25_012000_create_exchange_rates_table`

كل المفاتيح UUID، والحذف restrictive أو version-preserving حسب الملكية. نجحت
migrations كاملة على MariaDB 10.4.32 في `inside_db_test`. هذا دليل تكامل محلي
حقيقي لكنه لا يلغي بوابة قبول MySQL 8.4 النهائية.

## الاختبارات والجودة

- كامل المشروع على SQLite: 106 tests، 676 assertions.
- كامل المشروع على MariaDB المعزولة: 106 tests، 676 assertions.
- PHPStan level 6: صفر أخطاء قبل التنسيق النهائي.
- اختبارات Phase 02: CRUD/active visibility/duplicate geography/dynamic mapping،
  permissions، registration uniqueness/ownership، private upload/access log،
  reject/resubmit/single decision، safe public profile، وFX history/validation.

## التشغيل

```powershell
composer install
php artisan migrate --force
php artisan db:seed --class="Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder"
php artisan test --compact
vendor\bin\phpstan.bat analyse --memory-limit=512M
php vendor\laravel\pint\builds\pint --format agent
```

لا تستخدم `migrate:fresh` إلا على `inside_db_test`. لم يُنفذ Git push أو deploy،
ولم تُنشأ بيانات تجريبية أو موظفون حقيقيون.

## متطلبات مؤجلة صراحة

- قواعد السجل التجاري حسب الولاية/check digit وكتالوج وثائق D3 تحتاج قراراً رسمياً.
- S3 production، malware scanning، retention/backups تحتاج بنية وسياسة معتمدة.
- شارة معتمد والنشر يحتاجان Subscriptions/Listings؛ التوثيق وحده غير كافٍ.
- تجربة المكتب والباقة والإشعارات وطلبات/إعلانات الحساب السابق تكاملات مستقبلية.
- SMS الإنتاجي من Phase 01 ما زال غير مربوط.
