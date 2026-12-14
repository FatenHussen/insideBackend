# INSIDE — مرجع واجهات لوحة تحكم الموظفين (Dashboard API)

> **الإصدار:** `v1` · **البادئة:** `/api/v1/admin` · **آخر تحديث:** 2026-12-14
> **الجمهور:** مطوّرو واجهة لوحة التحكم (React) ومن يختبر الـ API يدوياً.
> هذا المرجع مكتوب من الكود الفعلي (routes, controllers, form requests, resources, policies) في الفرع الحالي، وليس من خطة أو تصوّر.

---

## فهرس المحتويات

1. [نظرة عامة](#1-نظرة-عامة)
2. [أساسيات الاتصال: Bearer token، CORS](#2-أساسيات-الاتصال)
3. [شكل الاستجابات والأخطاء](#3-شكل-الاستجابات-والأخطاء)
4. [أشكال الترقيم (Pagination)](#4-أشكال-الترقيم-pagination)
5. [الصلاحيات والأدوار](#5-الصلاحيات-والأدوار)
6. [المصادقة وMFA — `admin/auth`](#6-المصادقة-وmfa)
7. [هيكل اللوحة — `admin/dashboard`](#7-هيكل-اللوحة)
8. [حسابات الموظفين — `admin/staff`](#8-حسابات-الموظفين)
9. [الأدوار والصلاحيات — `admin/roles`, `admin/permissions`](#9-الأدوار-والصلاحيات)
10. [العملاء — `admin/customers`](#10-العملاء)
11. [المكاتب والتوثيق — `admin/organizations`](#11-المكاتب-والتوثيق)
12. [الكتالوج والجغرافيا — `admin/catalog`](#12-الكتالوج-والجغرافيا)
13. [الباقات — `admin/packages`](#13-الباقات)
14. [الاشتراكات — `admin/subscriptions`](#14-الاشتراكات)
15. [الخصومات الخاصة — `admin/discounts`](#15-الخصومات-الخاصة)
16. [الترويج اليدوي — `admin/promotions`](#16-الترويج-اليدوي)
17. [شروط الوساطة — `admin/brokerage-terms`](#17-شروط-الوساطة)
18. [الإعدادات — `admin/settings`](#18-الإعدادات)
19. [سجلات التدقيق — `admin/audit-logs`, `admin/sensitive-access-logs`](#19-سجلات-التدقيق)
20. [ملحق أ: القيم المعدودة (Enums)](#ملحق-أ-القيم-المعدودة-enums)
21. [ملحق ب: أنواع أحداث التدقيق](#ملحق-ب-أنواع-أحداث-التدقيق)
22. [ملحق ج: ملاحظات وقيود معروفة](#ملحق-ج-ملاحظات-وقيود-معروفة)
23. [ملحق د: جدول مرجعي سريع لكل الـ Endpoints](#ملحق-د-جدول-مرجعي-سريع)

---

## 1. نظرة عامة

- لوحة تحكم **واحدة** لكل الموظفين بكل الأدوار. ما يظهر لكل موظف يُحدَّد من **صلاحياته الفعلية** وليس من اسم الدور، عبر `GET /admin/dashboard/capabilities`.
- المصادقة **Bearer token** (Laravel Sanctum) بنفس نمط تطبيق الموبايل. لا توجد جلسة كوكي ولا CSRF على `/admin`. توكن الموبايل (توكن عميل) **مرفوض** على مسارات `/admin`، وتوكن الموظف مرفوض على مسارات الموبايل.
- كل مسار محمي يتطلب: توكن وصول (access token) بقدرة `staff` لموظف نشط أكمل **MFA** + الصلاحية الخاصة بالعملية + عدم تجاوز مهلة الخمول ولا مدة صلاحية التوكن.
- كل الطوابع الزمنية بصيغة ISO-8601 بتوقيت **UTC**.
- كل المعرّفات `UUID`. أي معرّف في المسار ليس UUID صالحاً يعطي `404`.

| البيئة | Base URL |
| --- | --- |
| محلي | `http://127.0.0.1:8000/api/v1/admin` |

---

## 2. أساسيات الاتصال

### 2.1 التوكنات

| التوكن | من أين | القدرة (ability) | المدة | يُقبل على |
| --- | --- | --- | --- | --- |
| **challenge_token** | `POST /auth/login` | `mfa:pending` فقط | **300 ث** | `/auth/mfa/enroll`، `/auth/mfa/confirm`، `/auth/mfa/verify` فقط |
| **token** (access token) | `/auth/mfa/confirm` أو `/auth/mfa/verify` | `staff` فقط | **12 ساعة** (`expires_at`) + خروج بعد **30 دقيقة** بلا نشاط | كل مسارات `/admin` المحمية |

- أرسل التوكن في كل طلب: `Authorization: Bearer <token>`.
- لا توجد كوكيز ولا CSRF: لا تطلب `/sanctum/csrf-cookie` (غير موجود، يعيد 404)، ولا ترسل `X-XSRF-TOKEN`، ولا تستخدم `withCredentials` / `credentials: 'include'`.
- مهلة الخمول = `staff_session_inactivity_seconds` من الإعدادات (افتراضي **1800 ث**). كل طلب ناجح يجدّد النشاط. تجاوزها، أو تجاوز `expires_at`، يحذف التوكن ويعيد `401` بكود **`TOKEN_EXPIRED`**.
- التوكن يُحذف أيضاً عند: تسجيل الخروج (التوكن الحالي فقط)، تغيير كلمة المرور (كل توكنات الموظف)، إيقاف الموظف، إلغاء جلساته، إعادة تعيين MFA، تغيير أدواره أو صلاحيات دوره. بعدها أي طلب يعيد `401 UNAUTHENTICATED`.
- خزّن التوكن في الذاكرة (store) و/أو `sessionStorage`. لا تضعه في رابط ولا في سجلات.

### 2.2 الهيدرات

| الهيدر | متى | ملاحظة |
| --- | --- | --- |
| `Accept: application/json` | دائماً | |
| `Authorization: Bearer <token>` | كل طلب بعد login | challenge_token لمسارات MFA، و access token لما عداها |
| `Content-Type: application/json` | الطلبات ذات الجسم | |
| `X-Request-ID` | اختياري | UUID للتتبع؛ يُعاد في الاستجابة وفي `meta.request_id`. احتفظ به عند الإبلاغ عن مشكلة |
| `X-Requested-With` | اختياري | مسموح في CORS لأن axios يرسله |

### 2.3 CORS

- الأصول المسموحة من `CORS_ALLOWED_ORIGINS` (محلياً `http://localhost:5173` و `http://127.0.0.1:5173`؛ إنتاجاً `https://admin.insidesy.com`).
- `supports_credentials: false` ← **لا** تستخدم `withCredentials` أو `credentials: 'include'`؛ المتصفح سيرفض الاستجابة إن فعلت.
- الهيدرات المسموحة: `Accept`, `Authorization`, `Content-Type`, `X-Request-ID`, `X-Requested-With`.
- الهيدرات المكشوفة للمتصفح: `X-Request-ID` **فقط** (انظر [ملحق ج](#ملحق-ج-ملاحظات-وقيود-معروفة)).

### 2.4 إعداد axios مقترح

```javascript
import axios from 'axios';

export const api = axios.create({
  baseURL: 'https://api.insidesy.com/api/v1/admin',
  headers: { Accept: 'application/json' },
});

let accessToken = null;      // يُضبط بعد MFA
let challengeToken = null;   // يُضبط بعد login (5 دقائق)

api.interceptors.request.use((config) => {
  const isMfaStep = config.url?.startsWith('/auth/mfa/');
  const token = isMfaStep ? challengeToken : accessToken;
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const code = error.response?.data?.error?.code;
    if (code === 'TOKEN_EXPIRED' || code === 'UNAUTHENTICATED') {
      accessToken = null;    /* ثم توجيه لصفحة الدخول */
    }
    return Promise.reject(error);
  },
);
```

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

استثناء: سجلات التدقيق تعيد `data` **مصفوفة** و `meta.pagination` (انظر §4).

### 3.2 الخطأ

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validation failed",
    "details": { "reason": ["The reason field is required."] },
    "request_id": "6a54a72e-845b-4e90-880a-d9bd4b275441"
  }
}
```

| HTTP | `error.code` | المعنى في اللوحة |
| --- | --- | --- |
| 400 | `BAD_REQUEST` | طلب غير صالح |
| 401 | `UNAUTHENTICATED` | لا توكن / توكن ملغى أو غير صالح / challenge_token بدل access token / الحساب موقوف ← أعد التوجيه لتسجيل الدخول |
| 401 | `TOKEN_EXPIRED` | انتهت صلاحية التوكن (12 ساعة) أو تجاوز مهلة الخمول (30 دقيقة)، أو انتهى challenge_token (5 دقائق) ← سجّل الدخول من جديد |
| 403 | `FORBIDDEN` | لا تملك الصلاحية، أو قيد الهرمية (لا تدير من يملك صلاحيات أكثر منك، ولا تدير نفسك) |
| 404 | `NOT_FOUND` | السجل غير موجود أو المعرّف ليس UUID |
| 405 | `METHOD_NOT_ALLOWED` | |
| 409 | `HTTP_ERROR` أو كود عمل | تعارض حالة (مثلاً إيقاف عميل موقوف أصلاً) |
| 422 | `VALIDATION_ERROR` | `details` = حقل ← مصفوفة رسائل |
| 429 | `RATE_LIMITED` | قفل مؤقت؛ الهيدر `Retry-After` بالثواني |
| 503 | `SERVICE_UNAVAILABLE` | |
| 5xx | `INTERNAL_ERROR` | |

> **ملاحظة مهمة حول 409:** كثير من تعارضات الحالة تُرمى كـ `abort(409)` عام، فيكون الكود `HTTP_ERROR` وليس كوداً تجارياً. اعتمد على **رقم الحالة 409** في الواجهة، وعلى `error.code` فقط للأكواد التجارية أدناه.

### 3.3 أكواد قواعد العمل المستخدمة في اللوحة

| الكود | HTTP | متى |
| --- | --- | --- |
| `TERMS_VERSION_IMMUTABLE` | 409 | تعديل نسخة شروط منشورة أو متقاعدة |
| `TERMS_VERSION_NOT_DRAFT` | 409 | نشر أو حذف نسخة ليست مسودة |
| `TERMS_VERSION_HAS_CONSENT` | 409 | حذف نسخة عليها موافقات |
| `TERMS_VERSION_NUMBER_TAKEN` | 409 | تزامن على رقم النسخة — أعد المحاولة |
| `ACTIVE_SUBSCRIPTION_EXISTS` | 409 | تفعيل يدوي لمكتب لديه اشتراك مجدول/نشط |
| `PACKAGE_VERSION_NOT_PUBLISHED` | 422 | تفعيل يدوي على نسخة باقة غير منشورة |

---

## 4. أشكال الترقيم (Pagination)

⚠️ يوجد **أربعة أشكال** مختلفة حالياً. اكتب محوّلاً (adapter) واحداً في الواجهة يوحّدها.

### الشكل A — `items` + `pagination` (الأكثر شيوعاً)

يُستخدم في: `staff`, `roles`, `customers`, `organizations`, `organizations/verifications`, `promotions`.

```json
{
  "data": {
    "items": [ ],
    "pagination": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 }
  }
}
```

يدعم `?page=` و `?per_page=` (1–100، الافتراضي 20).

### الشكل B — `data[]` + `meta.pagination`

يُستخدم في: `audit-logs`, `sensitive-access-logs`.

```json
{
  "success": true,
  "data": [ ],
  "meta": {
    "request_id": "…",
    "pagination": { "current_page": 1, "per_page": 25, "total": 900, "last_page": 36 }
  }
}
```

يدعم `?page=` و `?per_page=` (1–100، الافتراضي 25).

### الشكل C — Laravel Resource Collection داخل `items`

يُستخدم في: `brokerage-terms` (index), `packages`, `subscriptions`, `discounts`. حجم الصفحة **ثابت 25**، و`per_page` يُتجاهل.

```json
{
  "data": {
    "items": {
      "data": [ ],
      "links": { "first": "…?page=1", "last": "…?page=3", "prev": null, "next": "…?page=2" },
      "meta": { "current_page": 1, "from": 1, "last_page": 3, "links": [ ], "path": "…", "per_page": 25, "to": 25, "total": 61 }
    }
  }
}
```

### الشكل D — Paginator خام داخل `items`

يُستخدم في: `catalog/{resource}` (حجم 50)، `settings/exchange-rates` (50)، `brokerage-terms/{id}/consents` (50).

```json
{
  "data": {
    "items": {
      "current_page": 1,
      "data": [ ],
      "first_page_url": "…?page=1",
      "from": 1,
      "last_page": 2,
      "last_page_url": "…?page=2",
      "links": [ ],
      "next_page_url": "…?page=2",
      "path": "…",
      "per_page": 50,
      "prev_page_url": null,
      "to": 50,
      "total": 73
    }
  }
}
```

---

## 5. الصلاحيات والأدوار

### 5.1 فهرس الصلاحيات (guard: `staff`)

| الوحدة | الصلاحية | تفتح |
| --- | --- | --- |
| AccessControl | `staff.view` | قائمة الموظفين وعرض موظف |
| | `staff.create` | إنشاء موظف |
| | `staff.update` | تعديل بيانات موظف |
| | `staff.suspend` / `staff.reactivate` | إيقاف / إعادة تفعيل موظف |
| | `staff.roles.assign` | تعيين أدوار لموظف |
| | `staff.sessions.revoke` | إنهاء جلسات موظف |
| | `staff.mfa.reset` | إعادة ضبط MFA لموظف |
| | `roles.view` | عرض الأدوار |
| | `roles.manage` | إنشاء/تعديل/حذف دور |
| | `permissions.view` | عرض فهرس الصلاحيات |
| | `permissions.assign` | تعيين صلاحيات لدور |
| Identity | `customers.view` | قائمة العملاء وعرض عميل |
| | `customers.suspend` / `customers.reactivate` | إيقاف / إعادة تفعيل عميل |
| | `sensitive_data.reveal` | كشف رقم الهاتف (مع `customers.view`) |
| Organizations | `organizations.view` | قائمة المكاتب وصفحة المكتب |
| | `organizations.manage` | إيقاف/إعادة تفعيل مكتب |
| | `organizations.review` | طابور التوثيق واتخاذ قرار |
| | `organizations.approve` | قرار `approved` |
| | `organizations.reject` | قرار `rejected` أو `changes_requested` |
| | `organizations.documents.view` | تنزيل مستندات التوثيق (مسجَّل) |
| Catalog | `catalog.view` / `catalog.manage` | قراءة / إدارة الكتالوج |
| Subscriptions | `packages.view` / `packages.manage` | الباقات |
| | `subscriptions.view` | قائمة الاشتراكات |
| | `subscriptions.activate_manually` | تفعيل يدوي |
| | `discounts.view` / `discounts.create` | الخصومات الخاصة (create تشمل الإلغاء) |
| | `promotions.view` / `promotions.activate_manually` | الترويج اليدوي (activate تشمل الإلغاء) |
| Brokerage | `brokerage_terms.view` / `.manage` / `.publish` | شروط الوساطة |
| Settings | `settings.view` / `settings.manage` | إعدادات المصادقة |
| | `exchange_rates.view` / `exchange_rates.manage` | أسعار الصرف |
| Audit | `audit.view` | سجل الإجراءات وسجل الوصول الحساس |
| | `audit.export` | تصدير CSV (مع `audit.view`) |

### 5.2 الأدوار المدمجة

`admin`, `reviewer`, `follow_up`, `support`, `sales` — لا يمكن إعادة تسميتها ولا حذفها (`is_built_in: true`).

### 5.3 قواعد الهرمية (تُرجع 403 أو 422)

- **موظف ← موظف:** لا يمكنك تعديل/إيقاف/تعيين أدوار لموظف يملك صلاحية لا تملكها أنت.
- **لا إدارة للذات:** الإيقاف، إعادة التفعيل، تعيين الأدوار، إنهاء الجلسات، وإعادة ضبط MFA غير مسموحة على حسابك (`403`).
- **الدور:** لا يمكنك إدارة دور تحمله أنت، ولا دور يحتوي صلاحية لا تملكها، ولا منح صلاحية لا تملكها.
- **آخر مدير:** لا يمكن سحب الصلاحيات الإدارية من آخر مدير نشط ← `422` على الحقل `staff`.

> القاعدة العملية للواجهة: لا تبنِ منطق الإظهار على الأدوار. استخدم `sections[].actions` من `capabilities`، وتعامل مع `403` كاحتمال وارد دائماً بسبب قواعد الهرمية.

---

## 6. المصادقة وMFA

### 6.0 تدفق الدخول الكامل

```
POST /admin/auth/login  { login, password }
     → { mfa_required: true, enrollment_required, challenge_token, expires_in: 300 }
   ├─ enrollment_required = true  (أول دخول / بعد reset):     Authorization: Bearer <challenge_token>
   │    POST /admin/auth/mfa/enroll           → { secret, provisioning_uri }                         ← اعرض QR
   │    POST /admin/auth/mfa/confirm { code } → { token, token_type, expires_at, staff, recovery_codes[10] }
   └─ enrollment_required = false:                             Authorization: Bearer <challenge_token>
        POST /admin/auth/mfa/verify { code } أو { recovery_code } → { token, token_type, expires_at, staff }
GET  /admin/dashboard/capabilities                              Authorization: Bearer <token>   → ابنِ القائمة
```

- عند نجاح confirm أو verify يُحذف challenge_token ويصدر access token جديد بقدرة `staff`.
- كل login جديد يلغي أي challenge_token سابق لنفس الموظف.
- كل استجابات `admin/auth` ترسل `Cache-Control: no-store`.
- مسارات login و MFA محدودة بـ **30 طلباً في الدقيقة لكل IP** (مجتمعة)، إضافة لقفل الحساب بعد محاولات فاشلة.

---

### 6.1 تسجيل الدخول (خطوة كلمة المرور)

`POST /admin/auth/login` · **المصادقة:** لا

| الحقل | النوع | القواعد |
| --- | --- | --- |
| `login` | string | مطلوب، ≤255. اسم المستخدم **أو** الإيميل، غير حساس لحالة الأحرف |
| `password` | string | مطلوب، ≤1024 |

**200**

```json
{
  "success": true,
  "data": {
    "mfa_required": true,
    "enrollment_required": false,
    "challenge_token": "9f0c…|Qm3x…",
    "expires_in": 300
  },
  "meta": { "request_id": "…" }
}
```

> لا يوجد access token في هذه الاستجابة. `challenge_token` لا يفتح أي مسار غير مسارات MFA الثلاثة.

| خطأ | السبب |
| --- | --- |
| 422 `details.login` | الحقل ناقص |
| 422 `details.credentials` | بيانات غير صحيحة أو حساب غير نشط (رسالة موحّدة عمداً) |
| 429 + `Retry-After` | تجاوز `staff_login_attempt_limit` للحساب أو للـ IP (القفل `staff_login_lockout_seconds`)، أو تجاوز 30 طلباً/دقيقة |

---

### 6.2 بدء تسجيل MFA

`POST /admin/auth/mfa/enroll` · **المصادقة:** `Bearer <challenge_token>` (خلال 300 ث من login) · **بلا جسم**

**200**

```json
{ "data": { "secret": "JBSWY3DPEHPK3PXP…", "provisioning_uri": "otpauth://totp/INSIDE:admin?secret=…&issuer=INSIDE" } }
```

| خطأ | السبب |
| --- | --- |
| 401 `UNAUTHENTICATED` | لا يوجد challenge_token صالح (أو أُرسل access token) |
| 401 `TOKEN_EXPIRED` | انتهت الـ 300 ث؛ سجّل الدخول من جديد |
| 403 | الحساب مسجّل MFA مسبقاً (استخدم verify) |

---

### 6.3 تأكيد تسجيل MFA

`POST /admin/auth/mfa/confirm` · **المصادقة:** `Bearer <challenge_token>`

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، 6 أرقام (TOTP) |
| `recovery_code` | ممنوع |

**200** — يصدر access token:

```json
{
  "data": {
    "token": "a41e…|Zk7p…",
    "token_type": "Bearer",
    "expires_at": "2026-12-15T02:00:00+00:00",
    "staff": { "id": "…", "username": "admin", "full_name": "…", "email": "…", "status": "active", "mfa_enrolled": true, "roles": ["admin"], "permissions": ["audit.view", "…"] },
    "recovery_codes": ["9f1c…(32 hex)", "…10 رموز"]
  }
}
```

> رموز الاسترداد تُعرض **مرة واحدة فقط** ولا يمكن استرجاعها لاحقاً. اطلب من المستخدم حفظها قبل المتابعة.

---

### 6.4 التحقق من MFA

`POST /admin/auth/mfa/verify` · **المصادقة:** `Bearer <challenge_token>` — أرسل **أحدهما فقط**:

| الحقل | القواعد |
| --- | --- |
| `code` | 6 أرقام؛ مطلوب إن غاب `recovery_code` |
| `recovery_code` | 32 حرف hex؛ مطلوب إن غاب `code`. يُستهلك بعد الاستخدام |

**200** ← `{ "token": "…", "token_type": "Bearer", "expires_at": "…", "staff": StaffProfile }` (بدون `recovery_codes`)

| خطأ | السبب |
| --- | --- |
| 401 `UNAUTHENTICATED` / `TOKEN_EXPIRED` | challenge_token غير صالح / انتهت الـ 300 ث |
| 403 | الحساب غير مسجّل MFA |
| 422 `details.code` | رمز خاطئ أو مستخدم مسبقاً (لا يُقبل نفس رمز TOTP مرتين) |
| 429 + `Retry-After` | قفل بعد محاولات فاشلة متكررة |

---

### 6.5 الموظف الحالي

`GET /admin/auth/me` · **المصادقة:** `Bearer <token>` ← `data` = **StaffProfile** مباشرة:

```json
{ "id": "uuid", "username": "jdoe", "full_name": "John Doe", "email": "j@x.io", "status": "active", "mfa_enrolled": true, "roles": ["support"], "permissions": ["customers.view", "…"] }
```

### 6.6 تسجيل الخروج

`POST /admin/auth/logout` · **المصادقة:** `Bearer <token>` ← `{ "logged_out": true }`. يحذف **التوكن الحالي فقط**؛ توكنات الأجهزة الأخرى تبقى صالحة.

### 6.7 تغيير كلمة المرور

`POST /admin/auth/password/change`

| الحقل | القواعد |
| --- | --- |
| `current_password` | مطلوب |
| `password` | مطلوب، 12–128، أحرف كبيرة وصغيرة + أرقام + رموز، ويختلف عن الحالية |
| `password_confirmation` | مطابق لـ `password` |

**200** ← `{ "password_changed": true, "reauthentication_required": true }`

> بعد النجاح تُحذف **كل** توكنات الموظف بما فيها التوكن الحالي. وجّه المستخدم لتسجيل الدخول من جديد.

أخطاء 422: `current_password` (غير صحيحة)، `password` (مطابقة للحالية أو ضعيفة).

---

## 7. هيكل اللوحة

### 7.1 قدرات المستخدم (بناء القائمة)

`GET /admin/dashboard/capabilities` · **الصلاحية:** أي موظف مصادَق

- يظهر القسم إن امتلك الموظف **أي** صلاحية من صلاحيات عرضه.
- يكون الإجراء `true` إن امتلك **كل** الصلاحيات التي يتطلبها.

```json
{
  "data": {
    "sections": [
      {
        "key": "customers",
        "label": "Customers",
        "module": "Identity",
        "actions": { "suspend": true, "reactivate": true, "reveal_phone": false }
      }
    ],
    "permissions": ["customers.reactivate", "customers.suspend", "customers.view"],
    "roles": ["support"]
  }
}
```

**خريطة الأقسام الكاملة:**

| `key` | يظهر عند | الإجراءات ← الصلاحيات المطلوبة |
| --- | --- | --- |
| `staff` | `staff.view` | `create`←staff.create · `update`←staff.update · `suspend` · `reactivate` · `assign_roles`←staff.roles.assign · `revoke_sessions`←staff.sessions.revoke · `reset_mfa`←staff.mfa.reset |
| `roles` | `roles.view` أو `permissions.view` | `create`/`update`/`delete`←roles.manage · `assign_permissions`←roles.manage + permissions.assign |
| `customers` | `customers.view` | `suspend` · `reactivate` · `reveal_phone`←customers.view + sensitive_data.reveal |
| `organizations` | `organizations.view` | `review` · `approve` · `reject` · `view_documents`←organizations.documents.view · `suspend`/`reactivate`←organizations.manage |
| `catalog` | `catalog.view` | `manage`←catalog.manage |
| `packages` | `packages.view` أو `subscriptions.view` | `manage_packages`←packages.manage · `activate_manually`←subscriptions.activate_manually |
| `discounts` | `discounts.view` | `create`←discounts.create |
| `promotions` | `promotions.view` | `activate`/`cancel`←promotions.activate_manually |
| `brokerage_terms` | `brokerage_terms.view` | `manage` · `publish` |
| `exchange_rates` | `exchange_rates.view` | `manage` |
| `settings` | `settings.view` | `manage` |
| `audit` | `audit.view` | `export`←audit.export |

> ملاحظة: قسم `organizations` يظهر بـ `organizations.view`، لكن طابور التوثيق يتطلب `organizations.review`. اعرض تبويب الطابور حسب `actions.review`.

### 7.2 عدّادات الصفحة الرئيسية

`GET /admin/dashboard/overview` · **الصلاحية:** أي موظف مصادَق

كل عدّاد يظهر **فقط** إن امتلك الموظف صلاحية قراءة بياناته؛ غياب المفتاح ≠ صفر. لا تعرض بطاقة لمفتاح غائب.

```json
{
  "data": {
    "metrics": {
      "staff_active": 12,
      "staff_suspended": 1,
      "roles_total": 7,
      "customers_active": 4210,
      "customers_suspended": 9,
      "organizations_verified": 85,
      "organizations_suspended": 2,
      "organization_verifications_pending": 6,
      "subscriptions_active": 70,
      "promotions_active": 4
    }
  }
}
```

| المفتاح | الصلاحية |
| --- | --- |
| `staff_active`, `staff_suspended` | `staff.view` |
| `roles_total` | `roles.view` |
| `customers_active`, `customers_suspended` | `customers.view` |
| `organizations_verified`, `organizations_suspended` | `organizations.view` |
| `organization_verifications_pending` | `organizations.review` |
| `subscriptions_active` | `subscriptions.view` |
| `promotions_active` | `promotions.view` |

---

## 8. حسابات الموظفين

**كائن Staff** (يُرجع في كل endpoints هذا القسم):

```json
{
  "id": "uuid",
  "username": "jdoe",
  "full_name": "John Doe",
  "email": "j@x.io",
  "status": "active",
  "mfa_enabled": true,
  "last_login_at": "2026-12-01T09:12:00+00:00",
  "created_at": "2026-11-20T10:00:00+00:00",
  "roles": [{ "id": "uuid", "name": "support" }],
  "permissions": ["customers.view", "…"]
}
```

### 8.1 قائمة الموظفين

`GET /admin/staff` · **الصلاحية:** `staff.view` · **ترقيم:** الشكل A · **الترتيب:** `username`

| Query | القواعد |
| --- | --- |
| `search` | ≤100؛ بحث جزئي في `username` و `full_name` |
| `status` | `active` \| `suspended` |
| `page`, `per_page` | per_page 1–100 (افتراضي 20) |

### 8.2 إنشاء موظف

`POST /admin/staff` · **الصلاحية:** `staff.create` · **201** ← `{ "staff": Staff }`

| الحقل | القواعد |
| --- | --- |
| `username` | مطلوب، 3–100، `^[a-zA-Z0-9_.-]+$`، فريد |
| `full_name` | مطلوب، ≤150 |
| `email` | اختياري/null، بريد صالح ≤254، فريد |
| `password` + `password_confirmation` | مطلوب، 12–128، كبير+صغير+أرقام+رموز |
| `roles`, `role_ids`, `permissions`, `status`, `auth_version`, `mfa_secret` | **ممنوعة** (422) |

> الموظف الجديد ينشأ `active` **بدون أدوار** وبدون MFA. عيّن الأدوار عبر §8.6؛ وسيُطلب منه تسجيل MFA عند أول دخول.

### 8.3 عرض موظف

`GET /admin/staff/{staff}` · **الصلاحية:** `staff.view` ← `{ "staff": Staff }`

### 8.4 تعديل موظف

`PATCH /admin/staff/{staff}` · **الصلاحية:** `staff.update` + قاعدة الهرمية

حقول اختيارية: `username`, `full_name`, `email` (بنفس قواعد الإنشاء). كلمة المرور والحالة والأدوار **ممنوعة** هنا.

### 8.5 إيقاف / إعادة تفعيل موظف

`POST /admin/staff/{staff}/suspend` · **الصلاحية:** `staff.suspend`
`POST /admin/staff/{staff}/reactivate` · **الصلاحية:** `staff.reactivate`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |

- العملية idempotent: إن كان بالحالة المطلوبة أصلاً تُعاد البيانات كما هي.
- ممنوعة على النفس (403). إيقاف آخر مدير ← 422 `details.staff`.
- الإيقاف يحذف كل توكنات الموظف؛ أي طلب تالٍ منه يُرفض بـ 401.

### 8.6 تعيين الأدوار

`PUT /admin/staff/{staff}/roles` · **الصلاحية:** `staff.roles.assign` · **يستبدل** الأدوار بالكامل

| الحقل | القواعد |
| --- | --- |
| `role_ids` | مطلوب (يُسمح بمصفوفة فارغة لسحب كل الأدوار)، ≤20، UUIDs مميزة لأدوار `staff` موجودة |
| `reason` | مطلوب، 3–1000 |

403 إن احتوى أي دور صلاحية لا تملكها، أو كان الهدف أنت. 422 `staff` لو سُحبت إدارة آخر مدير.

### 8.7 إنهاء جلسات موظف

`POST /admin/staff/{staff}/sessions/revoke` · **الصلاحية:** `staff.sessions.revoke` · **جسم:** `reason`

يحذف كل توكنات الموظف (access tokens و challenge_token المعلّق)؛ يجب عليه تسجيل الدخول من جديد على كل الأجهزة.

### 8.8 إعادة ضبط MFA

`POST /admin/staff/{staff}/mfa/reset` · **الصلاحية:** `staff.mfa.reset` · **جسم:** `reason`

يمسح السر ورموز الاسترداد ويحذف كل توكنات الموظف؛ عند الدخول التالي يعود `enrollment_required: true`.

---

## 9. الأدوار والصلاحيات

**كائن Role:**

```json
{
  "id": "uuid",
  "name": "content_reviewer",
  "guard_name": "staff",
  "is_built_in": false,
  "staff_count": 3,
  "permissions": [{ "id": "uuid", "name": "catalog.view", "module": "Catalog" }]
}
```

- `is_built_in = true` ← عطّل إعادة التسمية والحذف.
- `staff_count > 0` ← عطّل الحذف.

### 9.1 فهرس الصلاحيات

`GET /admin/permissions` · **الصلاحية:** `permissions.view` · بلا ترقيم

```json
{
  "data": {
    "items": [{ "id": "uuid", "name": "audit.export", "guard_name": "staff", "module": "Audit" }],
    "modules": { "AccessControl": ["uuid", "…"], "Audit": ["uuid"], "Catalog": ["…"] }
  }
}
```

`modules` يجمع معرّفات الصلاحيات حسب الوحدة، جاهز لمحرّر الدور.

### 9.2 قائمة الأدوار

`GET /admin/roles` · **الصلاحية:** `roles.view` · **ترقيم:** الشكل A (`page`, `per_page` ≤100) · الترتيب بالاسم

### 9.3 إنشاء دور

`POST /admin/roles` · **الصلاحية:** `roles.manage` (+ `permissions.assign` إن أرسلت `permission_ids`) · **201** ← `{ "role": Role }`

| الحقل | القواعد |
| --- | --- |
| `name` | مطلوب، 3–100، `^[a-z][a-z0-9_]*$`، فريد، ليس اسماً مدمجاً |
| `permission_ids` | اختياري، ≤100، UUIDs مميزة لصلاحيات `staff`؛ يجب أن تكون ضمن صلاحياتك |
| `guard_name`, `permissions` | ممنوعة |

### 9.4 عرض دور

`GET /admin/roles/{role}` · **الصلاحية:** `roles.view`

### 9.5 إعادة تسمية دور

`PATCH /admin/roles/{role}` · **الصلاحية:** `roles.manage` + الهرمية · **جسم:** `name` فقط (`permission_ids` **ممنوع** هنا)

422 `name` للأدوار المدمجة.

### 9.6 حذف دور

`DELETE /admin/roles/{role}` · **الصلاحية:** `roles.manage` + الهرمية · **جسم:** `reason` (3–1000) ← `{ "deleted": true }`

422 `role`: لديه موظفون، أو هو دور المدير المحمي. 422 `name`: دور مدمج.

### 9.7 تعيين صلاحيات دور

`PUT /admin/roles/{role}/permissions` · **الصلاحية:** `roles.manage` + `permissions.assign` · **يستبدل** القائمة بالكامل

| الحقل | القواعد |
| --- | --- |
| `permission_ids` | مطلوب (قد تكون فارغة)، ≤100، UUIDs مميزة |
| `reason` | مطلوب، 3–1000 |

403 إن أضفت صلاحية لا تملكها أو كان الدور من أدوارك.

---

## 10. العملاء

**كائن Customer** (الهاتف مُقنَّع دائماً):

```json
{
  "id": "uuid",
  "display_name": "Ahmad",
  "email": "a@x.io",
  "phone_masked": "+963*******45",
  "phone_verified": true,
  "preferred_language": "ar",
  "status": "active",
  "requested_account_types": ["owner"],
  "marketing_opt_in": false,
  "has_profile_image": true,
  "active_devices": 2,
  "created_at": "2026-11-28T12:00:00.000000Z"
}
```

كل استجابات هذا القسم ترسل `Cache-Control: no-store`.

### 10.1 قائمة العملاء

`GET /admin/customers` · **الصلاحية:** `customers.view` · **ترقيم:** الشكل A · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `search` | 2–100. بحث جزئي في الاسم والبريد. إن كان النص رقم هاتف صالحاً يُطابق الرقم **كاملاً فقط** (لا بحث بالبادئة) |
| `status` | `active` \| `suspended` \| `deletion_pending` |
| `page`, `per_page` | ≤100 (افتراضي 20) |

### 10.2 عرض عميل

`GET /admin/customers/{customer}` · **الصلاحية:** `customers.view` ← `{ "customer": Customer }`

### 10.3 إيقاف / إعادة تفعيل عميل

`POST /admin/customers/{customer}/suspend` · **الصلاحية:** `customers.suspend`
`POST /admin/customers/{customer}/reactivate` · **الصلاحية:** `customers.reactivate`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |
| `status` | ممنوع |

- الإيقاف يُلغي كل توكنات العميل وأجهزته فوراً.
- **409** إن لم تكن الحالة الحالية `active` (للإيقاف) أو `suspended` (لإعادة التفعيل).

### 10.4 كشف رقم الهاتف

`POST /admin/customers/{customer}/phone/reveal` · **الصلاحية:** `customers.view` **و** `sensitive_data.reveal`

| الحقل | القواعد |
| --- | --- |
| `purpose` | مطلوب، 3–500 (سبب الاطلاع، يُحفظ في سجل الوصول) |

**200** ← `{ "customer_id": "uuid", "phone": "+963933123445" }`

> كل كشف يُسجَّل في `sensitive-access-logs` وفي سجل الإجراءات. لا تُخزّن الرقم في حالة الواجهة لأطول من اللازم، ولا تكشفه تلقائياً.

---

## 11. المكاتب والتوثيق

**كائن StaffOrganization:**

```json
{
  "id": "uuid",
  "slug": "al-noor-real-estate",
  "owner_user_id": "uuid",
  "commercial_name": "Al Noor Real Estate",
  "address": "…",
  "contact_numbers": ["+963…"],
  "description": "…",
  "has_logo": true,
  "verification_status": "verified",
  "account_status": "active",
  "profile_version": 3,
  "verified_at": "2026-11-30T08:00:00.000000Z",
  "created_at": "2026-11-25T08:00:00.000000Z"
}
```

**كائن VerificationRequest:**

```json
{
  "id": "uuid",
  "organization_id": "uuid",
  "submission_version": 2,
  "profile_version": 3,
  "status": "pending",
  "document_versions": { "<document_uuid>": 1 },
  "submitted_at": "…",
  "decided_at": null
}
```

**كائن Document (بيانات وصفية فقط):**

```json
{ "id": "uuid", "document_type": "commercial_registration", "original_name": "cr.pdf", "mime_type": "application/pdf", "size_bytes": 182340, "version": 2, "is_current": true, "uploaded_at": "…" }
```

**كائن Decision:** `{ "decision": "rejected", "reason": "…", "reviewer_id": "uuid", "decided_at": "…" }` أو `null`.

### 11.1 قائمة المكاتب

`GET /admin/organizations` · **الصلاحية:** `organizations.view` · **ترقيم:** الشكل A · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `search` | 2–100، بحث جزئي في `commercial_name` |
| `verification_status` | `draft` \| `pending` \| `verified` \| `rejected` \| `changes_requested` |
| `account_status` | `active` \| `suspended` |
| `page`, `per_page` | ≤100 (افتراضي 20) |

### 11.2 صفحة المكتب

`GET /admin/organizations/{organization}` · **الصلاحية:** `organizations.view`

```json
{
  "data": {
    "organization": StaffOrganization,
    "capabilities": [{ "type": "real_estate_office", "status": "active" }],
    "documents": [Document],
    "verifications": [ VerificationRequest + { "decision": Decision|null } ]
  }
}
```

`verifications` مرتّبة من الأحدث (`submission_version` تنازلياً).

### 11.3 طابور التوثيق

`GET /admin/organizations/verifications` · **الصلاحية:** `organizations.review` · **ترقيم:** الشكل A · **الترتيب:** الأقدم تقديماً أولاً (FIFO)

| Query | القواعد |
| --- | --- |
| `status` | `pending` (افتراضي) \| `approved` \| `rejected` \| `changes_requested` |
| `page`, `per_page` | ≤100 (افتراضي 20) |

كل عنصر = VerificationRequest + `organization: { id, commercial_name }`.

### 11.4 شاشة مراجعة طلب

`GET /admin/organizations/verifications/{verification}` · **الصلاحية:** `organizations.review`

```json
{
  "data": {
    "verification": VerificationRequest + { "decision": Decision|null },
    "organization": StaffOrganization,
    "documents": [Document]
  }
}
```

`documents` هي **بالضبط** النسخ المقدَّمة مع هذا الطلب، لا النسخ الأحدث.

### 11.5 تنزيل مستند

`GET /admin/organizations/documents/{document}` · **الصلاحية:** `organizations.documents.view`

- يُرجع **الملف نفسه** (stream) وليس JSON، مع `Cache-Control: no-store` و `X-Content-Type-Options: nosniff`.
- كل تنزيل يُسجَّل في سجل الوصول الحساس وسجل الإجراءات.
- في الواجهة: اطلبه بـ `responseType: 'blob'` ثم اعرضه عبر `URL.createObjectURL`. لا تضع الرابط في `<img src>` مباشرة: الطلب يحتاج هيدر `Authorization` ولا يمكن إرساله من وسم `<img>`.

### 11.6 اتخاذ قرار التوثيق

`POST /admin/organizations/verifications/{verification}/decision` · **الصلاحية:** `organizations.review` + (`organizations.approve` للموافقة | `organizations.reject` للرفض/طلب تعديل)

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `approved` \| `rejected` \| `changes_requested` |
| `reason` | مطلوب إن لم يكن `approved`؛ 3–2000 |

**الأثر:**

| القرار | `verification_status` للمكتب | قدرة `real_estate_office` |
| --- | --- | --- |
| `approved` | `verified` (+`verified_at`) | `active` |
| `rejected` | `rejected` | `inactive` |
| `changes_requested` | `changes_requested` | `inactive` |

**200** ← `{ "verification": {…} }` (سجل الطلب الخام بعد التحديث).

| خطأ | السبب |
| --- | --- |
| 403 | لا تملك approve/reject المناسبة |
| 409 | الطلب ليس `pending`، أو عدّل المكتب ملفه بعد التقديم (`profile_version` تغيّر) |

### 11.7 إيقاف / إعادة تفعيل مكتب

`POST /admin/organizations/{organization}/suspend` · `POST /admin/organizations/{organization}/reactivate` · **الصلاحية:** `organizations.manage`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |
| `account_status` | ممنوع |

**200** ← `{ "organization": StaffOrganization }` · **409** إن لم تكن الحالة الحالية مناسبة.

> المكتب الموقوف يختفي من الصفحات العامة والترويج ولا يستطيع تعديل ملفه، وحالة توثيقه تبقى كما هي.

---

## 12. الكتالوج والجغرافيا

`{resource}` أحد:

| `resource` | الجدول | الحقول الخاصة |
| --- | --- | --- |
| `regions` | catalog_regions | `parent_id`, `name_ar`, `name_en`, `kind` |
| `neighborhoods` | catalog_neighborhoods | `region_id`, `name_ar`, `name_en` |
| `property-types` | catalog_property_types | `name_ar`, `name_en`, `description`, `icon_key` |
| `property-purposes` | catalog_property_purposes | `name_ar`, `name_en` |
| `attributes` | catalog_attribute_definitions | `label_ar`, `label_en`, `value_type`, `unit`, `numeric_min/max`, `text_min/max_length` |
| `attribute-options` | catalog_attribute_options | `attribute_definition_id`, `label_ar`, `label_en` |

أي قيمة أخرى ← 404. الاستجابات تُرجع **السجل الخام** (كل أعمدة الجدول + `created_at`, `updated_at`).

### 12.1 القائمة

`GET /admin/catalog/{resource}` · **الصلاحية:** `catalog.view` · **ترقيم:** الشكل D (50/صفحة) · الترتيب `display_order` · تشمل غير النشط.

> ⚠️ `attributes` — انظر [ملحق ج](#ملحق-ج-ملاحظات-وقيود-معروفة).

### 12.2 الإنشاء

`POST /admin/catalog/{resource}` · **الصلاحية:** `catalog.manage` · **201** ← `{ "item": {…} }`

**حقول مشتركة:**

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، ≤80، `^[a-z0-9][a-z0-9_-]*$`، فريد في الجدول |
| `display_order` | اختياري، 0–10000 (لا ترسله لـ `attributes`) |
| `is_active` | اختياري، boolean (افتراضي true) |

**حقول حسب المورد:**

| المورد | الحقل | القواعد |
| --- | --- | --- |
| regions | `parent_id` | اختياري/null، UUID لمنطقة موجودة |
| | `name_ar`, `name_en` | مطلوب، ≤160 |
| | `kind` | مطلوب: `region` \| `city` \| `district` |
| neighborhoods | `region_id` | مطلوب، UUID موجود |
| | `name_ar`, `name_en` | مطلوب، ≤160، فريد داخل نفس `region_id` |
| property-types | `name_ar`, `name_en` | مطلوب، ≤160 |
| | `description` | اختياري، ≤3000 |
| | `icon_key` | اختياري، ≤120 |
| property-purposes | `name_ar`, `name_en` | مطلوب، ≤160 |
| attributes | `label_ar`, `label_en` | مطلوب، ≤160 |
| | `value_type` | مطلوب: `numeric` \| `text` \| `select` \| `boolean` |
| | `unit`, `numeric_min`, `numeric_max` (≥min) | **فقط** مع `numeric` |
| | `text_min_length`, `text_max_length` (≥min، ≤10000) | **فقط** مع `text` |
| attribute-options | `attribute_definition_id` | مطلوب، يجب أن تكون خاصية من نوع `select` |
| | `label_ar`, `label_en` | مطلوب، ≤160 |

إرسال حقل تحقق لا يناسب `value_type` ← 422 `value_type`.

### 12.3 التعديل

`PATCH /admin/catalog/{resource}/{id}` · **الصلاحية:** `catalog.manage` ← `{ "item": {…} }`

نفس القواعد لكن كل الحقول اختيارية. **لا يمكن تغيير `value_type` لخاصية مربوطة بنوع عقار** (422). لا يوجد حذف؛ استخدم `is_active: false`.

### 12.4 ربط خاصية بنوع عقار

`PUT /admin/catalog/property-types/{propertyType}/attributes` · **الصلاحية:** `catalog.manage` · إنشاء أو تحديث الربط (upsert)

| الحقل | القواعد |
| --- | --- |
| `attribute_definition_id` | مطلوب، UUID موجود |
| `is_required` | مطلوب، boolean |
| `is_filterable` | مطلوب، boolean |
| `display_order` | مطلوب، 0–10000 |
| `validation_overrides` | اختياري. `numeric`: `numeric_min`, `numeric_max` · `text`: `text_min_length`, `text_max_length` · غيرها: لا شيء |

**200** ← مخطط النموذج المحدَّث (الخصائص **النشطة** فقط):

```json
{ "data": { "property_type": {…}, "attributes": [ { …attribute, "options": [ … ], "pivot": { … } } ] } }
```

---

## 13. الباقات

الباقة = هوية ثابتة (`code`, الاسم, الترتيب, التفعيل). الشروط التجارية في **نسخ**: `draft` ← `published` ← `retired`. نشر نسخة يحوّل المنشورة السابقة إلى `retired`؛ والاشتراكات القائمة تحتفظ بلقطة شروطها.

**كائن Package:** `{ id, code, name_ar, name_en, is_active, display_order, versions: [PackageVersion] }`

**كائن PackageVersion:**

```json
{
  "id": "uuid", "package_id": "uuid", "version_number": 2,
  "name_ar": "…", "name_en": "Gold",
  "description_ar": null, "description_en": null,
  "price_amount": "150.0000", "price_currency": "USD",
  "duration_days": 30, "listing_limit": 50,
  "featured_credit": 5, "social_publication_quota": 2,
  "includes_verified_badge": true, "includes_search_priority": false,
  "trial_available": true,
  "status": "published", "published_at": "…"
}
```

### 13.1 القائمة

`GET /admin/packages` · **الصلاحية:** `packages.view` · **ترقيم:** الشكل C (25) · مع كل النسخ (الأحدث أولاً)

### 13.2 إنشاء باقة

`POST /admin/packages` · **الصلاحية:** `packages.manage` · **201** ← `{ "package": Package }`

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، 2–64، `^[a-z0-9_]+$`، فريد (422 `code` عند التكرار) |
| `name_ar`, `name_en` | مطلوب، 2–255 |
| `is_active` | اختياري |
| `display_order` | اختياري، 0–65535 |

### 13.3 تعديل باقة / إيقافها

`PATCH /admin/packages/{package}` · **الصلاحية:** `packages.manage`

حقول اختيارية: `name_ar`, `name_en`, `is_active`, `display_order`. **`code` ممنوع.** `is_active: false` يمنع الاشتراكات الجديدة فقط دون المساس بالقائمة.

### 13.4 إنشاء نسخة (مسودة)

`POST /admin/packages/{package}/versions` · **الصلاحية:** `packages.manage` · **201** ← `{ "package_version": PackageVersion }`

| الحقل | القواعد |
| --- | --- |
| `name_ar`, `name_en` | مطلوب، 2–255 |
| `description_ar`, `description_en` | اختياري/null، ≤2000 |
| `price_amount` | مطلوب، حتى 4 خانات عشرية، ≥0 |
| `price_currency` | مطلوب، `^[A-Z]{3}$` |
| `duration_days` | مطلوب، 1–3650 |
| `listing_limit` | مطلوب، 0–100000 |
| `featured_credit`, `social_publication_quota` | اختياري، 0–100000 |
| `includes_verified_badge`, `includes_search_priority`, `trial_available` | اختياري، boolean |
| `package_id`, `version_number`, `status`, `published_at`, `created_by` | ممنوعة |

422 `version_number` عند تزامن — أعد المحاولة.

### 13.5 تعديل مسودة

`PATCH /admin/packages/versions/{version}` · **الصلاحية:** `packages.manage` · نفس الحقول اختيارياً · **409** إن لم تكن `draft`.

### 13.6 نشر نسخة

`POST /admin/packages/versions/{version}/publish` · **الصلاحية:** `packages.manage` · بلا جسم · **409** إن لم تكن `draft`.

---

## 14. الاشتراكات

**كائن Subscription:**

```json
{
  "id": "uuid", "organization_id": "uuid", "package_version_id": "uuid",
  "origin": "manual", "status": "active", "grants_entitlement": true,
  "starts_at": "…", "ends_at": "…", "activated_at": "…", "expired_at": null,
  "package": { "name_ar": "…", "name_en": "Gold", "version_number": 2 },
  "counters": {
    "listing_limit": 50,
    "featured_credit": { "total": 5, "used": 1, "remaining": 4 },
    "social_publication_quota": { "total": 2, "used": 0, "remaining": 2 }
  },
  "features": { "verified_badge": true, "search_priority": false }
}
```

### 14.1 القائمة

`GET /admin/subscriptions` · **الصلاحية:** `subscriptions.view` · **ترقيم:** الشكل C (25) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `organization_id` | UUID |
| `status` | `scheduled` \| `active` \| `expired` \| `cancelled` |

### 14.2 التفعيل اليدوي

`POST /admin/subscriptions/manual-activation` · **الصلاحية:** `subscriptions.activate_manually` · **201** ← `{ "subscription": Subscription }`

| الحقل | القواعد |
| --- | --- |
| `organization_id` | مطلوب، UUID موجود (404 إن لم يوجد) |
| `package_version_id` | مطلوب، UUID موجود |
| `duration_days` | مطلوب، 1–3650 |
| `reason` | مطلوب، 3–1000 |
| `status`, `listing_limit`, `featured_credit`, `package_snapshot` | ممنوعة |

يبدأ فوراً بحالة `active` و `origin: manual`.

| خطأ | السبب |
| --- | --- |
| 422 `PACKAGE_VERSION_NOT_PUBLISHED` | النسخة ليست منشورة |
| 409 `ACTIVE_SUBSCRIPTION_EXISTS` | للمكتب اشتراك مجدول أو نشط |

---

## 15. الخصومات الخاصة

عرض خصم موجَّه لمكتب واحد على نسخة باقة محددة؛ لا يراه إلا ذلك المكتب.

**كائن SpecialDiscount:**

```json
{
  "id": "uuid", "organization_id": "uuid", "package_version_id": "uuid",
  "discount_type": "percentage", "percentage": "20.00",
  "amount": null, "amount_currency": null,
  "max_uses": 1, "used_count": 0,
  "valid_from": "…", "valid_until": "…", "revoked_at": null,
  "is_redeemable": true, "note": "Launch offer"
}
```

### 15.1 القائمة

`GET /admin/discounts` · **الصلاحية:** `discounts.view` · **ترقيم:** الشكل C (25) · فلتر `organization_id` (UUID)

### 15.2 إنشاء خصم

`POST /admin/discounts` · **الصلاحية:** `discounts.create` · **201** ← `{ "special_discount": SpecialDiscount }`

| الحقل | القواعد |
| --- | --- |
| `organization_id` | مطلوب، مكتب موجود (404 خلاف ذلك) |
| `package_version_id` | مطلوب، UUID |
| `discount_type` | مطلوب: `percentage` \| `fixed_amount` |
| `percentage` | مطلوب ومسموح فقط مع `percentage`؛ >0 و ≤100، حتى خانتين |
| `amount` | مطلوب ومسموح فقط مع `fixed_amount`؛ >0، حتى 4 خانات |
| `amount_currency` | مطلوب ومسموح فقط مع `fixed_amount`؛ `^[A-Z]{3}$` |
| `max_uses` | اختياري، 1–1000 |
| `valid_from` | مطلوب، تاريخ |
| `valid_until` | مطلوب، بعد `valid_from` |
| `note` | اختياري، ≤1000 |

### 15.3 إلغاء خصم

`POST /admin/discounts/{discount}/revoke` · **الصلاحية:** `discounts.create` · بلا جسم · idempotent ← `{ "special_discount": … }`

---

## 16. الترويج اليدوي

ترويج مكتب في الصفحة الرئيسية أو نتائج البحث لمدة محددة.

**كائن Promotion:**

```json
{
  "id": "uuid", "target_type": "organization", "target_id": "uuid",
  "placement": "home", "source": "manual", "status": "active",
  "reason": "…", "starts_at": "…", "ends_at": "…", "created_by": "uuid",
  "cancelled_at": null, "cancelled_by": null, "cancellation_reason": null,
  "created_at": "…"
}
```

`status` محسوبة: `scheduled` (لم يبدأ) · `active` · `ended` · `cancelled`.

### 16.1 القائمة

`GET /admin/promotions` · **الصلاحية:** `promotions.view` · **ترقيم:** الشكل A · الأحدث بدءاً

| Query | القواعد |
| --- | --- |
| `target_id` | UUID |
| `placement` | `home` \| `search` |
| `status` | `scheduled` \| `active` \| `ended` \| `cancelled` |
| `page`, `per_page` | ≤100 (افتراضي 20) |

### 16.2 تفعيل ترويج

`POST /admin/promotions` · **الصلاحية:** `promotions.activate_manually` · **201** ← `{ "promotion": Promotion }`

| الحقل | القواعد |
| --- | --- |
| `target_type` | مطلوب: `organization` |
| `target_id` | مطلوب، UUID |
| `placement` | مطلوب: `home` \| `search` |
| `starts_at` | اختياري، اليوم أو بعده (افتراضي: الآن) |
| `duration_days` | مطلوب، 1–365 |
| `reason` | مطلوب، 3–1000 |
| `source`, `ends_at` | ممنوعة (`ends_at` = `starts_at + duration_days`) |

| خطأ 422 | السبب |
| --- | --- |
| `target_id` | المكتب غير موجود أو غير موثّق أو موقوف |
| `starts_at` | يوجد ترويج متداخل لنفس المكتب في نفس الموضع |

### 16.3 إلغاء ترويج

`POST /admin/promotions/{promotion}/cancel` · **الصلاحية:** `promotions.activate_manually`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |

**409** إن لم تكن الحالة `scheduled` أو `active`.

---

## 17. شروط الوساطة

نسخ مرقّمة بلغتين. دورة الحياة: `draft` ← `published` ← `retired`. نسخة منشورة واحدة في أي وقت؛ النشر يُقاعد السابقة، ويُطلب من المالكين قبول النسخة الجديدة.

**كائن TermsVersion:**

```json
{
  "id": "uuid", "version_number": 3,
  "title_ar": "…", "title_en": "…", "body_ar": "…", "body_en": "…",
  "status": "draft", "body_hash": "sha256…",
  "published_at": null, "retired_at": null,
  "consents_count": 0
}
```

### 17.1 القائمة

`GET /admin/brokerage-terms` · **الصلاحية:** `brokerage_terms.view` · **ترقيم:** الشكل C (25) · الأحدث رقماً أولاً

### 17.2 إنشاء مسودة

`POST /admin/brokerage-terms` · **الصلاحية:** `brokerage_terms.manage` · **201** ← `{ "terms_version": TermsVersion }`

| الحقل | القواعد |
| --- | --- |
| `title_ar`, `title_en` | مطلوب، 3–255 |
| `body_ar`, `body_en` | مطلوب، ≥20 حرفاً |
| `version_number`, `status`, `body_hash`, `published_at`, `retired_at`, `created_by`, `published_by` | ممنوعة |

### 17.3 عرض نسخة

`GET /admin/brokerage-terms/{version}` · **الصلاحية:** `brokerage_terms.view`

### 17.4 تعديل مسودة

`PATCH /admin/brokerage-terms/{version}` · **الصلاحية:** `brokerage_terms.manage` · نفس الحقول اختيارياً · **409 `TERMS_VERSION_IMMUTABLE`** لغير المسودة.

### 17.5 حذف مسودة

`DELETE /admin/brokerage-terms/{version}` · **الصلاحية:** `brokerage_terms.manage` ← `{ "deleted": true }`
409 `TERMS_VERSION_NOT_DRAFT` أو `TERMS_VERSION_HAS_CONSENT`.

### 17.6 نشر

`POST /admin/brokerage-terms/{version}/publish` · **الصلاحية:** `brokerage_terms.publish` · 409 `TERMS_VERSION_NOT_DRAFT`.

### 17.7 سجل الموافقات

`GET /admin/brokerage-terms/{version}/consents` · **الصلاحية:** `brokerage_terms.view` · **ترقيم:** الشكل D (50) · الأحدث أولاً

كل عنصر:

```json
{
  "id": "uuid", "terms_version_id": "uuid", "version_number": 3,
  "accepted_body_hash": "sha256…", "accepted_at": "…",
  "user_id": "uuid", "accepted_ip": "203.0.113.5", "accepted_user_agent": "Dart/3.5 …"
}
```

---

## 18. الإعدادات

### 18.1 إعدادات المصادقة — عرض

`GET /admin/settings/authentication` · **الصلاحية:** `settings.view` · `data` = كائن الإعدادات مباشرة

```json
{
  "data": {
    "otp_length": 6,
    "otp_expiration_seconds": 300,
    "otp_resend_cooldown_seconds": 60,
    "otp_attempt_limit": 5,
    "otp_hourly_limit": 3,
    "otp_daily_limit": 10,
    "otp_lockout_seconds": 900,
    "otp_ip_hourly_limit": 30,
    "otp_device_hourly_limit": 10,
    "staff_login_attempt_limit": 5,
    "staff_login_lockout_seconds": 900,
    "staff_session_inactivity_seconds": 1800,
    "supported_languages": ["ar", "en"]
  }
}
```

### 18.2 إعدادات المصادقة — تعديل

`PATCH /admin/settings/authentication` · **الصلاحية:** `settings.manage` · أرسل **أي مجموعة جزئية**؛ يُرجع الإعدادات الكاملة الفعّالة.

| الحقل | المسموح |
| --- | --- |
| `otp_length` | 6 فقط |
| `otp_expiration_seconds` | 60–600 |
| `otp_resend_cooldown_seconds` | 60–900 |
| `otp_attempt_limit` | 1–10 |
| `otp_hourly_limit` | 1–10 |
| `otp_daily_limit` | 1–30، و ≥ `otp_hourly_limit` |
| `otp_lockout_seconds` | 900–86400 |
| `otp_ip_hourly_limit` | 1–1000 |
| `otp_device_hourly_limit` | 1–100 |
| `staff_login_attempt_limit` | 1–10 |
| `staff_login_lockout_seconds` | 900–86400 |
| `staff_session_inactivity_seconds` | 300–3600 |
| `supported_languages` | مصفوفة تحتوي `ar` و `en` مرة واحدة لكل منهما |

أي حقل غير معروف ← 422 `settings`. التفاصيل في [AUTHENTICATION_SETTINGS.md](AUTHENTICATION_SETTINGS.md).

### 18.3 أسعار الصرف — القائمة

`GET /admin/settings/exchange-rates` · **الصلاحية:** `exchange_rates.view` · **ترقيم:** الشكل D (50) · الأحدث سرياناً أولاً

| Query | القواعد |
| --- | --- |
| `base_currency` | 3 أحرف (تُحوَّل لأحرف كبيرة) |
| `quote_currency` | 3 أحرف |

عنصر: `{ id, base_currency, quote_currency, rate: "3.6725000000", effective_at, created_by, reason, created_at, updated_at }`

### 18.4 أسعار الصرف — إضافة سعر

`POST /admin/settings/exchange-rates` · **الصلاحية:** `exchange_rates.manage` · **201** ← `{ "exchange_rate": {…} }`

| الحقل | القواعد |
| --- | --- |
| `base_currency` | مطلوب، 3 أحرف لاتينية |
| `quote_currency` | مطلوب، 3 أحرف، مختلفة عن الأساس |
| `rate` | مطلوب، 1–10 خانات عشرية، >0 |
| `effective_at` | مطلوب، تاريخ/وقت |
| `reason` | مطلوب، 3–1000 |

> السجلات **إضافية فقط** (لا تعديل ولا حذف). لتصحيح سعر، أضف سعراً جديداً بتاريخ سريان لاحق. تكرار نفس (الزوج + `effective_at`) مرفوض بقيد فريد في قاعدة البيانات.

---

## 19. سجلات التدقيق

سجلات **للقراءة فقط**؛ لا يوجد أي endpoint للتعديل أو الحذف. كل المسارات هنا تتطلب `audit.view`.

### 19.1 سجل الإجراءات

`GET /admin/audit-logs` · **ترقيم:** الشكل B (افتراضي 25) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `event_type` | ≤120، تطابق تام (انظر [ملحق ب](#ملحق-ب-أنواع-أحداث-التدقيق)) |
| `actor_id` | UUID |
| `target_type` | ≤120، تطابق تام |
| `target_id` | UUID |
| `from`, `to` | `YYYY-MM-DD`؛ `to` ≥ `from`، و `to` شامل لليوم كاملاً |
| `page`, `per_page` | 1–100 |

عنصر:

```json
{
  "id": "uuid",
  "event_type": "customer.suspended",
  "actor_type": "staff_user",
  "actor_id": "uuid",
  "target_type": "customer",
  "target_id": "uuid",
  "request_id": "uuid",
  "occurred_at": "2026-12-01T10:15:30.123456Z",
  "metadata": { "reason": "…" },
  "before_values": { "status": "active" },
  "after_values": { "status": "suspended" }
}
```

`metadata` و `before_values` و `after_values` دائماً كائنات (قد تكون `{}`)، ومنقّاة من أي أسرار.

### 19.2 سجل الوصول الحساس

`GET /admin/sensitive-access-logs` · **ترقيم:** الشكل B · `Cache-Control: no-store`

| Query | القواعد |
| --- | --- |
| `actor_id`, `target_id` | UUID |
| `target_type`, `field` | ≤120، تطابق تام |
| `from`, `to`, `page`, `per_page` | كما سبق |

عنصر: `{ id, actor_type, actor_id, target_type, target_id, field, purpose, request_id, occurred_at }`

أمثلة: كشف هاتف ← `target_type: "customer"`, `field: "phone"` · تنزيل مستند ← `target_type: "organization_document"`, `field: "file"`.

### 19.3 التصدير CSV

`GET /admin/audit-logs/export` · `GET /admin/sensitive-access-logs/export` · **الصلاحية:** `audit.view` + `audit.export`

- نفس فلاتر الشاشة المقابلة (يُتجاهل `page` و `per_page`).
- يعيد ملف `text/csv; charset=UTF-8` مع BOM (يفتح العربية سليمة في Excel).
- الحد الأقصى **10,000 صف**؛ ضيّق الفلاتر لتصدير أكثر.
- كل تصدير يُسجَّل كحدث `audit.exported`.
- اسم الملف: `audit-logs-YYYYMMDD-HHMMSS.csv` / `sensitive-access-logs-…csv`.

| هيدر الاستجابة | المعنى |
| --- | --- |
| `Content-Disposition` | اسم الملف |
| `X-Export-Row-Count` | عدد الصفوف المصدَّرة |
| `X-Export-Truncated` | `true` إن تجاوزت النتائج 10,000 |

**أعمدة سجل الإجراءات:** `occurred_at, event_type, actor_type, actor_id, target_type, target_id, request_id, metadata, before_values, after_values`
**أعمدة سجل الوصول:** `occurred_at, actor_type, actor_id, target_type, target_id, field, purpose, request_id`

```javascript
const res = await api.get('/audit-logs/export', { params: filters, responseType: 'blob' });
const url = URL.createObjectURL(res.data);
const a = Object.assign(document.createElement('a'), { href: url, download: `audit-logs-${Date.now()}.csv` });
a.click();
URL.revokeObjectURL(url);
```

---

## ملحق أ: القيم المعدودة (Enums)

| الحقل | القيم |
| --- | --- |
| Staff `status` | `active`, `suspended` |
| Customer `status` | `active`, `suspended`, `deletion_pending` |
| Organization `verification_status` | `draft`, `pending`, `verified`, `rejected`, `changes_requested` |
| Organization `account_status` | `active`, `suspended` |
| VerificationRequest `status` | `pending`, `approved`, `rejected`, `changes_requested` |
| Region `kind` | `region`, `city`, `district` |
| Attribute `value_type` | `numeric`, `text`, `select`, `boolean` |
| PackageVersion `status` | `draft`, `published`, `retired` |
| Subscription `status` | `scheduled`, `active`, `expired`, `cancelled` |
| Subscription `origin` | `trial`, `manual` |
| Discount `discount_type` | `percentage`, `fixed_amount` |
| Promotion `placement` | `home`, `search` |
| Promotion `status` | `scheduled`, `active`, `ended`, `cancelled` |
| Promotion `target_type` | `organization` |
| TermsVersion `status` | `draft`, `published`, `retired` |

## ملحق ب: أنواع أحداث التدقيق

مفيدة لقائمة فلتر `event_type`:

| المجال | الأحداث |
| --- | --- |
| دخول الموظفين | `staff.login_succeeded`, `staff.login_failed`, `staff.login_rate_limited`, `staff.logout`, `staff.mfa_enrollment_started`, `staff.mfa_verification_succeeded`, `staff.mfa_verification_failed`, `staff.password_changed` |
| إدارة الموظفين | `staff.created`, `staff.updated`, `staff.suspended`, `staff.reactivated`, `staff.roles_assigned`, `staff.sessions_revoked`, `staff.mfa_reset`, `staff.bootstrap_created` |
| الأدوار | `role.created`, `role.updated`, `role.deleted`, `role.permissions_changed` |
| العملاء | `customer.account_created`, `customer.login_success`, `customer.profile_updated`, `customer.phone_changed`, `customer.deletion_requested`, `customer.session_revoked`, `customer.suspended`, `customer.reactivated`, `customer.phone_revealed` |
| OTP | `otp.rate_limit_exceeded`, `otp.verification_locked`, `otp.delivery_unavailable` |
| المكاتب | `organization.registered`, `organization.profile_updated`, `organization.verification_submitted`, `organization.verification_decided`, `organization.document_accessed`, `organization.suspended`, `organization.reactivated` |
| الكتالوج | `catalog.created`, `catalog.updated`, `catalog.attribute_mapping_changed` |
| الباقات والاشتراكات | `subscription_package.created`, `subscription_package.updated`, `subscription_package_version.drafted`, `subscription_package_version.updated`, `subscription_package_version.published`, `subscription.trial_claimed`, `subscription.activated_manually` |
| الخصومات والترويج | `special_discount.created`, `special_discount.revoked`, `promotion.activated_manually`, `promotion.cancelled` |
| شروط الوساطة | `brokerage_terms.drafted`, `brokerage_terms.updated`, `brokerage_terms.published`, `brokerage_terms.draft_deleted`, `brokerage_terms.accepted` |
| الإعدادات | `settings.authentication.updated`, `exchange_rate.created` |
| التدقيق | `audit.exported` |

## ملحق ج: ملاحظات وقيود معروفة

هذه نقاط ظهرت أثناء قراءة الكود؛ يجب أن تعرفها الواجهة، وبعضها يحتاج إصلاحاً في الـ backend:

1. **`GET /admin/catalog/attributes` يفشل غالباً بـ 500.** المتحكم يرتّب بـ `display_order`، لكن جدول `catalog_attribute_definitions` لا يحوي هذا العمود. للسبب نفسه، إرسال `display_order` عند إنشاء أو تعديل خاصية يفشل. (إصلاح backend مطلوب.)
2. **هيدرات غير مكشوفة عبر CORS:** `exposed_headers` يحوي `X-Request-ID` فقط. لذلك لا تستطيع الواجهة (من أصل مختلف) قراءة `Retry-After` و `Content-Disposition` و `X-Export-Row-Count` و `X-Export-Truncated`. حالياً: ولّد اسم الملف في الواجهة، واعرض رسالة قفل عامة عند 429. يمكن إضافتها لـ `config/cors.php` لاحقاً.
3. **أشكال ترقيم غير موحّدة** (§4). القوائم ذات الشكلين C و D لها حجم صفحة ثابت ولا تدعم `per_page`، كما أن الكتالوج وأسعار الصرف وشروط الوساطة لا تقبل فلاتر بحث.
4. **409 بدون كود تجاري** في أغلب تعارضات الحالة (`HTTP_ERROR`). اعتمد على رقم الحالة.
5. **مخرجات خام:** الكتالوج وأسعار الصرف وقرار التوثيق تُرجع السجل كما هو من قاعدة البيانات، وليس عبر Resource ثابت. لا تبنِ على حقول غير موثقة أعلاه.
6. **لا توجد بعد** مسارات لوحة للعقارات (Listings)، والإشراف (Moderation)، وطلبات العقار، والتحليلات، والمحتوى، والإشعارات. هذه الوحدات قيد التطوير ولا تملك مسارات `admin` حالياً.

## ملحق د: جدول مرجعي سريع

| # | Method | Path (بعد `/api/v1/admin`) | الصلاحية |
| --- | --- | --- | --- |
| 1 | POST | `/auth/login` | — |
| 2 | POST | `/auth/mfa/enroll` | challenge_token |
| 3 | POST | `/auth/mfa/confirm` | challenge_token |
| 4 | POST | `/auth/mfa/verify` | challenge_token |
| 5 | GET | `/auth/me` | مصادَق |
| 6 | POST | `/auth/logout` | مصادَق |
| 7 | POST | `/auth/password/change` | مصادَق |
| 8 | GET | `/dashboard/capabilities` | مصادَق |
| 9 | GET | `/dashboard/overview` | مصادَق (عدّادات حسب الصلاحية) |
| 10 | GET | `/staff` | `staff.view` |
| 11 | POST | `/staff` | `staff.create` |
| 12 | GET | `/staff/{id}` | `staff.view` |
| 13 | PATCH | `/staff/{id}` | `staff.update` |
| 14 | POST | `/staff/{id}/suspend` | `staff.suspend` |
| 15 | POST | `/staff/{id}/reactivate` | `staff.reactivate` |
| 16 | PUT | `/staff/{id}/roles` | `staff.roles.assign` |
| 17 | POST | `/staff/{id}/sessions/revoke` | `staff.sessions.revoke` |
| 18 | POST | `/staff/{id}/mfa/reset` | `staff.mfa.reset` |
| 19 | GET | `/roles` | `roles.view` |
| 20 | POST | `/roles` | `roles.manage` (+`permissions.assign`) |
| 21 | GET | `/roles/{id}` | `roles.view` |
| 22 | PATCH | `/roles/{id}` | `roles.manage` |
| 23 | DELETE | `/roles/{id}` | `roles.manage` |
| 24 | PUT | `/roles/{id}/permissions` | `roles.manage` + `permissions.assign` |
| 25 | GET | `/permissions` | `permissions.view` |
| 26 | GET | `/customers` | `customers.view` |
| 27 | GET | `/customers/{id}` | `customers.view` |
| 28 | POST | `/customers/{id}/suspend` | `customers.suspend` |
| 29 | POST | `/customers/{id}/reactivate` | `customers.reactivate` |
| 30 | POST | `/customers/{id}/phone/reveal` | `customers.view` + `sensitive_data.reveal` |
| 31 | GET | `/organizations` | `organizations.view` |
| 32 | GET | `/organizations/{id}` | `organizations.view` |
| 33 | POST | `/organizations/{id}/suspend` | `organizations.manage` |
| 34 | POST | `/organizations/{id}/reactivate` | `organizations.manage` |
| 35 | GET | `/organizations/verifications` | `organizations.review` |
| 36 | GET | `/organizations/verifications/{id}` | `organizations.review` |
| 37 | POST | `/organizations/verifications/{id}/decision` | `organizations.review` + approve/reject |
| 38 | GET | `/organizations/documents/{id}` | `organizations.documents.view` |
| 39 | GET | `/catalog/{resource}` | `catalog.view` |
| 40 | POST | `/catalog/{resource}` | `catalog.manage` |
| 41 | PATCH | `/catalog/{resource}/{id}` | `catalog.manage` |
| 42 | PUT | `/catalog/property-types/{id}/attributes` | `catalog.manage` |
| 43 | GET | `/packages` | `packages.view` |
| 44 | POST | `/packages` | `packages.manage` |
| 45 | PATCH | `/packages/{id}` | `packages.manage` |
| 46 | POST | `/packages/{id}/versions` | `packages.manage` |
| 47 | PATCH | `/packages/versions/{id}` | `packages.manage` |
| 48 | POST | `/packages/versions/{id}/publish` | `packages.manage` |
| 49 | GET | `/subscriptions` | `subscriptions.view` |
| 50 | POST | `/subscriptions/manual-activation` | `subscriptions.activate_manually` |
| 51 | GET | `/discounts` | `discounts.view` |
| 52 | POST | `/discounts` | `discounts.create` |
| 53 | POST | `/discounts/{id}/revoke` | `discounts.create` |
| 54 | GET | `/promotions` | `promotions.view` |
| 55 | POST | `/promotions` | `promotions.activate_manually` |
| 56 | POST | `/promotions/{id}/cancel` | `promotions.activate_manually` |
| 57 | GET | `/brokerage-terms` | `brokerage_terms.view` |
| 58 | POST | `/brokerage-terms` | `brokerage_terms.manage` |
| 59 | GET | `/brokerage-terms/{id}` | `brokerage_terms.view` |
| 60 | PATCH | `/brokerage-terms/{id}` | `brokerage_terms.manage` |
| 61 | DELETE | `/brokerage-terms/{id}` | `brokerage_terms.manage` |
| 62 | POST | `/brokerage-terms/{id}/publish` | `brokerage_terms.publish` |
| 63 | GET | `/brokerage-terms/{id}/consents` | `brokerage_terms.view` |
| 64 | GET | `/settings/authentication` | `settings.view` |
| 65 | PATCH | `/settings/authentication` | `settings.manage` |
| 66 | GET | `/settings/exchange-rates` | `exchange_rates.view` |
| 67 | POST | `/settings/exchange-rates` | `exchange_rates.manage` |
| 68 | GET | `/audit-logs` | `audit.view` |
| 69 | GET | `/audit-logs/export` | `audit.view` + `audit.export` |
| 70 | GET | `/sensitive-access-logs` | `audit.view` |
| 71 | GET | `/sensitive-access-logs/export` | `audit.view` + `audit.export` |

---

**مراجع ذات صلة:** [API_CONVENTIONS.md](API_CONVENTIONS.md) · [PERMISSION_MATRIX.md](PERMISSION_MATRIX.md) · [AUTHENTICATION_SETTINGS.md](AUTHENTICATION_SETTINGS.md) · [ORGANIZATION_VERIFICATION_FLOW.md](ORGANIZATION_VERIFICATION_FLOW.md) · [STATE_TRANSITIONS.md](STATE_TRANSITIONS.md) · Postman: `INSIDE.postman_collection.json`
