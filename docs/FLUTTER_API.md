# INSIDE — مرجع واجهات تطبيق Flutter (Mobile API)

> **الإصدار:** `v1` · **البادئات:** `/api/v1/mobile` (مستخدم مسجّل) و `/api/v1/public` (بدون تسجيل) · **آخر تحديث:** 2026-12-05
> **الجمهور:** مطوّرو تطبيق Flutter (الباحث، المالك، المكتب العقاري) ومن يختبر الـ API يدوياً عبر Postman.
> هذا المرجع مكتوب من الكود الفعلي (routes, controllers, form requests, resources, domain services) في الفرع الحالي، وليس من خطة أو تصوّر. ما لم يُذكر هنا **غير موجود** في الخادم بعد.
> **Postman:** `docs/INSIDE.Flutter.postman_collection.json` + `docs/INSIDE.Flutter.local.postman_environment.json`.

---

## فهرس المحتويات

1. [نظرة عامة](#1-نظرة-عامة)
2. [أساسيات الاتصال: التوكن، معرّف الجهاز، الهيدرات](#2-أساسيات-الاتصال)
3. [شكل الاستجابات والأخطاء](#3-شكل-الاستجابات-والأخطاء)
4. [أشكال القوائم والترقيم](#4-أشكال-القوائم-والترقيم)
5. [إعداد Flutter المقترح (dio)](#5-إعداد-flutter-المقترح)
6. [الصحة والوثائق القانونية](#6-الصحة-والوثائق-القانونية)
7. [تسجيل الدخول بـ OTP](#7-تسجيل-الدخول-بـ-otp)
8. [الملف الشخصي](#8-الملف-الشخصي)
9. [الأجهزة والجلسات](#9-الأجهزة-والجلسات)
10. [تغيير رقم الهاتف](#10-تغيير-رقم-الهاتف)
11. [حذف الحساب](#11-حذف-الحساب)
12. [الكتالوج والجغرافيا — `public/catalog`](#12-الكتالوج-والجغرافيا)
13. [البحث في العقارات — `public/listings`](#13-البحث-في-العقارات)
14. [المفضلة — `mobile/favorites`](#14-المفضلة)
15. [المكتب العقاري والتوثيق — `mobile/organizations`](#15-المكتب-العقاري-والتوثيق)
16. [صفحة المكتب العامة — `public/organizations`](#16-صفحة-المكتب-العامة)
17. [شروط الوساطة — `brokerage-terms`](#17-شروط-الوساطة)
18. [اشتراكات المكتب — `mobile/subscriptions`](#18-اشتراكات-المكتب)
19. [المكاتب المروَّجة — `public/promotions`](#19-المكاتب-المروجة)
20. [الإشعارات — `mobile/notifications`](#20-الإشعارات)
21. [ملحق أ: القيم المعدودة (Enums)](#ملحق-أ-القيم-المعدودة-enums)
22. [ملحق ب: تسلسل الشاشات المقترح](#ملحق-ب-تسلسل-الشاشات-المقترح)
23. [ملحق ج: ملاحظات وقيود معروفة](#ملحق-ج-ملاحظات-وقيود-معروفة)
24. [ملحق د: جدول مرجعي سريع لكل الـ Endpoints](#ملحق-د-جدول-مرجعي-سريع)

---

## 1. نظرة عامة

- تطبيق Flutter يستخدم **Bearer token** (Laravel Sanctum) وليس كوكيز. لا يوجد CSRF ولا جلسات متصفح.
- المستخدم واحد بنوع حساب `individual` افتراضياً، ويحمل القدرتين `seeker` (باحث) و `owner` (مالك). المكتب العقاري هو **منظمة** يملكها المستخدم (منظمة واحدة لكل مستخدم).
- كل المعرّفات `UUID`. أي معرّف في المسار ليس UUID صالحاً يعطي `404`.
- كل الطوابع الزمنية بصيغة ISO-8601 بتوقيت **UTC** (مثل `2026-12-05T09:00:00.000000Z`). حوّلها للتوقيت المحلي في الواجهة.
- المبالغ المالية تأتي **نصاً عشرياً** (`"100000.0000"`) وليس رقماً، لتجنّب أخطاء الفاصلة العائمة. استخدم `Decimal` أو `String` في Dart ولا تحوّلها إلى `double` للحساب.
- النصوص ثنائية اللغة تأتي بحقلين `*_ar` و `*_en` (أو كائن `{ar, en}` في الإشعارات). اختر حسب `preferred_language` للمستخدم أو لغة الجهاز.

| البيئة | Base URL |
| --- | --- |
| محلي (Postman على الحاسوب) | `http://127.0.0.1:8000/api/v1` |
| محاكي Android | `http://10.0.2.2:8000/api/v1` |
| محاكي iOS | `http://127.0.0.1:8000/api/v1` |
| جهاز حقيقي | عنوان LAN للحاسوب (مثل `http://192.168.1.10:8000/api/v1`) مع تشغيل الخادم بـ `php artisan serve --host=0.0.0.0` |

> ⚠️ Android يمنع HTTP غير المشفّر افتراضياً. للتطوير المحلي فعّل `android:usesCleartextTraffic="true"` في نسخة debug فقط. الإنتاج HTTPS دائماً.

---

## 2. أساسيات الاتصال

### 2.1 التوكن (Bearer)

| العنصر | القيمة |
| --- | --- |
| الحصول عليه | من `POST /mobile/auth/otp/verify` ← `data.token` |
| الإرسال | `Authorization: Bearer <token>` |
| مدة الصلاحية | **90 يوماً** من تسجيل الدخول (`expires_at` في استجابة التحقق، قابلة للتعديل بـ `CUSTOMER_TOKEN_TTL_DAYS`). بعدها أي طلب محمي يعيد `401 UNAUTHENTICATED` ← سجّل الدخول بـ OTP من جديد. يُبطل التوكن قبل ذلك عند: تسجيل الخروج، إلغاء الجهاز، تسجيل دخول جديد من **نفس** `device_id`، إيقاف الحساب، تأكيد حذف الحساب |
| التخزين | `flutter_secure_storage` فقط. لا تضعه في `SharedPreferences` ولا في السجلات |
| الحساب الموقوف | التوكن يبقى صالحاً تقنياً لكن كل مسار `mobile/*` يعيد `403 FORBIDDEN` ← اعرض شاشة "الحساب موقوف" |

### 2.2 معرّف الجهاز `device_id`

- UUID v4 **يولّده التطبيق مرة واحدة** عند أول تشغيل ويحفظه في التخزين الآمن، ويبقى ثابتاً طوال عمر التثبيت.
- يُرسل في جسم طلبات OTP (طلب الرمز، التحقق، تغيير الهاتف، حذف الحساب). **يجب** أن يكون نفسه بين طلب الرمز والتحقق منه، وإلا يُرفض الرمز.
- الخادم يربط كل توكن بجهاز. تسجيل الدخول من نفس `device_id` يُلغي التوكن السابق لذلك الجهاز تلقائياً.
- لا تخلطه مع `id` في قائمة الأجهزة (`GET /mobile/auth/devices`)؛ ذاك معرّف سجل قاعدة البيانات، أما `device_identifier` فهو قيمتك أنت.

### 2.3 الهيدرات

| الهيدر | متى | ملاحظة |
| --- | --- | --- |
| `Accept: application/json` | **دائماً** | بدونه قد تعيد أخطاء Laravel HTML بدل JSON |
| `Content-Type: application/json` | الطلبات ذات جسم JSON | في رفع الملفات اترك dio يضع `multipart/form-data` مع الـ boundary |
| `Authorization: Bearer …` | مسارات `mobile/*` | اختياري على `public/*` (لا يغيّر النتيجة حالياً — انظر [ملحق ج](#ملحق-ج-ملاحظات-وقيود-معروفة)) |
| `X-Request-ID` | اختياري | UUID للتتبع؛ يُعاد في هيدر الاستجابة وفي `meta.request_id`. أرسله مع تقارير الأعطال إلى فريق الـ Backend |

---

## 3. شكل الاستجابات والأخطاء

### 3.1 النجاح

```json
{
  "success": true,
  "data": { },
  "meta": { "request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441" }
}
```

`data` **دائماً كائن** (object)، حتى في القوائم: القائمة تكون داخل `data.items`.

**استثناء:** مسارات الصور (`profile/image`، `organizations/{id}/logo`، `listings/{id}/images/{id}`) تعيد **بايتات الصورة مباشرة** بـ `Content-Type: image/*` وليس JSON.

### 3.2 الخطأ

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

- `details` كائن فارغ `{}` في كل الأخطاء ما عدا `422 VALIDATION_ERROR`، حيث يكون: اسم الحقل ← مصفوفة رسائل (بالإنجليزية). اعرض رسائلك المترجمة حسب **اسم الحقل** ولا تعرض النص الخام للمستخدم.
- `message` نص إنجليزي ثابت للمطوّر وليس للمستخدم.

| HTTP | `error.code` | التصرف المقترح في التطبيق |
| --- | --- | --- |
| 400 | `BAD_REQUEST` | خطأ برمجي في الطلب |
| 401 | `UNAUTHENTICATED` | التوكن مفقود/مُلغى ← امسح التوكن وانتقل لشاشة الدخول |
| 403 | `FORBIDDEN` | الحساب موقوف، أو المكتب موقوف، أو عملية غير مسموحة |
| 404 | `NOT_FOUND` | غير موجود، أو ليس لك (الخادم لا يميّز عمداً)، أو لا تملك مكتباً بعد |
| 405 | `METHOD_NOT_ALLOWED` | خطأ برمجي |
| 409 | `HTTP_ERROR` **أو** كود عمل | تعارض حالة (انظر الملاحظة أدناه) |
| 422 | `VALIDATION_ERROR` أو كود عمل | اعرض أخطاء الحقول |
| 429 | `RATE_LIMITED` | اقرأ هيدر `Retry-After` (بالثواني) واعرض عدّاداً تنازلياً |
| 503 | `SERVICE_UNAVAILABLE` | خدمة خارجية غير مهيّأة (SMS، الوثائق القانونية) ← "حاول لاحقاً" |
| 5xx | `INTERNAL_ERROR` | خطأ خادم؛ أرسل `request_id` للدعم |

> **ملاحظة مهمة حول 409:** كثير من تعارضات الحالة تُرمى كـ `abort(409)` عام، فيكون الكود `HTTP_ERROR` والرسالة `Request failed`. اعتمد على **رقم الحالة 409** مع سياق الشاشة، وعلى `error.code` فقط للأكواد التجارية في §3.3.

### 3.3 أكواد قواعد العمل التي قد يراها التطبيق

| الكود | HTTP | متى |
| --- | --- | --- |
| `TERMS_VERSION_NOT_PUBLISHED` | 409 | قبول شروط الوساطة ولا توجد نسخة منشورة |
| `CONSENT_NOT_RECORDED` | 409 | تعذّر حفظ الموافقة (نادر، أعد المحاولة) |
| `TRIAL_ALREADY_CLAIMED` | 409 | سبق استخدام التجربة المجانية لنفس السجل التجاري |
| `ACTIVE_SUBSCRIPTION_EXISTS` | 409 | للمكتب اشتراك مجدول أو نشط |
| `ORGANIZATION_NOT_VERIFIED` | 409 | طلب تجربة قبل توثيق المكتب |
| `TRIAL_NOT_AVAILABLE` | 422 | الباقة المختارة لا تقدّم تجربة مجانية |
| `MISSING_COMMERCIAL_REGISTRATION` | 422 | لا يوجد سجل تجاري معتمد للمكتب |
| `PACKAGE_VERSION_NOT_PUBLISHED` | 422 | نسخة الباقة ليست منشورة |

---

## 4. أشكال القوائم والترقيم

### الشكل A — `items` + `pagination` (مُرقّم)

يُستخدم في: `public/listings`، `mobile/favorites`، `mobile/notifications` (مع `unread_count` إضافي).

```json
{
  "data": {
    "items": [ ],
    "pagination": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 }
  }
}
```

- اطلب الصفحة التالية بـ `?page=n` حتى `current_page == last_page`. مناسب لـ infinite scroll.
- `per_page` مدعوم في `listings` (1–50) و `notifications` (1–50). المفضلة ثابتة على **20**.

### الشكل B — `items` فقط (غير مُرقّم)

يُستخدم في: `public/catalog/*` (حتى 500 عنصر)، `mobile/subscriptions/packages`، `mobile/subscriptions/discounts`، `public/promotions` (حتى 50).

```json
{ "data": { "items": [ ] } }
```

القائمة الفارغة `[]` نتيجة صحيحة وليست خطأ.

### الشكل C — أقسام مسمّاة

`public/listings/home` يعيد `data.featured[]` و `data.recent[]` بدون ترقيم.

---

## 5. إعداد Flutter المقترح

الحزم المقترحة: `dio`، `flutter_secure_storage`، `uuid`. (لم نفرض أي حزمة؛ هذا مثال فقط.)

### 5.1 العميل

```dart
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

class InsideApi {
  InsideApi({required String baseUrl})
      : dio = Dio(BaseOptions(
          baseUrl: baseUrl, // مثال: http://10.0.2.2:8000/api/v1
          connectTimeout: const Duration(seconds: 15),
          receiveTimeout: const Duration(seconds: 30),
          headers: {'Accept': 'application/json'},
        )) {
    dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await _storage.read(key: 'customer_token');
        if (token != null) options.headers['Authorization'] = 'Bearer $token';
        options.headers['X-Request-ID'] = const Uuid().v4();
        handler.next(options);
      },
      onError: (error, handler) async {
        if (error.response?.statusCode == 401) {
          await _storage.delete(key: 'customer_token');
          // انتقل لشاشة الدخول عبر الـ router/state management
        }
        handler.next(error);
      },
    ));
  }

  final Dio dio;
  static const _storage = FlutterSecureStorage();

  /// يُولّد مرة واحدة ويبقى ثابتاً طوال عمر التثبيت.
  static Future<String> deviceId() async {
    var id = await _storage.read(key: 'device_id');
    if (id == null) {
      id = const Uuid().v4();
      await _storage.write(key: 'device_id', value: id);
    }
    return id;
  }
}
```

### 5.2 نموذج الخطأ

```dart
class ApiException implements Exception {
  ApiException(this.status, this.code, this.message, this.details, this.requestId, {this.retryAfter});

  final int status;
  final String code;          // VALIDATION_ERROR, RATE_LIMITED, TRIAL_ALREADY_CLAIMED, ...
  final String message;
  final Map<String, List<String>> details; // أخطاء الحقول عند 422
  final String? requestId;
  final int? retryAfter;      // بالثواني عند 429

  factory ApiException.fromDio(DioException e) {
    final res = e.response;
    final body = res?.data is Map ? res!.data as Map : const {};
    final err = (body['error'] as Map?) ?? const {};
    final raw = (err['details'] as Map?) ?? const {};
    return ApiException(
      res?.statusCode ?? 0,
      err['code'] as String? ?? 'NETWORK_ERROR',
      err['message'] as String? ?? e.message ?? '',
      raw.map((k, v) => MapEntry(k as String, List<String>.from(v as List))),
      err['request_id'] as String?,
      retryAfter: int.tryParse(res?.headers.value('retry-after') ?? ''),
    );
  }
}
```

### 5.3 رفع الملفات (multipart)

مسارات التعديل مسجّلة كـ `PATCH`. PHP لا يقرأ الملفات في PATCH بشكل موثوق، لذلك أرسل **`POST`** مع الحقل `_method=PATCH`:

```dart
final form = FormData.fromMap({
  '_method': 'PATCH',
  'profile_image': await MultipartFile.fromFile(path, filename: 'avatar.jpg'),
});
await api.dio.post('/mobile/profile', data: form);
```

### 5.4 عرض الصور

| الصورة | تحتاج توكن؟ | طريقة العرض |
| --- | --- | --- |
| صورة العقار `images[].url` | لا | `Image.network(url)` / `CachedNetworkImage` (الخادم يرسل `Cache-Control: public, max-age=86400`) |
| شعار المكتب `logo_url` | لا | `Image.network(url)` |
| صورة الملف الشخصي `GET /mobile/profile/image` | **نعم** | `Image.network(url, headers: {'Authorization': 'Bearer $token'})` ولا تخزّنها مؤقتاً (`no-store`) |

> الروابط في `url` / `logo_url` روابط مطلقة يبنيها الخادم من `APP_URL`. إذا كان `APP_URL=http://127.0.0.1:8000` فلن تعمل على محاكي Android؛ اضبط `APP_URL` على عنوان يصل إليه الجهاز، أو استبدل الـ host في التطبيق أثناء التطوير.

---

## 6. الصحة والوثائق القانونية

### 6.1 فحص الخادم

`GET /health` — بدون توكن.

```json
{ "success": true, "data": { "status": "ok", "service": "inside-backend", "api_version": "v1" }, "meta": { "request_id": "…" } }
```

### 6.2 الوثائق القانونية المنشورة

`GET /public/legal-documents` — بدون توكن. **مطلوب قبل تسجيل أي مستخدم جديد.**

```json
{
  "success": true,
  "data": {
    "privacy_policy_version": "privacy-2026-11",
    "privacy_policy_url": "https://example.com/privacy",
    "terms_version": "terms-2026-11",
    "terms_url": "https://example.com/terms"
  },
  "meta": { "request_id": "…" }
}
```

| الحالة | السبب |
| --- | --- |
| `503 SERVICE_UNAVAILABLE` | متغيرات `IDENTITY_PRIVACY_POLICY_*` / `IDENTITY_TERMS_*` غير مضبوطة على الخادم، أو رابط غير HTTPS في الإنتاج |

اعرض الرابطين في WebView/متصفح خارجي، واحفظ قيمتي `*_version` لإرسالهما عند التسجيل.

---

## 7. تسجيل الدخول بـ OTP

**نفس التدفق للتسجيل والدخول.** الخادم يقرّر عند التحقق إن كان الرقم جديداً (`is_new_user`).

```
[إدخال الرقم] → POST otp/request → [إدخال الرمز] → POST otp/verify
                                                    ├─ 200: is_new_user=false → الرئيسية
                                                    ├─ 200: is_new_user=true  → (تم التسجيل) → الرئيسية
                                                    └─ 422 details.display_name / accepted_*_version
                                                         → شاشة إكمال التسجيل → أعد verify بنفس challenge_id و code
```

### 7.1 طلب رمز

`POST /mobile/auth/otp/request` — بدون توكن.

| الحقل | النوع | قواعد |
| --- | --- | --- |
| `phone` | string | مطلوب، حتى 40 حرفاً. يُقبل `+9639…` أو الصيغة المحلية السورية `09…` (يُطبَّع إلى E.164) |
| `device_id` | uuid | مطلوب |

**202:**

```json
{ "success": true, "data": { "challenge_id": "7b201499-72dd-4cce-9b4e-d96c5e13165e", "expires_in": 300, "resend_after": 60 }, "meta": { "request_id": "…" } }
```

- `expires_in`: عمر الرمز بالثواني. `resend_after`: لا تسمح بإعادة الطلب قبله (اعرض عدّاداً).
- الرمز **6 أرقام** يصل عبر SMS فقط ولا يُعاد في الـ API أبداً.
- طلب رمز جديد يُبطل أي رمز سابق لنفس الرقم والغرض.

| الحالة | السبب |
| --- | --- |
| `422` | `details.phone`: رقم غير صالح |
| `429 RATE_LIMITED` | فترة الانتظار، أو تجاوز الحد (افتراضياً 3/ساعة و 10/يوم لكل رقم، 10/ساعة لكل جهاز، 30/ساعة لكل IP)، أو قفل بعد محاولات خاطئة. اقرأ `Retry-After` |
| `503` | مزوّد SMS غير مهيّأ (الوضع الحالي للخادم — انظر [ملحق ج](#ملحق-ج-ملاحظات-وقيود-معروفة)) |

### 7.2 التحقق من الرمز

`POST /mobile/auth/otp/verify` — بدون توكن.

| الحقل | النوع | قواعد |
| --- | --- | --- |
| `challenge_id` | uuid | مطلوب، من 7.1 |
| `code` | string | مطلوب، 6 أرقام بالضبط (أرسله **نصاً** للحفاظ على الأصفار البادئة) |
| `device_id` | uuid | مطلوب، **نفس** قيمة 7.1 |
| `display_name` | string | 2–120. **مطلوب للمستخدم الجديد فقط** |
| `accepted_privacy_version` | string | **مطلوب للمستخدم الجديد**، ويجب أن يطابق `privacy_policy_version` الحالية |
| `accepted_terms_version` | string | **مطلوب للمستخدم الجديد**، ويجب أن يطابق `terms_version` الحالية |

للمستخدم الحالي تُتجاهل حقول التسجيل، لذلك يمكنك إرسالها دائماً إن كانت شاشة الدخول تتضمن موافقة صريحة على الشروط.

**200:**

```json
{
  "success": true,
  "data": {
    "token": "12|q5x0…",
    "token_type": "Bearer",
    "expires_at": "2027-03-14T10:00:00+00:00",
    "user": {
      "id": "0f4c1f7e-1f7a-4a7c-9c1a-3f0d1f0d6a11",
      "display_name": "Faten",
      "email": null,
      "phone_masked": "+963*******56",
      "phone_verified": true,
      "preferred_language": "ar",
      "status": "active",
      "requested_account_types": ["individual"],
      "individual_capabilities": ["seeker", "owner"],
      "organization_verified": false,
      "marketing_opt_in": false,
      "has_profile_image": false,
      "created_at": "2026-12-05T09:00:00.000000Z"
    },
    "is_new_user": true
  },
  "meta": { "request_id": "…" }
}
```

| الحالة | السبب |
| --- | --- |
| `422 details.code` | الرمز خاطئ، أو منتهٍ، أو مستخدم، أو `device_id` مختلف، أو الغرض مختلف |
| `422 details.display_name` | رقم جديد بدون اسم ← اعرض شاشة إكمال التسجيل |
| `422 details.accepted_privacy_version` / `accepted_terms_version` | رقم جديد بدون موافقة على **النسخة الحالية** ← أعد جلب `legal-documents` |
| `429` | قفل بعد تجاوز المحاولات الخاطئة (افتراضياً 5 محاولات ← قفل 15 دقيقة) |
| `403` | الحساب موقوف |
| `503` | الوثائق القانونية غير مهيّأة (عند تسجيل جديد فقط) |

> الرمز **لا يُستهلك** عند أخطاء حقول التسجيل (`display_name`، `accepted_*`)، فيمكن إعادة الإرسال بنفس `challenge_id` و `code` ما دام لم ينتهِ.

> `phone_masked` هو الرقم الوحيد الذي يعيده الخادم؛ الرقم الكامل لا يُعاد في أي استجابة للعميل.

### 7.3 المستخدم الحالي

`GET /mobile/auth/me` (أو `GET /mobile/profile` — نفس الاستجابة) — يتطلب توكن.

```json
{ "success": true, "data": { "user": { "…": "نفس كائن user في 7.2" } }, "meta": { "request_id": "…" } }
```

استخدمه عند فتح التطبيق للتحقق من صلاحية التوكن المحفوظ.

### 7.4 تسجيل الخروج

`POST /mobile/auth/logout` — يتطلب توكن. يُلغي توكن هذا الجهاز فقط.

```json
{ "success": true, "data": { "logged_out": true }, "meta": { "request_id": "…" } }
```

قبل تسجيل الخروج: ألغِ تسجيل توكن الإشعارات (§20.6)، ثم امسح التوكن محلياً بغض النظر عن نتيجة الطلب.

---

## 8. الملف الشخصي

### 8.1 عرض

`GET /mobile/profile` — مطابق لـ `GET /mobile/auth/me`.

### 8.2 تعديل (JSON)

`PATCH /mobile/profile` — كل الحقول اختيارية؛ أرسل ما تغيّر فقط.

| الحقل | النوع | قواعد |
| --- | --- | --- |
| `display_name` | string | 2–120 |
| `email` | string\|null | بريد صالح، حتى 255. `null` لمسحه |
| `preferred_language` | string | `ar` أو `en` (من إعدادات الخادم) |
| `marketing_opt_in` | bool | نفس أثر تفضيل التسويق في §20.5 |
| `requested_account_types` | string[] | 1–4 قيم مميّزة من: `individual`, `office`, `developer`, `investment_company` |
| `profile_image` | file | فقط عبر multipart (8.3) |

**ممنوعة** (تعطي 422 إن أُرسلت): `phone`, `status`, `id`, `roles`, `permissions`, `organization_verified`.

**200:** `{ "user": { … } }` بنفس شكل 7.2.

### 8.3 رفع صورة الملف الشخصي (multipart)

`POST /mobile/profile` مع `_method=PATCH` (انظر §5.3).

| الحقل | قواعد |
| --- | --- |
| `_method` | `PATCH` |
| `profile_image` | صورة JPEG/PNG/WebP، حتى **2048 KiB** |
| أي حقل من 8.2 | اختياري في نفس الطلب |

بعد النجاح يصبح `has_profile_image: true`.

### 8.4 تنزيل صورة الملف الشخصي

`GET /mobile/profile/image` — يتطلب توكن. يعيد **بايتات الصورة** (`image/*`) مع `Cache-Control: no-store`. `404` إن لم توجد صورة.

---

## 9. الأجهزة والجلسات

### 9.1 قائمة أجهزتي

`GET /mobile/auth/devices` — حتى 100 جهاز، الأحدث نشاطاً أولاً.

```json
{
  "success": true,
  "data": {
    "devices": [
      {
        "id": "4d6b2a0e-55b1-4c3e-9f7c-2f8f0c8e1a01",
        "device_identifier": "b1f0c0de-0000-4000-8000-000000000001",
        "name": null,
        "last_seen_at": "2026-12-05 09:00:00",
        "revoked_at": null
      }
    ]
  },
  "meta": { "request_id": "…" }
}
```

- الجهاز الحالي هو الذي `device_identifier` فيه يساوي `device_id` الخاص بك.
- ⚠️ `last_seen_at` و `revoked_at` هنا بصيغة قاعدة البيانات `YYYY-MM-DD HH:MM:SS` (UTC) وليست ISO-8601. حلّلها بحذر.
- المفتاح هنا `devices` وليس `items`.

### 9.2 إلغاء جهاز

`DELETE /mobile/auth/devices/{id}` — `{id}` هو `devices[].id` (وليس `device_identifier`).

```json
{ "success": true, "data": { "revoked": true }, "meta": { "request_id": "…" } }
```

`404` إن لم يكن الجهاز لك. إلغاء الجهاز الحالي يعني أن الطلب التالي سيعيد `401`.

---

## 10. تغيير رقم الهاتف

خطوتان؛ الرمز يُرسل إلى **الرقم الجديد**.

### 10.1 طلب رمز للرقم الجديد

`POST /mobile/profile/phone/request-change`

| الحقل | قواعد |
| --- | --- |
| `phone` | الرقم الجديد، مطلوب |
| `device_id` | uuid، مطلوب |

**202:** `{ "challenge_id", "expires_in", "resend_after" }` كما في 7.1.
`422 details.phone`: الرقم غير صالح أو مستخدم من حساب آخر (الرسالة لا تكشف أيهما).

### 10.2 تأكيد التغيير

`POST /mobile/profile/phone/confirm-change`

| الحقل | قواعد |
| --- | --- |
| `challenge_id` | من 10.1 |
| `code` | 6 أرقام |
| `device_id` | نفس قيمة 10.1 |

**200:** `{ "user": { … } }` مع `phone_masked` الجديد. الأخطاء كما في 7.2.

---

## 11. حذف الحساب

خطوتان؛ الرمز يُرسل إلى الرقم **الحالي**.

### 11.1 طلب رمز الحذف

`POST /mobile/account/deletion/request`

| الحقل | قواعد |
| --- | --- |
| `confirmation` | مطلوب، `true` (أو `"yes"`/`1`) |
| `device_id` | uuid، مطلوب |

**202:** `{ "challenge_id", "expires_in", "resend_after" }`.

### 11.2 تأكيد الحذف

`POST /mobile/account/deletion/confirm`

| الحقل | قواعد |
| --- | --- |
| `challenge_id` | من 11.1 |
| `code` | 6 أرقام |
| `device_id` | نفس القيمة |
| `confirmation` | مطلوب، `true` |

**202:**

```json
{
  "success": true,
  "data": {
    "deletion_request_id": "c2d4…",
    "account_status": "deletion_pending",
    "integration_status": "pending",
    "pending_integrations": ["property_requests.close", "listings.archive", "notifications.deregister", "financial_records.anonymize", "privacy_policy.retention"]
  },
  "meta": { "request_id": "…" }
}
```

بعد النجاح تُلغى **كل** توكنات المستخدم على كل الأجهزة. امسح البيانات المحلية وأعد التطبيق لشاشة البداية.

---

## 12. الكتالوج والجغرافيا

كلها بدون توكن. ترجع العناصر **النشطة فقط**، مرتبة حسب `display_order` ثم `name_ar`، حتى 500 عنصر، بدون ترقيم. يُنصح بتخزينها مؤقتاً في التطبيق (تتغير نادراً).

### 12.1 المناطق والمحافظات

`GET /public/catalog/regions`

```json
{
  "items": [
    { "id": "…", "parent_id": null, "code": "damascus", "name_ar": "دمشق", "name_en": "Damascus", "kind": "governorate", "display_order": 10, "is_active": true, "created_at": "…", "updated_at": "…" },
    { "id": "…", "parent_id": "<damascus id>", "code": "damascus-mazzeh", "name_ar": "المزة", "name_en": "Mazzeh", "kind": "region", "display_order": 10, "is_active": true, "created_at": "…", "updated_at": "…" }
  ]
}
```

- شجرة بمستويين: `kind = governorate` (المحافظة، `parent_id = null`) ثم المناطق التابعة (`parent_id` = معرّف المحافظة).
- ابنِ الشجرة في التطبيق من `parent_id`.

### 12.2 الأحياء

`GET /public/catalog/neighborhoods?region_id={uuid}` — `region_id` اختياري للتصفية.

حقول العنصر: `id, region_id, code, name_ar, name_en, display_order, is_active, created_at, updated_at`.

### 12.3 أنواع العقارات

`GET /public/catalog/property-types`

حقول العنصر: `id, code, name_ar, name_en, description, icon_key, display_order, is_active, created_at, updated_at`. استخدم `icon_key` لاختيار أيقونة محلية.

### 12.4 أغراض العقار (بيع/إيجار…)

`GET /public/catalog/property-purposes`

حقول العنصر: `id, code, name_ar, name_en, display_order, is_active, created_at, updated_at`.

### 12.5 نموذج خصائص نوع عقار (Dynamic form)

`GET /public/catalog/property-types/{propertyTypeId}/attributes`

```json
{
  "property_type": { "id": "…", "code": "apartment", "name_ar": "شقة", "name_en": "Apartment", "…": "…" },
  "attributes": [
    {
      "id": "…", "code": "area", "label_ar": "المساحة", "label_en": "Area",
      "value_type": "numeric", "unit": "m2",
      "numeric_min": "0.000000", "numeric_max": null,
      "text_min_length": null, "text_max_length": null,
      "is_active": true,
      "options": [ { "id": "…", "code": "…", "label_ar": "…", "label_en": "…", "display_order": 1, "is_active": true } ],
      "pivot": { "is_required": true, "is_filterable": true, "display_order": 1, "validation_overrides": null }
    }
  ]
}
```

- الخصائص مرتبة حسب `pivot.display_order`. الحقل إلزامي إن كان `pivot.is_required = true`.
- `options` تحوي الخيارات النشطة (لحقول الاختيار). `numeric_min/max` نصوص عشرية.
- `404` إن كان النوع غير نشط أو غير موجود.

---

## 13. البحث في العقارات

كلها بدون توكن. **تعرض العقارات المنشورة والظاهرة وغير المنتهية فقط**؛ أي عقار مخفي أو مؤرشف أو قيد المراجعة يعطي `404` كأنه غير موجود.

### 13.1 كائن العقار (Listing)

```json
{
  "id": "9a1e…",
  "reference": "LST-000123",
  "title": "شقة للبيع في المزة",
  "title_en": "Apartment for sale in Mazzeh",
  "description": "…",
  "address_line": "المزة، شارع …",
  "price": { "amount": "100000.0000", "currency": "USD" },
  "property_type_id": "…",
  "purpose_id": "…",
  "region_id": "…",
  "neighborhood_id": null,
  "attributes": { "rooms": 3, "bathrooms": 2, "floor": 2, "furnishing": "furnished", "area_sqm": 150 },
  "is_featured": true,
  "published_at": "2026-12-01T10:00:00.000000Z",
  "images": [ { "id": "…", "url": "http://…/api/v1/public/listings/9a1e…/images/…", "display_order": 1 } ]
}
```

- `title` هو العنوان العربي؛ `title_en` قد يكون `null`.
- المعرّفات (`property_type_id`, `purpose_id`, `region_id`, `neighborhood_id`) تُحلّ إلى أسماء من الكتالوج المخزّن محلياً (§12).
- **لا يوجد** أي رقم هاتف أو هوية مالك في كائن العقار (بقصد). التواصل يتم عبر صفحة المكتب.
- `is_favorited` مصمَّم ليظهر للمستخدم المسجّل، لكنه **لا يظهر حالياً** على مسارات `public/*` (انظر [ملحق ج](#ملحق-ج-ملاحظات-وقيود-معروفة)). استخدم `GET /mobile/favorites` لمعرفة المفضلة.

### 13.2 البحث مع الفلاتر

`GET /public/listings` — الشكل A (مُرقّم). كل المعاملات اختيارية.

| المعامل | النوع | ملاحظات |
| --- | --- | --- |
| `purpose_id` | uuid | غرض نشط |
| `property_type_id` | uuid | نوع واحد |
| `property_type_ids[]` | uuid[] | حتى 20 نوعاً (يتقدّم على `property_type_id`) |
| `governorate_id` | uuid | يشمل المحافظة وكل مناطقها |
| `region_id` | uuid | منطقة محددة (يتقدّم على `governorate_id`) |
| `neighborhood_id` | uuid | |
| `rooms_min` / `rooms_max` | int | 0–99، `max ≥ min` |
| `floor_min` / `floor_max` | int | ‎-5–200 |
| `area_min` / `area_max` | int | م²، 0–1,000,000 |
| `furnishing[]` | string[] | من: `furnished`, `semi_furnished`, `unfurnished` |
| `price_min` / `price_max` | decimal | **يتطلبان** `price_currency` |
| `price_currency` | string | 3 أحرف (`USD`, `SYP`…). المقارنة داخل العملة نفسها فقط، لا تحويل |
| `query` | string | 2–120 حرفاً؛ بحث نصي في العنوانين والعنوان البريدي |
| `sort` | string | `relevance` (افتراضي، = الأحدث)، `newest`, `price_asc`, `price_desc`, `area_desc` |
| `per_page` | int | 1–50، الافتراضي 20 |
| `page` | int | ≥ 1 |

- المصفوفات تُرسل بالصيغة `furnishing[]=furnished&furnishing[]=unfurnished`. في dio: `queryParameters: {'furnishing[]': ['furnished', 'unfurnished']}`.
- **العقارات المميّزة (featured) تأتي أولاً دائماً** في كل ترتيب، ثم الترتيب المطلوب.
- المعرّفات يجب أن تكون لعناصر كتالوج **نشطة**، وإلا `422`.
- `status` و `owner_user_id` ممنوعان (`422`).

مثال:

```
GET /public/listings?purpose_id=…&governorate_id=…&rooms_min=2&price_min=50000&price_max=150000&price_currency=USD&sort=price_asc&page=1
```

### 13.3 أقسام الصفحة الرئيسية

`GET /public/listings/home?limit=6&purpose_id={uuid}`

| المعامل | قواعد |
| --- | --- |
| `limit` | 1–20، الافتراضي 6 (لكل قسم) |
| `purpose_id` | اختياري؛ يصفّي قسم `recent` **فقط** |

```json
{ "data": { "featured": [ /* Listing */ ], "recent": [ /* Listing */ ] } }
```

### 13.4 تفاصيل عقار

`GET /public/listings/{listingId}` ← `{ "listing": { … } }`. `404` إن لم يكن ظاهراً للعموم.

### 13.5 صورة عقار

`GET /public/listings/{listingId}/images/{imageId}` — بايتات الصورة. استخدم `images[].url` مباشرة ولا تبنِ الرابط يدوياً.

---

## 14. المفضلة

يتطلب توكن.

### 14.1 قائمتي

`GET /mobile/favorites?page=1` — الشكل A، 20 لكل صفحة (ثابت). كل عنصر كائن Listing مع `is_favorited: true`. العقارات التي لم تعد ظاهرة تختفي تلقائياً من القائمة.

### 14.2 إضافة

`PUT /mobile/favorites/{listingId}` ← **201** `{ "favorited": true }`. التكرار آمن (idempotent) ويعيد 201 أيضاً. `404` إن لم يكن العقار ظاهراً.

### 14.3 إزالة

`DELETE /mobile/favorites/{listingId}` ← **200** `{ "favorited": false }`. التكرار آمن.

> نمط مقترح: حدّث أيقونة القلب فوراً (optimistic UI) ثم أرسل الطلب، وتراجع عند الفشل.

---

## 15. المكتب العقاري والتوثيق

يتطلب توكن. **كل مستخدم يملك مكتباً واحداً كحد أقصى.**

### 15.1 دورة حياة التوثيق

```
draft ──submit──▶ pending ──(مراجعة الموظفين)──▶ verified
  ▲                              │
  └──── rejected / changes_requested ◀┘  (يمكن التعديل وإعادة الإرسال)
```

| `verification_status` | يمكن التعديل ورفع الوثائق والإرسال؟ |
| --- | --- |
| `draft`, `rejected`, `changes_requested` | نعم |
| `pending`, `verified` | لا ← `409` |

و `account_status`: `active` أو `suspended` (الموقوف ← `403` على التعديل).

### 15.2 كائن المكتب (Organization)

```json
{
  "id": "6666…",
  "slug": "inside-example-office-ab12cd34",
  "commercial_name": "INSIDE Example Office",
  "logo_url": "http://…/api/v1/public/organizations/6666…/logo",
  "address": "Damascus",
  "contact_numbers": ["+963944123456"],
  "description": "Example real estate office",
  "verification_status": "draft",
  "account_status": "active",
  "verified_badge_eligible": false
}
```

- `logo_url` يعمل علناً **فقط بعد التوثيق**؛ قبل ذلك يعيد `404` (اعرض الصورة المحلية التي رفعها المستخدم).
- `verified_badge_eligible`: اعرض شارة "موثّق" **فقط** إذا كانت `true` (تتطلب توثيقاً **و** باقة تتضمن الشارة).
- رقم السجل التجاري لا يُعاد أبداً بعد الإنشاء.

### 15.3 إنشاء مكتب

`POST /mobile/organizations` — JSON أو multipart (لإرفاق الشعار).

| الحقل | قواعد |
| --- | --- |
| `commercial_name` | مطلوب، 2–200 |
| `commercial_registration_number` | مطلوب، 2–200، فريد على مستوى المنصة. **لا يمكن تغييره لاحقاً** |
| `address` | مطلوب، حتى 1000 |
| `contact_numbers` | مطلوب، مصفوفة 1–5 أرقام (تُطبَّع إلى E.164) |
| `description` | اختياري، حتى 5000 |
| `logo` | اختياري (multipart)، JPEG/PNG/WebP حتى 2048 KiB |

ممنوعة: `verification_status`, `account_status`, `owner_user_id`.

**201:** `{ "organization": { … } }` بحالة `draft`.

| الحالة | السبب |
| --- | --- |
| `409 HTTP_ERROR` | لديك مكتب مسبقاً ← استخدم `GET /mobile/organizations/me` |
| `422 details.commercial_registration_number` | السجل مستخدم من مكتب آخر |
| `422 details.contact_numbers.0` | رقم غير صالح |

### 15.4 مكتبي

`GET /mobile/organizations/me` ← `{ "organization": { … } }`. **`404` يعني أن المستخدم لا يملك مكتباً بعد** (اعرض زر "سجّل مكتبك").

### 15.5 تعديل المكتب

`PATCH /mobile/organizations/{id}` — نفس حقول الإنشاء لكن كلها اختيارية، و `commercial_registration_number` **ممنوع**.
لرفع شعار جديد: `POST /mobile/organizations/{id}` مع `_method=PATCH` و `logo` (multipart).

**200:** `{ "organization": { … } }`. `409` إن كانت الحالة `pending`/`verified`، `403` إن كان المكتب موقوفاً، `404` إن لم يكن لك.

### 15.6 رفع وثيقة

`POST /mobile/organizations/{id}/documents` — multipart.

| الحقل | قواعد |
| --- | --- |
| `document_type` | مطلوب، `[a-z0-9_-]`، حتى 80. **`commercial_registration` إلزامية قبل الإرسال** |
| `document` | مطلوب، PDF/JPG/PNG/WebP حتى **8192 KiB** |

رفع وثيقة بنفس النوع ينشئ نسخة جديدة ويستبدل السابقة.

**201:**

```json
{
  "document": {
    "id": "7777…", "organization_id": "6666…", "document_type": "commercial_registration",
    "original_name": "registration.pdf", "mime_type": "application/pdf", "size_bytes": 123456,
    "version": 1, "replaces_document_id": null,
    "created_at": "2026-12-05T09:00:00.000000Z", "updated_at": "2026-12-05T09:00:00.000000Z"
  }
}
```

الوثائق **خاصة**: لا يوجد مسار لتنزيلها من التطبيق.

### 15.7 إرسال للتوثيق

`POST /mobile/organizations/{id}/submit-verification` — بدون جسم.

**202:**

```json
{
  "verification": {
    "id": "8888…", "organization_id": "6666…", "submission_version": 1, "profile_version": 2,
    "document_versions": { "7777…": 1 }, "status": "pending",
    "submitted_at": "2026-12-05T09:00:00.000000Z", "created_at": "…", "updated_at": "…"
  }
}
```

| الحالة | السبب |
| --- | --- |
| `422 details.documents` | لا توجد وثيقة `commercial_registration` حالية |
| `409` | الحالة ليست `draft`/`rejected`/`changes_requested` |
| `403` | المكتب موقوف |

### 15.8 حالة آخر طلب توثيق

`GET /mobile/organizations/{id}/verification` ← `{ "verification": { … } | null }`. `null` قبل أول إرسال.

`status`: `pending`, `approved`, `rejected`, `changes_requested`. (ملاحظة: سبب الرفض لا يُعاد في هذا المسار حالياً.)

---

## 16. صفحة المكتب العامة

بدون توكن. **المكاتب الموثّقة والنشطة فقط**؛ غير ذلك `404`.

- `GET /public/organizations/{id}` ← `{ "organization": { … } }` بنفس شكل §15.2.
- `GET /public/organizations/{id}/logo` ← بايتات الصورة. `404` إن لم يوجد شعار.

---

## 17. شروط الوساطة

يجب على المالك قبول **النسخة المنشورة الحالية** من شروط الوساطة. عند نشر نسخة جديدة يصبح القبول السابق غير كافٍ.

### 17.1 النص الحالي (عام)

`GET /public/brokerage-terms/current` — بدون توكن.

```json
{
  "terms_version": {
    "id": "…", "version_number": 3,
    "title_ar": "شروط الوساطة", "title_en": "Brokerage Terms",
    "body_ar": "…", "body_en": "…",
    "status": "published", "body_hash": "…",
    "published_at": "2026-12-01T10:00:00.000000Z", "retired_at": null
  }
}
```

`404` إن لم تُنشر أي نسخة بعد.

### 17.2 حالة موافقتي

`GET /mobile/brokerage-terms/me` — يتطلب توكن.

```json
{
  "requires_acceptance": true,
  "current_version_number": 3,
  "consent": null
}
```

بعد القبول: `requires_acceptance: false` و `consent` = كائن الموافقة (17.3). إن لم توجد نسخة منشورة: `requires_acceptance: false` و `current_version_number: null`.

### 17.3 القبول

`POST /mobile/brokerage-terms/accept` — يتطلب توكن، بدون جسم. يقبل **النسخة المنشورة حالياً** (لا ترسل رقم النسخة).

**201** (حتى عند التكرار — idempotent، يعيد الموافقة نفسها):

```json
{
  "consent": {
    "id": "…", "terms_version_id": "…", "version_number": 3,
    "accepted_body_hash": "…", "accepted_at": "2026-12-05T09:00:00.000000Z"
  }
}
```

`409 TERMS_VERSION_NOT_PUBLISHED` إن لم توجد نسخة منشورة.

> التدفق المقترح: اعرض `body_ar`/`body_en` من 17.1 كاملاً، مع زر "أوافق" يستدعي 17.3. تحقّق بـ 17.2 قبل أي شاشة تتطلب الموافقة.

---

## 18. اشتراكات المكتب

يتطلب توكن. كل المسارات ما عدا `packages` تتطلب أن يملك المستخدم مكتباً، وإلا **`404`**.

### 18.1 الباقات المتاحة

`GET /mobile/subscriptions/packages` — الشكل B، مرتبة حسب السعر تصاعدياً. لا تتطلب مكتباً.

```json
{
  "items": [
    {
      "id": "pkg-version-uuid", "package_id": "…", "version_number": 1,
      "name_ar": "الباقة الأساسية", "name_en": "Basic",
      "description_ar": "…", "description_en": "…",
      "price_amount": "25.0000", "price_currency": "USD",
      "duration_days": 30, "listing_limit": 20, "featured_credit": 2, "social_publication_quota": 1,
      "includes_verified_badge": true, "includes_search_priority": false,
      "trial_available": true, "status": "published",
      "published_at": "2026-12-01T10:00:00.000000Z"
    }
  ]
}
```

> `id` هنا هو **معرّف نسخة الباقة** (`package_version_id`) وهو ما يُرسل عند طلب التجربة.

### 18.2 اشتراكي الحالي

`GET /mobile/subscriptions/me` ← `{ "subscription": { … } | null }`.

يعيد الاشتراك المجدول/النشط إن وُجد، وإلا آخر اشتراك (منتهٍ/ملغى)، وإلا `null`.

```json
{
  "subscription": {
    "id": "…", "organization_id": "…", "package_version_id": "…",
    "origin": "trial", "status": "active", "grants_entitlement": true,
    "starts_at": "2026-12-05T09:00:00.000000Z", "ends_at": "2027-01-05T09:00:00.000000Z",
    "activated_at": "2026-12-05T09:00:00.000000Z", "expired_at": null,
    "package": { "name_ar": "الباقة الأساسية", "name_en": "Basic", "version_number": 1 },
    "counters": {
      "listing_limit": 20,
      "featured_credit": { "total": 2, "used": 0, "remaining": 2 },
      "social_publication_quota": { "total": 1, "used": 0, "remaining": 1 }
    },
    "features": { "verified_badge": true, "search_priority": false }
  }
}
```

- `grants_entitlement` هو المرجع لإظهار المزايا (وليس `status` وحده).
- `status = scheduled` يعني أن التجربة طُلبت قبل موعد إطلاق المنصة وستبدأ في `starts_at`.
- القيم في `counters` مجمّدة لحظة الاشتراك ولا تتأثر بتعديل الباقة لاحقاً.

### 18.3 طلب التجربة المجانية

`POST /mobile/subscriptions/trial`

| الحقل | قواعد |
| --- | --- |
| `package_version_id` | uuid، مطلوب، من `items[].id` في 18.1 |

ممنوعة: `organization_id`, `status`, `starts_at`, `ends_at`, `listing_limit`, `featured_credit`.

**201:** `{ "subscription": { … } }`. مدة التجربة **شهر واحد**، ومرة واحدة فقط لكل سجل تجاري.

| الحالة | الكود |
| --- | --- |
| 409 | `ORGANIZATION_NOT_VERIFIED` — وثّق المكتب أولاً |
| 409 | `TRIAL_ALREADY_CLAIMED` |
| 409 | `ACTIVE_SUBSCRIPTION_EXISTS` |
| 422 | `TRIAL_NOT_AVAILABLE` — أخفِ زر التجربة إن كان `trial_available = false` |
| 422 | `PACKAGE_VERSION_NOT_PUBLISHED` |
| 422 | `MISSING_COMMERCIAL_REGISTRATION` |
| 404 | لا تملك مكتباً، أو نسخة الباقة غير موجودة |

### 18.4 عروض الخصم الخاصة بمكتبي

`GET /mobile/subscriptions/discounts` — الشكل B. العروض **الصالحة فقط** (غير ملغاة، لم تنتهِ، ولم تُستنفد)، الأقرب انتهاءً أولاً.

```json
{
  "items": [
    {
      "id": "…", "organization_id": "…", "package_version_id": "…",
      "discount_type": "percentage", "percentage": "20.00", "amount": null, "amount_currency": null,
      "max_uses": 1, "used_count": 0,
      "valid_from": "2026-12-01T00:00:00.000000Z", "valid_until": "2026-12-31T00:00:00.000000Z",
      "revoked_at": null, "is_redeemable": true, "note": "…"
    }
  ]
}
```

`discount_type`: `percentage` (يُملأ `percentage`) أو `fixed_amount` (يُملأ `amount` و `amount_currency`). كل عرض مرتبط بنسخة باقة محددة (`package_version_id`) — اعرضه بجانب الباقة المطابقة في 18.1. `note` اختياري.

> ⚠️ لا يوجد حالياً مسار شراء/دفع لباقة مدفوعة من التطبيق؛ التفعيل المدفوع يتم يدوياً من لوحة التحكم.

---

## 19. المكاتب المروّجة

`GET /public/promotions?placement=home` — بدون توكن.

| المعامل | قواعد |
| --- | --- |
| `placement` | **مطلوب**: `home` أو `search` |

```json
{
  "items": [
    {
      "promotion_id": "…", "placement": "home", "promoted": true,
      "ends_at": "2026-12-20T00:00:00.000000Z",
      "organization": { "id": "…", "slug": "…", "commercial_name": "…", "logo_url": "http://…/logo" }
    }
  ]
}
```

حتى 50 عنصراً. المكاتب غير الموثّقة أو الموقوفة تُستبعد تلقائياً. اعرض علامة "مروّج" بجانب كل عنصر، وافتح صفحة المكتب (§16) بـ `organization.id`.

---

## 20. الإشعارات

يتطلب توكن.

### 20.1 كائن الإشعار

```json
{
  "id": "…",
  "type": "campaign",
  "category": "marketing",
  "title": { "ar": "إشعار من Inside", "en": "A message from INSIDE" },
  "body": { "ar": "…", "en": "…" },
  "data": { "screen": "listing", "target_id": "9a1e…", "campaign_id": "…" },
  "read_at": null,
  "created_at": "2026-12-05T09:00:00.000000Z"
}
```

- `category`: `operational` (تشغيلي، لا يمكن إيقافه) أو `marketing` (تسويقي).
- `data.screen` يحدّد الشاشة التي يفتحها الإشعار (deep link)، و `data.target_id` (إن وجد) معرّف العنصر:

| `data.screen` | الشاشة | `target_id` |
| --- | --- | --- |
| `home` | الرئيسية | — |
| `listing` | تفاصيل عقار (§13.4) | معرّف العقار |
| `office` | صفحة مكتب (§16) | معرّف المكتب |
| `requests` | طلبات العقار | — (الوحدة غير مفعّلة بعد) |
| `services` | الخدمات | — (الوحدة غير مفعّلة بعد) |
| `notifications` | مركز الإشعارات | — |

تعامل مع أي `screen` غير معروف بفتح مركز الإشعارات (قد تُضاف قيم لاحقاً).

### 20.2 القائمة

`GET /mobile/notifications?unread_only=1&per_page=20&page=1` — الشكل A مع `unread_count` إضافي:

```json
{
  "items": [ /* Notification */ ],
  "unread_count": 4,
  "pagination": { "current_page": 1, "per_page": 20, "total": 37, "last_page": 2 }
}
```

| المعامل | قواعد |
| --- | --- |
| `unread_only` | bool (`1`/`0`/`true`/`false`) |
| `per_page` | 1–50، الافتراضي 20 |
| `page` | ≥ 1 |

`unread_count` هو إجمالي غير المقروء (لا يتأثر بالفلتر أو الصفحة) — استخدمه للشارة (badge).

### 20.3 تعليم إشعار كمقروء

`POST /mobile/notifications/{id}/read` ← `{ "notification": { … } }`. التكرار آمن. `404` إن لم يكن لك.

### 20.4 تعليم الكل كمقروء

`POST /mobile/notifications/read-all` ← `{ "marked_read": 4 }` (عدد ما تم تعليمه).

### 20.5 التفضيلات

`GET /mobile/notifications/preferences`

```json
{ "preferences": { "marketing_enabled": false, "operational_enabled": true, "sms": "otp_only" } }
```

`PUT /mobile/notifications/preferences`

| الحقل | قواعد |
| --- | --- |
| `marketing_enabled` | bool، مطلوب |
| `operational_enabled` | **ممنوع** (`422`) — الإشعارات التشغيلية لا تُطفأ |

الرسائل النصية (SMS) مخصّصة لرموز OTP فقط (`sms: "otp_only"`).

### 20.6 تسجيل توكن Push

`POST /mobile/notifications/devices` — استدعِه بعد الدخول وعند كل تحديث لتوكن FCM/APNs (`onTokenRefresh`).

| الحقل | قواعد |
| --- | --- |
| `token` | مطلوب، 20–4096 حرفاً (توكن FCM) |
| `platform` | مطلوب: `android`, `ios`, `web` |

**201:** `{ "device": { "id": "…", "platform": "android" } }`. التوكن نفسه إن سُجّل لمستخدم آخر سابقاً ينتقل للمستخدم الحالي (جهاز مشترك).

### 20.7 إلغاء تسجيل توكن Push

`DELETE /mobile/notifications/devices` — **مع جسم JSON**:

```json
{ "token": "<fcm token>" }
```

**200:** `{ "unregistered": true }`. استدعِه **قبل** تسجيل الخروج. (في dio: `dio.delete(path, data: {...})`.)

> ⚠️ بوابة Push غير مهيّأة على الخادم حالياً، لذا الإشعارات تُحفظ في صندوق الوارد (20.2) لكنها لا تصل كـ push بعد. سجّل التوكن من الآن ليعمل تلقائياً عند تفعيلها.

---

## ملحق أ: القيم المعدودة (Enums)

| الحقل | القيم |
| --- | --- |
| `user.status` | `active`, `suspended`, `deletion_pending` |
| `user.preferred_language` | `ar`, `en` |
| `user.requested_account_types[]` | `individual`, `office`, `developer`, `investment_company` |
| `region.kind` | `governorate`, `region` (ويقبل الخادم أيضاً `city`, `district`) |
| `listing.attributes.furnishing` | `furnished`, `semi_furnished`, `unfurnished` |
| `sort` (بحث) | `relevance`, `newest`, `price_asc`, `price_desc`, `area_desc` |
| `organization.verification_status` | `draft`, `pending`, `verified`, `rejected`, `changes_requested` |
| `organization.account_status` | `active`, `suspended` |
| `verification.status` | `pending`, `approved`, `rejected`, `changes_requested` |
| `terms_version.status` | `published` (في المسار العام) |
| `subscription.status` | `scheduled`, `active`, `expired`, `cancelled` |
| `subscription.origin` | `trial`, `manual` |
| `discount_type` | `percentage`, `fixed_amount` |
| `promotion.placement` | `home`, `search` |
| `notification.category` | `operational`, `marketing` |
| `notification.data.screen` | `home`, `listing`, `office`, `requests`, `services`, `notifications` |
| `push platform` | `android`, `ios`, `web` |

---

## ملحق ب: تسلسل الشاشات المقترح

### ب.1 أول تشغيل

1. ولّد `device_id` واحفظه.
2. `GET /health` (اختياري) ثم `GET /public/catalog/*` وخزّنها.
3. إن وُجد توكن محفوظ: `GET /mobile/auth/me` ← `200` ادخل مباشرة، `401` امسح التوكن، `403` شاشة "حساب موقوف".

### ب.2 الدخول/التسجيل

1. `GET /public/legal-documents` (لعرض روابط الخصوصية والشروط).
2. `POST /mobile/auth/otp/request` ← احفظ `challenge_id`، ابدأ عدّاد `resend_after`.
3. `POST /mobile/auth/otp/verify` ← احفظ `token`.
4. `POST /mobile/notifications/devices` بتوكن FCM.

### ب.3 الباحث

`GET /public/listings/home` ← `GET /public/promotions?placement=home` ← `GET /public/listings?…` ← `GET /public/listings/{id}` ← `PUT /mobile/favorites/{id}`.

### ب.4 المكتب العقاري

1. `GET /mobile/organizations/me` (`404` ← شاشة التسجيل).
2. `POST /mobile/organizations`.
3. `POST /mobile/organizations/{id}/documents` (`document_type=commercial_registration`).
4. `POST /mobile/organizations/{id}/submit-verification`.
5. تابع `GET /mobile/organizations/{id}/verification` (أو انتظر إشعاراً).
6. بعد `verified`: `GET /mobile/subscriptions/packages` ← `POST /mobile/subscriptions/trial` ← `GET /mobile/subscriptions/me`.

### ب.5 المالك قبل نشر عقار

`GET /mobile/brokerage-terms/me` ← إن كان `requires_acceptance` ← `GET /public/brokerage-terms/current` ← `POST /mobile/brokerage-terms/accept`.

### ب.6 تسجيل الخروج

`DELETE /mobile/notifications/devices` ← `POST /mobile/auth/logout` ← امسح التخزين الآمن (عدا `device_id`).

---

## ملحق ج: ملاحظات وقيود معروفة

| # | الملاحظة | الأثر على التطبيق |
| --- | --- | --- |
| 1 | **`is_favorited` لا يظهر على `public/listings*` حتى مع إرسال Bearer token.** المسارات العامة لا تمر عبر حارس Sanctum، فلا يُعرف المستخدم. (الاختبار الحالي يمرّ فقط لأنه يستخدم `Sanctum::actingAs`.) | اعتمد على `GET /mobile/favorites` لبناء مجموعة المفضلة محلياً، وطابقها مع نتائج البحث. سيُصلَح في الخادم لاحقاً |
| 2 | مزوّد SMS مربوط بـ `UnavailableSmsProvider` | `otp/request` يعيد `503` حتى يُهيّأ مزوّد حقيقي. للاختبار المحلي يحتاج فريق الـ Backend إلى ربط مزوّد تطوير |
| 3 | بوابة Push مربوطة بـ `UnavailablePushGateway` | الإشعارات تُحفظ في الصندوق ولا تُرسل push بعد |
| 4 | إنشاء العقارات وتعديلها (M05 Listings)، المراجعة (M07)، طلبات العقار، الخدمات، المحتوى — **غير موجّهة (no routes)** بعد | لا توجد شاشات "أضف عقاراً" أو "طلباتي" يمكن ربطها حالياً |
| 5 | لا يوجد مسار دفع أو شراء باقة | التجربة المجانية فقط من التطبيق؛ المدفوع يدوي من اللوحة |
| 6 | كثير من تعارضات 409 تأتي بكود `HTTP_ERROR` | اعتمد على رقم الحالة وسياق الشاشة |
| 7 | `GET /mobile/auth/devices` يعيد التواريخ بصيغة `YYYY-MM-DD HH:MM:SS` وليس ISO-8601، والمفتاح `devices` وليس `items` | حلّل التاريخ كـ UTC يدوياً |
| 8 | كائنات الكتالوج والوثيقة وطلب التوثيق تُعاد كنماذج خام، وتحتوي `created_at`/`updated_at` وحقول pivot | تجاهل الحقول غير الموثّقة هنا ولا تبنِ عليها منطقاً |
| 9 | سبب رفض التوثيق لا يُعاد في `GET …/verification` | اعرض رسالة عامة للحالتين `rejected` و `changes_requested` |
| 10 | التوكن بلا انتهاء زمني | أبطِله بتسجيل الخروج؛ وفّر للمستخدم شاشة "الأجهزة" لإلغاء الأجهزة القديمة |
| 11 | روابط الصور مطلقة من `APP_URL` | على المحاكي/الجهاز تأكد أن `APP_URL` يشير لعنوان يمكن الوصول إليه |

---

## ملحق د: جدول مرجعي سريع

**التوكن:** 🔓 بدون · 🔐 Bearer مطلوب. كل المسارات مسبوقة بـ `/api/v1`.

| # | Method | المسار | توكن | النجاح | ملاحظة |
| --- | --- | --- | --- | --- | --- |
| 1 | GET | `/health` | 🔓 | 200 | |
| 2 | GET | `/public/legal-documents` | 🔓 | 200 | قبل التسجيل |
| 3 | POST | `/mobile/auth/otp/request` | 🔓 | 202 | |
| 4 | POST | `/mobile/auth/otp/verify` | 🔓 | 200 | يعيد التوكن |
| 5 | GET | `/mobile/auth/me` | 🔐 | 200 | |
| 6 | POST | `/mobile/auth/logout` | 🔐 | 200 | |
| 7 | GET | `/mobile/auth/devices` | 🔐 | 200 | |
| 8 | DELETE | `/mobile/auth/devices/{id}` | 🔐 | 200 | |
| 9 | GET | `/mobile/profile` | 🔐 | 200 | = me |
| 10 | PATCH | `/mobile/profile` | 🔐 | 200 | JSON، أو POST + `_method=PATCH` للصورة |
| 11 | GET | `/mobile/profile/image` | 🔐 | 200 | بايتات |
| 12 | POST | `/mobile/profile/phone/request-change` | 🔐 | 202 | |
| 13 | POST | `/mobile/profile/phone/confirm-change` | 🔐 | 200 | |
| 14 | POST | `/mobile/account/deletion/request` | 🔐 | 202 | |
| 15 | POST | `/mobile/account/deletion/confirm` | 🔐 | 202 | يُبطل كل التوكنات |
| 16 | GET | `/public/catalog/regions` | 🔓 | 200 | |
| 17 | GET | `/public/catalog/neighborhoods` | 🔓 | 200 | `?region_id` |
| 18 | GET | `/public/catalog/property-types` | 🔓 | 200 | |
| 19 | GET | `/public/catalog/property-purposes` | 🔓 | 200 | |
| 20 | GET | `/public/catalog/property-types/{id}/attributes` | 🔓 | 200 | |
| 21 | GET | `/public/listings` | 🔓 | 200 | بحث + فلاتر |
| 22 | GET | `/public/listings/home` | 🔓 | 200 | |
| 23 | GET | `/public/listings/{id}` | 🔓 | 200 | |
| 24 | GET | `/public/listings/{id}/images/{imageId}` | 🔓 | 200 | بايتات |
| 25 | GET | `/mobile/favorites` | 🔐 | 200 | |
| 26 | PUT | `/mobile/favorites/{listingId}` | 🔐 | 201 | idempotent |
| 27 | DELETE | `/mobile/favorites/{listingId}` | 🔐 | 200 | idempotent |
| 28 | POST | `/mobile/organizations` | 🔐 | 201 | |
| 29 | GET | `/mobile/organizations/me` | 🔐 | 200 | 404 = لا مكتب |
| 30 | PATCH | `/mobile/organizations/{id}` | 🔐 | 200 | POST + `_method=PATCH` للشعار |
| 31 | POST | `/mobile/organizations/{id}/documents` | 🔐 | 201 | multipart |
| 32 | POST | `/mobile/organizations/{id}/submit-verification` | 🔐 | 202 | |
| 33 | GET | `/mobile/organizations/{id}/verification` | 🔐 | 200 | |
| 34 | GET | `/public/organizations/{id}` | 🔓 | 200 | موثّق فقط |
| 35 | GET | `/public/organizations/{id}/logo` | 🔓 | 200 | بايتات |
| 36 | GET | `/public/brokerage-terms/current` | 🔓 | 200 | |
| 37 | GET | `/mobile/brokerage-terms/me` | 🔐 | 200 | |
| 38 | POST | `/mobile/brokerage-terms/accept` | 🔐 | 201 | idempotent |
| 39 | GET | `/mobile/subscriptions/packages` | 🔐 | 200 | |
| 40 | GET | `/mobile/subscriptions/me` | 🔐 | 200 | يتطلب مكتباً |
| 41 | POST | `/mobile/subscriptions/trial` | 🔐 | 201 | يتطلب مكتباً موثّقاً |
| 42 | GET | `/mobile/subscriptions/discounts` | 🔐 | 200 | يتطلب مكتباً |
| 43 | GET | `/public/promotions` | 🔓 | 200 | `?placement=` مطلوب |
| 44 | GET | `/mobile/notifications` | 🔐 | 200 | |
| 45 | POST | `/mobile/notifications/{id}/read` | 🔐 | 200 | |
| 46 | POST | `/mobile/notifications/read-all` | 🔐 | 200 | |
| 47 | GET | `/mobile/notifications/preferences` | 🔐 | 200 | |
| 48 | PUT | `/mobile/notifications/preferences` | 🔐 | 200 | |
| 49 | POST | `/mobile/notifications/devices` | 🔐 | 201 | توكن FCM |
| 50 | DELETE | `/mobile/notifications/devices` | 🔐 | 200 | مع جسم JSON |

---

**مراجع ذات صلة:** [API_CONVENTIONS.md](API_CONVENTIONS.md) · [AUTHENTICATION_SETTINGS.md](AUTHENTICATION_SETTINGS.md) · [ORGANIZATION_VERIFICATION_FLOW.md](ORGANIZATION_VERIFICATION_FLOW.md) · [STATE_TRANSITIONS.md](STATE_TRANSITIONS.md) · [DASHBOARD_API.md](DASHBOARD_API.md) · Postman: `INSIDE.Flutter.postman_collection.json`
