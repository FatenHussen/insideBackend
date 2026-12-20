# INSIDE — ما يجب تعديله في لوحة التحكم بعد مواءمة الواجهات البرمجية مع تصميم التطبيق

**التاريخ:** 2026-12-15
**الجمهور:** مطوّرو لوحة التحكم (React) لمنصة INSIDE.

## مقدمة

اعتُمد تصميم تطبيق الجوال النهائي، فأُجريت جولة على الخادم لتوفير كل ما تحتاجه شاشات التصميم: نصوص إضافية للبانرات، وتجميع خصائص العقار في مواصفات ومزايا ومرافق مع أيقونات، وسطر تعريفي للباقات، وموعد مجدول لطلبات الخدمات، وسبب منظّم لرفض العروض، وتسجيل عملاء دون اسم في الخطوة الأولى، وحقول عرض جديدة للمشاريع والفرص الاستثمارية.

بعض هذه التغييرات يُدار من لوحة التحكم (حقول جديدة في نماذج الإدخال)، وبعضها يغيّر سلوك نقاط موجودة (مثل الانتقال إلى حالة `scheduled`)، وبعضها يضيف حقولاً للعرض فقط. هذا المستند يحصر ما يخص لوحة التحكم وحدها، ويحدد لكل بند الحقول وقواعد التحقق وشكل الاستجابة وما يجب تعديله في الواجهة.

**مراجع:** العقود الأساسية للوحة (المصادقة، الغلاف، أشكال الترقيم، الصلاحيات) موثقة في `docs/DASHBOARD_API.md`؛ تُذكر أرقام أقسامه هنا للإحالة فقط، وهذا المستند لا يكرر ما فيه.

---

## ملخص الأولويات

الرقم بين قوسين هو رقم القسم في هذا المستند.

| البند | الشاشة في لوحة التحكم | نوع التغيير | الأولوية |
| --- | --- | --- | --- |
| (8) العملاء بلا اسم (`display_name` قد يكون `null`) | العملاء، الاستفسارات، صندوق طلبات العقار، طلبات الخدمات، تسجيلات الاهتمام | سلوك جديد | عالية |
| (6) موعد الجدولة في طلبات الخدمات (`scheduled_at`) | طلبات الخدمات ← تغيير الحالة | حقل جديد + سلوك جديد | عالية |
| (2) قسم العرض والأيقونة لخصائص العقار | الكتالوج ← الخصائص | حقل جديد | عالية |
| (3) البيانات المرجعية الجديدة (أنواع العقار والخصائص) | الكتالوج | عرض فقط (بيانات) | عالية |
| (1) العنوان الفرعي وزر الدعوة في البانرات | البانرات | حقل جديد | عالية |
| (2) فلاتر المناطق والمحافظات | الكتالوج ← المناطق، وكل منتقٍ للمناطق | سلوك جديد | متوسطة |
| (5) المنطقة وواتساب والغلاف ورقم السجل للمكاتب | المكاتب والتوثيق | عرض فقط | متوسطة |
| (4) السطر التعريفي للباقة وسعر الإعلان الواحد | الباقات | حقل جديد | متوسطة |
| (4) حقول السعر والفترة في الاشتراك | الاشتراكات، التفعيل اليدوي | عرض فقط | متوسطة |
| (7) سبب عدم ملاءمة العرض واسم المرسِل | تفاصيل طلب العقار، المطابقات | عرض فقط | متوسطة |
| (9) `actions` و `reason_code` في إشعارات الموظفين | قائمة إشعاراتي | عرض فقط | منخفضة |
| (10) إدارة العقارات والمراجعة (آثار غير مباشرة) | العقارات، مراجعة الإعلانات، أسباب الرفض | عرض فقط | منخفضة |
| (11) حقول المشاريع والفرص وحالة الوحدة ⚠️ D3 | المشاريع والاستثمار | حقل جديد + سلوك جديد | منخفضة ما دامت البوابة مغلقة |
| (12) تغيير الباقة المجدول ⚠️ D2 | الاشتراكات، سجل الإجراءات | عرض فقط | منخفضة ما دامت البوابة مغلقة |

---

## ملاحظات عامة

- كل المسارات تحت `/api/v1`، والغلاف كما هو: نجاح `{ "success": true, "data": …, "meta": … }` وخطأ `{ "success": false, "error": { "code", "message", "details", "request_id" } }`. أخطاء التحقق تأتي بالرمز `VALIDATION_ERROR` وتفاصيل الحقول في `error.details`.
- الحقول الجديدة تتطلب تشغيل ترحيلات قاعدة البيانات على الخادم (ملفات بتاريخ 2026-12-14 و 2026-12-15). قبل ذلك لن تظهر هذه الحقول في الاستجابات.
- كل الحقول الجديدة في الطلبات **اختيارية**، باستثناء `scheduled_at` عند الانتقال إلى `scheduled` في طلبات الخدمات. لذلك لن تنكسر النماذج الحالية للوحة، عدا تلك الحالة.
- التواريخ في الاستجابات بصيغة ISO 8601 بتوقيت UTC (مثل `2026-12-04T08:00:00.000000Z`).

---

## 1. البانرات

### ما الذي تغيّر

أصبح للبانر عنوان فرعي يظهر تحت العنوان، ونص لزر دعوة إلى الإجراء (مثل «اكتشف مزايا الاشتراك»)، باللغتين. الحقول الأربعة اختيارية، وتُعاد في استجابة لوحة التحكم وفي واجهة التطبيق العامة `GET /public/banners`. أحداث التدقيق `banner.created` و `banner.updated` تشمل الآن هذه الحقول في القيم قبل التعديل وبعده.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `POST` | `/admin/banners` (`multipart/form-data`) | `content.manage` | يقبل الحقول الأربعة |
| `PATCH` | `/admin/banners/{banner}` (JSON) | `content.manage` | يقبل الحقول الأربعة، و`null` يمسح القيمة |
| `GET` | `/admin/banners`، `/admin/banners/{banner}` | `content.view` | تُعاد الحقول الأربعة |
| `GET` | `/public/banners` | بلا مصادقة | تُعاد الحقول الأربعة للتطبيق |

### جدول الحقول

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `subtitle_ar` | نص أو `null` | لا | حتى 300 حرف | يظهر تحت العنوان في التطبيق |
| `subtitle_en` | نص أو `null` | لا | حتى 300 حرف | |
| `cta_label_ar` | نص أو `null` | لا | حتى 60 حرفاً | نص زر الدعوة |
| `cta_label_en` | نص أو `null` | لا | حتى 60 حرفاً | |

في `multipart/form-data` لا يمكن إرسال `null`: اترك الحقل فارغاً أو لا ترسله (القيمة الفارغة تُحفظ `null`).

### مثال JSON مختصر

طلب تعديل:

```json
PATCH /api/v1/admin/banners/{banner}
{ "subtitle_ar": "باقات للمكاتب العقارية بأسعار مخفضة", "cta_label_ar": "اكتشف مزايا الاشتراك", "cta_label_en": null }
```

الاستجابة (مقتطف):

```json
{
  "success": true,
  "data": {
    "banner": {
      "id": "uuid",
      "title_ar": "باقات المكاتب",
      "title_en": "Office packages",
      "subtitle_ar": "باقات للمكاتب العقارية بأسعار مخفضة",
      "subtitle_en": null,
      "cta_label_ar": "اكتشف مزايا الاشتراك",
      "cta_label_en": null,
      "placement": "home_top",
      "link": { "type": "internal", "screen": "packages", "target_id": null, "url": null }
    }
  }
}
```

### ما يجب تعديله في الواجهة

- [ ] إضافة حقلي العنوان الفرعي (عربي/إنجليزي) وحقلي نص الزر إلى نموذج الإنشاء ونموذج التعديل، مع عدّاد أحرف (300 و 60).
- [ ] في التعديل: إرسال `null` عند مسح الحقل، وعدم إرسال الحقل إن لم يتغير.
- [ ] عرض الحقول في صفحة تفاصيل البانر وفي المعاينة (عنوان، عنوان فرعي، زر).
- [ ] تنبيه المستخدم عند إدخال نص زر مع `link_type = none`: الخادم يقبل ذلك، لكن الزر لن يقود إلى أي شاشة.
- [ ] عرض أخطاء 422 على `subtitle_*` و `cta_label_*` تحت الحقول.

---

## 2. الكتالوج: خصائص العقار والمناطق

### ما الذي تغيّر

1. **تعريفات الخصائص** (`attributes`) لها حقلان جديدان للعرض فقط، ولا يغيّران طريقة التحقق من القيم:
   - `display_group`: القسم الذي تظهر فيه الخاصية في صفحة العقار بالتطبيق: `specification` (مواصفات)، `feature` (مزايا)، `facility` (مرافق). القيمة الافتراضية `specification`. ترتيب الأقسام في التطبيق ثابت: مواصفات ثم مزايا ثم مرافق.
   - `icon_key`: مفتاح الأيقونة التي يعرضها التطبيق بجانب الخاصية.
   - الحقلان يظهران أيضاً في مخطط نموذج الإضافة `GET /public/catalog/property-types/{propertyType}/attributes` وفي `specifications[]` بصفحة العقار العامة. الخاصية غير النشطة تختفي من الصفحة ومن النموذج معاً.
