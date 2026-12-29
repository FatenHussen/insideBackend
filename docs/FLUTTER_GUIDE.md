# INSIDE — دليل ربط تطبيق Flutter

> **الجمهور:** فريق تطبيق Flutter.  
> **الإصدار:** Mobile API `v1` · آخر تحديث 2026-12-29.  
> **المرجع البصري:** شاشات الوضع الفاتح في `docs/inside app/`.  
> **عقد الحقول الكامل:** [`FLUTTER_API.md`](FLUTTER_API.md) — كل مسار، كل حقل، وكل كود خطأ. ما لم يُذكر هناك غير موجود في الخادم.  
> **Postman:** [`INSIDE.Flutter.postman_collection.json`](INSIDE.Flutter.postman_collection.json) مع البيئة [`INSIDE.Flutter.local.postman_environment.json`](INSIDE.Flutter.local.postman_environment.json).

هذا الدليل يشرح **كيف يُبنى التطبيق فوق الـ API**: ترتيب الشاشات، الاستدعاءات، قواعد العرض، والحالات الفارغة. التفاصيل الحرفية للحقول تبقى في `FLUTTER_API.md`.

---

## فهرس

1. [كيف تستخدم هذا الدليل](#1-كيف-تستخدم-هذا-الدليل)
2. [الاتصال والمصادقة](#2-الاتصال-والمصادقة)
3. [غلاف الاستجابة والأخطاء](#3-غلاف-الاستجابة-والأخطاء)
4. [إعداد العميل في Flutter](#4-إعداد-العميل-في-flutter)
5. [خريطة الشاشات](#5-خريطة-الشاشات)
6. [التسجيل والدخول وإكمال الملف](#6-التسجيل-والدخول-وإكمال-الملف)
7. [الرئيسية والبحث والعقار والمكتب](#7-الرئيسية-والبحث-والعقار-والمكتب)
8. [المفضلة والوساطة والإبلاغ](#8-المفضلة-والوساطة-والإبلاغ)
9. [نشر العقار وعقاراتي](#9-نشر-العقار-وعقاراتي)
10. [المكتب والباقات والدفع اليدوي](#10-المكتب-والباقات-والدفع-اليدوي)
11. [طلبات العقار والخدمات والإشعارات](#11-طلبات-العقار-والخدمات-والإشعارات)
12. [الاستثمار: المطوّر وشركة الاستثمار](#12-الاستثمار-المطوّر-وشركة-الاستثمار)
13. [حالات المحتوى الفارغ](#13-حالات-المحتوى-الفارغ)
14. [Postman](#14-postman)
15. [قائمة تحقق الربط](#15-قائمة-تحقق-الربط)
16. [جدول الشاشات والمسارات](#16-جدول-الشاشات-والمسارات)

---

## 1. كيف تستخدم هذا الدليل

| الملف | متى تفتحه |
| --- | --- |
| هذا الدليل | أثناء بناء الشاشة: أي مسار، أي حقل تعرض، أي خطأ تعالجه |
| `FLUTTER_API.md` | عند الحاجة لجدول الحقول الكامل أو مثال JSON كامل |
| مجموعة Postman | لتجربة المسار يدوياً قبل ربط الشاشة |
| `docs/inside app/` | للنص والتخطيط المعتمد |

قواعد ثابتة في كل الشاشات:

- لا تثبّت أسماء الأنواع أو الباقات أو طرق الدفع. اعرض ما يصل من الخادم.
- المبالغ نصوص عشرية (`"85000.0000"`). حوّلها للعرض فقط، ولا تحسب فرقاً أو صرفاً في التطبيق.
- التواريخ ISO-8601 بتوقيت UTC. حوّلها للتوقيت المحلي عند العرض.
- المعرّفات UUID. أي معرّف غير صالح في المسار يعيد `404`.
- `error.message` إنجليزي للمطوّر. رسالة المستخدم تُختار من `error.code`.
- مسارات الصور تعيد بايتات الملف، وليست JSON.

---

## 2. الاتصال والمصادقة

### 2.1 عنوان الأساس

المسارات تحت `/api/v1`.

| البيئة | عنوان التطبيق |
| --- | --- |
| Postman على الحاسوب | `http://127.0.0.1:8000/api/v1` |
| محاكي Android | `http://10.0.2.2:8000/api/v1` |
| محاكي iOS | `http://127.0.0.1:8000/api/v1` |
| جهاز حقيقي | عنوان الحاسوب على الشبكة، مع `php artisan serve --host=0.0.0.0` |

على جهاز التطوير الحالي، إذا كان المنفذ `8000` مشغولاً بخدمة أخرى، شغّل INSIDE على منفذ آخر ووجّه التطبيق إليه. روابط الصور تُبنى من عنوان الخادم الذي يستقبل الطلب.

Android يمنع HTTP غير المشفّر. في نسخة debug فقط فعّل `android:usesCleartextTraffic="true"`. الإنتاج HTTPS دائماً.

### 2.2 نوعا المسارات

| البادئة | الجمهور | المصادقة |
| --- | --- | --- |
| `/api/v1/health` و`/health/ready` | التشغيل | بدون |
| `/api/v1/public/*` | زائر ومستخدم | بدون. أرسل التوكن إن وُجد لأن بعض الاستجابات تضيف `is_favorited` أو `viewer_interest` |
| `/api/v1/mobile/*` | مستخدم مسجّل | `Authorization: Bearer <token>` |
| `/api/v1/admin/*` | لوحة التحكم | خارج هذا الدليل |

لا توجد كوكيز ولا CSRF في تطبيق العميل.

### 2.3 التوكن

- يصدر من تحقق التسجيل أو تحقق الدخول: `data.token`.
- يُحفظ في `flutter_secure_storage` فقط.
- الصلاحية الافتراضية 90 يوماً من آخر استخدام. اعتمد على `401` للخروج، لا على `expires_at`.
- `401 UNAUTHENTICATED`: امسح التوكن وارجع إلى Welcome ثم شاشة رقم الهاتف.
- الدخول من نفس `device_id` يلغي التوكن السابق لذلك الجهاز.

### 2.4 معرّف الجهاز

- UUID يُولَّد مرة واحدة عند أول تشغيل ويبقى ثابتاً.
- يُرسل في جسم طلبات OTP وتغيير الهاتف وحذف الحساب.
- يجب أن يكون نفسه بين طلب الرمز والتحقق.
- لا تخلطه مع `id` في قائمة الأجهزة.

### 2.5 الهيدرات

| الهيدر | متى |
| --- | --- |
| `Accept: application/json` | دائماً |
| `Content-Type: application/json` | طلبات JSON |
| `Authorization: Bearer …` | `mobile/*`، واختياري على `public/*` |
| `X-Request-ID` | اختياري، UUID للتتبع |

في رفع الملفات اترك العميل يضع `multipart/form-data`.

---

## 3. غلاف الاستجابة والأخطاء

نجاح:

```json
{
  "success": true,
  "data": {},
  "meta": { "request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441" }
}
```

`data` دائماً كائن. القوائم داخل `data.items`.

خطأ:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "details": { "phone": ["A valid international phone number is required."] },
    "request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441"
  }
}
```

| HTTP | الكود الشائع | تصرّف التطبيق |
| --- | --- | --- |
| 401 | `UNAUTHENTICATED` | امسح التوكن وافتح الدخول |
| 403 | `ACCOUNT_SUSPENDED` | شاشة الحساب الموقوف مع `details.suspended_at` و`details.reason` |
| 403 | `ACCOUNT_DELETION_PENDING` | «حسابك قيد الحذف» بلا تاريخ ولا سبب |
| 404 | `NOT_FOUND` | غير موجود، أو ليس لك، أو ميزة مغلقة على هذا الخادم |
| 404 | `PHONE_NOT_REGISTERED` | انتقل تلقائياً لطلب رمز التسجيل |
| 409 | `PHONE_ALREADY_REGISTERED` | انتقل تلقائياً لطلب رمز الدخول |
| 409 | كود عمل | تعارض حالة. اقرأ `details` |
| 422 | `VALIDATION_ERROR` | اربط `details` بالحقول |
| 422 | `OTP_CODE_INCORRECT` | «الرمز غير صحيح» و`attempts_remaining` |
| 429 | `RATE_LIMITED` أو `OTP_LOCKED` | عدّاد من `Retry-After` |
| 503 | `SERVICE_UNAVAILABLE` | «الخدمة غير متاحة حالياً» |

أشكال القوائم:

- **A:** `items` + `pagination` (`current_page`, `per_page`, `total`, `last_page`).
- **B:** `items` فقط. القائمة الفارغة نتيجة صحيحة.
- **C:** أقسام مسمّاة في الرئيسية: `promoted`, `featured`, `recent`, `sale`, `rent`.

---

## 4. إعداد العميل في Flutter

الحزم المقترحة: `dio`، `flutter_secure_storage`، `uuid`.

```dart
class InsideApi {
  InsideApi({required String baseUrl})
      : dio = Dio(BaseOptions(
          baseUrl: baseUrl,
          connectTimeout: const Duration(seconds: 15),
          receiveTimeout: const Duration(seconds: 30),
          headers: {'Accept': 'application/json'},
        )) {
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await storage.read(key: 'customer_token');
        if (token != null) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        options.headers['X-Request-ID'] = const Uuid().v4();
        handler.next(options);
      },
      onError: (error, handler) async {
        if (error.response?.statusCode == 401) {
          await storage.delete(key: 'customer_token');
        }
        handler.next(error);
      },
    ));
  }

  final Dio dio;
  static const storage = FlutterSecureStorage();
}
```

رفع ملف مع تعديل: المسارات مسجّلة `PATCH`، وPHP لا يقرأ الملفات في `PATCH` بشكل موثوق. أرسل `POST` مع `_method=PATCH`.

المصفوفات في الاستعلام بصيغة `property_type_ids[]=…`. في dio استخدم `ListFormat.multiCompatible`.

عرض الصور:

| الصورة | توكن؟ |
| --- | --- |
| عقار منشور، شعار/غلاف مكتب عام، بانر، وسائط مشروع منشور، شاشات البداية | لا |
| مسودة عقاري، صورة الملف، شعار المكتب قبل التوثيق، QR شام كاش | نعم، مع `Authorization` |

---

## 5. خريطة الشاشات

| قسم فيغما | ماذا يفعل التطبيق |
| --- | --- |
| 1 البداية والتسجيل | Splash، Welcome، رقم الهاتف، الرمز، نوع الحساب، الملف، المنطقة، التوثيق |
| 2 التصفح | البحث، صفحة العقار، المشاركة، الإبلاغ، صفحة المكتب، المشاريع والفرص |
| 3 الزائر | رئيسية عامة، حسابي للزائر، المفضلة بعد الدخول |
| 4 بعد الدخول | إشعارات، إعدادات، ملف، لغة، خدمات، دعم، شروط |
| 5 الفردي | حسابي، طلب عقار، العروض، حد 3 عقارات، تمييز المالك المدفوع |
| 6 النشر | معالج 4 خطوات، المسودات، المراجعة، عقاراتي |
| 7 المكتب | الباقات، التجربة، الدفع اليدوي، التمييز من الرصيد، الترويج، النشر الاجتماعي |
| 8 المطوّر | مشاريعي، إضافة مشروع، تحديث الإنجاز، الصفحة العامة |
| 9 شركة الاستثمار | فرصي، إضافة فرصة، تسجيل الاهتمام من جهة الباحث |

المستخدم الواحد باحث ومالك. المكتب منظمة واحدة يملكها المستخدم. المطوّر وشركة الاستثمار قدرات على المنظمة بعد موافقة الفريق.

---

## 6. التسجيل والدخول وإكمال الملف

### 6.1 الإقلاع

1. `GET /api/v1/health` — تأكد أن الخدمة `inside-backend`.
2. `GET /api/v1/public/app-screens` — نصوص Splash وWelcome، وروابط الصور، وكائن الدعم.
3. حمّل `screens.splash.image_url` و`screens.welcome.image_url` إن لم يكونا `null`.
4. إن وُجد توكن: `GET /api/v1/mobile/auth/me`. عند `401` امسحه وتابع كزائر.

حقول الشاشة:

| عنصر فيغما | المصدر |
| --- | --- |
| خلفية 01 | `screens.splash.image_url` |
| «من زاوية مختلفة» | `screens.splash.tagline_ar` |
| «دمشق · سوريا» | `screens.splash.location_ar` |
| خلفية 02 | `screens.welcome.image_url` |
| العنوان والنص والأزرار | حقول `screens.welcome.*` |

### 6.2 شاشة رقم الهاتف

التطبيق لا يسأل إن كان للرقم حساب. شاشة 03 واحدة:

1. اجلب `GET /public/legal-documents` لعرض نسختي الموافقة وروابط الوثائق.
2. أرسل دائماً `POST /mobile/auth/register/otp/request` مع `phone` و`device_id`.
3. `202`: احفظ `challenge_id` وافتح شاشة 04 على مسار التسجيل.
4. `409 PHONE_ALREADY_REGISTERED`: أرسل فوراً `POST /mobile/auth/login/otp/request` بنفس الرقم والجهاز، ثم افتح 04 على مسار الدخول.

جسم طلب الرمز:

```json
{
  "phone": "+963944123456",
  "device_id": "7b201499-72dd-4cce-9b4e-d96c5e13165e"
}
```

استجابة `202`:

```json
{
  "challenge_id": "7b201499-72dd-4cce-9b4e-d96c5e13165e",
  "expires_in": 300,
  "resend_after": 60,
  "attempt_limit": 5,
  "attempts_remaining": 5
}
```

الخادم لا يعيد الرمز أبداً. على خادم التطوير المحلي، ما دام الرمز المؤقت مضبوطاً، يكون رمز كل رقم هو القيمة المؤقتة بلا رسالة.

### 6.3 شاشة رمز التحقق

تسجيل:

```json
{
  "challenge_id": "…",
  "code": "000000",
  "device_id": "…",
  "accepted_privacy_version": "<من legal-documents>",
  "accepted_terms_version": "<من legal-documents>"
}
```

المسار: `POST /mobile/auth/register/otp/verify`.

دخول: `POST /mobile/auth/login/otp/verify` بنفس الحقول بلا نسختي الوثائق.

احفظ `token`. الشاشة التالية من `user.profile_completed`:

- `false` → نوع الحساب (05) ثم إكمال الملف.
- `true` → الرئيسية.

عند `OTP_CODE_INCORRECT` اعرض `details.attempts_remaining`. عند `OTP_LOCKED` عطّل الإدخال حتى ينتهي العدّاد ثم اطلب رمزاً جديداً.

### 6.4 إكمال الملف

| الشاشة | الاستدعاء |
| --- | --- |
| نوع الحساب 05 | محلي. الخيارات: فردي، مكتب، مطوّر، شركة استثمار |
| حساب فردي 06 | `PATCH /mobile/profile` مع `display_name`. `home_region_id` اختياري. الاسم وحده يُكمل `profile_completed` |
| تحديد منطقة 10 | `GET /public/catalog/regions` |
| حساب مكتب 07 | `POST /mobile/organizations` مع `type=real_estate_office` أو بدونه |
| مطوّر 08 | `POST /mobile/organizations` مع `type=property_developer` |
| شركة 09 | `POST /mobile/organizations` مع `type=investment_company` |

حد المالك في الخادم **3** عقارات نشطة. اقرأ الرقم من `GET /mobile/listings/eligibility?publisher_type=owner` (`limit`) ولا تثبّت نص «عقاراً واحداً».

بعد نجاح 06 اعرض «حسابك جاهز» من `user.display_name` في الاستجابة نفسها.

### 6.5 الحساب والدعم

| الشاشة | المسارات |
| --- | --- |
| الملف | `GET/PATCH /mobile/profile`، رفع الصورة `POST` + `_method=PATCH` |
| تغيير الرقم | `POST /mobile/profile/phone/request-change` ثم `confirm-change` |
| حذف الحساب | `POST /mobile/account/deletion/request` ثم `confirm` |
| الأجهزة | `GET /mobile/auth/devices`، `DELETE /mobile/auth/devices/{id}` |
| الخروج | `POST /mobile/auth/logout` |
| المساعدة | `GET /public/support` و`GET /public/faqs` |
| الشروط والخصوصية | `GET /public/legal-documents/{type}` حيث `type` = `terms` أو `privacy` |
| اللغة | محلياً فوراً، ثم `PATCH /mobile/profile` مع `preferred_language` |

حذف الحساب يمسح الاسم والبريد والصورة ومنطقة السكن بعد فترة الاحتفاظ. اللغة المفضّلة تبقى. المفضلة تُحذف فوراً.

---

## 7. الرئيسية والبحث والعقار والمكتب

### 7.1 تحميل الرئيسية بالتوازي

- `GET /public/listings/home`
- `GET /public/banners`
- `GET /public/promotions?placement=home`
- `GET /public/catalog/property-types`
- `GET /public/catalog/property-purposes`
- `GET /public/offices`
- `GET /public/service-types`
- إن كانت بوابة الاستثمار مفتوحة على هذا الخادم: `GET /public/investments/projects`
- للمستخدم المسجّل: `GET /mobile/notifications/unread-count`

`GET /public/listings/home` لا يحتوي المشاريع. قسم «المشاريع الاستثمارية» من مسار الاستثمار.

شرائح الأنواع: ارسمها من استجابة الكتالوج بترتيب `display_order`. لا تثبّت شبكة فيغما. الكتالوج يعيد 13 نوعاً و`land` أخيراً.

أخفِ أي قسم رئيسي إذا كانت قائمته `[]`.

### 7.2 بطاقة العقار `PublicListing`

| عنصر البطاقة | الحقل |
| --- | --- |
| الصورة | `cover_image_url` |
| العنوان | `title` |
| الموقع | `location.region.name_ar` أو المحافظة، مع `address_line` |
| السعر | `price.amount` + `price.currency`، وأضف «/ شهرياً» إذا `price.period == "monthly"` |
| السعر التقريبي | `price_approximation`، وأخفِ الخانة إن كان `null` |
| الشرائح | `attributes.area_sqm`، `rooms`، `floor` |
| مميز / مروّج | `is_featured` / `is_promoted` |
| القلب | `is_favorited` إن وُجد. غيابه يعني زائراً |
| رقم الإعلان | `reference` كما يصل، مثل `IN-10005` |

أرسل التوكن على المسارات العامة إن وُجد حتى يصل `is_favorited`.

### 7.3 البحث

`GET /public/listings` مع الفلاتر الاختيارية.

| عنصر شاشة البحث | المعامل |
| --- | --- |
| بيع / إيجار | `purpose_id` |
| المحافظة / المنطقة | `governorate_id` / `region_id` |
| نص الموقع | `query` (حرفان على الأقل، يبحث في العنوان وسطر العنوان) |
| الأنواع | `property_type_ids[]` |
| الغرف | `rooms_min` و`rooms_max` |
| الطابق | `floor_min` و`floor_max`. القيمة 0 هي الأرضي وليست «أي طابق» |
| الأثاث | `furnishing[]` |
| الإكساء | `attributes[finishing]=deluxe` من رموز `options[].code` |
| الوضع القانوني | `attributes[ownership_type]=green_tabu` |
| المساحة | `area_min` + `area_max`. لا ترسل `area_max` وحده |
| السعر | `price_min` + `price_max` + `price_currency` |
| الترتيب | `sort`: `relevance`، `newest`، `price_asc`، `price_desc`، `area_asc`، `area_desc` |
| عدد النتائج | `pagination.total`. لا يوجد مسار عدّ مستقل |

اعرض فلتري الإكساء والوضع القانوني فقط إذا كانت الخاصية `is_filterable = true` في نموذج النوع. عند اختيار الأرض وحدها أخفِ الإكساء.

مع ترتيب السعر أرسل `price_currency` حتى لا تختلط العملتان.

### 7.4 صفحة العقار

1. `GET /public/listings/{id}` أو `GET /public/listings/reference/{reference}`.
2. المواصفات من `specifications` حسب `display_group`: `specification` جدول، `feature` شرائح، `facility` مربعات.
3. إن كان `publisher.type == "inside"`: زر «استفسر عبر Inside» → `POST /mobile/inquiries`.
4. إن كان `publisher.type == "office"`: `POST /public/listings/{id}/contact` مع `channel` = `call` أو `whatsapp`، وصفحة المكتب من `publisher.slug`.
5. الإبلاغ بعد الدخول: `POST /mobile/listing-reports`.

لا يوجد مسار خاص للمشاركة. التطبيق يشارك `share_url` القادم مع البطاقة.

عقار لم يعد متاحاً: `GET /public/listings/{id}/similar`.

### 7.5 المكاتب

- الدليل: `GET /public/offices`
- الصفحة: `GET /public/offices/{slug}`
- التواصل: `POST /public/offices/{slug}/contact`
- الشعار والغلاف العامان بلا توكن

---

## 8. المفضلة والوساطة والإبلاغ

| العملية | المسار |
| --- | --- |
| القائمة | `GET /mobile/favorites` |
| إضافة | `PUT /mobile/favorites/{listing}` |
| إزالة | `DELETE /mobile/favorites/{listing}` |
| غلاف عقار لم يعد متاحاً | `GET /mobile/favorites/{listing}/cover` مع التوكن |

الزائر الذي يضغط القلب ينتقل لتسجيل الدخول، ثم يعيد الإضافة.

وساطة INSIDE:

```json
{ "listing_id": "…", "channel": "whatsapp" }
```

`POST /mobile/inquiries`. الاستجابة تحمل `contact.whatsapp_url` لفتح واتساب الفريق. قائمة طلباتي: `GET /mobile/inquiries`.

إبلاغ:

```json
{
  "listing_id": "…",
  "reason": "incorrect_price",
  "description": "السعر لا يطابق المعاينة"
}
```

الأسباب ثابتة في التطبيق: `unavailable`، `incorrect_price`، `images_not_matching`، `duplicate`، `suspected_fraud`، `other`.  
`201` = بلاغ جديد. `200` مع `already_reported = true` = سبق الإبلاغ بالسبب نفسه.

---

## 9. نشر العقار وعقاراتي

### 9.1 قبل فتح المعالج

`GET /mobile/listings/eligibility?publisher_type=owner` أو `office`.

| `reason` | الشاشة |
| --- | --- |
| `null` و`allowed = true` | افتح 08-1 |
| `limit_reached` للمالك | «حد المالك» والرقم من `limit`. `upgrade = office_account` |
| `limit_reached` للمكتب | «بلغت حد باقتك». `upgrade = package` |
| `no_office` | إنشاء المكتب |
| `no_package` | التجربة أو الباقات، أو «اشتراكك منتهٍ» |
| `office_not_verified` | وثائق التفعيل أو قيد المراجعة |
| `office_suspended` | حساب المكتب موقوف، بلا اقتراح ترقية |

صاحب مطوّر أو شركة استثمار ينشر كـ `owner` بحد 3، ولا تعرض عليه شراء باقة مكتب.

### 9.2 المعالج

| الخطوة | الشاشة | الاستدعاء |
| --- | --- | --- |
| 1 | النوع والغرض | كتالوج الأنواع والأغراض، ثم `POST /mobile/listings` ثم لاحقاً `PATCH …/draft` |
| 2 | التفاصيل | `PATCH …/draft` |
| 3 | الصور | `POST …/images` لكل صورة، ثم الترتيب والحذف |
| 4 | المراجعة | `GET /mobile/listings/{id}` ثم `POST …/submit` |

إنشاء المسودة:

```json
{
  "publisher_type": "owner",
  "property_type_id": "…",
  "purpose_id": "…",
  "wizard_step": 1
}
```

حفظ التفاصيل (الحقول اختيارية حتى الإرسال):

```json
{
  "region_id": "…",
  "neighborhood_id": "…",
  "price_amount": 85000,
  "price_currency": "USD",
  "area_sqm": 145,
  "rooms": 3,
  "bathrooms": 2,
  "floor": 4,
  "furnishing": "furnished",
  "attributes": {
    "<attribute_definition_id>": "<option_id_or_value>"
  },
  "wizard_step": 2
}
```

- مفاتيح `attributes` هي `attribute_definition_id` من نموذج النوع، وليست `code`.
- تغيير `property_type_id` يمسح كل `attributes`.
- الحي معرّف من الكتالوج. النص الحر يذهب إلى `address_line`.
- الصور: من 3 إلى 20 عند الإرسال. كل صورة طلب مستقل.
- لا يوجد حقل عنوان في المعالج. المعاينة تُركَّب من النوع والغرض والموقع، والعنوان المنشور من `working_revision.suggested_title`.

إرسال المالك:

```json
{ "accepted_terms_version_id": "<eligibility.brokerage_terms.id>" }
```

إرسال المكتب يمكن أن يحمل `"feature_on_approval": true`.

عند `LISTING_INCOMPLETE` اقرأ `error.details.errors` وارجع للخطوة المناسبة.

### 9.3 عقاراتي

`GET /mobile/listings` مع تبويب الحالة. العدّادات من `summary` في الاستجابة نفسها.

| الحالة | الإجراء |
| --- | --- |
| مسودة | أكمل المعالج من `working_revision.wizard_step` |
| قيد المراجعة | عرض فقط |
| منشور | تعديل، إتاحة، تمييز، أرشفة |
| مرفوض / طُلب تعديل | أول `PATCH …/draft` ينشئ مسودة جديدة بمعرّفات صور جديدة |
| تعديل إعلان منشور | إن كان `working_revision = null` أرسل `PATCH …/draft` بجسم `{}` ثم املأ من المسودة |
| إلغاء تعديل منشور | `DELETE /mobile/listings/{id}/draft` |

تمييز المكتب من رصيد الباقة: `GET /mobile/listings/featuring` ثم `POST /mobile/listings/{id}/feature`.  
تمييز المالك مدفوع عبر قسم الدفع.

---

## 10. المكتب والباقات والدفع اليدوي

### 10.1 المكتب

| الشاشة | المسار |
| --- | --- |
| مكتبي | `GET /mobile/organizations/me` |
| تعديل الصفحة | `PATCH /mobile/organizations/{id}` |
| الوثائق | `GET /mobile/organizations/{id}/documents` ثم `POST` لكل نوع من `requirements[].code` |
| الإرسال للتوثيق | `POST …/submit-verification` |
| الحالة | `GET …/verification` |

وثائق المكتب النموذجية: هوية المالك وإثبات النشاط. أرسل كل نوع في طلب مستقل.

### 10.2 الباقات

- القائمة: `GET /mobile/subscriptions/packages` — اربط شكل البطاقة بـ `package_code`.
- الاشتراك الحالي: `GET /mobile/subscriptions/me`.
- التجربة: `POST /mobile/subscriptions/trial` مع `package_version_id` لنسخة فيها `trial_available = true`.
- الخصومات: `GET /mobile/subscriptions/discounts`.
- عرض تغيير الباقة: `GET /mobile/subscriptions/change-quote?package_version_id=`.
- جدولة النزول: `POST /mobile/subscriptions/scheduled-change`.
- إلغاء النزول: `DELETE /mobile/subscriptions/scheduled-change`.

التجربة لا تبدأ تلقائياً بعد التوثيق. بعد `verification_status = verified` اجلب الاشتراك، وإن لم يوجد اشتراك ساري اختر باقة التجربة وأرسل طلب التجربة.

شارة التوثيق تأتي مع باقة مشتراة أو ممنوحة. التجربة المجانية بلا شارة.

### 10.3 الدفع اليدوي عبر شام كاش

الدفع المعتمد للعميل تحويل يدوي. التطبيق لا يفتح بوابة دفع.

1. `GET /mobile/payments/methods` — اعرض كل طريقة كما تصل. الطريقة `available = false` تظهر رمادية.
2. شام كاش: `collection = manual_transfer`، ومعها `qr_image_url` و`proof_window_minutes`.
3. افتح الدفعة:
   - اشتراك: `POST /mobile/payments/subscription-checkout`
     ```json
     { "package_version_id": "…", "method": "sham_cash" }
     ```
     الخادم يحدد بنفسه إن كانت العملية اشتراكاً جديداً أو تجديداً أو ترقية.
   - تمييز مالك: `GET /mobile/payments/featuring-options` ثم
     `POST /mobile/payments/featuring-checkout`
     ```json
     { "listing_id": "…", "days": 7, "method": "sham_cash" }
     ```
   - ظهور مروّج: `GET …/promotion-options` ثم `GET …/promotion-quote` ثم
     `POST …/promotion-checkout`
     ```json
     {
       "placement": "home",
       "target_type": "organization",
       "days": 7,
       "method": "sham_cash"
     }
     ```
     لعقار مكتب أرسل `target_type = listing` و`target_id`. إن كان `quote.available = false` أرسل `starts_at` المقترح من العرض.
4. شاشة التحويل: حمّل QR مع التوكن، واعرض مبلغ `transfer.amount` ومرجع `payment.reference`.
5. رفع الإيصال: `POST /mobile/payments/{id}/proof` كـ multipart مع `image` وملاحظة اختيارية.
6. الحالة: `GET /mobile/payments/{id}`. بعد الرفع تصبح `under_review`. النجاح `succeeded`.
7. الإيصال بعد النجاح: `GET /mobile/payments/{id}/receipt`.
8. الإلغاء ما دامت `pending`: `POST /mobile/payments/{id}/cancel`.

| `status` | ماذا تعرض |
| --- | --- |
| `pending` مع تحويل يدوي | شاشة QR ورفع الإيصال، لا «بانتظار تأكيد البوابة» |
| `under_review` | بانتظار مراجعة الإيصال |
| `succeeded` | تم الدفع، ثم الإيصال |
| `failed` | سبب `review.note` وزر محاولة جديدة |
| `cancelled` / `expired` | ابدأ دفعة جديدة |

`409 PAYMENT_ALREADY_PENDING`: افتح الدفعة الموجودة من `details.payment_id`.

قائمة الدفعات: `GET /mobile/payments`.

### 10.4 النشر الاجتماعي والترويج

- الحصة والطلبات: `GET /mobile/social-publications`.
- طلب نشر: `POST` مع `listing_ids`.
- إلغاء طلب `new`: `POST …/{publication}/cancel`.
- الظهور المروّج يحتاج الدفع مفتوحاً مع بوابة الترويج. الأسعار يومية: `price_per_day_usd` و`total`.

---

## 11. طلبات العقار والخدمات والإشعارات

### 11.1 طلب عقار

`POST /mobile/requests`:

```json
{
  "purpose_id": "…",
  "property_type_id": "…",
  "region_id": "…",
  "budget_max": 120000,
  "budget_currency": "USD",
  "rooms": 3,
  "area_sqm": 120,
  "finishing": "deluxe",
  "legal_status": "طابو أخضر",
  "description": "قريب من الخدمات"
}
```

- الطلب يقبل نوعاً واحداً.
- الميزانية القصوى إلزامية.
- `legal_status` نص عربي حر.
- الحد 3 طلبات مفتوحة. عند `OPEN_REQUEST_LIMIT_REACHED` اعرض `details.open_requests`.

بعدها: القائمة، التفاصيل، العروض، المطابقات، التعديل، الإغلاق، والحذف. الرد على العرض: `POST …/offers/{offer}/response`.

### 11.2 الخدمات المضافة

لا يوجد دفع داخل التطبيق. السعر إن كان `null` يُعرض «يحدد عند التواصل».

- القائمة العامة: `GET /public/service-types`
- الطلب: `POST /mobile/service-requests`
- طلباتي: `GET /mobile/service-requests`

### 11.3 الإشعارات

صندوق داخل التطبيق يعمل دائماً:

- القائمة: `GET /mobile/notifications`
- غير المقروء: `GET /mobile/notifications/unread-count`
- قراءة واحد / الكل
- التفضيلات: `GET/PUT /mobile/notifications/preferences`
- تسجيل الجهاز: `POST /mobile/notifications/devices`

قسّم القائمة إلى «اليوم» و«سابقاً» حسب `created_at`. شارة الجرس من `unread_count`.

---

## 12. الاستثمار: المطوّر وشركة الاستثمار

لا يوجد دفع أو تحصيل في هذا القسم. تسجيل الاهتمام غير ملزم ويصل لفريق INSIDE فقط.

### 12.1 التصفح العام

| الشاشة | المسار |
| --- | --- |
| التنبيه | `GET /public/investments/disclaimer` |
| المشاريع | `GET /public/investments/projects` |
| تفاصيل مشروع | `GET /public/investments/projects/{id}` |
| صفحة المطوّر | `GET /public/investments/developers/{organization}` |
| الفرص | `GET /public/investments/opportunities` |
| تفاصيل فرصة | `GET /public/investments/opportunities/{id}` |
| صفحة الشركة | `GET /public/investments/companies/{organization}` |

أرسل التوكن إن وُجد حتى تُحسب المشاهدة للمستخدم ويصل `viewer_interest`.

الفرصة المغلقة تبقى في الصفحة مع `is_open = false`. اعتمد هذا الحقل لا التاريخ وحده.

### 12.2 تسجيل الاهتمام

```json
{
  "disclaimer_acknowledged": true,
  "disclaimer_version_id": "<opportunity.disclaimer.id>",
  "expected_amount": "10000"
}
```

`POST /mobile/investments/opportunities/{id}/interest`.  
لا ترسل `currency` ولا أي حقل دفع.

مفضلة المشاريع منفصلة عن مفضلة العقارات:

- `GET /mobile/investments/favorites/projects`
- `POST/DELETE /mobile/investments/projects/{id}/favorite`

### 12.3 تفعيل المطوّر أو الشركة

1. إنشاء المنظمة بالنوع المناسب.
2. `GET /mobile/organizations/{id}/capabilities`
3. رفع الوثائق: `POST …/capabilities/{type}/documents`
4. الإرسال: `POST …/capabilities/{type}/submit`
5. بعد التفعيل تظهر مسارات المشروعات أو الفرص.

وثائق المكتب لمطوّر أو شركة تعيد `409 ORGANIZATION_NOT_AN_OFFICE`. استخدم مسارات القدرات.

### 12.4 لوحة المطوّر

- القائمة: `GET /mobile/investments/developer/projects`
- الإنشاء: `POST` بنفس المسار
- التعديل: `PATCH …/projects/{id}`
- الوسائط: `POST/DELETE …/media`
- الوحدات: ضمن `PATCH` أو `PATCH …/units/{unit}`
- تحديث الإنجاز: `POST …/progress-updates`
- الإرسال: `POST …/submit`

### 12.5 لوحة الشركة

- القائمة: `GET /mobile/investments/company/opportunities`
- الإنشاء والتعديل والإغلاق وتحديث الإنجاز ورفع الملفات موجودة تحت المسار نفسه
- الملف يظهر للعامة فقط إذا رُفع `is_public=true`

---

## 13. حالات المحتوى الفارغ

هذه مسارات موجودة. التطبيق يجب أن يتعامل مع الفراغ دون أن ينهار:

| الاستجابة | سلوك الواجهة |
| --- | --- |
| `support.* = null` | أخفِ زر الاتصال أو واتساب أو البريد أو سطر الساعات |
| `faqs.items = []` | أخفِ قائمة الأسئلة، وأبقِ قنوات الدعم الظاهرة |
| `legal-documents/{type}` = `404` | «تعذّر فتح الصفحة»، مع الرجوع لرابط التسجيل إن وُجد |
| `neighborhoods.items = []` | اجعل حقل الحي اختيارياً |
| `logo_url = null` | اعرض الحرف الأول من الاسم |
| `image_url = null` لشاشة البداية | أبقِ النصوص والخلفية المحلية |
| قائمة بحث فارغة | شاشة «لا توجد نتائج» مع زر طلب عقار بنفس المواصفات |
| `trial_available = false` على كل الباقات | أخفِ زر التجربة واعرض الباقات المدفوعة |
| طريقة دفع `available = false` | اعرضها رمادية بلا اختيار |

---

## 14. Postman

### 14.1 الاستيراد

1. Postman ← Import.
2. اختر:
   - `docs/INSIDE.Flutter.postman_collection.json`
   - `docs/INSIDE.Flutter.local.postman_environment.json`
3. فعّل البيئة **INSIDE - Flutter Local**.
4. عدّل `base_url` إلى أصل الخادم بلا مسار، مثل `http://127.0.0.1:8000`.
5. ضع رقم هاتف تملكه في `customer_phone`.

المجلدات مرقّمة مثل أقسام `FLUTTER_API.md`: `00` للصحة، ثم من `06` إلى `23`. الأقسام 1–5 في المرجع أساسيات الاتصال.

### 14.2 ماذا تفعل المجموعة

- المصادقة على مستوى المجموعة: `Bearer {{customer_token}}`.
- بعد تحقق OTP يُحفظ التوكن تلقائياً.
- `device_id` يُولَّد مرة واحدة إن كان فارغاً.
- كل طلب يرسل `Accept` و`X-Request-ID`.
- المعرّفات تُلتقط من الاستجابات إلى متغيرات البيئة.
- الطلب الذي ينقصه متغير مطلوب يُتخطّى مع رسالة في Console.

### 14.3 ترتيب التشغيل

شغّل المجلدات من 00 إلى 23:

1. **00** الصحة.
2. **06** الوثائق ثم التسجيل أو الدخول. على الخادم المحلي ضع الرمز المؤقت في `customer_otp`.
3. **08** و**09** يلتقطان معرّفات الكتالوج والعقارات.
4. **14** ينشئ المكتب. التوثيق يتم من لوحة التحكم قبل الخطوات التي تعتمد عليه.
5. **16** ينشئ العقار ويحفظ `my_listing_id`.
6. **18** و**22** و**23** للباقات والاستثمار والدفع اليدوي.
7. تسجيل الخروج لا يُرسل إلا إذا كانت `confirm_logout = yes`. تأكيد حذف الحساب ينهي الجلسة، فاتركه للنهاية.

رفع الملفات: Body ← form-data. التعديل مع ملف: `POST` مع `_method=PATCH`.

مسار `POST /payments/callbacks/{method}` خادم-لخادم، لذلك ليس في مجموعة التطبيق.

### 14.4 حسابات التجربة المحلية

على قاعدة التطوير الحالية توجد حسابات تجريبية، منها:

| الدور | الرقم |
| --- | --- |
| باحثة | `+963900000000` |
| مكتب | `+963900000001` |
| مطوّر | `+963900000002` |
| شركة استثمار | `+963900000003` |
| مالك | `+963900000004` |

هذه الأرقام للتطوير المحلي فقط. لا تضعها في نسخة الإنتاج.

---

## 15. قائمة تحقق الربط

- [ ] `baseUrl` يشير إلى خادم INSIDE، و`GET /health` يعيد `inside-backend`.
- [ ] كل طلب يرسل `Accept: application/json`.
- [ ] التوكن و`device_id` في التخزين الآمن.
- [ ] شاشة 03 تبدأ بطلب التسجيل، وعند 409 تطلب رمز الدخول تلقائياً.
- [ ] الرمز يُرسل نصاً من 6 خانات.
- [ ] الصور الخاصة تُحمَّل مع التوكن.
- [ ] المبالغ لا تُحسب بـ `double`.
- [ ] الأنواع والباقات وطرق الدفع تُرسم من الاستجابة.
- [ ] حد المالك يُقرأ من `eligibility.limit`.
- [ ] البحث يرسل المصفوفات بصيغة `[]` و`price_currency` مع فلتر السعر.
- [ ] معالج النشر يحفظ المسودة عند كل خروج.
- [ ] إرسال المالك يحمل `accepted_terms_version_id`.
- [ ] الدفع يعرض شام كاش كتحويل يدوي: QR ثم رفع إيصال ثم انتظار المراجعة.
- [ ] الاستثمار بلا أي حقل دفع.
- [ ] المحتوى الفارغ يُخفى بدل عرض أزرار بلا وجهة.
- [ ] `401` يعيد المستخدم للدخول، و`ACCOUNT_SUSPENDED` يفتح شاشة الإيقاف.

مرجع الحقول الكامل يبقى [`FLUTTER_API.md`](FLUTTER_API.md). جدول المسارات السريع في ملحق ب من ذلك الملف.

---

## 16. جدول الشاشات والمسارات

| الشاشة | الاستدعاءات بالترتيب |
| --- | --- |
| 01 Splash | `GET /public/app-screens` ثم صورة `screens.splash.image_url` إن وُجدت. إن وُجد توكن: `GET /mobile/auth/me` |
| 02 Welcome | نفس الاستجابة: نصوص Welcome وصورة الخلفية. «ابدأ الآن» يفتح 03، «تصفّح كزائر» يفتح الرئيسية |
| 03 رقم الهاتف | `GET /public/legal-documents` ثم `POST /mobile/auth/register/otp/request`. عند `409` مباشرة `POST /mobile/auth/login/otp/request` |
| 04 رمز التحقق | تسجيل: `POST …/register/otp/verify`. دخول: `POST …/login/otp/verify`. إعادة الإرسال تعيد طلب الرمز لنفس المسار |
| 05 نوع الحساب | محلي. احفظ الاختيار في `requested_account_types` مع الملف |
| 06 حساب فردي | `GET /public/catalog/regions` ثم `PATCH /mobile/profile` |
| 07 / 08 / 09 | `POST /mobile/organizations` مع `type` المناسب وشعار/غلاف multipart عند الحاجة |
| تحديد منطقة 10 | `GET /public/catalog/regions?kind=governorate` ثم `GET /public/catalog/regions?parent_id=` |
| الرئيسية | home + banners + promotions + property-types + offices + service-types + unread-count. المشاريع من مسار الاستثمار إن لم يعد `404` |
| البحث والفلاتر | الكتالوج ثم `GET /public/listings`. الأحياء من `GET /public/catalog/neighborhoods` |
| صفحة العقار | `GET /public/listings/{id}`. مكتب: `POST …/contact`. مالك: `POST /mobile/inquiries`. إبلاغ بعد الدخول |
| لم يعد متاحاً | `GET /public/listings/{id}/similar` |
| صفحة المكتب | `GET /public/offices/{slug}` ثم `POST …/contact` |
| المفضلة | `GET /mobile/favorites`. القلب: `PUT` أو `DELETE` |
| نشر عقار | eligibility → `POST /mobile/listings` → `PATCH …/draft` → الصور → `GET …/{id}` → `submit` |
| عقاراتي | `GET /mobile/listings`. التفاصيل `GET …/{id}`. إلغاء تعديل منشور: `DELETE …/draft` |
| حسابي / الإعدادات | profile، phone change، devices، deletion، support، faqs، legal |
| الباقات | packages → me → change-quote → checkout |
| التحويل اليدوي | methods → checkout → QR مع التوكن → proof → `GET /payments/{id}` |
| طلب عقار | غرض/نوع/منطقة من الكتالوج ثم `POST /mobile/requests` |
| الخدمات | `GET /public/service-types` ثم `POST /mobile/service-requests` |
| الإشعارات | unread-count + list + read. سجّل جهاز Push حتى لو كان الإرسال الفوري غير مفعّل بعد |
| المشاريع والفرص | قائمة عامة ثم التفاصيل. الاهتمام بعد الدخول مع `disclaimer_version_id` |
| لوحة المطوّر | capabilities ثم projects / media / submit / progress-updates |
| لوحة الشركة | capabilities ثم company/opportunities وملفات `is_public` |