2. **فلاتر جديدة في القائمة العامة للمناطق والأحياء** (تستعملها اللوحة في المنتقيات): `parent_id` و `kind` و `q` للمناطق، و `region_id` و `q` للأحياء.
3. **قائمة لوحة التحكم** `GET /admin/catalog/{resource}` لم تكتسب فلاتر، وما زالت تُرجع كل السجلات (النشطة وغير النشطة) 50 في الصفحة.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `POST` | `/admin/catalog/attributes` | `catalog.manage` | يقبل `display_group` و `icon_key` |
| `PATCH` | `/admin/catalog/attributes/{id}` | `catalog.manage` | يقبل `display_group` و `icon_key` |
| `GET` | `/admin/catalog/attributes` | `catalog.view` | السجل الخام يشمل الحقلين |
| `GET` | `/public/catalog/regions` | بلا مصادقة | فلاتر `parent_id`، `kind`، `q` |
| `GET` | `/public/catalog/neighborhoods` | بلا مصادقة | فلاتر `region_id`، `q` |

### جدول الحقول — تعريف الخاصية

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `display_group` | نص | لا (افتراضي `specification`) | `specification` \| `feature` \| `facility`؛ **لا يقبل `null`** | لا يرسله النموذج إن لم يُختر، فيُحفظ الافتراضي |
| `icon_key` | نص أو `null` | لا | حتى 60 حرفاً، يطابق `^[a-z0-9_.-]+$` (أحرف لاتينية صغيرة وأرقام و `_` و `.` و `-`) | مثال صالح: `garden.tree-1`؛ مثال مرفوض: `Bad Icon!` |

ملاحظة: `icon_key` لأنواع العقار (`property-types`) قاعدته مختلفة: نص حتى 120 حرفاً دون قيد على الأحرف. يُنصح بتطبيق القاعدة نفسها في الواجهة على الاثنين.

### جدول الحقول — فلاتر المناطق العامة

| الفلتر | المورد | النوع | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `parent_id` | `regions` | UUID | اختياري | المناطق التابعة لمحافظة معينة |
| `kind` | `regions` | نص | `governorate` \| `region` \| `city` \| `district` | `kind=governorate` يُرجع المحافظات الأربع عشرة |
| `q` | `regions`، `neighborhoods` | نص | 2–100 حرف | بحث في `name_ar` و `name_en` |
| `region_id` | `neighborhoods` | UUID | اختياري | أحياء منطقة معينة |

القائمة العامة تُرجع **النشط فقط**، بحد أقصى 500 سجل، بلا ترقيم، بالترتيب `display_order` ثم `name_ar`: `{ "items": [ … ] }`.

### مفاتيح الأيقونات المستخدمة في البيانات المرجعية

لبناء منتقٍ للأيقونات، هذه هي المفاتيح التي يعتمد عليها التطبيق حالياً:

| المجال | المفاتيح |
| --- | --- |
| خصائص العقار (`attributes.icon_key`) | `finishing`, `ownership`, `direction`, `ac`, `pool`, `balcony`, `rooftop`, `wifi`, `air_conditioning`, `serviced_area`, `prime_location` |
| أنواع العقار (`property-types.icon_key`) | `home`, `villa`, `building`, `farm`, `apartment`, `office`, `shop`, `land`, `warehouse` |

أي مفتاح جديد خارج هذه القائمة يحتاج اتفاقاً مع فريق التطبيق حتى تكون له أيقونة فعلية.

### المحافظات وقيود تحرير المناطق ⚠️

- المحافظات المُدخلة من البيانات المرجعية مخزّنة بـ `kind = governorate` (والمناطق التابعة لها بـ `kind = region`).
- تحقق لوحة التحكم في الإنشاء والتعديل يقبل `kind` من القيم `region` \| `city` \| `district` فقط. النتيجة:
  - لا يمكن إنشاء محافظة جديدة من اللوحة.
  - تعديل محافظة مع إرسال `kind: "governorate"` يُرفض بـ 422. عند تعديل محافظة **لا ترسل `kind`** (الحقل اختياري في التعديل).
- في كائن المنطقة المختصر الذي يظهر في المكاتب والعملاء (`region.governorate`) تُعرض **المنطقة الأم المباشرة**، وليست بالضرورة سجلاً من نوع `governorate`. إن أُنشئت مستويات متداخلة (حيّ إداري تحت مدينة) فسيظهر الأب المباشر في موضع المحافظة.

### مثال JSON مختصر

```json
POST /api/v1/admin/catalog/attributes
{ "code": "has_lift", "label_ar": "مصعد", "label_en": "Lift", "value_type": "boolean", "display_group": "feature", "icon_key": "lift" }
```

```json
{
  "success": true,
  "data": {
    "item": {
      "id": "uuid", "code": "has_lift", "label_ar": "مصعد", "label_en": "Lift",
      "value_type": "boolean", "display_group": "feature", "icon_key": "lift",
      "unit": null, "is_active": true, "created_at": "…", "updated_at": "…"
    }
  }
}
```

```json
GET /api/v1/public/catalog/regions?parent_id={governorate_id}&q=مز
{ "success": true, "data": { "items": [ { "id": "uuid", "parent_id": "uuid", "code": "…", "name_ar": "…", "name_en": "…", "kind": "region", "display_order": 10, "is_active": true } ] } }
```

### ما يجب تعديله في الواجهة

- [ ] إضافة قائمة منسدلة «قسم العرض» (مواصفات / مزايا / مرافق) إلى نموذج الخاصية، بقيمة افتراضية «مواصفات».
- [ ] إضافة منتقي أيقونات بالمفاتيح أعلاه، مع إمكانية إدخال مفتاح يدوي يُتحقق منه بالنمط `^[a-z0-9_.-]+$` وطول حتى 60.
- [ ] إظهار عمودي «قسم العرض» و«الأيقونة» في جدول الخصائص.
- [ ] تطبيق نفس منتقي الأيقونات على حقل `icon_key` في نموذج نوع العقار.
- [ ] في منتقيات المناطق داخل النماذج (المشاريع، الطلبات، الفلاتر): استخدام `GET /public/catalog/regions?kind=governorate` ثم `?parent_id=` للمستوى الثاني، و `q` للبحث.
- [ ] في نموذج تعديل المنطقة: عدم إرسال `kind` إن كانت القيمة الحالية `governorate`، وعدم عرض `governorate` خياراً في الإنشاء.
- [ ] شاشة إدارة المناطق ما زالت بلا فلاتر من الخادم: التنقل بين الصفحات أو التصفية على جهة العميل.

---

## 3. البيانات المرجعية الجديدة (أنواع العقار والخصائص)

### ما الذي تغيّر

تغيّرت أدوات زرع البيانات المرجعية (Seeders) لتطابق التصميم. هذه ليست ترحيلات: **لا يتغيّر شيء في قاعدة بيانات قائمة إلا عند إعادة تشغيلها**، وعندها تكتب فوق بعض ما عدّله المشرفون من اللوحة.

**أ. أنواع العقار** (`PropertyReferenceSeeder`) — الترتيب الجديد يطابق التصميم:

| `code` | الاسم قبل | الاسم بعد | `icon_key` بعد | `display_order` بعد |
| --- | --- | --- | --- | --- |
| `house` | (غير موجود) | منزل / House | `home` | 10 |
| `villa` | فيلا | فيلا | `villa` | 20 |
| `building` | مبنى | مبنى | `building` | 30 |
| `farm` | مزرعة | مزرعة | `farm` | 40 |
| `apartment` | **منزل** / Apartment (أيقونة `home`) | **شقة** / Apartment | `apartment` | 50 |
| `office` | مكتب | مكتب | `office` | 60 |
| `shop` | **محل تجاري** | **محل** | `shop` | 70 |
| `land` | أرض | أرض | `land` | 80 |
| `warehouse` | مستودع | مستودع | `warehouse` | 90 |

**ب. تعريفات الخصائص** (`PropertyAttributeSeeder`، جديد) — إحدى عشرة خاصية:

| `code` | الاسم | `value_type` | `display_group` | `icon_key` | الأنواع المرتبطة | الخيارات / الحدود |
| --- | --- | --- | --- | --- | --- | --- |
| `finishing` | الإكساء | `select` | `specification` | `finishing` | سكني وتجاري | `super_deluxe` سوبر ديلوكس، `deluxe` ديلوكس، `standard` عادي، `unfinished` على العظم |
| `ownership_type` | نوع الملكية | `select` | `specification` | `ownership` | سكني وتجاري | `green_tabu` طابو أخضر، `court_ruling` حكم محكمة، `notary_agency` وكالة كاتب عدل، `housing_allocation` تخصص سكني، `other` أخرى |
| `direction` | الاتجاه | `select` | `feature` | `direction` | سكني وتجاري | `south` قبلي، `north` شمالي، `east` شرقي، `west` غربي |
| `ac_units` | مكيّف | `numeric` | `facility` | `ac` | سكني وتجاري | 0–50 |
| `has_pool` | مسبح | `boolean` | `facility` | `pool` | سكني فقط | |
| `has_balcony` | بلكون | `boolean` | `facility` | `balcony` | سكني فقط | |
| `has_rooftop` | سطح | `boolean` | `feature` | `rooftop` | سكني فقط | |
| `internet_4g` | واي فاي 4G | `boolean` | `feature` | `wifi` | سكني وتجاري | |
| `air_conditioning` | تكييف | `boolean` | `feature` | `air_conditioning` | سكني وتجاري | |
| `serviced_area` | منطقة مخدّمة | `boolean` | `feature` | `serviced_area` | سكني وتجاري | |
| `prime_location` | موقع ممتاز | `boolean` | `feature` | `prime_location` | سكني وتجاري | |

«سكني» = `house`, `apartment`, `villa`, `building`. «تجاري» = `office`, `shop`, `warehouse`. النوعان `farm` و `land` لا يُربط بهما شيء. كل ربط جديد يُنشأ بـ `is_required = false` و `is_filterable = false` و `display_order` من 10 إلى 110 بترتيب الجدول.

### ماذا يحدث عند إعادة التشغيل على قاعدة بيانات قائمة ⚠️

| ما يُكتب فوقه | ما لا يُمس |
| --- | --- |
| لأنواع العقار التسعة: `name_ar`، `name_en`، `icon_key`، `display_order` (أي تعديل يدوي عليها من اللوحة يضيع) | `is_active` لأي سجل موجود (التعطيل المتعمد يبقى) |
| لتعريفات الخصائص الإحدى عشرة: `label_ar`، `label_en`، `display_group`، `icon_key`، `numeric_min`، `numeric_max` | `value_type` و `is_active` لتعريف موجود |
| لخياراتها: `label_ar`، `label_en`، `display_order` | `is_active` لخيار موجود |
| — | أي ربط موجود بين خاصية ونوع عقار (يبقى كما ضبطه المشرف) |
| يُنشأ ما ليس موجوداً: نوع `house`، الخصائص والخيارات الناقصة، الروابط الناقصة | لا يُحذف أي سجل |

نتائج يجب أن يعرفها المشرفون:

- كل الإعلانات والطلبات المسجلة بنوع `apartment` ستظهر باسم «شقة» بعد إعادة التشغيل، مع أنها أُدخلت حين كان هذا النوع يُعرض «منزل». قد يحتاج بعضها إلى مراجعة يدوية لأن النوع الصحيح لها `house`. لا يوجد نقل آلي بين النوعين.
- النوع الجديد `house` لا يرث روابط الخصائص التي ضبطها المشرف على `apartment`؛ يحصل فقط على الخصائص الإحدى عشرة أعلاه. راجع ربطه من شاشة «ربط خاصية بنوع عقار» (`PUT /admin/catalog/property-types/{propertyType}/attributes`).
- لا تغيّر `code` لهذه السجلات من اللوحة. الخادم يعتمد على الرموز `sale` و `rent` (أقسام الصفحة الرئيسية، والسعر الشهري للإيجار، وصياغة العنوان التلقائي)، وأدوات الزرع تطابق السجلات بـ `code`؛ تغيير الرمز يجعل إعادة التشغيل تُنشئ سجلاً مكرراً.
- إن كان المشرف قد أنشأ يدوياً نوع «منزل» برمز غير `house`، فإعادة التشغيل ستُنشئ نوعاً ثانياً بالاسم نفسه.

أوامر التشغيل (لفريق الخادم):

```
php artisan db:seed --class="Modules\Catalog\Database\Seeders\PropertyReferenceSeeder" --no-interaction
php artisan db:seed --class="Modules\Catalog\Database\Seeders\PropertyAttributeSeeder" --no-interaction
```

### ما يجب تعديله في الواجهة

- [ ] لا يلزم تعديل برمجي؛ البيانات تظهر في الشاشات الحالية.
- [ ] تعطيل حقل `code` (أو التحذير عند تغييره) لأنواع العقار والأغراض المزروعة، وخاصة `sale` و `rent` و `house` و `apartment`.
- [ ] إبلاغ المشرفين بأن تعديل أسماء وأيقونات وترتيب هذه السجلات قد يُستبدل عند إعادة الزرع، والتنسيق مع فريق الخادم قبل أي إعادة تشغيل.
- [ ] بعد الزرع: مراجعة روابط الخصائص للنوع `house`، وإعلانات `apartment` القديمة.

---

## 4. الباقات والاشتراكات

### ما الذي تغيّر

1. **نسخة الباقة** لها سطر تعريفي قصير يظهر تحت اسم الباقة في شاشة اختيار الباقات بالتطبيق (`tagline_ar` / `tagline_en`). السطر للعرض فقط وليس جزءاً من لقطة الاستحقاق.
2. **كائن نسخة الباقة** يُعيد حقلين محسوبين: `price_per_listing` (سعر الإعلان الواحد للمقارنة) و `is_current`.
   - `price_per_listing` = `price_amount ÷ listing_limit` بحساب عشري دقيق مقرّب نصفاً للأعلى إلى خانتين؛ `null` إن كان `listing_limit = 0`. للعرض والمقارنة فقط، لا يُحصَّل.
   - `is_current` يكون `true` فقط في قائمة باقات التطبيق للمكتب صاحب الاشتراك؛ في لوحة التحكم يكون **دائماً `false`** فلا تعتمد عليه.
3. **كائن الاشتراك** يُعيد حقولاً جديدة لبطاقة «الباقة الحالية»: `package_id`، `price`، `duration_days`، `days_remaining`، `period_progress`، `scheduled_change`.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `POST` | `/admin/packages/{package}/versions` | `packages.manage` | يقبل `tagline_ar` و `tagline_en` |
| `PATCH` | `/admin/packages/versions/{version}` | `packages.manage` | يقبلهما (للمسودة فقط كبقية الحقول) |
| `GET` | `/admin/packages` | `packages.view` | النسخ تشمل `tagline_*` و `price_per_listing` و `is_current` |
| `GET` | `/admin/subscriptions` | `subscriptions.view` | الحقول الجديدة في كل اشتراك |
| `POST` | `/admin/subscriptions/manual-activation` | `subscriptions.activate_manually` | الاستجابة تشمل الحقول الجديدة |

### جدول الحقول — نسخة الباقة (طلب)

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `tagline_ar` | نص أو `null` | لا | حتى 120 حرفاً | مثل «للمكاتب الصغيرة» |
| `tagline_en` | نص أو `null` | لا | حتى 120 حرفاً | |

النسخة المنشورة لا تُعدَّل (409 كما في §13.5 من `DASHBOARD_API.md`)؛ لتغيير السطر التعريفي لباقة منشورة يلزم إنشاء نسخة جديدة ونشرها.

### جدول الحقول — نسخة الباقة (استجابة، الجديد فقط)

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `tagline_ar`، `tagline_en` | نص أو `null` | |
| `price_per_listing` | كائن `{ amount, currency }` أو `null` | `amount` نص عشري بخانتين |
| `is_current` | منطقي | دائماً `false` في لوحة التحكم |

### جدول الحقول — الاشتراك (استجابة، الجديد فقط)

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `package_id` | UUID أو `null` | من لقطة الباقة وقت الاشتراك |
| `price` | `{ amount, currency }` أو `null` | **سعر الباقة في اللقطة**، وليس ما دُفع فعلاً (التجربة المجانية والتفعيل اليدوي يظهران بسعر الباقة) |
| `duration_days` | عدد صحيح أو `null` | **مدة الباقة في اللقطة**، وليست المدة الممنوحة. في التفعيل اليدوي بمدة مختلفة تبقى مدة الباقة؛ المدة الفعلية هي الفرق بين `starts_at` و `ends_at` |
| `days_remaining` | عدد صحيح أو `null` | أيام كاملة حتى `ends_at` مقرّبة للأعلى، ولا تقل عن 0 |
| `period_progress` | عدد عشري 0–1 أو `null` | نسبة ما مضى من الفترة (أربع خانات)، لشريط التقدم |
| `scheduled_change` | كائن أو `null` | تخفيض باقة مجدول (D2، انظر البند 12) |

### مثال JSON مختصر

```json
POST /api/v1/admin/packages/{package}/versions
{ "name_ar": "الذهبية", "name_en": "Gold", "tagline_ar": "للمكاتب المتوسطة", "tagline_en": "For mid-size offices",
  "price_amount": "150", "price_currency": "USD", "duration_days": 30, "listing_limit": 50 }
```

```json
{
  "package_version": {
    "id": "uuid", "package_id": "uuid", "version_number": 3,
    "name_ar": "الذهبية", "name_en": "Gold",
    "tagline_ar": "للمكاتب المتوسطة", "tagline_en": "For mid-size offices",
    "price_amount": "150.0000", "price_currency": "USD",
    "price_per_listing": { "amount": "3.00", "currency": "USD" },
    "duration_days": 30, "listing_limit": 50,
    "status": "draft", "is_current": false, "published_at": null
  }
}
```

اشتراك (مقتطف من عنصر في `/admin/subscriptions`):

```json
{
  "id": "uuid", "organization_id": "uuid", "package_version_id": "uuid", "package_id": "uuid",
  "origin": "manual", "status": "active",
  "starts_at": "2026-12-01T00:00:00.000000Z", "ends_at": "2027-01-30T00:00:00.000000Z",
  "price": { "amount": "150.0000", "currency": "USD" },
  "duration_days": 30,
  "days_remaining": 46,
  "period_progress": 0.2333,
  "scheduled_change": null
}
```

### ما يجب تعديله في الواجهة

- [ ] إضافة حقلي السطر التعريفي إلى نموذج إنشاء النسخة وتعديل المسودة (حد 120 حرفاً).
- [ ] عرض السطر التعريفي و«سعر الإعلان الواحد» في بطاقة النسخة وجدول النسخ.
- [ ] تجاهل `is_current` في اللوحة.
- [ ] في قائمة الاشتراكات وصفحة المكتب: إضافة «الأيام المتبقية» وشريط تقدم من `period_progress`.
- [ ] عرض `price` بعنوان «سعر الباقة» لا «المبلغ المدفوع»، وحساب «المدة الممنوحة» من `starts_at` و `ends_at` بدل `duration_days`.
- [ ] عرض شارة «تخفيض مجدول» حين يكون `scheduled_change` غير `null` (انظر البند 12).

---

## 5. المكاتب والتوثيق (رؤية الموظفين)

### ما الذي تغيّر

- أصبح التسجيل في التطبيق يطلب الاسم التجاري والعنوان فقط، مع **رقم سجل تجاري اختياري** عند الإنشاء، ومنطقة، ورقم واتساب، وشعار، وصورة غلاف. أرقام التواصل إن لم تُرسل تأخذ هاتف المالك الموثّق تلقائياً.
- **رقم السجل التجاري إلزامي عند طلب التوثيق**: إرسال طلب التوثيق دونه يُرفض في التطبيق بـ 422 `ORGANIZATION_REGISTRATION_NUMBER_REQUIRED` مع `details: { "field": "commercial_registration_number" }`. لذلك كل طلب يصل إلى طابور التوثيق من الآن له رقم سجل.
- تفعيل التجربة المجانية لمكتب بلا رقم سجل يُرفض في التطبيق بـ 422 `MISSING_COMMERCIAL_REGISTRATION`. التفعيل اليدوي من اللوحة **لا** يتحقق من وجود الرقم.
- كائن المكتب في اللوحة (`StaffOrganization`) يُعيد ستة حقول جديدة. الرقم نفسه ما زال مشفّراً ولا يُعاد أبداً.
- مساران جديدان للموظفين يعرضان شعار المكتب وغلافه في أي حالة، بما فيها مكتب ينتظر التوثيق.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `GET` | `/admin/organizations` | `organizations.view` | الحقول الجديدة في كل عنصر (بلا فلاتر جديدة) |
| `GET` | `/admin/organizations/{organization}` | `organizations.view` | الحقول الجديدة في `organization` |
| `GET` | `/admin/organizations/verifications/{verification}` | `organizations.review` | الحقول الجديدة في `organization` |
| `GET` | `/admin/organizations/{organization}/logo` و `/cover` | `organizations.view` أو `organizations.review` | **جديد**: صورة الشعار أو الغلاف لأي مكتب مهما كانت حالته (§11.8 في `DASHBOARD_API.md`) |
| `GET` | `/public/organizations/{organization}/logo` و `/cover` | بلا مصادقة | للتطبيق؛ تعمل **فقط** لمكتب نشط وموثّق، فلا تستعملها اللوحة |

### جدول الحقول — StaffOrganization (الجديد فقط)

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `region` | كائن أو `null` | `{ id, name_ar, name_en, governorate: { id, name_ar, name_en } \| null }`؛ `governorate` هي المنطقة الأم المباشرة |
| `whatsapp_number` | نص أو `null` | بصيغة دولية موحّدة (مثل `+9639…`) |
| `has_cover` | منطقي | هل رفع المكتب صورة غلاف |
| `logo_url`، `cover_url` | نص أو `null` | مسارا الموظفين للشعار والغلاف، أو `null` إن لم تُرفع الصورة |
| `has_commercial_registration_number` | منطقي | `false` يعني أن المكتب لا يستطيع طلب التوثيق ولا التجربة المجانية بعد |

### عرض الشعار والغلاف

- استعمل `logo_url` و `cover_url` من كائن المكتب. يعملان لأي مكتب: مسودة، أو ينتظر التوثيق، أو مرفوض، أو موقوف، فيرى المراجع الصور قبل القرار.
- المساران يحتاجان توكن الموظف، و `<img src>` لا يرسله. حمّل الصورة بطلب يحمل التوكن ثم اعرضها كـ blob.
- الاستجابة بلا تخزين مؤقت (`Cache-Control: no-store`). الطلب لمكتب لم يرفع الصورة يعيد 404، لكن القيمة `null` في الكائن تغنيك عنه.
- التفاصيل في §11.8 من `DASHBOARD_API.md`.

### مثال JSON مختصر

```json
{
  "organization": {
    "id": "uuid",
    "commercial_name": "مكتب النور العقاري",
    "contact_numbers": ["+963944000111"],
    "has_logo": true,
    "logo_url": "…/api/v1/admin/organizations/<id>/logo",
    "verification_status": "draft",
    "account_status": "active",
    "region": {
      "id": "uuid", "name_ar": "المزة", "name_en": "Mezzeh",
      "governorate": { "id": "uuid", "name_ar": "دمشق", "name_en": "Damascus" }
    },
    "whatsapp_number": "+963944000111",
    "has_cover": false,
    "cover_url": null,
    "has_commercial_registration_number": false
  }
}
```

### ما يجب تعديله في الواجهة

- [ ] إضافة أعمدة/حقول «المنطقة» (مع المحافظة) و«واتساب» إلى قائمة المكاتب وصفحة المكتب وشاشة المراجعة.
- [ ] شارة «لم يُدخل رقم السجل التجاري» حين `has_commercial_registration_number = false`، مع توضيح أن المكتب لا يستطيع طلب التوثيق.
- [ ] عرض الشعار والغلاف في صفحة المكتب وشاشة المراجعة من `logo_url` و `cover_url` (تحميل كـ blob بالتوكن)، وصورة بديلة حين تكون القيمة `null`.
- [ ] قبل التفعيل اليدوي لاشتراك: تنبيه المشرف إن كان `has_commercial_registration_number = false` (الخادم لا يمنع ذلك).

---

## 6. الخدمات المضافة: الموعد المجدول

### ما الذي تغيّر ⚠️ (تغيير يكسر السلوك الحالي)

- الانتقال إلى `scheduled` **يتطلب الآن** `scheduled_at` (تاريخ ووقت الموعد المتفق عليه). الطلب دونه يُرفض بـ 422.
- إرسال `scheduled_at` مع أي حالة أخرى يُرفض بـ 422 (`null` مقبول).
- الانتقال إلى `contacted` يسجّل تلقائياً `contacted_at` بوقت الانتقال.
- كائن طلب الخدمة في اللوحة وفي التطبيق يُعيد `contacted_at` و `scheduled_at`. الموعد يظهر للعميل فوراً، ويُرسل في بيانات إشعار تغيير الحالة.
- الخطأ المرمّز `SERVICE_REQUEST_SCHEDULE_REQUIRED` (422) موجود في الخادم، لكن عبر هذا المسار سيصلك عملياً `VALIDATION_ERROR` مع `error.details.scheduled_at`، لأن التحقق من الحقل يسبقه. تعامل مع الاثنين.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `POST` | `/admin/service-requests/{serviceRequest}/status` | (`service_requests.view` أو `service_requests.view_all`) و `service_requests.update` | حقل `scheduled_at` |
| `GET` | `/admin/service-requests`، `/admin/service-requests/{serviceRequest}` | `service_requests.view` أو `view_all` | `contacted_at` و `scheduled_at` |

### جدول الحقول

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `status` | نص | نعم | `contacted` \| `scheduled` \| `executed` \| `cancelled` | دون تغيير |
| `note` | نص | مع `cancelled` | 3–2000 | دون تغيير |
| `scheduled_at` | تاريخ ووقت | **نعم مع `scheduled`** | تاريخ صالح؛ ممنوع مع بقية الحالات | أرسله بإزاحة المنطقة الزمنية (مثل `+03:00`)؛ يُحفظ اللحظة نفسها ويُعاد بتوقيت UTC |

قيود يجب أن تعرفها الواجهة:

- الخادم **لا** يرفض موعداً في الماضي؛ تحقّق من ذلك في الواجهة.
- لا توجد طريقة لتعديل الموعد بعد الجدولة: الانتقال `scheduled` ← `scheduled` غير مسموح (409 `SERVICE_REQUEST_INVALID_TRANSITION`). عند تغيّر الموعد سجّله في ملاحظة داخلية.
- الطلبات التي نُقلت إلى `contacted` أو `scheduled` قبل هذا التحديث يكون فيها `contacted_at` و `scheduled_at` بقيمة `null`.

### مثال JSON مختصر

```json
POST /api/v1/admin/service-requests/{serviceRequest}/status
{ "status": "scheduled", "scheduled_at": "2026-12-04T11:00:00+03:00", "note": "موعد المعاينة مع المهندس" }
```

```json
{
  "success": true,
  "data": {
    "service_request": {
      "id": "uuid", "reference": "…", "status": "scheduled",
      "status_label_ar": "مجدول", "allowed_transitions": ["executed", "cancelled"],
      "assigned_at": "2026-11-27T09:00:00.000000Z",
      "contacted_at": "2026-11-27T09:30:00.000000Z",
      "scheduled_at": "2026-12-04T08:00:00.000000Z",
      "executed_at": null
    }
  }
}
```

خطأ عند غياب الموعد:

```json
{ "success": false, "error": { "code": "VALIDATION_ERROR", "message": "…", "details": { "scheduled_at": ["…"] }, "request_id": "…" } }
```

### ما يجب تعديله في الواجهة

- [ ] عند اختيار «مجدول» في نافذة تغيير الحالة: إظهار منتقي تاريخ ووقت إلزامي، وإرساله بإزاحة المنطقة الزمنية.
- [ ] عدم إرسال `scheduled_at` مع الحالات الأخرى (أو إرساله `null`).
- [ ] منع اختيار موعد في الماضي في الواجهة.
- [ ] عرض «تاريخ التواصل» و«موعد التنفيذ» في صفحة الطلب وفي أعمدة الطابور (مع الاستعداد لقيمة `null`).
- [ ] عرض خطأ 422 على حقل الموعد، والتعامل مع `SERVICE_REQUEST_SCHEDULE_REQUIRED` بنفس الرسالة.
- [ ] تنبيه المستخدم إلى أن الموعد لا يُعدَّل بعد الحفظ.

---

## 7. طلبات العقار: العروض والمطابقات

### ما الذي تغيّر

- حين يرد الباحث بأن العرض «غير مناسب» يمكنه اختيار سبب من قائمة ثابتة إضافة إلى النص الحر. يُحفظ في العرض `response_reason_code`، ويظهر في الخط الزمني وفي إشعار الموظف.
- كل عرض يحمل `sender: { first_name }`: الاسم الأول للموظف المرسِل، ويراه الباحث أيضاً في التطبيق («ملاحظة سارة من فريق Inside»). الاسم مأخوذ من الكلمة الأولى في `full_name` للموظف؛ و `null` إن تعذّر.
- بطاقة العقار داخل العروض والمطابقات (`MatchedListing`) أصبحت تحمل أسماء الكتالوج مباشرة والفترة الشهرية لسعر الإيجار، فلا حاجة لاستدعاء الكتالوج لعرضها.
- الحد الأدنى للميزانية أصبح اختيارياً في التطبيق؛ الطلب دونه يُحفظ بـ `budget.min = "0.0000"`.
- كائن الطلب في اللوحة (`AdminRequestResource`) **لم يتغير**: لا يحمل `stage` ولا `labels` ولا `rejection.reason_label` الموجودة في نسخة الباحث.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `GET` | `/admin/requests/{propertyRequest}` | كما في §22.3 | `offers[]` بالحقول الجديدة؛ في `timeline[]` يحمل الحدث `offer.responded` الحقل `payload.reason_code` |
| `GET` | `/admin/requests/{propertyRequest}/matches` | كما في §22.4 | بطاقة العقار بالأسماء و `price.period` |
| `POST` | `/admin/requests/{propertyRequest}/offers` | كما في §22.10 | العروض المُعادة تحمل `sender` و `response_reason_code` |

### جدول الحقول — العرض (Offer، الجديد فقط)

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `response_reason_code` | نص أو `null` | `price` \| `location` \| `size` \| `condition` \| `other`؛ فقط مع `response = not_suitable` |
| `sender` | `{ first_name }` أو `null` | يبقى `sent_by` (UUID الموظف) في نسخة اللوحة |

تسميات أسباب عدم الملاءمة (لا يرسلها الخادم، احفظها في الواجهة):

| `response_reason_code` | العربية | English |
| --- | --- | --- |
| `price` | السعر | Price |
| `location` | الموقع | Location |
| `size` | المساحة | Size |
| `condition` | حالة العقار | Condition |
| `other` | سبب آخر | Other |

### جدول الحقول — بطاقة العقار MatchedListing (الجديد فقط)

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `price.period` | `"monthly"` أو `null` | `monthly` حين يكون غرض العقار `rent` |
| `property_type` | `{ id, code, name_ar, name_en }` أو `null` | |
| `purpose` | `{ id, code, name_ar, name_en }` أو `null` | |
| `region` | `{ id, name_ar, name_en }` أو `null` | |
| `neighborhood` | `{ id, name_ar, name_en }` أو `null` | |

### تسميات أسباب رفض الطلب

يرى الباحث سبب الرفض بهذه الصياغة في الإشعار وفي بطاقة الطلب، متبوعة بـ « — » ثم ملاحظة الموظف إن وُجدت. استخدم الصياغة نفسها في نافذة الرفض باللوحة حتى يطابق ما يراه الموظف ما يراه الباحث:

| `reason_code` | العربية | English |
| --- | --- | --- |
| `not_serious` | طلب غير جاد | Not a serious request |
| `incomplete_data` | بيانات ناقصة | Incomplete details |
| `out_of_coverage` | خارج النطاق الجغرافي | Outside our coverage area |
| `duplicate` | طلب مكرر | Duplicate request |
| `other` | سبب آخر | Other reason |

للاطلاع: مراحل الطلب كما يعرضها التطبيق (`stage`): `pending_review` ← «قيد المراجعة» (`under_review`)، `searching` ← «نبحث لك»، `offers_received` ← «وصلتك عروض»، `viewing` ← «معاينة»، `closed` ← «مغلق»، `rejected` ← مرفوض.

### مثال JSON مختصر

```json
{
  "id": "uuid",
  "sent_at": "…",
  "is_available": true,
  "can_respond": false,
  "response": "not_suitable",
  "response_reason_code": "price",
  "response_reason": "السعر أعلى من ميزانيتي",
  "responded_at": "…",
  "sender": { "first_name": "سارة" },
  "listing": {
    "id": "uuid", "reference": "LST-…", "title": "شقة للإيجار في المزة",
    "price": { "amount": "400.0000", "currency": "USD", "period": "monthly" },
    "property_type": { "id": "uuid", "code": "apartment", "name_ar": "شقة", "name_en": "Apartment" },
    "purpose": { "id": "uuid", "code": "rent", "name_ar": "إيجار", "name_en": "For rent" },
    "region": { "id": "uuid", "name_ar": "دمشق", "name_en": "Damascus" },
    "neighborhood": { "id": "uuid", "name_ar": "المزة", "name_en": "Mezzeh" }
  },
  "listing_id": "uuid",
  "sent_by": "uuid"
}
```

### ما يجب تعديله في الواجهة

- [ ] عرض سبب عدم الملاءمة (بالتسمية العربية) بجانب نص الرد في قائمة العروض وفي الخط الزمني (`payload.reason_code` للحدث `offer.responded`).
- [ ] عرض «أرسله: سارة» من `sender.first_name` (أو اسم الموظف الكامل من `sent_by` إن كانت اللوحة تحمّل قائمة الموظفين).
- [ ] استبدال حل المعرّفات (`property_type_id`، `region_id`…) بالأسماء المرفقة في بطاقة العقار، وإضافة «/ شهرياً» حين `price.period = monthly`.
- [ ] عرض `budget.min = 0` بصيغة «بلا حد أدنى» بدل «0».
- [ ] توحيد نصوص أسباب الرفض في نافذة الرفض مع الجدول أعلاه، وتنبيه الموظف إلى أن الملاحظة تظهر للباحث حرفياً.

---

## 8. العملاء بلا اسم (`display_name` قد يكون `null`)

### ما الذي تغيّر ⚠️

صار العميل الجديد يوثّق هاتفه أولاً ويُدخل اسمه في شاشة لاحقة (أو يتخطاها)، فقد يوجد حساب نشط **بلا اسم**: `display_name = null`. كل شاشة في اللوحة تعرض اسم عميل يجب أن تتعامل مع `null` حتى لا تعرض «null» أو فراغاً أو تنكسر عند استدعاء دوال نصية عليه.

### أين يظهر الاسم وما البديل المقترح

| الشاشة | المسار | المسار داخل الاستجابة | بديل متاح في نفس الكائن | العرض المقترح عند `null` |
| --- | --- | --- | --- | --- |
| قائمة العملاء وصفحة العميل | `GET /admin/customers`، `/admin/customers/{customer}` | `display_name` | `phone_masked` | «عميل بلا اسم» + الرقم المقنّع |
| الاستفسارات | `GET /admin/inquiries`، `/admin/inquiries/{inquiry}` | `seeker.display_name`، `owner.display_name` | `phone_masked` | «باحث بلا اسم» / «مالك بلا اسم» + الرقم المقنّع |
| صندوق طلبات العقار وتفاصيل الطلب | `GET /admin/requests`، `/admin/requests/{propertyRequest}` | `seeker.display_name` | `seeker.id` فقط (**لا يوجد رقم مقنّع**) | «باحث بلا اسم» مع رابط إلى صفحة العميل `/admin/customers/{seeker.id}` |
| طلبات الخدمات | `GET /admin/service-requests`، `/admin/service-requests/{serviceRequest}` | `requester.display_name` | `requester.phone_masked` | «عميل بلا اسم» + الرقم المقنّع |
| تسجيلات الاهتمام ⚠️ D3 | `GET /admin/investments/interests` | `seeker.display_name` (و `seeker` نفسه قد يكون `null` لحساب محذوف) | `seeker.phone_masked` | «مسجِّل بلا اسم» + الرقم المقنّع |
| تصدير تسجيلات الاهتمام CSV ⚠️ D3 | `GET /admin/investments/interests/export` | عمود الاسم | — | الخلية فارغة؛ لا عمل على الواجهة، لكن نبّه المستخدمين |

ملاحظات:

- البحث في قائمة العملاء (`search`) يطابق الاسم والبريد جزئياً والهاتف مطابقة تامة. العميل بلا اسم لا يُعثر عليه بالاسم؛ ابحث برقم هاتفه الكامل.
- حقلا `profile_completed` و `home_region` الجديدان في كائن العميل يخصان التطبيق فقط، ولا يظهران في كائن العميل في اللوحة.

### مثال JSON مختصر

```json
{ "seeker": { "id": "uuid", "display_name": null, "phone_masked": "**********445" } }
```

### ما يجب تعديله في الواجهة

- [ ] دالة عرض موحّدة للاسم: `display_name ?? "عميل بلا اسم"`، مع إلحاق `phone_masked` حين يتوفر.
- [ ] تطبيقها في كل الشاشات في الجدول أعلاه، وفي أي ترتيب أو تصفية على جهة العميل تعتمد على الاسم (لا تفترض أنه نص).
- [ ] في صندوق طلبات العقار: رابط إلى صفحة العميل بدل الاسم الفارغ.
- [ ] مراجعة الصور الرمزية والأحرف الأولى المبنية على الاسم (لا تستدعِ `display_name[0]` على `null`).

---

## 9. إشعارات الموظفين

### ما الذي تغيّر

- كل عنصر في صندوق الإشعارات يحمل حقلاً جديداً `actions`: قائمة أزرار رد مباشر على الإشعار. حالياً لا يملكها إلا إشعار العميل `listing.availability_question`، فهي في **كل إشعارات الموظفين مصفوفة فارغة `[]`**.
- إشعارا الموظف `offer.want_viewing` و `offer.not_suitable` يحملان في `data` الحقل `reason_code` (أحد رموز البند 7، أو `null` إن لم يختر الباحث سبباً، وهو `null` دائماً مع `want_viewing`).
- قيم `data` قد تحمل مصفوفات في بعض إشعارات العملاء (مثل `request_ids`)؛ لا يخص ذلك إشعارات الموظفين حالياً، لكن لا تفترض أن كل قيمة في `data` نص.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `GET` | `/admin/notifications` | موظف مصادَق | `actions` في كل عنصر |
| `POST` | `/admin/notifications/{notification}/read` | موظف مصادَق | `actions` في الكائن المُعاد |

### جدول الحقول

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `actions` | مصفوفة `{ key, label_ar, label_en }` | فارغة لكل أنواع الموظفين |
| `data.reason_code` (لـ `offer.*`) | نص أو `null` | `price` \| `location` \| `size` \| `condition` \| `other` |

### مثال JSON مختصر

```json
{
  "id": "uuid",
  "type": "offer.not_suitable",
  "category": "operational",
  "title": { "ar": "عرض غير مناسب", "en": "Offer not suitable" },
  "body": { "ar": "رأى الباحث أن العقار … لا يناسب الطلب ….", "en": "…" },
  "data": { "request_id": "uuid", "reference": "…", "offer_id": "uuid", "listing_reference": "LST-…", "reason_code": "price" },
  "actions": [],
  "read_at": null,
  "created_at": "…"
}
```

### ما يجب تعديله في الواجهة

- [ ] قبول الحقل `actions` في نوع الإشعار (TypeScript) وتجاهله في العرض.
- [ ] في إشعار `offer.not_suitable`: إلحاق السبب بالتسمية العربية بنص الإشعار حين يتوفر `data.reason_code`.

---

## 10. إدارة العقارات ومراجعة الإعلانات (آثار غير مباشرة)

### ما الذي تغيّر

لم يتغير أي كائن من كائنات العقار في اللوحة (`StaffListingResource`). الحقول الجديدة `display_status` و `wizard_step` و `has_pending_revision` و `availability_question.days_left` تخص شاشة «إعلاناتي» في التطبيق فقط. لكن هناك آثار يراها الموظف:

- **العنوان التلقائي:** معالج النشر في التطبيق لم يعد يحوي حقل عنوان. إن أُرسل الإعلان للمراجعة دون `title_ar` يولّد الخادم عنواناً من اختيارات الكتالوج بالصيغة «<النوع> <الغرض> في <الحي أو المنطقة>»، مثل «شقة للبيع في المزة» (البيع «للبيع» والإيجار «للإيجار»). يُكتب في محتوى النسخة كأنه مُدخل يدوياً، فيراه المراجع في `payload.title_ar`. تغيير `name_ar` لنوع أو منطقة من اللوحة يؤثر على العناوين المولدة لاحقاً فقط.
- **تأكيد الإتاحة دون سؤال:** يستطيع الناشر الآن تأكيد أن عقاره المنشور ما زال متاحاً حتى قبل أن يُسأل، فيُعاد ضبط `availability_due_at` في كائن العقار باللوحة.
- **أسباب الرفض تظهر للناشر:** شاشة «إعلاناتي» تعرض الآن تسمية سبب آخر قرار مراجعة (`last_review.reason_label`) من جدول أسباب الرفض الذي يديره الموظفون (§20.11–20.13 في `DASHBOARD_API.md`). أي نص يُكتب في `label_ar` / `label_en` لسبب رفض صار يظهر للمستخدم حرفياً.
- مرحلة المعالج (`wizard_step`) تُحفظ بجانب محتوى النسخة وليست جزءاً منه، فلا تظهر في مقارنة المراجعة.

### الـ endpoints

لا تغيير في مسارات `/admin/listings/*` و `/admin/moderation/*` ضمن هذه الجولة.

### جدول الحقول

لا حقول جديدة في طلبات أو استجابات اللوحة.

### مثال JSON مختصر

محتوى نسخة أُرسلت دون عنوان، كما يراه المراجع:

```json
{ "payload": { "title_ar": "شقة للبيع في المزة", "property_type_id": "uuid", "purpose_id": "uuid", "neighborhood_id": "uuid" } }
```

### ما يجب تعديله في الواجهة

- [ ] لا يلزم تعديل برمجي.
- [ ] في شاشة أسباب الرفض: توضيح أن التسمية تظهر للناشر في التطبيق، ومراجعة صياغة الأسباب الحالية.
- [ ] إبلاغ المراجعين بأن العنوان قد يكون مولداً آلياً، وأن رفضه يعني طلب تعديل الاختيارات أو إضافة عنوان.

---

## 11. المشاريع والاستثمار ⚠️ D3

> ⚠️ **مغلق افتراضياً.** كل مسارات `/admin/investments/*` خلف البوابة `INSIDE_FEATURE_INVESTMENTS` (القيمة الافتراضية `false`)، وتُرجع 404 ما دامت مغلقة.

### ما الذي تغيّر

1. **المشروع** له حقول جديدة في الإنشاء والتعديل: مرحلة البناء `construction_status`، ودقة موعد التسليم `delivery_precision`، ولكل وحدة: `unit_code` و `rooms` و `availability`.
2. **الفرصة** لها حقول جديدة: `investment_starts_precision` و `return_period` و `return_is_estimated`.
3. **مسار جديد** لتحديث حالة وحدة واحدة (متاحة / محجوزة / مباعة) في أي مرحلة، بما فيها بعد النشر، دون إعادة المشروع إلى المراجعة.
4. **حقول عرض جديدة** في كائني المشروع والفرصة للموظف (صورة الغلاف، سعر البداية، عدد الوحدات، شارة التوثيق…).
5. **شارة «موثّق» للناشر** (`publisher.verified`): مشاريع وفرص INSIDE موثّقة دائماً. لغيرها: `true` حين يكون حساب المنظمة نشطاً (`account_status = active`) **ولها قدرة مفعّلة** من النوع المناسب (مطوّر للمشاريع، شركة استثمار للفرص). حالة توثيق المكتب نفسه (`verification_status`) **لا تُشترط**؛ مراجعة القدرة (§28) هي التوثيق لهذه الحسابات.
6. **تنزيل الملفات** من مسارات الموظف (`…/media/{media}` و `…/files/{file}`) يرسل الآن ترويسة `Content-Disposition` باسم الملف الأصلي (مع امتداد الملف المخزّن فعلاً، فالصور تصبح `.jpg`).
7. لمشاريع INSIDE صار `publisher.contact_number` و `publisher.whatsapp` يأخذان رقمي فريق INSIDE من إعدادات الخادم (`INSIDE_CONTACT_PHONE`، `INSIDE_CONTACT_WHATSAPP`)، و `null` إن لم يُضبطا.

### الـ endpoints

| الطريقة | المسار | الصلاحية | التغيير |
| --- | --- | --- | --- |
| `POST` | `/admin/investments/projects` | `investments.publish_inside` | الحقول الجديدة للمشروع والوحدات |
| `PATCH` | `/admin/investments/projects/{project}` | `investments.publish_inside` | نفسها |
| `PATCH` | `/admin/investments/projects/{project}/units/{unit}` | `investments.publish_inside` | **جديد**: `{ availability }` |
| `POST` | `/admin/investments/opportunities` | `investments.publish_inside` | الحقول الجديدة للفرصة |
| `PATCH` | `/admin/investments/opportunities/{opportunity}` | `investments.publish_inside` | نفسها |
| `GET` | `/admin/investments/projects*`، `/admin/investments/opportunities*`، `/admin/investments/reviews/*` | كما في §30 | حقول العرض الجديدة |

### جدول الحقول — المشروع (طلب)

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `construction_status` | نص أو `null` | لا | `planned` \| `under_construction` \| `finishing` \| `completed` | شارة الحالة في التطبيق |
| `delivery_precision` | نص | لا (افتراضي `day`) | `day` \| `month` \| `quarter` \| `year`؛ **لا يقبل `null`** | يعرض التطبيق `delivery_date` بهذه الدقة («الربع الرابع 2027»). الاختبارات ترسل آخر يوم في الفترة (`2027-12-31` مع `quarter`) |
| `units.*.unit_code` | نص أو `null` | لا | حتى 40 حرفاً؛ غير مكرر داخل نفس الطلب (دون اعتبار حالة الأحرف) | مثل `A-302` |
| `units.*.rooms` | عدد صحيح أو `null` | لا | 0–99 | |
| `units.*.availability` | نص | لا (افتراضي `available`) | `available` \| `reserved` \| `sold`؛ **لا يقبل `null`** | |

⚠️ إرسال `units` في `PATCH` **يحذف كل الوحدات ويعيد إنشاءها**، فتتغير معرّفات الوحدات. الوحدة المرسلة دون `availability` تحتفظ بحالتها السابقة إن كان لها `unit_code` نفسه في القائمة القديمة، وإلا تصبح `available`. الأسلم أن ترسل `availability` لكل وحدة، وأن تعيد تحميل المعرّفات قبل استعمال مسار الوحدة.

### جدول الحقول — حالة وحدة (المسار الجديد)

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `availability` | نص | نعم | `available` \| `reserved` \| `sold` | يعمل في كل حالات المشروع، ولا يعيده إلى المراجعة |

| خطأ | السبب |
| --- | --- |
| 403 | لا تملك `investments.publish_inside` |
| 404 `PROJECT_UNIT_NOT_FOUND` | الوحدة لا تتبع هذا المشروع |
| 404 `NOT_FOUND` | المشروع غير موجود أو البوابة مغلقة |
| 409 `NOT_AN_INSIDE_DRAFT` | المشروع ليس مشروع INSIDE (وحدات مشاريع المطوّرين يحدّثها المطوّر من التطبيق). اسم الرمز ورسالته يتحدثان عن النشر، لكنه نفس الرفض |
| 422 | قيمة `availability` غير صالحة |

حدث تدقيق جديد: `investment.project_unit_availability_changed` (الهدف `investment_project`، والبيانات `{ unit_id, from, to }`)، يُسجَّل فقط حين تتغير القيمة فعلاً. تغيير الحالات عبر إرسال `units` كاملة يُسجَّل كتعديل مسودة عادي.

### جدول الحقول — الفرصة (طلب)

| الحقل | النوع | إلزامي | القواعد | ملاحظات |
| --- | --- | --- | --- | --- |
| `investment_starts_precision` | نص | لا (افتراضي `day`) | `day` \| `month`؛ **لا يقبل `null`** | `month` تعني عرض «نيسان 2027» |
| `return_period` | نص أو `null` | لا | `annual` \| `total` | هل نسبة العائد سنوية أم على كامل المدة |
| `return_is_estimated` | منطقي | لا (افتراضي `true`) | boolean | يُظهر «(تقديري)» بجانب العائد |

### جدول الحقول — حقول العرض الجديدة

| الكائن | الحقل | النوع | ملاحظات |
| --- | --- | --- | --- |
| Project | `construction_status` | نص أو `null` | |
| Project | `delivery_precision` | نص | |
| Project | `progress_updated_at` | تاريخ أو `null` | آخر تحديث إنجاز معتمد، وإلا تاريخ النشر |
| Project | `units[].unit_code`، `units[].rooms`، `units[].availability` | | |
| Project | `units_count`، `available_units_count` | عدد صحيح | |
| Project | `starting_price` | `{ amount, currency }` أو `null` | أقل سعر بين الوحدات **المتاحة** فقط، بالدولار إن وُجدت وحدة متاحة بالدولار، وإلا بالليرة. `null` إن لم تبقَ وحدة متاحة. أما `price_ranges` فيشمل كل الوحدات |
| Project | `cover_image_url` | نص أو `null` | أول صورة تصميم، وإلا أول صورة للوضع الحالي؛ مسار admin محمي بالتوكن (حمّله كـ blob) |
| Project | `share_url` | نص | رابط المشاركة العام |
| Project | `publisher.verified`، `publisher.whatsapp` | منطقي، نص أو `null` | |
| Opportunity | `investment_starts_precision` | نص | |
| Opportunity | `expected_return.period`، `expected_return.is_estimated` | نص أو `null`، منطقي | |
| Opportunity | `payback_months` | عدد صحيح أو `null` | أشهر كاملة من بدء الاستثمار حتى إعادة الأموال |
| Opportunity | `cover_image_url` | نص أو `null` | أول ملف صورة **عام** للفرصة؛ مسار admin محمي |
| Opportunity | `files[].size_bytes` | عدد صحيح | |
| Opportunity | `publisher.verified` | منطقي | |

### مثال JSON مختصر

```json
PATCH /api/v1/admin/investments/projects/{project}/units/{unit}
{ "availability": "reserved" }
```

```json
{
  "project": {
    "id": "uuid",
    "construction_status": "under_construction",
    "delivery_date": "2027-12-31",
    "delivery_precision": "quarter",
    "progress_updated_at": "2026-12-01T10:00:00.000000Z",
    "units": [
      { "id": "uuid", "unit_code": "A-302", "details": "شقة 3 غرف", "rooms": 3, "area_sqm": "145.00",
        "price": { "amount": "85000.0000", "currency": "USD" }, "availability": "reserved" }
    ],
    "units_count": 1,
    "available_units_count": 0,
    "starting_price": { "amount": "85000.0000", "currency": "USD" },
    "cover_image_url": "…/api/v1/admin/investments/projects/<id>/media/<media>",
    "share_url": "https://…/projects/<id>",
    "publisher": { "type": "inside", "organization_id": null, "name": "INSIDE", "contact_number": null, "verified": true, "whatsapp": null }
  }
}
```

```json
POST /api/v1/admin/investments/opportunities
{ "…": "الحقول الحالية", "investment_starts_precision": "month", "return_period": "annual", "return_is_estimated": true }
```

### ما يجب تعديله في الواجهة

- [ ] نموذج المشروع: قائمة «مرحلة البناء»، وقائمة «دقة موعد التسليم» بجانب التاريخ (مع ضبط التاريخ على آخر يوم في الفترة المختارة).
- [ ] جدول الوحدات في النموذج: أعمدة «رمز الوحدة» و«الغرف» و«الحالة»، مع منع تكرار الرمز، وإرسال الحالة لكل وحدة دائماً.
- [ ] في صفحة المشروع المنشور: قائمة منسدلة لحالة كل وحدة تستدعي المسار الجديد، وتحديث العرض من `project` المُعاد.
- [ ] نموذج الفرصة: «دقة تاريخ البدء»، «فترة العائد» (سنوي / على كامل المدة / غير محدد)، ومربع «العائد تقديري».
- [ ] عرض الحقول الجديدة في صفحتي المشروع والفرصة وفي شاشة المراجعة (الغلاف، سعر البداية، عدد الوحدات المتاحة، مدة الاسترداد، شارة التوثيق).
- [ ] الاعتماد على `Content-Disposition` لاسم الملف عند تنزيل الوسائط والملفات.
- [ ] إضافة الحدث `investment.project_unit_availability_changed` إلى قائمة فلتر سجل الإجراءات.

---

## 12. تغيير الباقة المجدول ⚠️ D2

> ⚠️ **مغلق افتراضياً.** البوابة `INSIDE_FEATURE_SUBSCRIPTION_CHANGES` (القيمة الافتراضية `false`). المسارات خاصة بالمكتب في التطبيق وتُرجع 404 ما دامت مغلقة. **لا يوجد أي مسار دفع**.

### ما الذي تغيّر

مسارات جديدة للمكتب فقط (لا تستدعيها اللوحة):

| الطريقة | المسار | الغرض |
| --- | --- | --- |
| `GET` | `/mobile/subscriptions/change-quote?package_version_id=` | عرض سعر الترقية أو التجديد أو التخفيض (`kind`: `new` \| `renewal` \| `upgrade` \| `downgrade`) |
| `POST` | `/mobile/subscriptions/scheduled-change` | جدولة **تخفيض** يسري عند التجديد القادم |
| `DELETE` | `/mobile/subscriptions/scheduled-change` | إلغاء التخفيض المجدول |

ما يظهر في اللوحة:

1. **في كائن الاشتراك** (`/admin/subscriptions` والتفعيل اليدوي): الحقل `scheduled_change` يحمل التخفيض المعلّق، وإلا `null`.
2. **في سجل الإجراءات** (`/admin/audit-logs`): حدثان جديدان بفاعل من نوع العميل، والهدف `subscription`:
   - `subscription.downgrade_scheduled` (البيانات: `organization_id`، `target_package_version_id`، `effective_at`)
   - `subscription.downgrade_cancelled` (البيانات: `organization_id`، `scheduled_change_id`)
3. أحداث بالاسمين نفسيهما تُكتب في سجل أحداث الاشتراك الداخلي (`subscription_events`)، لكن **لا يوجد مسار في اللوحة يعرض هذا السجل**.
4. عرض السعر بالليرة السورية (`gateway_amount`) يعتمد على سعر صرف USD↔SYP المُدخل من شاشة أسعار الصرف (§18.3–18.4)؛ دونه يكون `null`.

قيود حالية يجب أن يعرفها الموظفون:

- لا توجد خطوة تجديد تطبّق التخفيض. يبقى السجل معلّقاً في قاعدة البيانات، لكن `scheduled_change` لا يُعرض إلا على اشتراك `active`، فيصل `null` على الاشتراك المنتهي أو الملغى.
- لا يوجد مسار في اللوحة لإلغاء تخفيض جدوله مكتب.
- طلب تخفيض جديد يلغي المعلّق السابق تلقائياً (معلّق واحد لكل اشتراك).

### جدول الحقول — `scheduled_change`

| الحقل | النوع | ملاحظات |
| --- | --- | --- |
| `id` | UUID | |
| `kind` | نص | دائماً `downgrade` |
| `package_version_id`، `package_id` | UUID | الباقة المستهدفة |
| `name_ar`، `name_en` | نص | اسم النسخة المستهدفة |
| `listing_limit` | عدد صحيح | حد الإعلانات بعد التخفيض |
| `effective_at` | تاريخ | نهاية الفترة الحالية |
| `requested_at` | تاريخ | |

### مثال JSON مختصر

```json
"scheduled_change": {
  "id": "uuid", "kind": "downgrade",
  "package_version_id": "uuid", "package_id": "uuid",
  "name_ar": "الفضية", "name_en": "Silver", "listing_limit": 20,
  "effective_at": "2027-01-30T00:00:00.000000Z", "requested_at": "2026-12-15T09:00:00.000000Z"
}
```

### ما يجب تعديله في الواجهة

- [ ] شارة «تخفيض مجدول إلى <الاسم> في <التاريخ>» في قائمة الاشتراكات وصفحة المكتب حين يكون `scheduled_change` غير `null` (أخفِها أو اعرضها بلون باهت إن كان الاشتراك منتهياً).
- [ ] إضافة `subscription.downgrade_scheduled` و `subscription.downgrade_cancelled` إلى قائمة فلتر سجل الإجراءات.

---

## تغييرات لا تتطلب عملاً من لوحة التحكم

هذه تغييرات تخص التطبيق وحده، تُذكر حتى لا يبحث عنها فريق اللوحة:

- **التسجيل والملف الشخصي:** الاسم اختياري عند توثيق الهاتف (أثره على اللوحة في البند 8)، وحقلا `profile_completed` و `home_region` في كائن العميل، وقبول `home_region_id` في تعديل الملف الشخصي.
- **تسجيل المكتب من التطبيق:** حقول الإنشاء الجديدة، وتعديل المكتب برفع ملفات (`POST` مع `_method=PATCH`)، ومسارا المالك `GET /mobile/organizations/{organization}/logo|cover`، والمسار العام `GET /public/organizations/{organization}/cover`، والحقل `has_commercial_registration_number` في رؤية المالك.
- **البحث والعرض العام:** `price.period` و `price_approximation` (تقريب USD↔SYP للعرض فقط) و `location` و `cover_image_url` و `publisher.contact.whatsapp` و `specifications[]` في بطاقات العقار؛ المسار `GET /public/listings/reference/{reference}`؛ أقسام الصفحة الرئيسية `GET /public/listings/home`؛ دليل المكاتب `GET /public/offices`؛ `whatsapp_url` في التواصل؛ عناصر المفضلة المؤرشفة؛ `GET /public/exchange-rates/current`.
  - أثر غير مباشر: أسعار الصرف التي تُدخلها اللوحة صارت تظهر للعامة عبر التقريب، فيجب إبقاء سعر USD↔SYP محدّثاً.
- **إعلانات الناشر:** `wizard_step`، والعنوان التلقائي، وفلاتر «إعلاناتي» وملخصها، و `display_status`، ونظرة التمييز العامة `GET /mobile/listings/featuring`، وتأكيد الإتاحة دون سؤال.
- **باقات المكتب:** `is_current` في قائمة الباقات، والحقول الجديدة في `/mobile/subscriptions/me`، و `is_trial` في إشعارات قرب الانتهاء.
- **طلبات الباحث:** الملخص `summary { open_count, open_limit, can_create }`، و `stage` و `labels` و `rejection.reason_label` و `matches_count`، والحد الأدنى الاختياري للميزانية، و `reason_code` في الرد على العرض.
- **الخدمات:** `GET /public/service-types` للزائر، و `contacted_at` و `scheduled_at` في نسخة العميل، و `service_code` و `scheduled_at` في بيانات إشعار تغيير الحالة.
- **الإشعارات:** `GET /mobile/notifications/unread-count`، وأزرار الرد على سؤال الإتاحة، و `request_ids` في ملخص المطابقات.
- **الاستثمار (D3):** فلاتر `q` و `construction_status` في القائمة العامة للمشاريع، و `viewer_interest` في تفاصيل الفرصة، ومسار المطوّر `PATCH /mobile/investments/developer/projects/{project}/units/{unit}`.
- **تغيير الباقة (D2):** مسارات العرض والجدولة والإلغاء للمكتب (البند 12).
- **خدمات خارجية غير مفعّلة:** إرسال رمز التحقق عبر الرسائل النصية يعتمد على إعداد مزوّد، والإشعارات الفورية تعتمد على إعداد مزوّدها، ولا يوجد أي مسار دفع.

---

## قائمة تحقق

**أولوية عالية**

- [ ] (8) دالة عرض موحّدة لاسم العميل تتعامل مع `null`، مطبّقة في: العملاء، الاستفسارات، صندوق طلبات العقار وتفاصيله، طلبات الخدمات، تسجيلات الاهتمام.
- [ ] (8) رابط صفحة العميل بدل الاسم الفارغ في صندوق طلبات العقار.
- [ ] (6) منتقي تاريخ ووقت إلزامي عند الانتقال إلى «مجدول»، يُرسل بإزاحة المنطقة الزمنية، ولا يُرسل مع الحالات الأخرى.
- [ ] (6) منع الموعد في الماضي، وعرض `contacted_at` و `scheduled_at`، والتعامل مع `VALIDATION_ERROR` و `SERVICE_REQUEST_SCHEDULE_REQUIRED`.
- [ ] (2) حقلا «قسم العرض» و«الأيقونة» في نموذج الخاصية وجدولها، مع منتقي أيقونات بالمفاتيح المعتمدة.
- [ ] (2) نفس منتقي الأيقونات لأنواع العقار.
- [ ] (3) تعطيل أو حماية `code` للسجلات المزروعة (`sale`، `rent`، `house`، `apartment`…)، وتنسيق إعادة الزرع مع فريق الخادم.
- [ ] (3) بعد الزرع: مراجعة روابط الخصائص للنوع `house` وإعلانات `apartment` القديمة.
- [ ] (1) حقول العنوان الفرعي ونص الزر في نموذجي البانر ومعاينته، مع تنبيه الزر بلا رابط.

**أولوية متوسطة**

- [ ] (2) منتقيات المناطق عبر `GET /public/catalog/regions` بالفلاتر `kind` و `parent_id` و `q`.
- [ ] (2) عدم إرسال `kind` عند تعديل محافظة، وعدم عرض `governorate` خياراً في الإنشاء.
- [ ] (5) أعمدة المنطقة وواتساب في المكاتب، وشارة «لم يُدخل رقم السجل التجاري»، وعرض الشعار والغلاف من `logo_url` و `cover_url` لكل المكاتب.
- [ ] (5) تنبيه قبل التفعيل اليدوي لمكتب بلا رقم سجل.
- [ ] (4) السطر التعريفي في نموذج نسخة الباقة، وعرض «سعر الإعلان الواحد»، وتجاهل `is_current`.
- [ ] (4) «الأيام المتبقية» وشريط التقدم في الاشتراكات، وعرض `price` كسعر باقة، وحساب المدة الممنوحة من التاريخين.
- [ ] (7) سبب عدم الملاءمة بالتسمية العربية في العروض والخط الزمني، واسم المرسِل، وأسماء الكتالوج و«/ شهرياً» في بطاقة العقار.
- [ ] (7) «بلا حد أدنى» حين `budget.min = 0`، وتوحيد نصوص أسباب الرفض.

**أولوية منخفضة**

- [ ] (9) قبول `actions` في نوع الإشعار، وإظهار `reason_code` في إشعار `offer.not_suitable`.
- [ ] (10) توضيح أن تسميات أسباب الرفض تظهر للناشر، ومراجعة صياغتها.
- [ ] (11) ⚠️ D3: حقول المشروع والوحدات والفرصة الجديدة في النماذج، ومسار حالة الوحدة، وحقول العرض، وإرسال `availability` لكل وحدة عند تعديل القائمة.
- [ ] (12) ⚠️ D2: شارة التخفيض المجدول في الاشتراكات.
- [ ] (11، 12) إضافة أحداث التدقيق الجديدة إلى فلتر سجل الإجراءات: `investment.project_unit_availability_changed`، `subscription.downgrade_scheduled`، `subscription.downgrade_cancelled`.
