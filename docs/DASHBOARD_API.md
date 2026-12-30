# INSIDE — مرجع واجهات لوحة تحكم الموظفين (Dashboard API)

> **الإصدار:** `v1` · **البادئة:** `/api/v1/admin` · **آخر تحديث:** 2026-12-30 · **عدد المسارات:** 251
> **الجمهور:** مطوّرو واجهة لوحة التحكم (React) ومن يختبر الـ API يدوياً.
> هذا المرجع مكتوب من الكود الفعلي (routes, controllers, form requests, resources, policies) في الفرع الحالي، وليس من خطة أو تصوّر.
> **المسارات السبعة عشر المضافة في هذا التحديث:** متطلبات مستندات المكتب (§11.9)، مراجعة تعديل اسم المكتب أو رقم سجله (§11.10)، قنوات الدعم (§18.5)، الأسئلة الشائعة (§25.9)، والشروط والخصوصية (§25.10).
> **ثم مساران آخران:** قراءة ربط الخصائص بنوع العقار للموظفين (§12.4)، وحذف مسودة حملة (§26.7.1). ومعهما تصحيحات سلوك ظهرت أثناء بناء الشاشات: `display_order` مع الخاصية يُرفض بـ 422 (§12.2)، فحص حلقات المناطق (§12.2)، اسم المكتب في قوائم الاشتراكات والخصومات والترويج (§14.1، §15.1، §16.1)، الخصم على نسخة منشورة فقط (§15.2)، سعر الصرف برقم صحيح (§18.4)، وجمهور الحملة من القيم النشطة فقط (§26.3).
> **ثم ستة مسارات «إضافة عقار من الإدارة»** (§21.10): الموظف يُدخل إعلاناً باسم مالك أو مكتب موجود، يرفع صوره، ثم ينشره فوراً بلا طابور مراجعة. صلاحية جديدة `listings.create` (للمدير فقط افتراضياً)، وحقل جديد `created_by_staff_id` في StaffListing، وفلتر `created_by_staff` في §21.1.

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
16. [الترويج اليدوي والمدفوع — `admin/promotions`](#16-الترويج-اليدوي-والمدفوع)
17. [شروط الوساطة — `admin/brokerage-terms`](#17-شروط-الوساطة)
18. [الإعدادات — `admin/settings`](#18-الإعدادات)
19. [سجلات التدقيق — `admin/audit-logs`, `admin/sensitive-access-logs`](#19-سجلات-التدقيق)
20. [مراجعة الإعلانات — `admin/reviews`](#20-مراجعة-الإعلانات)
21. [إدارة العقارات — `admin/listings`](#21-إدارة-العقارات)
22. [طلبات العقار — `admin/requests`](#22-طلبات-العقار)
23. [الاستفسارات والصفقات والعمولات — `admin/inquiries`, `admin/brokerage-reports`](#23-الاستفسارات-والصفقات-والعمولات)
24. [الخدمات المضافة — `admin/service-requests`, `admin/service-types`](#24-الخدمات-المضافة)
25. [المحتوى — البانرات وشاشات الافتتاح والأسئلة والشروط](#25-البانرات)
26. [الحملات وإشعارات الموظفين — `admin/campaigns`, `admin/notifications`](#26-الحملات-وإشعارات-الموظفين)
27. [لوحة المؤشرات — `admin/metrics`](#27-لوحة-المؤشرات)
28. [توثيق قدرات المطوّر وشركة الاستثمار (D3) — `admin/organizations/capability-*`](#28-توثيق-قدرات-المطوّر-وشركة-الاستثمار)
29. [النشر على السوشال ميديا (D2) — `admin/social-publications`](#29-النشر-على-السوشال-ميديا-d2--مغلق-افتراضياً)
30. [المشاريع والاستثمار (D3) — `admin/investments`](#30-المشاريع-والاستثمار-d3--مغلق-افتراضياً)
31. [الدفعات والإيصالات وحركات الحسابات (D2) — `admin/payments`, `admin/account-transactions`](#31-الدفعات-والإيصالات-وحركات-الحسابات-d2--مغلق-افتراضياً)
32. [ملحق أ: القيم المعدودة (Enums)](#ملحق-أ-القيم-المعدودة-enums)
33. [ملحق ب: أنواع أحداث التدقيق](#ملحق-ب-أنواع-أحداث-التدقيق)
34. [ملحق ج: ملاحظات وقيود معروفة](#ملحق-ج-ملاحظات-وقيود-معروفة)
35. [ملحق د: جدول مرجعي سريع لكل الـ Endpoints](#ملحق-د-جدول-مرجعي-سريع)

---

## 1. نظرة عامة

- لوحة تحكم **واحدة** لكل الموظفين بكل الأدوار. ما يظهر لكل موظف يُحدَّد من **صلاحياته الفعلية** وليس من اسم الدور، عبر `GET /admin/dashboard/capabilities`.
- المصادقة **Bearer token** (Laravel Sanctum) بنفس نمط تطبيق الموبايل. لا توجد جلسة كوكي ولا CSRF على `/admin`. توكن الموبايل (توكن عميل) **مرفوض** على مسارات `/admin`، وتوكن الموظف مرفوض على مسارات الموبايل.
- كل مسار محمي يتطلب: توكن وصول (access token) بقدرة `staff` لموظف نشط أكمل **MFA** + الصلاحية الخاصة بالعملية + عدم تجاوز مهلة الخمول ولا مدة صلاحية التوكن.
- كل الطوابع الزمنية بصيغة ISO-8601 بتوقيت **UTC**.
- كل المعرّفات `UUID`. أي معرّف في المسار ليس UUID صالحاً يعطي `404`.

| البيئة | Base URL |
| --- | --- |
| محلي | `http://127.0.0.1:8001/api/v1/admin` |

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
- الهيدرات المكشوفة للمتصفح: `X-Request-ID`, `Content-Disposition`, `Retry-After`, `X-Export-Row-Count`, `X-Export-Truncated`. اقرأ اسم الملف من `Content-Disposition`، ومدة الانتظار عند 429 من `Retry-After`.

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
| 409 | كود عمل | تعارض حالة (مثلاً `CUSTOMER_NOT_ACTIVE` عند إيقاف عميل موقوف أصلاً) |
| 422 | `VALIDATION_ERROR` | `details` = حقل ← مصفوفة رسائل |
| 429 | `RATE_LIMITED` | قفل مؤقت؛ الهيدر `Retry-After` بالثواني |
| 503 | `SERVICE_UNAVAILABLE` | |
| 5xx | `INTERNAL_ERROR` | |

> **ملاحظة حول 409:** منذ 2026-12-15 كل تعارض حالة في الـ API يحمل كود عمل ثابتاً (الجدول أدناه). اعرض الرسالة المناسبة حسب `error.code`، واجعل رقم الحالة 409 احتياطاً لأي كود لا تعرفه الواجهة بعد.

### 3.3 أكواد قواعد العمل المستخدمة في اللوحة

| الكود | HTTP | متى |
| --- | --- | --- |
| `TERMS_VERSION_IMMUTABLE` | 409 | تعديل نسخة شروط منشورة أو متقاعدة |
| `TERMS_VERSION_NOT_DRAFT` | 409 | نشر أو حذف نسخة ليست مسودة |
| `TERMS_VERSION_HAS_CONSENT` | 409 | حذف نسخة عليها موافقات |
| `TERMS_VERSION_NUMBER_TAKEN` | 409 | تزامن على رقم النسخة — أعد المحاولة |
| `ACTIVE_SUBSCRIPTION_EXISTS` | 409 | تفعيل يدوي لمكتب لديه اشتراك مجدول/نشط |
| `PACKAGE_VERSION_NOT_PUBLISHED` | 422 | تفعيل يدوي على نسخة باقة غير منشورة |
| `REVIEW_TASK_LOCKED` | 409 | حجز أو قرار على عنصر يحجزه مراجع آخر: مهمة مراجعة، بلاغ، مرشّح تكرار (§20)، أو طلب توثيق مكتب (§11) |
| `REVIEW_CLAIM_REQUIRED` | 409 | قرار مراجعة بلا حجز ساري أو بـ `claim_token` قديم (§20، §30) |
| `REVIEW_TASK_CLOSED` | 409 | حجز أو قرار على مهمة لم تعد `open` (§20) |
| `STALE_REVISION` | 409 | تغيّر الإعلان بعد تقديم النسخة قيد المراجعة (§20) |
| `UNKNOWN_REJECTION_REASON` | 422 | رفض/طلب تعديل بسبب غير موجود أو غير نشط (§20) |
| `REPORT_ALREADY_RESOLVED` | 409 | معالجة بلاغ معالَج مسبقاً (§20) |
| `DUPLICATE_ALREADY_DECIDED` | 409 | قرار على مرشح تكرار محسوم (§20) |
| `INVALID_LISTING_TRANSITION` | 409 | إجراء غير مسموح في حالة الإعلان الحالية (§20، §21) |
| `OFFICE_NOT_ENTITLED` | 409 | نقل إعلان لمكتب غير موثّق أو غير نشط، أو إضافة إعلان لمكتب بلا باقة فعّالة؛ `details: {"upgrade":"package","reason":…}` (§21) |
| `LISTING_LIMIT_REACHED` | 409 | إضافة إعلان من الإدارة لمالك عنده 3 إعلانات فعّالة أو لمكتب بلغ حد باقته؛ `details.limit` (§21.10) |
| `LISTING_INCOMPLETE` | 422 | نشر إعلان من الإدارة ينقصه حقل أو صور (3–20)؛ `details.errors` بأسماء الحقول (§21.10) |
| `TERMS_VERSION_NOT_PUBLISHED` | 409 | نشر إعلان مالك ولا توجد نسخة منشورة من شروط الوساطة (§17، §21.10) |
| `INVALID_REQUEST_TRANSITION` | 409 | إجراء غير مسموح في حالة طلب العقار (§22) |
| `MERGE_SAME_REQUEST` / `MERGE_DIFFERENT_SEEKER` | 422 | دمج طلب بنفسه أو بطلب باحث آخر (§22) |
| `MERGE_SOURCE_NOT_PENDING` / `MERGE_TARGET_NOT_OPEN` | 409 | المصدر ليس قيد المراجعة / الهدف مغلق أو مرفوض (§22) |
| `ASSIGNEE_NOT_ELIGIBLE` | 422 | الموظف المُسنَد إليه طلب العقار غير مؤهل (§22) |
| `OFFERS_NOT_ALLOWED` | 409 | إرسال عروض لطلب غير مقبول ومفتوح (§22) |
| `LISTING_NOT_OFFERABLE` | 422 | عقار في دفعة العروض غير متاح للعامة (§22) |
| `INQUIRY_INVALID_STAGE_TRANSITION` | 409 | مرحلة غير تالية مباشرة، أو إغلاق بلا سبب (§23) |
| `INQUIRY_DEAL_REQUIRES_RECORD` | 409 | الانتقال لمرحلة `deal` من مسار المرحلة بدل تسجيل الصفقة (§23) |
| `INQUIRY_CLOSED` | 409 | تغيير استفسار منتهٍ (§23) |
| `INQUIRY_ASSIGNEE_INELIGIBLE` | 422 | الموظف المُسنَد إليه الاستفسار غير نشط أو بلا `inquiries.view` (§23) |
| `DEAL_NOT_ALLOWED_AT_STAGE` / `DEAL_ALREADY_RECORDED` | 409 | صفقة خارج مرحلة التفاوض / صفقة ثانية (§23) |
| `COMMISSION_REQUIRES_DEAL` / `COMMISSION_ALREADY_RECORDED` | 409 | عمولة قبل الصفقة / عمولة ثانية (§23) |
| `COMMISSION_NOT_RECORDED` / `COMMISSION_ALREADY_COLLECTED` | 409 | تحصيل بلا عمولة / تحصيل مكرر (§23) |
| `SERVICE_REQUEST_INVALID_TRANSITION` | 409 | انتقال حالة خدمة غير مسموح (§24) |
| `SERVICE_REQUEST_CLOSED` / `SERVICE_REQUEST_ALREADY_ASSIGNED` / `SERVICE_REQUEST_CLAIM_REQUIRED` | 409 | طلب خدمة منتهٍ / مُسنَد لغيرك / لم تحجزه (§24) |
| `SERVICE_REQUEST_INVALID_ASSIGNEE` | 422 | الموظف المُسنَد إليه طلب الخدمة غير مؤهل (§24) |
| `SERVICE_TYPE_IN_USE` | 409 | حذف نوع خدمة عليه طلبات (§24) |
| `CAMPAIGN_NOT_DRAFT` / `CAMPAIGN_NOT_CANCELLABLE` | 409 | تعديل/إرسال حملة ليست مسودة / إلغاء حملة أُرسلت (§26) |
| `CAMPAIGN_NOT_DELETABLE` | 409 | حذف حملة بدأ إرسالها أو أُرسلت (§26.7.1) |
| `CAPABILITY_REQUEST_ALREADY_DECIDED` / `DOCUMENT_REQUIREMENT_EXISTS` | 409 | قرار قدرة محسوم / متطلب مستند مكرر (§28) |
| `SOCIAL_PUBLICATION_INVALID_TRANSITION` | 409 | جدولة/نشر طلب ليس `new` أو `scheduled` (§29) |
| `PACKAGE_VERSION_NOT_DRAFT` | 409 | تعديل أو نشر نسخة باقة ليست مسودة (§13) |
| `PROMOTION_NOT_CANCELLABLE` | 409 | إلغاء ترويج انتهى أو أُلغي مسبقاً (§16) |
| `CUSTOMER_NOT_ACTIVE` / `CUSTOMER_NOT_SUSPENDED` | 409 | إيقاف عميل غير نشط / إعادة تفعيل عميل غير موقوف، ومنه حساب قيد الحذف (§10) |
| `VERIFICATION_ALREADY_DECIDED` | 409 | قرار على طلب توثيق أو حجزه وهو ليس `pending` (§11) |
| `VERIFICATION_PROFILE_CHANGED` | 409 | المكتب عدّل ملفه بعد التقديم؛ أعد تحميل الطلب قبل القرار (§11) |
| `ORGANIZATION_NOT_ACTIVE` / `ORGANIZATION_NOT_SUSPENDED` | 409 | إيقاف مكتب غير نشط / إعادة تفعيل مكتب غير موقوف (§11) |
| أكواد الاستثمار | 409/422 | `NOT_AN_INSIDE_DRAFT`, `PROJECT_NOT_EDITABLE`, `OPPORTUNITY_NOT_EDITABLE`, `DISCLAIMER_NOT_PUBLISHED`, `PROJECT_UNITS_REQUIRED`, `PROJECT_INCOMPLETE`, `MEDIA_LIMIT_REACHED`, `INVALID_MEDIA`, `REVIEW_ALREADY_DECIDED`, `REVIEW_LOCKED_BY_ANOTHER_REVIEWER`, `REVIEW_DECISION_NOT_ALLOWED`، وقيود التواريخ والمبالغ — التفاصيل في §30 |

القائمة الكاملة بكل الأكواد (بما فيها أكواد الموبايل) في [API_CONVENTIONS.md](API_CONVENTIONS.md#business-rule-codes).

---

## 4. أشكال الترقيم (Pagination)

⚠️ يوجد **أربعة أشكال** مختلفة لجسم القائمة. اكتب محوّلاً (adapter) واحداً في الواجهة يوحّدها.

**حجم الصفحة:** كل قائمة مرقّمة في اللوحة تقبل `?page=` و `?per_page=` (1–100). إن لم تُرسل `per_page` تبقى القائمة على حجمها الافتراضي المذكور في الجداول أدناه. القيمة خارج المدى تُرفض بـ **422** على الحقل `per_page` (الاستثناء: `notifications` حدّها الأقصى 50).

### الشكل A — `items` + `pagination` (الأكثر شيوعاً)

```json
{
  "data": {
    "items": [ ],
    "pagination": { "current_page": 1, "per_page": 20, "total": 134, "last_page": 7 }
  }
}
```

| الحجم الافتراضي | القوائم |
| --- | --- |
| 20 | `staff`, `roles`, `customers`, `organizations`, `organizations/verifications`, `organizations/profile-changes`, `organizations/capability-requests`, `promotions`, `service-requests`, `banners`, `notifications`, `investments/projects`, `investments/opportunities` |
| 25 | `reviews`, `reviews/duplicates`, `reviews/reports`, `listings`, `listings/contact-tasks`, `requests`, `requests/{id}/matches`, `campaigns`, `social-publications`, `investments/reviews`, `investments/interests`, `brokerage-terms/consents` |

**قوائم بلا ترقيم** (`data.items[]` كاملة): `permissions`, `reviews/rejection-reasons`, `service-types`, `organizations/document-requirements`, `organizations/office-document-requirements`, `faqs`, `legal-pages`, `investments/disclaimers`.

> `GET /admin/organizations/profile-changes` حجم صفحتها ثابت 20، وتقبل `page` فقط. `per_page` غير مدعوم على هذا المسار.

### الشكل B — `data[]` + `meta.pagination`

يُستخدم في: `audit-logs`, `sensitive-access-logs` (الافتراضي 25).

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

### الشكل C — Laravel Resource Collection داخل `items`

يُستخدم في: `brokerage-terms` (index), `packages`, `subscriptions`, `discounts` (الافتراضي 25).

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

يُستخدم في: `catalog/{resource}` (الافتراضي 50)، `settings/exchange-rates` (50)، `brokerage-terms/{id}/consents` (50)، `inquiries` (25).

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
| Listings | `listings.view` | قائمة العقارات وعرض عقار وإعداداتها (§21) |
| | `listings.manage` | إخفاء/إظهار عقار ونقله لمكتب |
| | `listings.create` | إضافة عقار باسم مالك أو مكتب ونشره فوراً (§21.10) — للمدير فقط افتراضياً |
| | `listings.originals.view` | تنزيل الصورة الأصلية بلا علامة مائية (مسجَّل) |
| | `listings.follow_up` | مهام التواصل بشأن إتاحة العقار |
| | `listings.settings.manage` | تعديل إعدادات العقارات |
| Moderation | `listings.review` | طوابير المراجعة: عرض، حجز، تحرير (§20) |
| | `listings.approve` / `listings.reject` | قرار الموافقة / الرفض وطلب التعديل وقرار التكرار |
| | `listing_reports.manage` | البلاغات ومعالجتها |
| | `rejection_reasons.manage` | إنشاء/تعديل أسباب الرفض |
| PropertyRequests | `requests.view` | طلبات العقار **المُسنَدة إليك فقط** (§22) |
| | `requests.view_all` | كل طلبات العقار (مطلوبة عملياً للتعامل مع الطلبات الجديدة غير المُسنَدة) |
| | `requests.accept` / `requests.reject` / `requests.merge` / `requests.assign` | قبول / رفض / دمج / إسناد |
| | `offers.send` | إرسال العروض **وإغلاق الطلب** من الموظف |
| Brokerage | `inquiries.view` / `inquiries.view_all` / `inquiries.assign` | الاستفسارات المُسنَدة إليك / كلها / الإسناد (§23) |
| | `inquiries.update` | تغيير المرحلة وإضافة ملاحظة |
| | `deals.create` | تسجيل الصفقة |
| | `commissions.record` / `commissions.collect` | تسجيل العمولة / تأكيد تحصيلها |
| | `brokerage_reports.view` | التقرير الشهري وتصديره |
| Services | `service_requests.view` / `service_requests.view_all` | طلبات الخدمات (غير المُسنَدة + المُسنَدة لك) / كلها (§24) |
| | `service_requests.assign` / `service_requests.update` | الإسناد / الحجز وتغيير الحالة والملاحظات |
| | `service_catalog.manage` | أنواع الخدمات |
| Content | `content.view` / `content.manage` | البانرات وشاشات الافتتاح (§25) |
| Notifications | `campaigns.view` / `campaigns.manage` / `campaigns.send` | الحملات: عرض / إنشاء وتعديل وإلغاء / إرسال وجدولة (§26) |
| Analytics | `analytics.view` / `analytics.export` | لوحة المؤشرات / تصديرها (§27) |
| Organizations | `organizations.capabilities.review` | توثيق قدرات المطوّر وشركة الاستثمار (§28، D3) |
| Subscriptions | `social_publications.manage` | طابور النشر على السوشال ميديا (§29، D2) |
| Investments | `investments.view` / `investments.review` / `investments.publish_inside` | المشاريع والفرص: قراءة / مراجعة / نشر باسم INSIDE (§30، D3) |
| | `investment_interests.export` / `investment_disclaimer.manage` | تسجيلات الاهتمام وتصديرها / إخلاء المسؤولية |

> `sensitive_data.reveal` هي نفسها صلاحية كشف الأرقام في كل الوحدات: العملاء، وطلبات العقار، والاستفسارات، والخدمات، وتسجيلات الاهتمام. وكل كشف يُسجَّل في سجل الوصول الحساس.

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

### 6.8 قبول دعوة موظف (صفحة ضبط كلمة المرور)

`POST /admin/auth/invitations/accept` · **المصادقة:** لا (الرمز في الرابط هو الاعتماد) · محدود بـ 30 طلباً/دقيقة لكل IP مع مسارات الدخول

صفحة اللوحة `/accept-invitation?token=…` تقرأ `token` من الرابط وتطلب كلمة المرور.

| الحقل | القواعد |
| --- | --- |
| `token` | مطلوب، ≤255 |
| `password` + `password_confirmation` | مطلوب، 12–128، كبير+صغير+أرقام+رموز |

**200** (مع `Cache-Control: no-store`) ← `{ "invitation_accepted": true, "username": "jdoe", "mfa_enrollment_required": true }`

يصبح الحساب `active`. وجّه المستخدم لتسجيل الدخول (§6.1)، فيعود `enrollment_required: true` ثم §6.2 و §6.3.

| خطأ | السبب |
| --- | --- |
| 422 `STAFF_INVITATION_EXPIRED` | الرابط صحيح لكن انتهت مدته؛ اطلب من المدير إعادة الإرسال (§8.9) |
| 422 `STAFF_INVITATION_INVALID` | رمز غير معروف أو مستخدم أو ملغى، أو الحساب لم يعد مدعوّاً (مثلاً موقوف) |
| 422 `VALIDATION_ERROR` | كلمة مرور ضعيفة أو غير متطابقة |
| 429 + `Retry-After` | تجاوز حد الطلبات |

> لا تُرسل الصفحة الرمز لأي طرف ثالث (اضبط `Referrer-Policy: no-referrer` على صفحة القبول).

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
| `listings` | `listings.view` | `create`←listings.create · `hide`/`transfer`←listings.manage · `view_originals`←listings.originals.view · `contact_tasks`←listings.follow_up · `settings`←listings.settings.manage |
| `reviews` | `listings.review` | `approve`←listings.approve · `reject`←listings.reject · `reports`←listing_reports.manage · `rejection_reasons`←rejection_reasons.manage |
| `requests` | `requests.view` أو `requests.view_all` | `accept` · `reject` · `merge` · `assign` · `send_offers`←offers.send |
| `inquiries` | `inquiries.view` أو `inquiries.view_all` أو `inquiries.assign` | `update`←inquiries.update · `assign` · `record_deal`←deals.create · `record_commission`←commissions.record · `collect_commission`←commissions.collect · `adjust_commission`←commissions.adjust · `reports`←brokerage_reports.view · `export_reports`←brokerage_reports.view + brokerage_reports.export |
| `service_requests` | `service_requests.view` أو `service_requests.view_all` | `assign` · `update` · `manage_catalog`←service_catalog.manage |
| `campaigns` | `campaigns.view` | `manage` · `send` |
| `content` | `content.view` | `manage`←content.manage |
| `analytics` | `analytics.view` | `export`←analytics.export |
| `social_publications` | `social_publications.manage` · **بوابة D2** | `manage` |
| `payments` | `payments.view` · **بوابة D2** | `export`←payments.export · `reconcile`←payments.reconcile · `review_transfers`←payments.reconcile · `manage_settings`←payments.manage |
| `investments` | `investments.view` · **بوابة D3** | `review` · `publish_inside` · `export_interests`←investment_interests.export · `manage_disclaimer`←investment_disclaimer.manage · `review_capabilities`←organizations.capabilities.review |
| `audit` | `audit.view` | `export`←audit.export |

- الأقسام ذات البوابة (`social_publications`, `payments`, `investments`) **لا تظهر إطلاقاً** ما دامت بوابتها مغلقة، حتى لمن يملك الصلاحية؛ ومساراتها تعيد 404.
- قسم `organizations` يظهر بـ `organizations.view`، لكن طابور التوثيق يتطلب `organizations.review`. اعرض تبويب الطابور حسب `actions.review`.
- إشعارات الموظفين (§26) ليست قسماً؛ هي أيقونة عامة في الترويسة متاحة لكل موظف.
- القاعدة: صلاحيات العرض لكل قسم هي نفسها الصلاحيات التي يقبلها مسار قائمته الرئيسية، فالقسم يظهر متى أمكن قراءة قائمته. صلاحية «إجراء» وحدها (مثل `analytics.export` أو `brokerage_reports.view` أو `organizations.capabilities.review`) لا تُظهر القسم؛ أعطِ الدور صلاحية العرض أيضاً.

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

> أحجام طوابير مراجعة الإعلانات ليست هنا؛ تأتي من `GET /admin/reviews/summary` (§20.1). وعدّادات القائمة الجانبية (طلبات، استفسارات، خدمات…) من `GET /admin/notifications/counters` (§26).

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
  "permissions": ["customers.view", "…"],
  "invitation": null
}
```

- `status`: `active` \| `suspended` \| `invited` (أُنشئ بدعوة ولم يضبط كلمة مروره بعد؛ لا يستطيع الدخول).
- `invitation`: `null` لمن أُنشئ بكلمة مرور، وإلا `{ "status": "pending" | "accepted" | "expired" | "revoked", "sent_at": "…" | null, "expires_at": "…" }`. `sent_at = null` يعني أن البريد لم يُرسل (عطل في خادم البريد)؛ أعد الإرسال من §8.9.

### 8.1 قائمة الموظفين

`GET /admin/staff` · **الصلاحية:** `staff.view` · **ترقيم:** الشكل A · **الترتيب:** `username`

| Query | القواعد |
| --- | --- |
| `search` | ≤100؛ بحث جزئي في `username` و `full_name` |
| `status` | `active` \| `suspended` \| `invited` |
| `page`, `per_page` | per_page 1–100 (افتراضي 20) |

### 8.2 إنشاء موظف (بكلمة مرور أو بدعوة)

`POST /admin/staff` · **الصلاحية:** `staff.create` · **201** ← `{ "staff": Staff }`

| الحقل | القواعد |
| --- | --- |
| `username` | مطلوب، 3–100، `^[a-zA-Z0-9_.-]+$`، فريد. يُحوَّل لأحرف صغيرة ويُقص قبل التحقق |
| `full_name` | مطلوب، ≤150 |
| `email` | بريد صالح ≤254، فريد، يُحوَّل لأحرف صغيرة. **مطلوب إن لم تُرسل `password`**، واختياري/null معها |
| `password` + `password_confirmation` | **اختياري**: 12–128، كبير+صغير+أرقام+رموز |
| `roles`, `role_ids`, `permissions`, `status`, `auth_version`, `mfa_secret` | **ممنوعة** (422) |

**طريقتان (UC-48):**

1. **بدعوة (الموصى بها):** أرسل الاسم والبريد **دون** `password`. ينشأ الحساب بحالة `invited` بكلمة مرور عشوائية غير قابلة للاستخدام، ويُرسل بريد عربي/إنجليزي فيه رابط `{INSIDE_DASHBOARD_URL}/accept-invitation?token=…` صالح **72 ساعة** (`STAFF_INVITATION_TTL_HOURS`). الاستجابة تحمل `invitation.status = "pending"`. يضبط الموظف كلمة مروره من صفحة القبول (§6.8) ثم يسجّل الدخول ويُطلب منه تسجيل MFA.
2. **بكلمة مرور:** كما كان سابقاً؛ الحالة `active` و `invitation = null` ولا يُرسل بريد.

> في الحالتين ينشأ الموظف **بدون أدوار** وبدون MFA؛ عيّن الأدوار عبر §8.6. إن فشل إرسال البريد يبقى الحساب منشأً و `invitation.sent_at = null`؛ أعد الإرسال (§8.9).

### 8.3 عرض موظف

`GET /admin/staff/{staff}` · **الصلاحية:** `staff.view` ← `{ "staff": Staff }`

### 8.4 تعديل موظف

`PATCH /admin/staff/{staff}` · **الصلاحية:** `staff.update` + قاعدة الهرمية

- حقول اختيارية: `username`, `full_name`, `email` (بنفس قواعد الإنشاء). كلمة المرور والحالة والأدوار **ممنوعة** هنا.
- ⚠️ تغيير `username` أو `email` **ينهي كل جلسات** الموظف المعدَّل.
- لموظف `invited`: تغيير البريد يلغي رابط الدعوة (أعد الإرسال §8.9)، ومسح البريد مرفوض (422 `email`).

### 8.5 إيقاف / إعادة تفعيل موظف

`POST /admin/staff/{staff}/suspend` · **الصلاحية:** `staff.suspend`
`POST /admin/staff/{staff}/reactivate` · **الصلاحية:** `staff.reactivate`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |

- العملية idempotent: إن كان بالحالة المطلوبة أصلاً تُعاد البيانات كما هي.
- ممنوعة على النفس (403). إيقاف آخر مدير ← 422 `details.staff`.
- الإيقاف يحذف كل توكنات الموظف؛ أي طلب تالٍ منه يُرفض بـ 401. إيقاف موظف `invited` يلغي رابط دعوته.
- إعادة تفعيل موظف لم يقبل دعوته تعيده إلى `invited` (وليس `active`)؛ أعد إرسال الدعوة.

### 8.6 تعيين الأدوار

`PUT /admin/staff/{staff}/roles` · **الصلاحية:** `staff.roles.assign` · **يستبدل** الأدوار بالكامل

| الحقل | القواعد |
| --- | --- |
| `role_ids` | مطلوب (يُسمح بمصفوفة فارغة لسحب كل الأدوار)، ≤20، UUIDs مميزة لأدوار `staff` موجودة |
| `reason` | مطلوب، 3–1000 |

- 403 إن احتوى أي دور صلاحية لا تملكها، أو كان الهدف أنت. 422 `staff` لو سُحبت إدارة آخر مدير.
- ⚠️ التعيين **ينهي كل جلسات** الموظف المعدَّل كي تسري صلاحياته الجديدة فوراً.

### 8.7 إنهاء جلسات موظف

`POST /admin/staff/{staff}/sessions/revoke` · **الصلاحية:** `staff.sessions.revoke` · **جسم:** `reason`

يحذف كل توكنات الموظف (access tokens و challenge_token المعلّق)؛ يجب عليه تسجيل الدخول من جديد على كل الأجهزة.

### 8.8 إعادة ضبط MFA

`POST /admin/staff/{staff}/mfa/reset` · **الصلاحية:** `staff.mfa.reset` · **جسم:** `reason`

يمسح السر ورموز الاسترداد ويحذف كل توكنات الموظف؛ عند الدخول التالي يعود `enrollment_required: true`. إعادة ضبط MFA لآخر مدير نشط ← 422 `details.staff`.

### 8.9 إعادة إرسال الدعوة

`POST /admin/staff/{staff}/invitation/resend` · **الصلاحية:** `staff.create` + قاعدة الهرمية · بلا جسم ← `{ "staff": Staff }`

- يلغي كل رابط سابق مفتوح، ويصدر رابطاً جديداً بمدة جديدة، ويرسله بالبريد.
- **409 `STAFF_INVITATION_NOT_PENDING`** إن لم تكن حالة الحساب `invited` (قَبِل الدعوة، أو أُنشئ بكلمة مرور، أو موقوف).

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
- `staff_count` يظهر في القائمة والعرض فقط؛ استجابات الإنشاء والتعديل وتعيين الصلاحيات **لا تحمله** (أعد تحميل الدور إن احتجته).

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

422 `name` للأدوار المدمجة. ⚠️ إعادة التسمية **تنهي جلسات** كل من يحمل الدور.

### 9.6 حذف دور

`DELETE /admin/roles/{role}` · **الصلاحية:** `roles.manage` + الهرمية · **جسم:** `reason` (3–1000) ← `{ "deleted": true }`

422 `name`: دور مدمج (ومنها `admin`؛ يُفحص قبل غيره). 422 `role`: للدور موظفون. 403 إن كان الدور من أدوارك.

### 9.7 تعيين صلاحيات دور

`PUT /admin/roles/{role}/permissions` · **الصلاحية:** `roles.manage` + `permissions.assign` · **يستبدل** القائمة بالكامل

| الحقل | القواعد |
| --- | --- |
| `permission_ids` | مطلوب (قد تكون فارغة)، ≤100، UUIDs مميزة |
| `reason` | مطلوب، 3–1000 |

| خطأ | السبب |
| --- | --- |
| 403 | أضفت صلاحية لا تملكها، أو الدور يحوي أصلاً صلاحية لا تملكها، أو الدور من أدوارك |
| 422 `role` | دور المدير المحمي `admin` |
| 422 `permission_ids` | صلاحية خارج الفهرس النشط |

⚠️ التعيين **ينهي جلسات** كل من يحمل الدور كي تسري الصلاحيات فوراً.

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
  "suspended_at": null,
  "suspension_user_message": null,
  "requested_account_types": ["owner"],
  "marketing_opt_in": false,
  "has_profile_image": true,
  "active_devices": 2,
  "created_at": "2026-11-28T12:00:00.000000Z"
}
```

كل استجابات هذا القسم ترسل `Cache-Control: no-store`. `active_devices` يظهر في القائمة والعرض فقط، لا في استجابة الإيقاف وإعادة التفعيل.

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
| `reason` | مطلوب، 3–1000. ملاحظة داخلية للموظفين ولا تُعاد للتطبيق |
| `user_message` | اختياري، 3–500. النص الذي يراه العميل في شاشة الحساب الموقوف |
| `status` | ممنوع |

- الإيقاف يُلغي كل توكنات العميل وأجهزته فوراً، ويُخفي عقاراته كمالك فرد بالسبب `account`. إعادة التفعيل تزيل هذا السبب وحده. عقارات مكتبه تتبع المكتب لا حسابه (§11.7). طلب رمز الدخول بعده يعيد `403 ACCOUNT_SUSPENDED` مع `suspended_at` و`user_message` دون إرسال SMS.
- **409 `CUSTOMER_NOT_ACTIVE`** عند إيقاف حساب ليس `active`، و **409 `CUSTOMER_NOT_SUSPENDED`** عند إعادة تفعيل حساب ليس `suspended` (ومنه الحساب قيد الحذف، فالحذف لا يُتراجع عنه).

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
  "logo_url": "…/api/v1/admin/organizations/<id>/logo",
  "verification_status": "verified",
  "account_status": "active",
  "profile_version": 3,
  "verified_at": "2026-11-30T08:00:00.000000Z",
  "created_at": "2026-11-25T08:00:00.000000Z",
  "region": { "id": "uuid", "name_ar": "المالكي", "name_en": "Malki", "governorate": { "id": "uuid", "name_ar": "دمشق", "name_en": "Damascus" } },
  "whatsapp_number": "+963944000111",
  "has_cover": false,
  "cover_url": null,
  "has_commercial_registration_number": true
}
```

- `logo_url` و `cover_url`: مسارا الموظفين في §11.8، أو `null` إن لم تُرفع الصورة. يعملان لأي مكتب مهما كانت حالة توثيقه أو حسابه.
- `region`: `null` إن لم يحدد المكتب منطقته؛ `governorate` هي المنطقة الأم المباشرة أو `null`.
- `has_commercial_registration_number = false`: لا يوجد رقم سجل تجاري للمكتب بعد. المكتب لا يُدخله من التطبيق؛ يسجّله المراجع عند الموافقة (§11.6). الرقم نفسه لا يُرسل في هذا الكائن. يظهر فقط في شاشة مراجعة تعديل الاسم أو رقم السجل (§11.10)، لأن المراجع يحتاج القيمة الحالية ليقارنها بالمطلوبة.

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
  "decided_at": null,
  "claimed_by": "uuid",
  "claim_expires_at": "2026-12-28T10:15:00.000000Z",
  "read_only": false,
  "review_seconds": null
}
```

- الحقول الأربعة الأخيرة (حالة المراجعة، FR-ADM-01) تظهر في ردود الموظفين فقط: الطابور (§11.3)، صفحة المكتب (§11.2)، شاشة المراجعة (§11.4)، الحجز والتحرير (§11.4.1)، والقرار (§11.6). ردّ صاحب المكتب في التطبيق لا يحملها.
- `claimed_by` و `claim_expires_at`: المراجع الذي فتح الطلب وموعد انتهاء حجزه. كلاهما `null` إن لم يكن هناك حجز حيّ أو حُسم الطلب.
- `read_only = true`: الطلب محجوز لمراجع آخر أو محسوم، فاعرضه للقراءة فقط.
- `review_seconds`: زمن المراجعة من `submitted_at` حتى `decided_at` بالثواني (FR-ADM-01 م.ق-3)؛ `null` قبل القرار.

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

`capabilities[].type`: `real_estate_office` أو `property_developer` أو `investment_company`. المنظمة تُسجَّل من التطبيق بنوعها، فقد تكون قدرتها الأولى مطوّراً أو شركة استثمار بحالة `inactive` حتى تُراجع (§28).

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

### 11.4.1 حجز طلب توثيق وتحريره

`POST /admin/organizations/verifications/{verification}/claim` · `POST /admin/organizations/verifications/{verification}/release` · **الصلاحية:** `organizations.review` · بلا جسم

FR-ADM-01 م.ق-4: عند فتح شاشة المراجعة استدعِ `claim`؛ يُحجز الطلب لك **15 دقيقة**، فيراه غيرك للقراءة فقط ولا يستطيع حسمه. استدعاء `claim` مرة أخرى يمدد حجزك. عند مغادرة الشاشة دون قرار استدعِ `release`.

**200** ← `{ "verification": VerificationRequest }` مع حقول حالة المراجعة.

- `release` لا يمسّ حجز مراجع آخر ويُرجع الحالة كما هي.
- الحجز اختياري: طلب غير محجوز يمكن حسمه مباشرة (§11.6)، لكن طلباً يحجزه غيرك يُرفض حسمه.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجز الطلب الآن |
| 409 `VERIFICATION_ALREADY_DECIDED` | الطلب ليس `pending` |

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
| `commercial_registration_number` | نص 2–200. **مطلوب** مع `approved` إن كان `has_commercial_registration_number = false`؛ ويُتجاهل مع غير الموافقة. يُطبَّع ويُخزَّن مع بصمته، ويجب ألا يكون مسجلاً لمكتب آخر. يُقرأ من الوثيقة ولا يُطلب من شاشة وثائق التطبيق |

**الأثر:**

| القرار | `verification_status` للمكتب | قدرة `real_estate_office` |
| --- | --- | --- |
| `approved` | `verified` (+`verified_at`) | `active` |
| `rejected` | `rejected` | `inactive` |
| `changes_requested` | `changes_requested` | `inactive` |

**200** ← `{ "verification": VerificationRequest + { "decision": Decision } }` بنفس شكل شاشة المراجعة (§11.4)، و`review_seconds` محسوب؛ لا تُعاد `locked_by` ولا `locked_at`.

> سجل التدقيق `organization.verification_decided` يحفظ القيم قبل وبعد: `{ status: "pending", organization_verification_status }` ← `{ status: <القرار>, organization_verification_status: <الحالة الجديدة> }`، و`decided_at` في `Decision` بصيغة ISO-8601 مثل باقي الأوقات.

> يُرسل إشعار لصاحب المكتب بنتيجة القرار (`organization.verification_<decision>`) مع السبب إن وُجد.

| خطأ | السبب |
| --- | --- |
| 403 | لا تملك approve/reject المناسبة |
| 409 `VERIFICATION_ALREADY_DECIDED` | الطلب ليس `pending` |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجز الطلب (§11.4.1) |
| 422 `VALIDATION_ERROR` على `commercial_registration_number` | الرقم ناقص عند موافقة تحتاجه، أو مستخدم لمكتب آخر |
| 409 `VERIFICATION_PROFILE_CHANGED` | عدّل المكتب ملفه بعد التقديم (`profile_version` تغيّر)؛ أعد تحميل الطلب |

### 11.7 إيقاف / إعادة تفعيل مكتب

`POST /admin/organizations/{organization}/suspend` · `POST /admin/organizations/{organization}/reactivate` · **الصلاحية:** `organizations.manage`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |
| `account_status` | ممنوع |

**200** ← `{ "organization": StaffOrganization }` · **409 `ORGANIZATION_NOT_ACTIVE`** عند إيقاف مكتب غير نشط، و **409 `ORGANIZATION_NOT_SUSPENDED`** عند إعادة تفعيل مكتب غير موقوف.

> المكتب الموقوف يختفي من الصفحات العامة والترويج ولا يستطيع تعديل ملفه، وحالة توثيقه تبقى كما هي.
> الإيقاف يُخفي كل عقارات المكتب فوراً بالسبب `office_suspended`. إعادة التفعيل تزيل هذا السبب، فتعود العقارات وفق قواعد الباقة: إن لم تكن للمكتب باقة سارية تبقى مخفية بالسبب `subscription`.

### 11.8 شعار المكتب وغلافه

`GET /admin/organizations/{organization}/logo` · `GET /admin/organizations/{organization}/cover` · **الصلاحية:** `organizations.view` **أو** `organizations.review`

- يُرجع **الصورة نفسها** (stream) بنوعها الفعلي، مع `Cache-Control: no-store` و `X-Content-Type-Options: nosniff`.
- يعمل لأي مكتب: مسودة، أو ينتظر التوثيق، أو مرفوض، أو موقوف. فيرى المراجع صور المكتب قبل أن يقرر.
- **404** إن لم يرفع المكتب الصورة. استعمل `logo_url` / `cover_url` من كائن StaffOrganization: قيمتهما `null` حين لا توجد صورة، فلا حاجة لطلب يعيد 404.
- في الواجهة: اطلبه بـ `responseType: 'blob'` كما في §11.5؛ الطلب يحتاج هيدر `Authorization` فلا يصلح الرابط داخل `<img src>` مباشرة.

> المساران العامان `GET /public/organizations/{organization}/logo|cover` بلا مصادقة ويصلحان داخل `<img src>`، لكنهما يعملان **فقط** لمكتب نشط وموثّق ويعيدان 404 لغيره. لا تستعملهما في اللوحة.

### 11.9 متطلبات مستندات توثيق المكتب

القائمة التي يعرضها التطبيق عند رفع مستندات المكتب (Figma 1:1497). القراءة للمراجع أو للمدير، والتعديل لـ `organizations.manage` فقط. هذه المسارات **ليست** خلف بوابة الاستثمار: كل تسجيل مكتب يستخدمها. متطلبات المطوّر وشركة الاستثمار في §28.

| الطريقة | المسار | الصلاحية | الاستجابة |
| --- | --- | --- | --- |
| GET | `/admin/organizations/office-document-requirements` | `organizations.review` أو `organizations.manage` | `{ "items": [Requirement, …] }` |
| POST | `/admin/organizations/office-document-requirements` | `organizations.manage` | **201** `{ "requirement": Requirement }` |
| PATCH | `/admin/organizations/office-document-requirements/{requirement}` | `organizations.manage` | `{ "requirement": Requirement }` |

كائن `Requirement`:

```json
{
  "id": "uuid",
  "organization_type": "office",
  "code": "commercial_register",
  "name": { "ar": "السجل التجاري", "en": "Commercial register" },
  "is_required": true,
  "is_active": true,
  "display_order": 10
}
```

| الحقل عند الإنشاء | القواعد |
| --- | --- |
| `code` | مطلوب، ≤80، أحرف لاتينية صغيرة وأرقام و`-` و`_` فقط. لا يتغيّر بعد الإنشاء |
| `name_ar`, `name_en` | مطلوبان، ≤160 |
| `is_required` | اختياري، افتراضي `true` |
| `display_order` | اختياري، 0–100000. إن تُرك يوضع بعد آخر بند |

التعديل يقبل `name_ar` و`name_en` و`is_required` و`is_active` و`display_order`. إرسال `code` أو `organization_type` يعيد 422. لإخراج بند من شاشة التطبيق عطّله بـ `is_active: false`؛ لا يوجد مسار حذف، حتى تبقى المستندات المرفوعة سابقاً مفهومة.

| خطأ | السبب |
| --- | --- |
| 403 | صلاحية غير كافية |
| 404 | المعرّف ليس متطلب مكتب |
| 409 `DOCUMENT_REQUIREMENT_EXISTS` | الرمز مستخدم مسبقاً لنوع المكتب |
| 422 | حقل غير صالح |

أحداث التدقيق: `organization.document_requirement_created`, `organization.document_requirement_updated`.

### 11.10 مراجعة تعديل اسم المكتب أو رقم سجله

المكتب الموثّق يعدّل صفحته مباشرة، إلا الاسم ورقم السجل التجاري: هذان يبقيان على القيمة الحالية حتى يوافق المراجع (Figma 1:16180). الطلب الأحدث يستبدل الطلب المعلّق السابق بحالة `superseded`.

`GET /admin/organizations/profile-changes` · **الصلاحية:** `organizations.review` · **ترقيم:** الشكل A (20) · الأقدم أولاً

| Query | القواعد |
| --- | --- |
| `status` | `pending` (الافتراضي) أو `approved` أو `rejected` أو `superseded` |
| `organization_id` | UUID مكتب واحد |
| `page` | رقم الصفحة |

```json
{
  "items": [{
    "id": "uuid",
    "organization": {
      "id": "uuid",
      "commercial_name": "مكتب الشام العقاري",
      "commercial_registration_number": "12345"
    },
    "changes": { "commercial_name": "مكتب الشام الجديد" },
    "status": "pending",
    "requested_at": "2026-12-29T11:16:54.000000Z",
    "decided_at": null,
    "decision_reason": null
  }],
  "pagination": { "current_page": 1, "per_page": 20, "total": 1, "last_page": 1 }
}
```

`changes` يحمل الحقول المطلوب تغييرها فقط: `commercial_name` و/أو `commercial_registration_number`.

`organization.commercial_name` و`organization.commercial_registration_number` هما القيمتان الحاليتان المحفوظتان، ورقم السجل `null` إن لم يُسجَّل بعد. هذا المسار هو المكان الوحيد الذي يرسل فيه الخادم رقم السجل الحالي، ولمن يملك `organizations.review` فقط. اعرض القيمة الحالية بجانب المطلوبة.

`POST /admin/organizations/{organization}/profile-changes/{change}/decision` · **الصلاحية:** `organizations.review`

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `approved` أو `rejected` |
| `reason` | مطلوب عند الرفض، 3–2000. اختياري عند الموافقة |

**200** ← `{ "change": {…} }` بعد القرار. الموافقة تكتب القيم الجديدة على صفحة المكتب. الرفض يبقي القيم الحالية ويرسل للمكتب سبب الرفض.

| خطأ | السبب |
| --- | --- |
| 404 | الطلب لا يتبع هذا المكتب، أو المعرّف غير صالح |
| 409 `PROFILE_CHANGE_ALREADY_DECIDED` | الطلب اتُّخذ فيه قرار أو استُبدل بطلب أحدث |
| 422 | `decision` غير صالح، أو `reason` ناقص عند الرفض، أو رقم السجل مستخدم لمكتب آخر |

حدث التدقيق: `organization.profile_change_decided`.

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

أي قيمة أخرى ← 404. كل سجل يُعاد بحقول **ثابتة** بهذا الترتيب:

| المورد | الحقول |
| --- | --- |
| regions | `id, parent_id, code, name_ar, name_en, kind, display_order, is_active, created_at, updated_at` |
| neighborhoods | `id, region_id, code, name_ar, name_en, display_order, is_active, created_at, updated_at` |
| property-types | `id, code, name_ar, name_en, description, icon_key, display_order, is_active, created_at, updated_at` |
| property-purposes | `id, code, name_ar, name_en, display_order, is_active, created_at, updated_at` |
| attributes | `id, code, label_ar, label_en, value_type, display_group, icon_key, unit, numeric_min, numeric_max, text_min_length, text_max_length, is_active, created_at, updated_at` |
| attribute-options | `id, attribute_definition_id, code, label_ar, label_en, display_order, is_active, created_at, updated_at` |

- قيم `regions.kind`: `governorate` \| `region` \| `city` \| `district`. المحافظات (`governorate`) تأتي من البيانات المرجعية؛ لا يُنشئ المدير إلا `region`/`city`/`district`.
- POST يعيد القيم الافتراضية المخزنة (`is_active`, `display_group`).

### 12.1 القائمة

`GET /admin/catalog/{resource}` · **الصلاحية:** `catalog.view` · **ترقيم:** الشكل D (50/صفحة) · الترتيب `display_order` ثم `code` · تشمل غير النشط.

| Query | ينطبق على | القواعد |
| --- | --- | --- |
| `search` | الكل | 2–100 حرفاً. جزئي على `code` والاسمين (`name_ar`/`name_en`، أو `label_ar`/`label_en` للخصائص وخياراتها). `%` و `_` حرفيان |
| `is_active` | الكل | `1` \| `0` |
| `parent_id` | `regions` | UUID |
| `kind` | `regions` | `governorate` \| `region` \| `city` \| `district` |
| `region_id` | `neighborhoods` | UUID |
| `attribute_definition_id` | `attribute-options` | UUID |
| `page`, `per_page` | الكل | ≤100 |

فلتر لا يخص المورد يُتجاهل. قيمة غير صالحة تعيد 422.

> `attributes` لا تملك `display_order` (ترتيبها يُحدَّد عند ربطها بنوع العقار، §12.4)، لذلك تُرتَّب بـ `code`.

### 12.2 الإنشاء

`POST /admin/catalog/{resource}` · **الصلاحية:** `catalog.manage` · **201** ← `{ "item": {…} }`

**حقول مشتركة:**

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، ≤80، `^[a-z0-9][a-z0-9_-]*$`، فريد في الجدول |
| `display_order` | اختياري، 0–10000. **ممنوع مع `attributes`** (422 على `display_order`): الخاصية لا تملك ترتيباً خاصاً بها، وترتيبها يُضبط عند ربطها بنوع العقار (§12.4) |
| `is_active` | اختياري، boolean (افتراضي true) |

**حقول حسب المورد:**

| المورد | الحقل | القواعد |
| --- | --- | --- |
| regions | `parent_id` | اختياري/null، UUID لمنطقة موجودة. في التعديل: 422 على `parent_id` إن كان الأب المختار هو المنطقة نفسها أو إحدى المناطق التابعة لها، أو إن كانت المنطقة المعدَّلة محافظة (`governorate`)، فالمحافظة رأس الشجرة بلا أب. لا تعرض هذه الخيارات في الاختيار أصلاً |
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
| | `display_group` | اختياري: `specification` \| `feature` \| `facility` (افتراضي `specification`) |
| | `icon_key` | اختياري، ≤60، `^[a-z0-9_.-]+$` |
| | `unit` | ≤40 (فقط مع `numeric`) |
| attribute-options | `attribute_definition_id` | مطلوب، يجب أن تكون خاصية من نوع `select` |
| | `label_ar`, `label_en` | مطلوب، ≤160 |

إرسال حقل تحقق لا يناسب `value_type` ← 422 `value_type`.

### 12.3 التعديل

`PATCH /admin/catalog/{resource}/{id}` · **الصلاحية:** `catalog.manage` ← `{ "item": {…} }`

نفس القواعد لكن كل الحقول اختيارية. **لا يمكن تغيير `value_type` لخاصية مربوطة بنوع عقار** (422). لا يوجد حذف؛ استخدم `is_active: false`.

### 12.4 ربط خاصية بنوع عقار

**قراءة الربط الحالي:** `GET /admin/catalog/property-types/{propertyType}/attributes` · **الصلاحية:** `catalog.view` ← `{ property_type, attributes[] }`

الشكل نفسه في مخطط النموذج العام (المثال أدناه)، لكنه يشمل النوع والخصائص والخيارات **المعطّلة** أيضاً، فتعرض شاشة الربط كل ما يمكن تعديله. الخصائص مرتبة بـ `pivot.display_order` ثم `code`، وخيارات كل خاصية بـ `display_order` ثم `code`.

**الحفظ:** `PUT /admin/catalog/property-types/{propertyType}/attributes` · **الصلاحية:** `catalog.manage` · إنشاء أو تحديث الربط (upsert)

| الحقل | القواعد |
| --- | --- |
| `attribute_definition_id` | مطلوب، UUID موجود |
| `is_required` | مطلوب، boolean |
| `is_filterable` | مطلوب، boolean |
| `display_order` | مطلوب، 0–10000 |
| `validation_overrides` | اختياري. `numeric`: `numeric_min`, `numeric_max` · `text`: `text_min_length`, `text_max_length` · غيرها: لا شيء |

**200** ← قراءة الموظفين نفسها بعد الحفظ: كل الخصائص المربوطة بالنوع، والمعطّل منها ظاهر، حتى لو كان النوع نفسه معطّلاً:

```json
{ "data": { "property_type": {…}, "attributes": [ { …attribute, "options": [ … ], "pivot": { … } } ] } }
```

- المسار العام `GET /api/v1/public/catalog/property-types/{propertyType}/attributes` هو ما يراه التطبيق: الخصائص النشطة فقط، ولنوع نشط فقط (404 خلاف ذلك). لا تستخدمه في شاشة الربط.
- لا يوجد مسار لفكّ الربط: العقارات القائمة تحفظ قيمها لكل خاصية، فالفكّ ينتظر قراراً. تعطيل الخاصية (`is_active: false`، §12.3) يخفيها من نماذج كل الأنواع، لا من نوع واحد.

---

## 13. الباقات

الباقة = هوية ثابتة (`code`, الاسم, الترتيب, التفعيل). الشروط التجارية في **نسخ**: `draft` ← `published` ← `retired`. نشر نسخة يحوّل المنشورة السابقة إلى `retired`؛ والاشتراكات القائمة تحتفظ بلقطة شروطها.

**كائن Package:** `{ id, code, name_ar, name_en, is_active, display_order, versions: [PackageVersion] }`

**كائن PackageVersion:**

```json
{
  "id": "uuid", "package_id": "uuid", "package_code": "professional", "version_number": 2,
  "name_ar": "…", "name_en": "Gold",
  "description_ar": null, "description_en": null,
  "price_amount": "150.0000", "price_currency": "USD",
  "duration_days": 30, "listing_limit": 50,
  "featured_credit": 5, "social_publication_quota": 2,
  "includes_verified_badge": true, "includes_search_priority": false,
  "trial_available": true,
  "tagline_ar": null, "tagline_en": null,
  "price_per_listing": { "amount": "3.00", "currency": "USD" }, "is_current": false,
  "status": "published", "published_at": "…"
}
```

- `price_per_listing`: كائن `{ amount, currency }` أو `null` إن كان `listing_limit` صفراً. `amount` = السعر ÷ الحد، مقرّباً نصفياً لأعلى إلى خانتين، ونص لا رقم.
- `package_code`: رمز الباقة الثابت (`code` في كائن Package)، مثل `basic` أو `professional` أو `elite`. التطبيق يختار ألوان بطاقة الباقة حسبه.
- `is_current`: دائماً `false` في ردود اللوحة. الحقل يخص قائمة باقات المكتب في التطبيق (النسخة التي يشترك بها المكتب). لمعرفة النسخة المعروضة للمكاتب الآن استخدم `status = "published"`.

### 13.1 القائمة

`GET /admin/packages` · **الصلاحية:** `packages.view` · **ترقيم:** الشكل C (25) · مع كل النسخ (الأحدث أولاً)

### 13.1.1 عرض باقة

`GET /admin/packages/{package}` · **الصلاحية:** `packages.view` ← `{ "package": Package }`

الباقة مع **كل** نسخها (الأحدث رقماً أولاً). لشاشة تعديل الباقة وروابطها المباشرة. `404` إن لم توجد.

### 13.2 إنشاء باقة

`POST /admin/packages` · **الصلاحية:** `packages.manage` · **201** ← `{ "package": Package }` (بدون `versions`؛ استخدم §13.1.1 لعرضها)

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، 2–64، `^[a-z0-9_]+$`، فريد (422 `code` عند التكرار) |
| `name_ar`, `name_en` | مطلوب، 2–255 |
| `is_active` | اختياري |
| `display_order` | اختياري، 0–65535 |

### 13.3 تعديل باقة / إيقافها

`PATCH /admin/packages/{package}` · **الصلاحية:** `packages.manage`

حقول اختيارية: `name_ar`, `name_en`, `is_active`, `display_order`. **`code` و `created_by` ممنوعان.** `is_active: false` يمنع الاشتراكات الجديدة فقط دون المساس بالقائمة. الاستجابة بدون `versions`.

### 13.4 إنشاء نسخة (مسودة)

`POST /admin/packages/{package}/versions` · **الصلاحية:** `packages.manage` · **201** ← `{ "package_version": PackageVersion }`

| الحقل | القواعد |
| --- | --- |
| `name_ar`, `name_en` | مطلوب، 2–255 |
| `description_ar`, `description_en` | اختياري/null، ≤2000 |
| `tagline_ar`, `tagline_en` | اختياري/null، ≤120 (سطر قصير تحت اسم الباقة في التطبيق) |
| `price_amount` | مطلوب، حتى 4 خانات عشرية، ≥0 |
| `price_currency` | مطلوب: `USD` فقط (BR-31)؛ غيرها ← 422 |
| `duration_days` | مطلوب، 1–3650 |
| `listing_limit` | مطلوب، 0–100000 |
| `featured_credit`, `social_publication_quota` | اختياري، 0–100000 |
| `includes_verified_badge`, `includes_search_priority`, `trial_available` | اختياري، boolean |
| `package_id`, `version_number`, `status`, `published_at`, `created_by` | ممنوعة |

422 `version_number` عند تزامن — أعد المحاولة.

### 13.5 تعديل مسودة

`PATCH /admin/packages/versions/{version}` · **الصلاحية:** `packages.manage` · نفس الحقول اختيارياً · **409 `PACKAGE_VERSION_NOT_DRAFT`** إن لم تكن `draft`.

### 13.6 نشر نسخة

`POST /admin/packages/versions/{version}/publish` · **الصلاحية:** `packages.manage` · بلا جسم · **409 `PACKAGE_VERSION_NOT_DRAFT`** إن لم تكن `draft`.

---

## 14. الاشتراكات

**كائن Subscription:**

```json
{
  "id": "uuid", "organization_id": "uuid", "package_version_id": "uuid", "package_id": "uuid",
  "package_code": "professional",
  "origin": "manual", "status": "active", "grants_entitlement": true,
  "starts_at": "…", "ends_at": "…", "activated_at": "…", "expired_at": null,
  "price": { "amount": "59.0000", "currency": "USD" },
  "duration_days": 30, "days_remaining": 12, "period_progress": 0.6,
  "package": { "name_ar": "…", "name_en": "Gold", "version_number": 2 },
  "counters": {
    "listing_limit": 50,
    "featured_credit": { "total": 5, "used": 1, "remaining": 4 },
    "social_publication_quota": { "total": 2, "used": 0, "remaining": 2, "period_end": "2027-01-28T10:00:00.000000Z" }
  },
  "features": { "verified_badge": true, "search_priority": false },
  "scheduled_change": null
}
```

- `origin`: `trial` \| `manual` \| `paid`؛ `price` و `duration_days` من لقطة الشروط وقت الاشتراك.
- حذف حساب مالك المكتب يُلغي اشتراكاته `active` و`scheduled` (`status: cancelled` مع `cancelled_at`) ويسجّل في سجلّ الاشتراك (§14.1.1) حدث `subscription.cancelled` بالبيانات `{ reason: "account_deleted" }`. ويلغي معه التخفيضات المجدولة، وينهي ترويجات المكتب وعقاراته (`cancellation_reason: account_deleted`)، ويلغي طلبات النشر على السوشال `new`/`scheduled`، ويسحب الخصومات الخاصة. والمكتب نفسه يصبح `account_status: suspended` (حدث التدقيق `organization.closed_by_account_deletion`).
- `period_progress`: نسبة المنقضي من المدة (0–1)، و `days_remaining` بالأيام مقرّبة للأعلى.
- حقول قد تكون `null`: `package_code` (إن حُذفت الباقة)، `starts_at` و`ends_at` و`activated_at` و`expired_at`، `price` و`duration_days` (إن خلت لقطة الشروط منهما)، `days_remaining` (بلا `ends_at`)، `period_progress` (بلا بداية أو نهاية)، وحقول `package` الثلاثة. اعرض «—» مكان القيمة الفارغة.
- `counters.social_publication_quota.period_end`: نهاية نافذة العدّ الشهرية الحالية لمنشورات السوشال. بعدها يعود `used` إلى الصفر.
- `scheduled_change` (D2): تخفيض باقة ينتظر التجديد، أو `null`. يظهر فقط على اشتراك `active`:
  `{ "id", "kind": "downgrade", "package_version_id", "package_id", "name_ar", "name_en", "listing_limit", "effective_at", "requested_at", "keep_listing_ids" }`. `keep_listing_ids` قائمة العقارات التي اختار المكتب إبقاءها ظاهرة، أو `null` إن ترك الاختيار للأحدث.

### 14.1 القائمة

`GET /admin/subscriptions` · **الصلاحية:** `subscriptions.view` · **ترقيم:** الشكل C (25) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `organization_id` | UUID |
| `status` | `scheduled` \| `active` \| `expired` \| `cancelled` |

كل صف في `data.items.data[]` يحمل فوق كائن Subscription الحقل `organization: { id, commercial_name }` (أو `null` إن لم يعد المكتب موجوداً)، فتعرض القائمة اسم المكتب دون طلب لكل صف.

### 14.1.1 عرض اشتراك وسجلّه

`GET /admin/subscriptions/{subscription}` · **الصلاحية:** `subscriptions.view`

```json
{
  "data": {
    "subscription": Subscription,
    "organization": { "id": "uuid", "commercial_name": "مكتب النور", "verification_status": "verified", "account_status": "active" },
    "events": [
      { "id": "uuid", "event": "subscription.downgrade_scheduled", "metadata": { "target_package_version_id": "uuid", "effective_at": "…" }, "actor_type": "customer", "actor_id": "uuid", "occurred_at": "…" },
      { "id": "uuid", "event": "subscription.activated_manually", "metadata": { "duration_days": 30, "reason": "…" }, "actor_type": null, "actor_id": null, "occurred_at": "…" }
    ]
  }
}
```

- `events` هو السجل الزمني للاشتراك، **الأحدث أولاً**. القيم الممكنة لـ `event`: `subscription.trial_claimed`، `subscription.started_at_launch`، `subscription.started`، `subscription.activated_manually`، `subscription.activated_by_payment`، `subscription.upgraded_by_payment`، `subscription.renewed_by_payment`، `subscription.downgrade_scheduled`، `subscription.downgrade_cancelled`، `subscription.downgrade_applied`، `subscription.expired`، `subscription.cancelled`. أحداث الدفع والتخفيض تظهر فقط حين تُفتح بواباتها (D2/D3). حدث غير معروف للوحة يُعرض باسمه كما هو.
- `actor_type`: `customer` \| `staff` \| `null` (حدث آلي، أو إجراء موظف مسجَّل في سجل التدقيق باسمه). `metadata` كائن يختلف حسب الحدث؛ اعرضه كتفاصيل إضافية.
- `organization` قد تكون `null` إن حُذف المكتب.

### 14.1.2 إلغاء تخفيض مجدول (D2 — مغلق افتراضياً)

`DELETE /admin/subscriptions/{subscription}/scheduled-change` · **الصلاحية:** `subscriptions.activate_manually` · خلف البوابة `INSIDE_FEATURE_SUBSCRIPTION_CHANGES` (404 ما دامت مغلقة)

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 (يُحفظ في سجل التدقيق) |

**200** ← `{ "subscription": Subscription }` مع `scheduled_change: null`.

- يُسجَّل حدث `subscription.downgrade_cancelled` بـ `actor_type: staff`، وحدث تدقيق بالاسم نفسه مع السبب.
- **404 `SCHEDULED_CHANGE_NOT_FOUND`** إن لم يكن للاشتراك تخفيض منتظر.
- لا يُرسل إشعار للمكتب؛ بطاقة الباقة في التطبيق تتوقف عن عرض التخفيض.

### 14.2 التفعيل اليدوي

`POST /admin/subscriptions/manual-activation` · **الصلاحية:** `subscriptions.activate_manually` · **201** ← `{ "subscription": Subscription }`

| الحقل | القواعد |
| --- | --- |
| `organization_id` | مطلوب، UUID موجود (404 إن لم يوجد) |
| `package_version_id` | مطلوب، UUID (نسخة غير موجودة ← **404**) |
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

كل صف في `data.items.data[]` يحمل فوق كائن SpecialDiscount الحقل `organization: { id, commercial_name }` (أو `null`).

### 15.1.1 عرض خصم

`GET /admin/discounts/{discount}` · **الصلاحية:** `discounts.view` ← `{ "special_discount": SpecialDiscount }` · `404` إن لم يوجد.

### 15.2 إنشاء خصم

`POST /admin/discounts` · **الصلاحية:** `discounts.create` · **201** ← `{ "special_discount": SpecialDiscount }`

| الحقل | القواعد |
| --- | --- |
| `organization_id` | مطلوب، مكتب موجود (404 خلاف ذلك) |
| `package_version_id` | مطلوب، UUID لنسخة باقة **منشورة** (`status: published`). المسودة والمنسحبة ← 422 على `package_version_id`، لأن المكتب لا يستطيع شراء غيرها. اعرض في الاختيار النسخ المنشورة فقط |
| `discount_type` | مطلوب: `percentage` \| `fixed_amount` |
| `percentage` | مطلوب ومسموح فقط مع `percentage`؛ >0 و ≤100، حتى خانتين |
| `amount` | مطلوب ومسموح فقط مع `fixed_amount`؛ >0، حتى 4 خانات |
| `amount_currency` | مطلوب ومسموح فقط مع `fixed_amount`؛ `USD` فقط (BR-31) |
| `max_uses` | اختياري، 1–1000 (افتراضي 1) |
| `valid_from` | مطلوب، تاريخ |
| `valid_until` | مطلوب، بعد `valid_from` |
| `note` | اختياري، ≤1000 |

> UC-42 خطوة 4: يُشعَر صاحب المكتب مرة واحدة بالعرض (`subscription.special_discount_offered`، data: `special_discount_id`, `package_version_id`, `package_ar`, `package_en`, `discount` مثل `15%` أو `20 USD`, `valid_until`). شكل الاستجابة لم يتغير.

### 15.3 إلغاء خصم

`POST /admin/discounts/{discount}/revoke` · **الصلاحية:** `discounts.create` · بلا جسم · idempotent ← `{ "special_discount": … }`

---

## 16. الترويج اليدوي والمدفوع

ترويج مكتب أو أحد عقاراته في الصفحة الرئيسية أو نتائج البحث لمدة محددة. يُنشئه المدير يدوياً (`source: manual`)، أو يشتريه المكتب من التطبيق (`source: paid`، FR-OFC-09، D3 خلف `INSIDE_FEATURE_PAID_PROMOTIONS` و `INSIDE_FEATURE_PAYMENTS`).

**كائن Promotion:**

```json
{
  "id": "uuid", "target_type": "organization", "target_id": "uuid",
  "placement": "home", "source": "manual", "status": "active",
  "reason": "…", "starts_at": "…", "ends_at": "…", "created_by": "uuid",
  "payment_id": null, "purchased_by_user_id": null,
  "cancelled_at": null, "cancelled_by": null, "cancellation_reason": null,
  "created_at": "…"
}
```

- `status` محسوبة: `scheduled` (لم يبدأ) · `active` · `ended` · `cancelled`.
- `target_type`: `organization` \| `listing`. المدير يروّج يدوياً أي عقار ظاهر للعامة (UC-43 أ1)، والمكتب يشتري ترويجاً لعقار من عقاراته.
- `source`: `manual` \| `paid`. للمدفوع: `created_by = null`، و `payment_id` و `purchased_by_user_id` معبّآن (الدفعة في §31.3). يمكن إلغاء المدفوع بـ §16.3 **دون أي استرداد آلي**.
- حدث التدقيق للمدفوع: `promotion.activated_by_payment` (بلا فاعل).

### 16.1 القائمة

`GET /admin/promotions` · **الصلاحية:** `promotions.view` · **ترقيم:** الشكل A · الأحدث بدءاً

| Query | القواعد |
| --- | --- |
| `target_id` | UUID |
| `target_type` | `organization` \| `listing` |
| `placement` | `home` \| `search` |
| `status` | `scheduled` \| `active` \| `ended` \| `cancelled` |
| `source` | `manual` \| `paid` (شاشة الترويج المدفوع: `source=paid`) |
| `payment_id` | UUID الدفعة (للانتقال من §31.3 إلى الترويج) |
| `page`, `per_page` | ≤100 (افتراضي 20) |

كل صف يحمل فوق كائن Promotion حقلين لعرض الهدف بالاسم:

- `organization: { id, commercial_name } | null`: المكتب المروَّج، أو المكتب الناشر للعقار المروَّج. `null` لعقار مالكه فرد.
- `listing: { id, reference, title_ar, title_en } | null`: فقط حين `target_type = listing`.

### 16.1.1 عرض ترويج

`GET /admin/promotions/{promotion}` · **الصلاحية:** `promotions.view` ← `{ "promotion": Promotion }` مع `organization` و `listing` كما في §16.1 · `404` إن لم يوجد.

### 16.2 تفعيل ترويج

`POST /admin/promotions` · **الصلاحية:** `promotions.activate_manually` · **201** ← `{ "promotion": Promotion }`

| الحقل | القواعد |
| --- | --- |
| `target_type` | مطلوب: `organization` \| `listing` |
| `target_id` | مطلوب، UUID المكتب أو العقار |
| `placement` | مطلوب: `home` \| `search` |
| `starts_at` | اختياري، اليوم أو بعده (افتراضي: الآن) |
| `duration_days` | مطلوب، 1–365 |
| `reason` | مطلوب، 3–1000 |
| `source`, `ends_at` | ممنوعة (`ends_at` = `starts_at + duration_days`) |

| خطأ 422 | السبب |
| --- | --- |
| `target_id` | المكتب غير موجود أو غير موثّق أو موقوف، أو العقار غير موجود أو غير ظاهر للعامة (غير منشور، مخفي، مؤرشف، أو منتهي) |
| `starts_at` | يوجد ترويج متداخل لنفس الهدف في نفس الموضع |

- الترويج اليدوي قرار إداري، فلا تحدّه سعة المواضع المدفوعة.
- العقار المروّج في `search` يتصدّر نتائج البحث مع `is_promoted: true`، وفي `home` يظهر ضمن `promoted` في الصفحة الرئيسية. `GET /public/promotions` يعرض المكاتب المروّجة فقط.

### 16.3 إلغاء ترويج

`POST /admin/promotions/{promotion}/cancel` · **الصلاحية:** `promotions.activate_manually`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |

**409 `PROMOTION_NOT_CANCELLABLE`** إن لم تكن الحالة `scheduled` أو `active`.

---

## 17. شروط الوساطة

نسخ مرقّمة بلغتين. دورة الحياة: `draft` ← `published` ← `retired`. نسخة منشورة واحدة في أي وقت؛ النشر يُقاعد السابقة، ويُطلب من المالكين قبول النسخة الجديدة.

**كائن TermsVersion:**

```json
{
  "id": "uuid", "version_number": 3,
  "title_ar": "…", "title_en": "…", "body_ar": "…", "body_en": "…",
  "status": "draft", "body_hash": "sha256…",
  "effective_on": "2027-01-01",
  "published_at": null, "retired_at": null,
  "consents_count": 0
}
```

- `effective_on` (UC-47): تاريخ سريان النسخة `YYYY-MM-DD` يُعرض مع الشروط. اختياري في المسودة؛ عند النشر يبقى ما حُدد، وإلا يصبح يوم النشر. النسخة المنشورة قبل هذه الإضافة أخذت يوم نشرها. النشر نفسه فوري، والتاريخ لا يؤخّره.
- سجلات التدقيق `brokerage_terms.drafted` / `updated` / `published` تحفظ القيم قبل وبعد (`title_ar`, `title_en`, `effective_on`, `body_hash`؛ وللنشر `status` و`published_at`)، والنشر يحمل `retired_version_id` للنسخة التي قوعدت.

### 17.1 القائمة

`GET /admin/brokerage-terms` · **الصلاحية:** `brokerage_terms.view` · **ترقيم:** الشكل C (25) · الأحدث رقماً أولاً

| Query | القواعد |
| --- | --- |
| `status` | اختياري: `draft` \| `published` \| `retired` |
| `page`, `per_page` | ≤100 |

### 17.2 إنشاء مسودة

`POST /admin/brokerage-terms` · **الصلاحية:** `brokerage_terms.manage` · **201** ← `{ "terms_version": TermsVersion }`

| الحقل | القواعد |
| --- | --- |
| `title_ar`, `title_en` | مطلوب، 3–255 |
| `body_ar`, `body_en` | مطلوب، ≥20 حرفاً |
| `effective_on` | اختياري، `YYYY-MM-DD`، اليوم أو بعده، أو `null` |
| `version_number`, `status`, `body_hash`, `published_at`, `retired_at`, `created_by`, `published_by` | ممنوعة |

409 `TERMS_VERSION_NUMBER_TAKEN` إن أُنشئت مسودتان في اللحظة نفسها؛ أعد المحاولة. استجابات الإنشاء والتعديل والنشر **لا تحمل** `consents_count` (القائمة والعرض فقط).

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

### 17.8 البحث في سجل الموافقات (بالمالك أو بالعقار)

`GET /admin/brokerage-terms/consents` · **الصلاحية:** `brokerage_terms.view` · **ترقيم:** الشكل A (25) · الأحدث موافقةً أولاً

يغطي **كل النسخ** معاً (UC-47 أ1: «يبحث عن مالك أو عقار فيعرض النظام النسخة التي وافق عليها ووقت الموافقة»).

| Query | القواعد |
| --- | --- |
| `user_id` | UUID المالك: كل موافقاته عبر النسخ |
| `listing_id` | UUID العقار: الموافقة (أو الموافقات) التي قُدّمت بها نسخ هذا العقار |
| `listing_reference` | رقم العقار المرجعي (تطابق تام، ≤32) بدل `listing_id` |
| `terms_version_id` | UUID نسخة واحدة |
| `page`, `per_page` | ≤100 (افتراضي 25) |

كل عنصر = عنصر §17.7 مع:

```json
{
  "owner": { "id": "uuid", "display_name": "أحمد" , "phone_masked": "+963*******56" },
  "listings": [{ "id": "uuid", "reference": "LST-00412345" }]
}
```

- `owner` قد يكون `null` (حساب محذوف)، و `display_name` قد يكون `null` (عميل بلا اسم). الرقم الكامل لا يُرسل هنا؛ اكشفه من صفحة العميل (§10.4) إن لزم.
- `listings`: العقارات التي قُدّمت إحدى نسخها للمراجعة بهذه الموافقة. الفلاتر تُجمع بـ AND.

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

عنصر (حقول ثابتة): `{ id, base_currency, quote_currency, rate: "3.6725000000" (نص عشري بعشر خانات), effective_at, created_by, reason, created_at, updated_at }`. POST يعيد الشكل نفسه.

### 18.4 أسعار الصرف — إضافة سعر

`POST /admin/settings/exchange-rates` · **الصلاحية:** `exchange_rates.manage` · **201** ← `{ "exchange_rate": {…} }`

| الحقل | القواعد |
| --- | --- |
| `base_currency` | مطلوب، 3 أحرف لاتينية |
| `quote_currency` | مطلوب، 3 أحرف، مختلفة عن الأساس |
| `rate` | مطلوب، >0، حتى 10 خانات عشرية. الرقم الصحيح مقبول (`13000` أو `"13000"`)، وكذلك `"13000.50"`. أرسل القيمة التي فيها كسور نصاً حتى لا تفقد دقتها في JSON |
| `effective_at` | مطلوب، تاريخ/وقت |
| `reason` | مطلوب، 3–1000 |

> السجلات **إضافية فقط** (لا تعديل ولا حذف). لتصحيح سعر، أضف سعراً جديداً بتاريخ سريان لاحق. تكرار نفس (الزوج + `effective_at`) ← **422** على `effective_at`.

### 18.5 قنوات المساعدة والدعم

القنوات التي يعرضها التطبيق في «المساعدة والدعم» (Figma 1:7327) وفي أزرار التواصل: هاتف، واتساب، بريد، وساعات العمل. صف واحد في الخادم. الحقل الفارغ في اللوحة يعود إلى إعداد النشر (`INSIDE_CONTACT_*` وساعات الدعم). الحقل غير المضبوط في اللوحة ولا في الإعداد يبقى `null`، والتطبيق يخفي مربعه. لا يُخترع رقم.

| الطريقة | المسار | الصلاحية |
| --- | --- | --- |
| GET | `/admin/settings/support-contact` | `settings.view` |
| PATCH | `/admin/settings/support-contact` | `settings.manage` |

**200** لكلا المسارين:

```json
{
  "stored": {
    "phone": null,
    "whatsapp": "+963 955 000 000",
    "email": null,
    "hours_ar": "الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا",
    "hours_en": null
  },
  "effective": {
    "phone": "+963944000000",
    "whatsapp": "+963 955 000 000",
    "whatsapp_url": "https://wa.me/963955000000",
    "email": "support@inside.sy",
    "hours_ar": "الفريق متاح من السبت للخميس، 9 الصبح لـ 6 المسا",
    "hours_en": null
  },
  "updated_at": "2026-12-29T11:16:54.000000Z"
}
```

- `stored`: ما حفظه الفريق. `null` يعني الاعتماد على الإعداد.
- `effective`: ما يصل للتطبيق عبر `GET /api/v1/public/support`، مع `whatsapp_url` المشتق من رقم واتساب.
- `updated_at`: `null` قبل أول حفظ.

`PATCH` يقبل أي مجموعة جزئية من الحقول الخمسة. لمسح حقل والعودة إلى إعداد النشر أرسل `null`. ساعات العمل تقبل أيضاً نصاً فارغاً فيُحفظ `null`. الهاتف وواتساب والبريد لا يقبلون النص الفارغ.

| الحقل | القواعد |
| --- | --- |
| `phone`, `whatsapp` | اختياري، `null` مسموح، ≤40، أرقام مع `+` ومسافات وأقواس وشرطات، 6–40 محرفاً |
| `email` | اختياري، بريد صالح، ≤160 |
| `hours_ar`, `hours_en` | اختياري، ≤120 |

| خطأ | السبب |
| --- | --- |
| 403 | العرض بلا `settings.view`، أو التعديل بلا `settings.manage` |
| 422 | هاتف أو واتساب أو بريد غير صالح |

حدث التدقيق: `settings.support_contact_updated`.

مسار اللوحة يحتاج جدول `support_contact_settings`. حتى تُرحَّل الهجرة يبقى التطبيق يقرأ إعداد النشر فقط.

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
  "actor_type": "Modules\\Identity\\Infrastructure\\Persistence\\Models\\StaffUser",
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

## 20. مراجعة الإعلانات

طوابير المراجعة (FR-ADM-01): إعلانات **جديدة** وإعلانات **معدّلة**، والإعلانات **المكررة** المكتشفة آلياً، والإعلانات **المُبلَّغ عنها**، وقائمة **أسباب الرفض** القابلة للتعديل. طابور توثيق المكاتب نفسه يُخدَم من §11؛ هنا يظهر عدده فقط.

**دورة العمل:** افتح المهمة ← `claim` (حجز 15 دقيقة يعيد `claim_token`) ← `decision` بنفس `claim_token`. أثناء الحجز تكون المهمة **للقراءة فقط** لباقي المراجعين (`read_only: true`). القرار يُطبَّق مرة واحدة فقط.

**كائن ReviewTask** (يُرجع في القائمة والعرض والحجز والقرار):

```json
{
  "id": "uuid",
  "queue": "edited",
  "status": "open",
  "listing_id": "uuid",
  "revision_id": "uuid",
  "submitted_at": "2026-12-10T08:00:00.000000Z",
  "claimed_by": "uuid",
  "claim_expires_at": "2026-12-10T09:15:00.000000Z",
  "read_only": false,
  "decision": null,
  "reason_code": null,
  "reason_note": null,
  "decided_at": null,
  "review_seconds": null
}
```

- `claimed_by` و `claim_expires_at` تكون `null` إن لم يكن هناك حجز **ساري**.
- `read_only = true` إن كانت المهمة محجوزة لموظف آخر، أو لم تعد `open`.
- `review_seconds` = الثواني من التقديم إلى القرار (مؤشر زمن المراجعة).

### 20.1 أحجام الطوابير

`GET /admin/reviews/summary` · **الصلاحية:** `listings.review` · بلا ترقيم

```json
{
  "data": {
    "queues": { "new": 12, "edited": 4, "duplicates": 3, "reported": 2, "offices": 5 }
  }
}
```

> `reported` يظهر فقط لمن يملك `listing_reports.manage`، و `offices` فقط لمن يملك `organizations.review`. من لا يملك الصلاحية لا يصله المفتاح أصلاً (وليس صفراً)، كما في عدّادات الشريط الجانبي.

| المفتاح | ماذا يعدّ |
| --- | --- |
| `new` | مهام `open` في طابور `new` |
| `edited` | مهام `open` في طابور `edited` |
| `duplicates` | مرشّحو تكرار بحالة `open` |
| `reported` | عدد **الإعلانات** (وليس البلاغات) التي عليها بلاغ مفتوح · يتطلب `listing_reports.manage` |
| `offices` | طلبات توثيق مكاتب `pending` · يتطلب `organizations.review` |

### 20.2 قائمة مهام المراجعة

`GET /admin/reviews` · **الصلاحية:** `listings.review` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم تقديماً أولاً

| Query | القواعد |
| --- | --- |
| `queue` | `new` \| `edited` (بدونه: الطابوران معاً) |
| `status` | `open` (افتراضي) \| `decided` \| `cancelled` |
| `page` | ≥1 |

> `cancelled`: مهمة أُغلقت تلقائياً لأن الإعلان أُرشف (بيع/تأجير من الناشر، أو حذف حساب المالك) قبل حسمها. الأرشفة نهائية فلا يمكن اتخاذ قرار عليها، ويُلغى معها أي حجز قائم.

كل عنصر = ReviewTask.

### 20.3 شاشة مراجعة مهمة

`GET /admin/reviews/{task}` · **الصلاحية:** `listings.review`

لا تحجز المهمة؛ استدعِ `claim` قبل القرار.

```json
{
  "data": {
    "task": ReviewTask,
    "listing": {
      "id": "uuid", "reference": "LST-00412345", "publisher_type": "owner",
      "organization_id": null, "owner_user_id": "uuid"
    },
    "submitted": {
      "id": "uuid",
      "revision_number": 3,
      "payload": {
        "property_type_id": "uuid", "purpose_id": "uuid", "region_id": "uuid", "neighborhood_id": "uuid",
        "title_ar": "…", "title_en": "…", "description": "…", "address_line": "…",
        "price_amount": "250000", "price_currency": "USD", "rooms": 3, "floor": 2,
        "furnishing": "furnished", "area_sqm": 140, "bathrooms": 2,
        "attributes": { "<attribute_definition_uuid>": "value" }
      },
      "images": [
        { "id": "uuid", "content_hash": "sha256…", "display_order": 0,
          "original_url": "https://…/api/v1/admin/listings/{listing}/images/{image}/original" }
      ]
    },
    "approved": { "…": "نفس شكل submitted للنسخة المعتمدة حالياً، أو null لإعلان جديد" },
    "changes": {
      "price_amount": { "before": "260000", "after": "250000" },
      "images": { "before": { "count": 8 }, "after": { "count": 9, "added": 2, "removed": 1 } }
    },
    "duplicates": [
      { "id": "uuid", "similar_listing_id": "uuid", "score": "0.8500",
        "signals": { "images": 1, "area": 1, "price": 0, "description": 0.72 } }
    ],
    "open_reports": 0
  }
}
```

- `approved` و `changes` = `null` لإعلان لم يُعتمد من قبل (طابور `new`).
- `changes` يحوي فقط الحقول التي تغيّرت بين المعتمد والمقدَّم (حقول المحتوى + `attributes`)، ومفتاح `images` إن تغيّرت الصور.
- `duplicates` = المرشّحون المفتوحون لهذا الإعلان، الأعلى درجة أولاً.
- `original_url` يتطلب صلاحية `listings.originals.view` (انظر §21.4).

### 20.4 حجز مهمة

`POST /admin/reviews/{task}/claim` · **الصلاحية:** `listings.review` · بلا جسم

**200**

```json
{
  "data": {
    "task": ReviewTask,
    "claim_token": "64 حرف hex",
    "claim_expires_at": "2026-12-10T09:15:00.000000Z"
  }
}
```

- مدة الحجز **15 دقيقة**. إعادة الحجز من نفس الموظف تمدّده وتُصدر `claim_token` **جديداً** يُبطل القديم.
- احتفظ بـ `claim_token` في حالة الصفحة؛ لا يمكن استرجاعه لاحقاً.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_TASK_CLOSED` | المهمة ليست `open` |
| 409 `REVIEW_TASK_LOCKED` | محجوزة حالياً لمراجع آخر |

### 20.5 تحرير الحجز

`POST /admin/reviews/{task}/release` · **الصلاحية:** `listings.review` · بلا جسم ← `{ "task": ReviewTask }`

يُلغي الحجز فقط إن كان لك؛ خلاف ذلك يعيد المهمة كما هي دون خطأ.

### 20.6 قرار المراجعة

`POST /admin/reviews/{task}/decision` · **الصلاحية:** `listings.review` + (`listings.approve` للموافقة | `listings.reject` للرفض وطلب التعديل)

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `approve` \| `reject` \| `request_changes` |
| `claim_token` | مطلوب، 64 حرفاً (من `claim`) |
| `reason_code` | مطلوب إن لم يكن `approve`؛ ≤80؛ يجب أن يكون `code` سبب رفض **نشط** (§20.11) |
| `note` | اختياري، ≤2000 (يُرسل للناشر كسبب) |

**200** ← `{ "task": ReviewTask }` بحالة `decided`.

**الأثر:**

| القرار | الإعلان | النسخة | إشعار الناشر |
| --- | --- | --- | --- |
| `approve` | `published`، ويُنسخ المحتوى للإعلان، وتُسجَّل تغيّرات السعر، وتُحدَّد أول دورة إتاحة. إعلان مكتب بلا باقة فعّالة يُخفى بسبب `subscription` | `approved` (والمعتمدة السابقة `superseded`) | `listing.approved` |
| `reject` | إعلان جديد ← `rejected`. تعديل على إعلان منشور: يبقى المحتوى المعتمد ظاهراً | `rejected` | `listing.rejected` |
| `request_changes` | إعلان جديد ← `changes_requested`. تعديل: يبقى المعتمد ظاهراً | `changes_requested` | `listing.changes_requested` |

| خطأ | السبب |
| --- | --- |
| 422 `VALIDATION_ERROR` | حقول ناقصة (يُفحص قبل الصلاحية) |
| 403 | لا تملك `listings.approve` / `listings.reject` المناسبة |
| 422 `UNKNOWN_REJECTION_REASON` | `reason_code` غير موجود أو غير نشط |
| 409 `REVIEW_TASK_CLOSED` | المهمة ليست `open` |
| 409 `REVIEW_CLAIM_REQUIRED` | لا يوجد حجز ساري لك، أو `claim_token` خاطئ/قديم (احجز من جديد) |
| 409 `STALE_REVISION` | النسخة لم تعد هي المعلّقة على الإعلان |
| 409 `INVALID_LISTING_TRANSITION` | الإعلان مؤرشف |

### 20.7 قائمة الإعلانات المكررة

`GET /admin/reviews/duplicates` · **الصلاحية:** `listings.review` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأعلى درجة أولاً

| Query | القواعد |
| --- | --- |
| `status` | `open` (افتراضي) \| `confirmed` \| `dismissed` |
| `page` | رقم الصفحة |

```json
{
  "id": "uuid",
  "listing_id": "uuid",
  "similar_listing_id": "uuid",
  "score": "0.8500",
  "signals": { "images": 1, "area": 1, "price": 0, "description": 0.72 },
  "status": "open",
  "claimed_by": null,
  "claim_expires_at": null,
  "read_only": false,
  "created_at": "…",
  "decided_at": null,
  "review_seconds": null
}
```

- `claimed_by` / `claim_expires_at` / `read_only`: حالة الحجز كما في §20.7.1. `review_seconds` = من `created_at` حتى `decided_at` (FR-ADM-01 م.ق-3)، و`null` قبل القرار.
- `listing_id` = الإعلان الأحدث الذي قُدّم، و `similar_listing_id` = الإعلان القائم المشابه له.
- `score` بين 0 و 1 (نص بأربع خانات). `signals`: تطابق صورة (0/1)، تقارب المساحة (0/1)، تقارب السعر بنفس العملة (0/1)، تشابه العنوان والوصف (0–1).

### 20.7.1 حجز مرشّح تكرار وتحريره

`POST /admin/reviews/duplicates/{candidate}/claim` · `POST /admin/reviews/duplicates/{candidate}/release` · **الصلاحية:** `listings.reject` (من يستطيع الحسم فقط) · بلا جسم

FR-ADM-01 م.ق-4: افتح المرشّح بـ `claim` فيُحجز لك **15 دقيقة**؛ يراه غيرك `read_only = true` ولا يستطيع حسمه. استدعاء `claim` ثانية يمدد حجزك، و`release` يحرره (ولا يمسّ حجز غيرك).

**200** ← `{ "candidate": <عنصر §20.7> }`

- الحجز اختياري ولا يحتاج `claim_token` (بخلاف مهام المراجعة §20.4): مرشّح غير محجوز يُحسم مباشرة، والمحجوز لغيرك يُرفض.
- الحسم يزيل الحجز.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجزه |
| 409 `DUPLICATE_ALREADY_DECIDED` | المرشّح ليس `open` |

### 20.8 قرار التكرار

`POST /admin/reviews/duplicates/{candidate}/decision` · **الصلاحية:** `listings.reject` (لكلا القرارين)

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `confirmed` \| `dismissed` |

**200** ← `{ "candidate": { "id": "uuid", "status": "confirmed" } }`

- `confirmed`: يُخفى الإعلان `listing_id` لسبب `moderation` (لا يُحذف). لإظهاره لاحقاً: §21.5.
- `dismissed`: يبقى الإعلانان كما هما.

| خطأ | السبب |
| --- | --- |
| 409 `DUPLICATE_ALREADY_DECIDED` | المرشّح ليس `open` |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجز المرشّح (§20.7.1) |

> سجل التدقيق `listing.duplicate_decided`: قبل `{ candidate_status: "open" }` ← بعد `{ candidate_status, listing_hidden_for_moderation }`، والبيانات الوصفية تحمل `similar_listing_id`.

### 20.9 البلاغات

`GET /admin/reviews/reports` · **الصلاحية:** `listing_reports.manage` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم أولاً

| Query | القواعد |
| --- | --- |
| `status` | `open` (افتراضي) \| `resolved` |
| `listing_id` | UUID |
| `page` | رقم الصفحة |

```json
{
  "id": "uuid",
  "listing_id": "uuid",
  "reason": "incorrect_price",
  "description": null,
  "status": "open",
  "resolution": null,
  "resolution_note": null,
  "claimed_by": null,
  "claim_expires_at": null,
  "read_only": false,
  "created_at": "…",
  "resolved_at": null,
  "review_seconds": null
}
```

- `claimed_by` / `claim_expires_at` / `read_only`: حالة الحجز (§20.9.1). `review_seconds` = من `created_at` حتى `resolved_at`، و`null` قبل المعالجة.

هوية المُبلِّغ لا تُعرض. `reason` ∈ `unavailable`, `incorrect_price`, `images_not_matching`, `duplicate`, `suspected_fraud`, `other`. `description` إلزامي من التطبيق فقط مع `other`.

### 20.9.1 حجز بلاغ وتحريره

`POST /admin/reviews/reports/{report}/claim` · `POST /admin/reviews/reports/{report}/release` · **الصلاحية:** `listing_reports.manage` · بلا جسم

FR-ADM-01 م.ق-4: المعالجة تُغلق كل بلاغات الإعلان معاً، لذلك حجز بلاغ واحد **يحجز كل البلاغات المفتوحة على نفس الإعلان** لمدة **15 دقيقة**. استدعاء `claim` ثانية يمدد الحجز، و`release` يحرر حجزك فقط.

**200** ← `{ "report": <عنصر §20.9> }`

- الحجز اختياري ولا يحتاج `claim_token`: بلاغ غير محجوز يُعالج مباشرة، أما إن كان أي بلاغ مفتوح على الإعلان محجوزاً لغيرك فتُرفض المعالجة.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجز بلاغات هذا الإعلان |
| 409 `REPORT_ALREADY_RESOLVED` | البلاغ ليس `open` |

### 20.10 معالجة بلاغ

`POST /admin/reviews/reports/{report}/resolve` · **الصلاحية:** `listing_reports.manage`

| الحقل | القواعد |
| --- | --- |
| `action` | مطلوب: `dismissed` \| `listing_hidden` |
| `note` | مطلوب، 3–1000 |

**200** ← `{ "resolved_reports": 3, "action": "listing_hidden" }`

- المعالجة تُغلق **كل** البلاغات المفتوحة على نفس الإعلان، و `resolved_reports` = عددها.
- `listing_hidden` يُخفي الإعلان لسبب `moderation`.

| خطأ | السبب |
| --- | --- |
| 409 `REPORT_ALREADY_RESOLVED` | البلاغ ليس `open` |
| 409 `REVIEW_TASK_LOCKED` | مراجع آخر يحجز بلاغات الإعلان (§20.9.1) |

> سجل التدقيق `listing.reports_resolved`: قبل `{ reports_status: "open" }` ← بعد `{ reports_status: "resolved", resolution, resolution_note, listing_hidden_for_moderation }`، والبيانات الوصفية تحمل `report_id`.

### 20.11 أسباب الرفض — القائمة

`GET /admin/reviews/rejection-reasons` · **الصلاحية:** `listings.review` · بلا ترقيم · تشمل غير النشطة · مرتّبة بـ `display_order` ثم `code`

```json
{
  "data": {
    "items": [
      { "id": "uuid", "code": "incorrect_price", "label": { "ar": "السعر غير صحيح", "en": "Incorrect price" }, "is_active": true, "display_order": 2 }
    ]
  }
}
```

الأسباب الافتراضية: `incomplete_information`, `images_not_matching`, `incorrect_price`, `duplicate_listing`, `contact_details_in_content`, `prohibited_content`, `other`.

> في نموذج القرار اعرض الأسباب ذات `is_active: true` فقط؛ غير النشط يُرفض بـ `UNKNOWN_REJECTION_REASON`.

### 20.12 أسباب الرفض — إضافة

`POST /admin/reviews/rejection-reasons` · **الصلاحية:** `rejection_reasons.manage` · **201** ← `{ "reason": RejectionReason }`

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، ≤80، `^[a-z][a-z0-9_]*$`، فريد |
| `label_ar`, `label_en` | مطلوب، ≤200 |
| `display_order` | اختياري، 0–10000 (افتراضي 0) |

يُنشأ نشطاً.

### 20.13 أسباب الرفض — تعديل

`PATCH /admin/reviews/rejection-reasons/{reason}` · **الصلاحية:** `rejection_reasons.manage` ← `{ "reason": RejectionReason }`

| الحقل | القواعد |
| --- | --- |
| `label_ar`, `label_en` | اختياري، ≤200 |
| `is_active` | اختياري، boolean |
| `display_order` | اختياري، 0–10000 |
| `code` | **ممنوع** |

لا يوجد حذف؛ أوقف السبب بـ `is_active: false` حتى تبقى القرارات القديمة مقروءة.

---

## 21. إدارة العقارات

بحث الفريق في كل الإعلانات (بما فيها غير المنشورة والمخفية والمؤرشفة)، والإخفاء الإداري، والصور الأصلية بلا علامة مائية، ونقل إعلانات مالك إلى مكتبه، ومهام التواصل مع المالكين، وإعدادات دورة الإتاحة والتمييز.

**الإخفاء متعدد الأسباب:** الإعلان قد يكون مخفياً لأكثر من سبب في الوقت نفسه (`hidden_reasons`)، ولا يعود ظاهراً إلا حين تزول كل الأسباب:

| السبب | من يضعه |
| --- | --- |
| `availability` | لم يُجب الناشر عن سؤال الإتاحة في المهلة (إعلانات المكاتب) |
| `subscription` | باقة المكتب غير فعّالة |
| `account` | حساب المالك الفرد موقوف (§10.3) |
| `office_suspended` | المكتب موقوف (§11.7) |
| `over_limit` | FR-OFC-05 م.ق-2: باقة المكتب الجديدة حدّها أصغر. مهمة `listings:run-lifecycle` تعيد المخفية الأحدث أولاً حتى الحد، والباقي يُخفى بهذا السبب. المكتب يبدّل بينها بنفسه من التطبيق (`POST /mobile/listings/{listing}/show` و `.../hide`) |
| `moderation` | الفريق: إخفاء يدوي (§21.5)، أو تأكيد تكرار (§20.8)، أو معالجة بلاغ بـ `listing_hidden` (§20.10) |

**كائن StaffListing:**

```json
{
  "id": "uuid",
  "reference": "LST-00412345",
  "publisher_type": "owner",
  "owner_user_id": "uuid",
  "organization_id": null,
  "created_by_staff_id": null,
  "status": "published",
  "is_public": true,
  "hidden_reasons": [],
  "archived_at": null,
  "archive_reason": null,
  "title": "شقة في المزة",
  "price": { "amount": "250000.0000", "currency": "USD" },
  "property_type_id": "uuid",
  "purpose_id": "uuid",
  "region_id": "uuid",
  "neighborhood_id": "uuid",
  "pending_revision_id": null,
  "featured_until": null,
  "published_at": "2026-12-01T10:00:00.000000Z",
  "availability_due_at": "2026-12-31T10:00:00.000000Z",
  "updated_at": "2026-12-01T10:00:00.000000Z"
}
```

- `title` = العنوان العربي للمحتوى **المعتمد** (قد يكون `null` لإعلان لم يُعتمد بعد).
- `is_public` = منشور + غير مخفي + غير مؤرشف + غير منتهٍ.
- `pending_revision_id` ≠ `null` يعني وجود تعديل ينتظر المراجعة (§20).
- `archive_reason`: `sold` \| `rented` \| `account_deleted`.
- `created_by_staff_id` ≠ `null` يعني أن الفريق أدخل الإعلان من اللوحة (§21.10). هذه الإعلانات فقط تقبل خطوات §21.10.

### 21.1 قائمة الإعلانات

`GET /admin/listings` · **الصلاحية:** `listings.view` · **ترقيم:** الشكل A (25) · **الترتيب:** الأحدث تعديلاً أولاً

| Query | القواعد |
| --- | --- |
| `status` | `draft` \| `pending_review` \| `published` \| `rejected` \| `changes_requested` |
| `publisher_type` | `owner` \| `office` |
| `owner_user_id` | UUID |
| `organization_id` | UUID |
| `visibility` | `public` (ظاهر للعامة الآن) \| `hidden` (مخفي وغير مؤرشف) \| `archived` |
| `reference` | ≤32، تطابق **تام** (مثل `LST-00412345`) |
| `search` | 2–100، بحث **جزئي** في الرقم المرجعي والعنوانين العربي والإنجليزي (لا يشمل الوصف) |
| `created_by_staff` | `1` = ما أدخله الفريق فقط · `0` = ما نشره العملاء من التطبيق فقط |
| `page`, `per_page` | ≤100 (افتراضي 25) |

### 21.2 تفاصيل إعلان

`GET /admin/listings/{listing}` · **الصلاحية:** `listings.view`

```json
{
  "data": {
    "listing": {
      "…": "كل حقول StaffListing",
      "revisions": [
        {
          "id": "uuid",
          "revision_number": 3,
          "status": "submitted",
          "submitted_at": "…",
          "decided_at": null,
          "decision_reason_code": null,
          "decision_note": null,
          "payload": { "title_ar": "…", "price_amount": "250000", "attributes": { } },
          "images": [
            { "id": "uuid", "display_order": 0, "content_hash": "sha256…",
              "original_url": "https://…/api/v1/admin/listings/{listing}/images/{image}/original" }
          ]
        }
      ]
    }
  }
}
```

`revisions` كل نسخ الإعلان، الأحدث أولاً. `status` للنسخة: `draft`, `submitted`, `approved`, `rejected`, `changes_requested`, `superseded`. شكل `payload` كما في §20.3.

### 21.3 إعدادات الإعلانات — عرض

`GET /admin/listings/settings` · **الصلاحية:** `listings.view`

```json
{
  "data": {
    "settings": {
      "availability_interval_days": 30,
      "availability_response_days": 7,
      "featured_duration_days": 7
    }
  }
}
```

### 21.4 الصورة الأصلية

`GET /admin/listings/{listing}/images/{image}/original` · **الصلاحية:** `listings.originals.view`

- يُرجع **الملف نفسه** (stream) بلا علامة مائية، وليس JSON، مع `Cache-Control: no-store` و `X-Content-Type-Options: nosniff`.
- كل تنزيل يُسجَّل في سجل الوصول الحساس (`target_type: listing_image`, `field: original`) وفي سجل الإجراءات.
- اطلبه بـ `responseType: 'blob'` مع هيدر `Authorization`، ثم اعرضه عبر `URL.createObjectURL`. لا يعمل كـ `<img src>` مباشر لأنه يحتاج التوكن.
- **404** إن لم تكن الصورة تابعة للإعلان أو لم يعد الملف موجوداً.

### 21.5 إخفاء / إظهار إداري

`POST /admin/listings/{listing}/hide` · `POST /admin/listings/{listing}/unhide` · **الصلاحية:** `listings.manage`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–500 (يُحفظ في سجل الإجراءات فقط) |

**200** ← `{ "listing": StaffListing }`

- `hide` يضيف السبب `moderation`؛ `unhide` يزيله **فقط**. إن بقي سبب آخر (`availability` أو `subscription`) يبقى الإعلان مخفياً.
- العمليتان idempotent: لا خطأ إن كان السبب موجوداً (أو غائباً) أصلاً.
- لا يوجد حذف لإعلان من اللوحة.

### 21.6 نقل إعلانات مالك إلى مكتبه

`POST /admin/listings/transfer-to-office` · **الصلاحية:** `listings.manage`

بعد توثيق مكتب صاحب الإعلانات، يقرّر الفريق أي إعلاناته الفردية تنتقل للمكتب. لا شيء يُحذف.

| الحقل | القواعد |
| --- | --- |
| `organization_id` | مطلوب، UUID لمكتب موجود (404 خلاف ذلك) |
| `listing_ids` | مطلوب، 1–100 |
| `listing_ids.*` | UUID، بدون تكرار |
| `reason` | مطلوب، 3–500 |

**200** ← `{ "transferred": ["uuid", "…"] }`

- الإعلانات المنقولة تصبح `publisher_type: office` وتخضع فوراً لقواعد باقة المكتب (قد تُخفى بسبب `subscription`).
- العملية كل-أو-لا-شيء: إن فشل إعلان واحد لا يُنقل أي إعلان.

| خطأ | السبب |
| --- | --- |
| 409 `OFFICE_NOT_ENTITLED` | المكتب غير موثّق أو موقوف (`details: { "upgrade": "package" }`) |
| 409 `INVALID_LISTING_TRANSITION` | معرّف غير موجود، أو إعلان لا يملكه صاحب المكتب، أو إعلان ليس فردياً (`owner`) |

### 21.7 مهام التواصل مع المالكين

`GET /admin/listings/contact-tasks` · **الصلاحية:** `listings.follow_up` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم أولاً

مهام تنشأ آلياً حين لا يجيب **مالك فردي** عن سؤال إتاحة إعلانه في المهلة؛ يتصل به الفريق.

| Query | القواعد |
| --- | --- |
| `status` | `open` (افتراضي) \| `done` |
| `page` | رقم الصفحة |

```json
{
  "id": "uuid",
  "status": "open",
  "listing": { "id": "uuid", "reference": "LST-00412345", "owner_user_id": "uuid" },
  "assigned_staff_id": null,
  "outcome": null,
  "resolution_note": null,
  "created_at": "…",
  "resolved_at": null
}
```

> رقم هاتف المالك لا يظهر هنا. للاتصال، اكشفه من صفحة العميل (§10.4) بصلاحية `sensitive_data.reveal`.

### 21.8 إغلاق مهمة تواصل

`POST /admin/listings/contact-tasks/{task}/resolve` · **الصلاحية:** `listings.follow_up`

| الحقل | القواعد |
| --- | --- |
| `note` | مطلوب، 3–1000 (نتيجة الاتصال) |
| `outcome` | اختياري/null: `available` \| `sold` \| `rented` \| `no_answer` |

**200** ← `{ "task": { "id": "uuid", "status": "done", "outcome": "sold" } }`

إن لم تكن المهمة مسندة لأحد، تُسند لك عند الإغلاق.

- `outcome` (FR-LST-06 م.ق-3) يجيب عن سؤال الإتاحة نيابةً عن المالك في الخطوة نفسها: `available` يعيد بدء دورة الثلاثين يوماً ويزيل إخفاء الإتاحة، و`sold`/`rented` يؤرشفان الإعلان بهذا السبب. `no_answer` أو غيابه يسجّل الملاحظة فقط.
- حدث التدقيق `listing.contact_task_resolved` يحمل `outcome` في بياناته الوصفية.

| خطأ | السبب |
| --- | --- |
| 409 `INVALID_LISTING_TRANSITION` | المهمة ليست `open`، أو `outcome = available` والإعلان لم يعد منشوراً |
| 422 | `outcome` بقيمة غير مسموحة |

### 21.9 إعدادات الإعلانات — تعديل

`PUT /admin/listings/settings` · **الصلاحية:** `listings.settings.manage` · أرسل أي مجموعة جزئية؛ يُرجع الإعدادات الكاملة.

| الحقل | المسموح | الافتراضي | المعنى |
| --- | --- | --- | --- |
| `availability_interval_days` | 7–180 | 30 | كل كم يوماً يُسأل الناشر هل العقار ما زال متاحاً |
| `availability_response_days` | 1–30 | 7 | مهلة الإجابة قبل الإخفاء (مكتب) أو إنشاء مهمة تواصل (مالك) |
| `featured_duration_days` | 1–90 | 7 | مدة التمييز من رصيد باقة المكتب |

**200** ← `{ "settings": { … } }`. أي مفتاح آخر يُتجاهل.

### 21.10 إضافة عقار من الإدارة

الموظف يُدخل إعلاناً **باسم مالك أو مكتب موجود** ويُنشر **فوراً** بلا طابور مراجعة. الإعلان يصير ملك المالك أو المكتب تماماً كأنه نُشر من التطبيق: يظهر في «إعلاناتي» عندهم، ويُحسب من حدّهم، ويصلهم إشعار النشر. **الصلاحية لكل الخطوات:** `listings.create` (المدير فقط افتراضياً). كل خطوة تُسجَّل في سجل الإجراءات باسم الموظف.

**نفس قواعد التطبيق تماماً:** المالك الفرد حدّه 3 إعلانات فعّالة، والمكتب يجب أن يكون موثّقاً ونشطاً وعنده باقة فعّالة لم يبلغ حدّها، والإعلان يحتاج كل الحقول الإلزامية و3–20 صورة وخصائص نوع العقار الإلزامية.

**الخطوات:**

| # | الطلب | ماذا يفعل |
| --- | --- | --- |
| 1 | `POST /admin/listings` | ينشئ المسودة ويحدد الناشر والنوع والغرض |
| 2 | `PATCH /admin/listings/{listing}/draft` | يحفظ التفاصيل (يمكن تكراره) |
| 3 | `POST /admin/listings/{listing}/images` | يرفع صورة واحدة في كل طلب (كرّر 3–20 مرة) |
| 3ب | `PUT /admin/listings/{listing}/images/order` · `DELETE /admin/listings/{listing}/images/{image}` | ترتيب الصور (الأولى غلاف) / حذف صورة |
| 4 | `POST /admin/listings/{listing}/publish` | ينشر فوراً |

كل الخطوات تُرجع `{ "listing": StaffListing + revisions }` (شكل §21.2) ما عدا رفع الصورة وحذفها. على إعلان نشره عميل من التطبيق (`created_by_staff_id = null`) الخطوات 2–4 تعيد **404**: الفريق لا يعدّل محتوى العملاء.

#### 21.10.1 إنشاء المسودة

`POST /admin/listings` · **201**

| الحقل | القواعد |
| --- | --- |
| `publisher_type` | مطلوب: `owner` (مالك فرد) \| `office` (مكتب) |
| `owner_user_id` | مطلوب مع `owner` وممنوع مع `office`: UUID حساب عميل **نشط** (ابحث عنه في §10.1 بالاسم أو برقم الهاتف كاملاً) |
| `organization_id` | مطلوب مع `office` وممنوع مع `owner`: UUID مكتب (§11.1) |
| `property_type_id` | مطلوب: نوع عقار نشط (§12) |
| `purpose_id` | مطلوب: غرض نشط (بيع/إيجار…) |

```json
{ "publisher_type": "owner", "owner_user_id": "uuid", "property_type_id": "uuid", "purpose_id": "uuid" }
```

| الخطأ | السبب |
| --- | --- |
| 422 | حقل ناقص، أو حساب غير نشط، أو `owner_user_id` مع `office` |
| 409 `LISTING_LIMIT_REACHED` | المالك عنده 3 إعلانات فعّالة، أو المكتب بلغ حد باقته (`details.limit`) |
| 409 `OFFICE_NOT_ENTITLED` | المكتب غير موثّق أو بلا باقة (`details.reason`: `office_not_verified` \| `no_package`) |
| 403 `ORGANIZATION_SUSPENDED` | المكتب موقوف |

#### 21.10.2 حفظ التفاصيل

`PATCH /admin/listings/{listing}/draft` · **200** · كل الحقول اختيارية هنا (الإلزام عند النشر):

| الحقل | القواعد |
| --- | --- |
| `property_type_id` · `purpose_id` | تغيير النوع يمسح خصائص النوع القديم |
| `region_id` | **إلزامي للنشر** · منطقة نشطة |
| `neighborhood_id` | اختياري · يجب أن يتبع المنطقة |
| `title_ar` | 3–200 · إن تُرك فارغاً يُولَّد تلقائياً من النوع والغرض والمنطقة |
| `title_en` | 3–200 أو null |
| `description` | ≤5000 |
| `address_line` | ≤500 |
| `price_amount` | **إلزامي للنشر** · رقم > 0 (حتى 4 منازل عشرية) |
| `price_currency` | **إلزامي للنشر** · `SYP` \| `USD` |
| `rooms` 0–99 · `floor` −5–200 · `bathrooms` 0–50 · `area_sqm` 1–1000000 · `furnishing` | اختيارية |
| `attributes` | كائن: مفتاحه UUID الخاصية (من §12.4) وقيمته حسب نوعها؛ `null` يحذف القيمة. الخصائص الإلزامية للنوع مطلوبة عند النشر |

ممنوع إرسال: `status`, `owner_user_id`, `organization_id`, `publisher_type`, `featured_until`, `hidden_at`.

#### 21.10.3 الصور

- `POST /admin/listings/{listing}/images` · `multipart/form-data` · الحقل `image`: jpg/jpeg/png/webp، ≤ 8 MB، أبعاد ≥ 320×240. **201** ← `{ "image": { "id", "display_order", "original_url" } }`. الحد 20 صورة (`IMAGE_LIMIT_REACHED`).
- `PUT /admin/listings/{listing}/images/order` · `{ "image_ids": ["uuid", …] }` — **كل** صور المسودة مرة واحدة، الأولى غلاف.
- `DELETE /admin/listings/{listing}/images/{image}` · **200** ← `{ "removed": true }`.
- لعرض الصورة استخدم `original_url` (يحتاج `listings.originals.view`، §21.4).

#### 21.10.4 النشر الفوري

`POST /admin/listings/{listing}/publish` · **200**

| الحقل | القواعد |
| --- | --- |
| `terms_confirmed` | **مطلوب لإعلان مالك** وقيمته `true`: الموظف قرأ للمالك شروط الوساطة النافذة هاتفياً ووافق عليها. **ممنوع لإعلان مكتب** |
| `note` | مطلوب 3–1000: ماذا أكّد الموظف مع الناشر (مثال: «اتصلت بالمالك 0944… وقرأت الشروط ووافق») — يُحفظ في سجل الإجراءات |

```json
{ "terms_confirmed": true, "note": "اتصلت بالمالك وقرأت له شروط الوساطة ووافق" }
```

ماذا يحدث: تُفحص الحقول والصور والخصائص والحد، ثم يُعتمد الإعلان مباشرة (`status = published`) **بلا مهمة في طابور المراجعة**. لإعلان المالك تُسجَّل موافقته على نسخة الشروط النافذة ومصدرها «تأكيد هاتفي من الموظف». إن فشل أي فحص يبقى الإعلان مسودة كما هو.

| الخطأ | السبب |
| --- | --- |
| 422 | `terms_confirmed` ناقص لإعلان مالك، أو مُرسَل لإعلان مكتب، أو `note` ناقص |
| 422 `LISTING_INCOMPLETE` | ينقصه حقل أو صور أو خاصية إلزامية؛ `details.errors` يسمّي الحقول |
| 409 `LISTING_LIMIT_REACHED` / `OFFICE_NOT_ENTITLED` | تغيّر الحد أو الباقة منذ إنشاء المسودة |
| 409 `TERMS_VERSION_NOT_PUBLISHED` | لا توجد نسخة منشورة من شروط الوساطة (§17) |
| 409 `REVISION_ALREADY_PENDING` | المالك أرسل تعديلاً من التطبيق ينتظر المراجعة |
| 404 | الإعلان نشره عميل من التطبيق، لا الفريق |

**تعديل إعلان أدخله الفريق بعد نشره:** نفس الخطوات 2–4 على الإعلان نفسه. الخطوة 2 تفتح نسخة جديدة من المحتوى المعتمد، والخطوة 4 تعتمدها فوراً. الإعلان المنشور يبقى ظاهراً بمحتواه القديم حتى النشر.

---

## 22. طلبات العقار

صندوق طلبات الباحثين عن عقار (FR-ADM-02، UC-37/38). الطلبات **خاصة بفريق INSIDE**: لا يراها مكتب ولا زائر.

### 22.0 قواعد عامة

**نطاق السجلات (record scope):** إلى جانب صلاحية العملية في المسار، كل endpoint يحمل `{propertyRequest}` يمرّ بنطاق السجلات:

| ما يملكه الموظف | ما يراه ويعمل عليه |
| --- | --- |
| `requests.view_all` | كل الطلبات |
| `requests.accept` أو `requests.reject` أو `requests.merge` (بلا `view_all`) | المسندة إليه **+ كل الطلبات الجديدة غير المسندة** (`pending_review` و `assigned_staff_id = null`) |
| أي صلاحية أخرى | الطلبات **المسندة إليه فقط** (`assigned_staff_id` = هو) |

- الطلب خارج النطاق يعيد **404** (لا يُكشف وجوده). ينطبق النطاق الموسَّع على القائمة والتفاصيل والمطابقات والقبول والرفض والدمج والملاحظات والعدّادات (عدّاد `property_requests_pending_review` لموظف المتابعة يشمل الجديدة غير المسندة).
- **العروض والإغلاق وكشف رقم الباحث** تتطلب أن يكون الطلب **مسنداً إليك** (أو `view_all`)، وإلا 404.
- قرار المستخدم بتاريخ 2026-12-21.

**دورة حياة الطلب:**

```
                 accept                   أول عرض                  الباحث: want_viewing
pending_review ─────────▶ searching ───────────────▶ offers_received ───────────────────▶ viewing
      │  │                    ▲                                                            │
      │  │ reject             │ تعديل الباحث لمعيار أساسي يعيده إلى pending_review          │
      │  ▼                    └──────────────────────────────────────────────────────────┘
      │ rejected (نهائي)
      │
      └─ merge ─▶ closed (closure.reason = merged)

أي حالة مفتوحة ── close (موظف/الباحث/جواب "لا" على سؤال الاستمرار/حذف الحساب) ──▶ closed (نهائي)
```

| المصطلح | الحالات |
| --- | --- |
| مفتوح (open) | `pending_review`, `searching`, `offers_received`, `viewing` |
| مقبول (accepted) | `searching`, `offers_received`, `viewing` — وحدها لها مطابقات وتستقبل عروضاً |
| نهائي | `closed`, `rejected` |

- **حد الطلبات المفتوحة:** 3 لكل باحث. الطلب المدموج يصبح `closed` فيخرج من العدّ.
- **المعايير الأساسية:** `purpose_id`, `property_type_id`, `region_id`, `neighborhood_id`, `budget_min`, `budget_max`, `budget_currency`. تعديل أحدها على طلب مقبول يعيده إلى `pending_review`.
- **سؤال الاستمرار (مهمة يومية 08:00):** طلب مفتوح بلا نشاط 30 يوماً يُسأل الباحث "هل ما زلت تبحث؟" (`continuation_asked_at`). إن لم يُجب خلال 7 أيام يُعلَّم `no_response = true` للموظف المسند. **لا يُغلق تلقائياً.** أي نشاط (تعديل، عرض جديد، رد على عرض) يمسح السؤال والعلامة.
- **المطابقات:** تُحدَّث عند القبول وعند نشر/تعديل العقارات، ويومياً 16:30. هامش الميزانية من إعداد `match_budget_margin_percent` (§22.2). لا تحويل بين العملات: عقار بعملة مختلفة لا يطابق.

**كائن AdminRequest:**

```json
{
  "id": "uuid",
  "reference": "REQ-261205-7KQ2XM",
  "status": "searching",
  "seeker": { "id": "uuid", "display_name": "Ahmad", "phone_masked": "+963*******45" },
  "criteria": {
    "purpose_id": "uuid",
    "property_type_id": "uuid",
    "region_id": "uuid",
    "neighborhood_id": null,
    "budget": { "min": "50000.0000", "max": "80000.0000", "currency": "USD" },
    "rooms": 3,
    "area_sqm": 120,
    "floor": null,
    "finishing": "deluxe",
    "furnishing": null,
    "legal_status": null,
    "description": "…",
    "rent_duration_months": null
  },
  "rejection": null,
  "closure": null,
  "assigned_staff": { "id": "uuid", "full_name": "Sara", "assigned_at": "…" },
  "accepted_at": "2026-12-05T09:00:00.000000Z",
  "first_offer_at": "2026-12-05T13:30:00.000000Z",
  "first_offer_latency_seconds": 16200,
  "last_activity_at": "…",
  "continuation_asked_at": null,
  "no_response": false,
  "no_response_flagged_at": null,
  "offers_count": 4,
  "created_at": "…",
  "updated_at": "…"
}
```

- `rejection` (فقط حين `status = rejected`): `{ reason_code, note, rejected_by, rejected_at }`.
- `closure` (فقط حين `status = closed`): `{ reason, note, closed_by, closed_at, merged_into_id, merged_into_reference }`؛ `closed_by` ∈ `seeker` | `staff` | `system`.
- `assigned_staff` = `null` إن لم يُسند.
- `first_offer_latency_seconds` = الثواني من أول قبول حتى أول عرض، أو `null`.

**كائن Offer (عرض الموظف):**

```json
{
  "id": "uuid",
  "batch_id": "uuid",
  "note": "عروض تناسب ميزانيتك",
  "sent_at": "…",
  "is_available": true,
  "can_respond": false,
  "response": "want_viewing",
  "response_reason": null,
  "responded_at": "…",
  "listing": MatchedListing | null,
  "listing_id": "uuid",
  "sent_by": "uuid"
}
```

`listing` = `null` إن لم يعد العقار منشوراً للعامة (`is_available = false`). `can_respond` دائماً `false` في نسخة الموظف. `response` ∈ `want_viewing` | `not_suitable` | `null`.

**كائن MatchedListing:**

```json
{
  "id": "uuid",
  "reference": "LST-…",
  "title": "شقة في المزة",
  "title_en": "Apartment in Mezzeh",
  "price": { "amount": "75000.0000", "currency": "USD" },
  "property_type_id": "uuid",
  "purpose_id": "uuid",
  "region_id": "uuid",
  "neighborhood_id": "uuid",
  "attributes": { "rooms": 3, "bathrooms": 2, "floor": 4, "furnishing": "unfurnished", "area_sqm": 130 },
  "published_at": "…",
  "cover_image_url": "https://…/api/v1/public/listings/{id}/images/{image}"
}
```

**كائن TimelineEvent (نسخة الموظف):**

```json
{
  "id": "uuid",
  "event_type": "request.accepted",
  "actor_type": "staff",
  "from_status": "pending_review",
  "to_status": "searching",
  "payload": { },
  "occurred_at": "…",
  "actor_id": "uuid",
  "visible_to_seeker": true
}
```

`actor_type` ∈ `seeker` | `staff` | `system`. `payload` كامل للموظف (يشمل نص الملاحظات الداخلية). أنواع الأحداث: `request.submitted`, `request.updated`, `request.returned_to_review`, `request.accepted`, `request.rejected`, `request.assigned`, `request.merged_into`, `request.merged_from`, `request.closed`, `request.continuation_asked`, `request.continuation_confirmed`, `request.no_response_flagged`, `offer.sent`, `offer.responded`, `note.added`, `seeker_phone.revealed`.

---

### 22.1 صندوق الطلبات

`GET /admin/requests` · **الصلاحية:** `requests.view` أو `requests.view_all` (+ نطاق السجلات) · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `status` | `pending_review` \| `searching` \| `offers_received` \| `viewing` \| `closed` \| `rejected` |
| `assigned_staff_id` | UUID |
| `seeker_user_id` | UUID |
| `purpose_id`, `property_type_id`, `region_id` | UUID |
| `reference` | ≤32، تطابق تام |
| `no_response` | boolean: `true` = المعلَّمة بلا رد فقط، `false` = غير المعلَّمة فقط |
| `unassigned` | boolean: `true` = غير المسندة فقط (`false` يُتجاهل) |

كل عنصر = AdminRequest.

---

### 22.2 إعدادات المطابقة

`GET /admin/requests/settings` · **الصلاحية:** `settings.view`

`PUT /admin/requests/settings` · **الصلاحية:** `settings.manage`

| الحقل | القواعد |
| --- | --- |
| `match_budget_margin_percent` | مطلوب، عدد صحيح 0–50 (افتراضي 10) |

**200** (للعرض والتعديل):

```json
{ "data": { "settings": { "match_budget_margin_percent": 10 } } }
```

> الهامش يوسّع نطاق الميزانية: بـ 10% يطابق عقار سعره حتى 10% تحت الحد الأدنى أو 10% فوق الحد الأعلى. التغيير يسري على المطابقة فوراً وعلى القوائم القائمة عند التحديث اليومي. فترة 30 يوماً ومهلة 7 أيام وحد 3 طلبات متطلبات ثابتة وليست إعدادات.

---

### 22.3 تفاصيل طلب

`GET /admin/requests/{propertyRequest}` · **الصلاحية:** `requests.view` أو `requests.view_all` (+ النطاق)

```json
{
  "data": {
    "request": AdminRequest,
    "other_requests": [
      { "id": "uuid", "reference": "REQ-…", "status": "closed", "merged_into_id": "uuid", "created_at": "…" }
    ],
    "merged_requests": [
      { "id": "uuid", "reference": "REQ-…", "merged_at": "…" }
    ],
    "offers": [Offer],
    "timeline": [TimelineEvent]
  }
}
```

| المفتاح | المحتوى |
| --- | --- |
| `other_requests` | طلبات الباحث الأخرى ضمن نطاقك، الأحدث أولاً، حتى 20 |
| `merged_requests` | الطلبات المدموجة **في** هذا الطلب |
| `offers` | الأحدث أولاً، حتى 200 |
| `timeline` | بالترتيب الزمني، حتى 500 |

> **أثر جانبي:** إن كان الطلب مسنداً إليك، فتحه يصفّر عدّاد الردود الجديدة لديك (`responses_acknowledged_at`).

---

### 22.4 المطابقات المقترحة

`GET /admin/requests/{propertyRequest}/matches` · **الصلاحية:** `requests.view` أو `requests.view_all` (+ النطاق) · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · الترتيب: الدرجة تنازلياً ثم الأحدث مطابقة

عقارات منشورة للعامة فقط، بلا المطابقات المُزالة.

```json
{
  "data": {
    "items": [
      { "id": "uuid", "matched_at": "…", "listing": MatchedListing, "score": 85, "already_offered": false }
    ],
    "pagination": { "current_page": 1, "per_page": 25, "total": 12, "last_page": 1 }
  }
}
```

- `score` من 0 إلى 100: الموقع، ثم وقوع السعر داخل الميزانية (25) أو ضمن الهامش (10)، والغرف، والمساحة، والفرش، والطابق.
- `already_offered = true` ← أُرسل هذا العقار كعرض لهذا الطلب سابقاً. عطّل اختياره.

---

### 22.5 إضافة ملاحظة داخلية

`POST /admin/requests/{propertyRequest}/notes` · **الصلاحية:** `requests.view` أو `requests.view_all` (+ النطاق) · **201**

| الحقل | القواعد |
| --- | --- |
| `body` | مطلوب، ≤2000 |

```json
{ "data": { "event": TimelineEvent } }
```

حدث `note.added` بـ `visible_to_seeker: false` و `payload.body`. لا تراه الباحث أبداً. تُضاف على أي حالة، حتى المغلقة.

---

### 22.6 قبول طلب

`POST /admin/requests/{propertyRequest}/accept` · **الصلاحية:** `requests.accept` (+ النطاق) · بلا جسم

`pending_review` ← `searching`. **200** ← `{ "request": AdminRequest }`

> موظف بلا `view_all` يقبل طلباً **غير مسند** يصبح الطلب مسنداً إليه تلقائياً، ويُكتب حدث `request.assigned` بقيمة `claimed_on_accept: true` (دون إشعار إسناد).

| خطأ | السبب |
| --- | --- |
| 404 | خارج نطاقك |
| 409 `INVALID_REQUEST_TRANSITION` | الحالة ليست `pending_review` |

> **آثار:** تُحسب المطابقات فوراً؛ إشعار للباحث (`request.accepted`). أول قبول فقط يحدد `accepted_at` ويُحتسب "طلباً جاداً" في المؤشرات، ولا يتكرر إن عاد الطلب للمراجعة ثم قُبل مجدداً.

---

### 22.7 رفض طلب

`POST /admin/requests/{propertyRequest}/reject` · **الصلاحية:** `requests.reject` (+ النطاق)

| الحقل | القواعد |
| --- | --- |
| `reason_code` | مطلوب: `not_serious` \| `incomplete_data` \| `out_of_coverage` \| `duplicate` \| `unrealistic_budget` \| `other` |
| `note` | مطلوب إن كان `reason_code = other`؛ ≤500 |

`pending_review` ← `rejected` (نهائي). **200** ← `{ "request": AdminRequest }`

| خطأ | السبب |
| --- | --- |
| 409 `INVALID_REQUEST_TRANSITION` | الحالة ليست `pending_review` |

> يصل الباحث إشعار بالسبب بالعربية والإنجليزية (مع الملاحظة إن وُجدت)، ويظهر السبب في سجل طلبه.

| `reason_code` | النص للباحث |
| --- | --- |
| `not_serious` | طلب غير جاد |
| `incomplete_data` | بيانات ناقصة |
| `out_of_coverage` | خارج النطاق الجغرافي |
| `duplicate` | طلب مكرر |
| `unrealistic_budget` | الميزانية أقل بكثير من أسعار المنطقة (en: Budget far below prices in the area) |
| `other` | سبب آخر |

> لتكرار طلب لنفس الباحث استخدم **الدمج** (§22.8) بدلاً من الرفض بـ `duplicate`، لأن الدمج يحفظ الربط بين الطلبين.

---

### 22.8 دمج طلب مكرر

`POST /admin/requests/{propertyRequest}/merge` · **الصلاحية:** `requests.merge` (+ النطاق على الطلبين)

`{propertyRequest}` = الطلب **المكرر** (المصدر)، و `target_request_id` = الطلب الذي يُدمج فيه.

| الحقل | القواعد |
| --- | --- |
| `target_request_id` | مطلوب، UUID لطلب ضمن نطاقك (وإلا 404) |

**القواعد:**

| الشرط | خطأ عند المخالفة |
| --- | --- |
| المصدر ≠ الهدف | 422 `MERGE_SAME_REQUEST` |
| نفس الباحث | 422 `MERGE_DIFFERENT_SEEKER` |
| المصدر بحالة `pending_review` | 409 `MERGE_SOURCE_NOT_PENDING` |
| الهدف مفتوح (ليس `closed` ولا `rejected`) | 409 `MERGE_TARGET_NOT_OPEN` |

**200:**

```json
{ "data": { "request": AdminRequest, "merged_request": AdminRequest } }
```

`request` = الهدف، `merged_request` = المصدر بعد الدمج: `status: closed`, `closure.reason: merged`, `closure.closed_by: staff`, `closure.merged_into_id` = الهدف.

> المصدر لم يُقبل قط، فلا يُحتسب طلباً جاداً منفصلاً، ويخرج من حد الطلبات المفتوحة. يُكتب `request.merged_into` في سجل المصدر و `request.merged_from` في سجل الهدف.

---

### 22.9 إسناد طلب

`POST /admin/requests/{propertyRequest}/assign` · **الصلاحية:** `requests.assign` (+ النطاق)

| الحقل | القواعد |
| --- | --- |
| `staff_id` | مطلوب، UUID |

الموظف المسند إليه يجب أن يكون `active` ويملك `requests.view` أو `requests.view_all`. يُستخدم أيضاً لإعادة الإسناد. **200** ← `{ "request": AdminRequest }`

| خطأ | السبب |
| --- | --- |
| 422 `ASSIGNEE_NOT_ELIGIBLE` | الموظف غير موجود، أو غير نشط، أو لا يملك صلاحية عرض الطلبات |
| 409 `INVALID_REQUEST_TRANSITION` | الطلب غير مفتوح (`closed` أو `rejected`) |

> الإسناد لنفس الموظف الحالي لا يغيّر شيئاً. غير ذلك: حدث `request.assigned` (داخلي) وإشعار للموظف المسند إليه. يمكن إسناد طلب ما زال `pending_review`.

---

### 22.10 إرسال عروض

`POST /admin/requests/{propertyRequest}/offers` · **الصلاحية:** `offers.send` + الطلب مسند إليك (أو `view_all`) · **201**

| الحقل | القواعد |
| --- | --- |
| `listing_ids` | مطلوب، مصفوفة 1–20 من UUIDs مميزة |
| `note` | اختياري، ≤1000 (تظهر للباحث) |

```json
{ "data": { "offers": [Offer], "request": AdminRequest } }
```

- العرض فريد لكل (طلب، عقار): إعادة إرسال عقار سبق عرضه لا تنشئ عرضاً جديداً، وتعيد العرض الموجود. إن كانت كل العقارات معروضة سابقاً يعود **201** بلا أي تغيير (إعادة محاولة آمنة).
- العقارات الجديدة في الطلب نفسه تُجمع في دفعة واحدة (`batch_id` مشترك).
- `searching` ← `offers_received`؛ إن كان `offers_received` أو `viewing` تبقى الحالة.
- أول عرض يحدد `first_offer_at`. إشعار واحد للباحث لكل دفعة.

| خطأ | السبب |
| --- | --- |
| 409 `OFFERS_NOT_ALLOWED` | الطلب ليس مقبولاً ومفتوحاً (`pending_review` أو `closed` أو `rejected`) |
| 422 `LISTING_NOT_OFFERABLE` | أحد العقارات الجديدة غير موجود أو غير منشور للعامة (لا يُرسل شيء) |

---

### 22.11 إغلاق طلب

`POST /admin/requests/{propertyRequest}/close` · **الصلاحية:** `offers.send` + الطلب مسند إليك (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب: `found_via_inside` \| `found_elsewhere` \| `no_longer_searching` |
| `note` | اختياري، ≤500 |

أي حالة مفتوحة ← `closed` بـ `closure.closed_by: staff`. **200** ← `{ "request": AdminRequest }`

| خطأ | السبب |
| --- | --- |
| 409 `INVALID_REQUEST_TRANSITION` | الطلب `rejected` |

> - طلب مغلق أصلاً يعود كما هو (200) دون تغيير سببه.
> - الإغلاق يزيل مطابقات الطلب ويرسل إشعاراً للباحث (`request.closed`).
> - `merged` و `account_deleted` أسباب يضعها النظام فقط ولا تُقبل هنا.

---

### 22.12 كشف رقم الباحث

`POST /admin/requests/{propertyRequest}/seeker-phone/reveal` · **الصلاحية:** `sensitive_data.reveal` (+ النطاق)

| الحقل | القواعد |
| --- | --- |
| `purpose` | مطلوب، 3–300 |

**200:**

```json
{ "data": { "phone": "+963933123445" } }
```

> - يُكتب سجل في `sensitive-access-logs` (`target_type: customer`, `field: phone`) بغرض `"Property request REQ-…: <purpose>"`، وحدث تدقيق `customer.phone_revealed`، وحدث داخلي `seeker_phone.revealed` في سجل الطلب.
> - لا توجد صلاحية `requests.view` على هذا المسار، لكن نطاق السجلات يبقى مطبَّقاً: بدون `requests.view_all` لا تكشف إلا رقم باحث طلب مسند إليك.

---

## 23. الاستفسارات والصفقات والعمولات

متابعة استفسارات الباحثين عن عقارات **المالكين المنشورة بوساطة INSIDE** (عقارات المكاتب يُتواصل معها مباشرة ولا تُنشئ استفساراً). الاستفسار يُنشأ من تطبيق الموبايل (`POST /mobile/inquiries`)؛ تكرار تواصل نفس الباحث على نفس العقار وهو مفتوح لا يُنشئ استفساراً جديداً بل يزيد `contact_count` ويُضيف نشاط `recontact` للخط الزمني ويُنبّه الموظف المسؤول.

### 23.0 دورة حياة الاستفسار

```
new → contacted → viewing → negotiation ──(تسجيل الصفقة §23.6)──► deal
  └──────────┴──────────┴──────────┴──(سبب إلزامي)──► closed_without_deal
```

- التقدّم **خطوة واحدة للأمام فقط** عبر §23.4؛ لا رجوع ولا قفز.
- `deal` لا يُبلغ بتغيير المرحلة، بل **فقط** بتسجيل الصفقة من مرحلة `negotiation`.
- `closed_without_deal` متاح من أي مرحلة مفتوحة، مع `reason` إلزامي.
- `deal` و `closed_without_deal` نهائيتان: لا تغيير مرحلة ولا إسناد بعدهما (تسجيل العمولة وتحصيلها يبقيان مسموحين بعد `deal`).

**العمولة:** تُسجَّل يدوياً بعد الصفقة بحالة `due` وتُحصَّل **خارج المنصة** (لا تحصيل إلكتروني)، دفعة واحدة أو على أقساط: `due` ← `partially_collected` ← `collected`. لصاحب `commissions.adjust` (المدير فقط) تصحيح المبلغ المعتمد (§23.8.1) وعكس قسط مُدخل خطأً (§23.8.2)، وكل ذلك يبقى في السجل.

**الإسناد التلقائي (اختياري):** إن فُعّل `INSIDE_BROKERAGE_AUTO_ASSIGN_INQUIRIES=true` على الخادم (الافتراضي `false`)، يُسند كل استفسار **جديد** (لا إعادة التواصل) إلى موظف نشط يملك `inquiries.view` و `inquiries.update` دون `inquiries.assign` (عملياً دور المتابعة)، الأقل استفسارات مفتوحة، ثم الأقدم استلاماً، ثم بالمعرّف. إن لم يوجد مؤهل يبقى غير مسند. يظهر في السجل نشاط `assigned` بـ `actor_type: system` و `actor_id: null`، وحدث تدقيق `inquiry.auto_assigned`، وإشعار `inquiry.assigned` للمسند إليه.

### 23.0.1 نطاق السجلات (Record scope)

| الصلاحية التي تحملها | ما تراه (قائمة/عرض) | ما تستطيع التصرف فيه (مرحلة، ملاحظة، صفقة، عمولة، كشف رقم) |
| --- | --- | --- |
| `inquiries.view_all` | كل الاستفسارات | كل الاستفسارات |
| `inquiries.assign` (بدون view_all) | المسندة إليك + غير المسندة | المسندة إليك فقط |
| `inquiries.view` فقط | المسندة إليك فقط | المسندة إليك فقط |

سجل خارج نطاقك يعيد **404** (لا يُكشف وجوده).

**كائن StaffInquiry:**

```json
{
  "id": "uuid",
  "listing": { "id": "uuid", "reference": "LST-00482913" },
  "seeker": { "id": "uuid", "display_name": "Ahmad", "phone_masked": "**********445" },
  "owner":  { "id": "uuid", "display_name": "Sami",  "phone_masked": "**********812" },
  "channel": "whatsapp",
  "stage": "viewing",
  "next_stage": "negotiation",
  "can_record_deal": false,
  "assigned_staff": { "id": "uuid", "full_name": "Rami K." },
  "assigned_at": "2026-12-10T09:00:00.000000Z",
  "contact_count": 2,
  "last_contacted_at": "2026-12-11T14:20:00.000000Z",
  "stage_changed_at": "2026-12-11T15:00:00.000000Z",
  "closed_at": null,
  "close_reason": null,
  "created_at": "2026-12-10T08:55:00.000000Z",
  "deal": null,
  "commission": null,
  "timeline": [InquiryActivity]
}
```

- `phone_masked`: آخر 3 أرقام فقط.
- `next_stage`: المرحلة التالية المسموحة بتغيير المرحلة؛ `null` في `negotiation` (التالي هو تسجيل الصفقة) وفي المراحل النهائية.
- `owner` و `deal` و `commission` و `timeline` تظهر **فقط في العرض التفصيلي** وفي استجابات الإجراءات، وتغيب من القائمة.
- `seeker` يكون `{ "id": "…" }` فقط إن لم يُعثر على حساب الباحث.

**كائن InquiryActivity** (عنصر `timeline`، مرتب زمنياً تصاعدياً):

```json
{ "id": "uuid", "type": "stage_changed", "from_stage": "contacted", "to_stage": "viewing", "channel": null, "note": "زيارة السبت", "actor_type": "staff", "actor_id": "uuid", "assigned_staff_id": null, "occurred_at": "…" }
```

`type`: `created` · `recontact` · `assigned` · `stage_changed` · `note` · `deal_recorded` · `commission_recorded` · `commission_collected` · `commission_adjusted` · `collection_reversed` — `actor_type`: `customer` | `staff` | `system` (إسناد تلقائي).

**كائن Deal:**

```json
{ "id": "uuid", "inquiry_id": "uuid", "listing_id": "uuid", "deal_value": "150000000.0000", "currency": "SYP", "deal_date": "2026-12-12", "terms_version_id": "uuid", "terms_version_number": 3, "responsible_staff_id": "uuid", "recorded_by": "uuid", "note": null, "created_at": "…" }
```

`terms_version_*` = نسخة شروط الوساطة التي وافق عليها المالك على العقار (من المراجعة المعتمدة، وإلا آخر مراجعة تحمل موافقة)، أو `null` إن لم تُسجَّل موافقة.

**كائن Commission:**

```json
{
  "id": "uuid", "deal_id": "uuid", "inquiry_id": "uuid",
  "amount": "2500000.0000", "currency": "SYP", "status": "partially_collected",
  "collected_amount": "1000000.0000", "remaining_amount": "1500000.0000",
  "responsible_staff_id": "uuid", "recorded_by": "uuid", "recorded_at": "…",
  "collected_at": null, "collected_by": null, "collection_method_note": null, "collection_recorded_at": null,
  "collections": [
    { "id": "uuid", "amount": "1000000.0000", "collected_on": "2026-12-20", "method_note": "نقداً في المكتب", "recorded_by": "uuid", "recorded_at": "…", "reversed_at": null, "reversed_by": null, "reversal_reason": null }
  ],
  "adjustments": [
    { "id": "uuid", "old_amount": "3000000.0000", "new_amount": "2500000.0000", "reason": "خصم متفق عليه", "adjusted_by": "uuid", "adjusted_at": "…" }
  ]
}
```

- `status`: `due` \| `partially_collected` \| `collected`. `collected_amount` صافٍ بعد العكس، و `remaining_amount = amount − collected_amount`.
- `collections[]` الأقساط الأقدم أولاً؛ القسط المعكوس يبقى ظاهراً بـ `reversed_at`.
- الحقول القديمة `collected_at`, `collected_by`, `collection_method_note`, `collection_recorded_at` تُملأ **فقط** عندما `status = collected`، وتُفرَّغ خلاف ذلك. `collected_at` تاريخ فقط (`YYYY-MM-DD`).

> **المبالغ نصوص (strings):** `deal_value` و `amount` تُرسَل **كنص** وليس رقم JSON، لأن القاعدة `string` + regex: `^(?=.*[1-9])\d{1,16}(\.\d{1,4})?$` (موجب، حتى 16 خانة صحيحة و4 عشرية). إرسال `150000000` كرقم ← 422. العملات المسموحة: `SYP` و `USD` فقط.

### 23.1 قائمة الاستفسارات

`GET /admin/inquiries` · **الصلاحية:** `inquiries.view` أو `inquiries.view_all` أو `inquiries.assign` (+ نطاق السجلات) · **ترقيم:** الشكل D (25، يقبل `per_page` حتى 100) · الترتيب: آخر تواصل أولاً

| Query | القواعد |
| --- | --- |
| `stage` | `new` \| `contacted` \| `viewing` \| `negotiation` \| `deal` \| `closed_without_deal` |
| `assignment` | `mine` (المسندة إليّ) \| `unassigned` |
| `listing_id` | UUID |
| `open` | boolean: `true` = غير نهائية، `false` = `deal`/`closed_without_deal` |
| `page` | رقم الصفحة |

عناصر `data.items.data[]` = StaffInquiry **بدون** `owner` و `deal` و `commission` و `timeline`.

### 23.2 عرض استفسار

`GET /admin/inquiries/{inquiry}` · **الصلاحية:** كما في §23.1 ← `{ "inquiry": StaffInquiry }` (كامل مع `owner` والخط الزمني)

404 إن كان خارج نطاقك.

### 23.3 إسناد / إعادة إسناد

`POST /admin/inquiries/{inquiry}/assign` · **الصلاحية:** `inquiries.assign`

| الحقل | القواعد |
| --- | --- |
| `staff_id` | مطلوب، UUID |
| `note` | اختياري، ≤2000 (يُحفظ في نشاط الإسناد) |

**200** ← `{ "inquiry": StaffInquiry }`

- يجب أن يكون الاستفسار مرئياً لك (بدون `view_all` يمكنك إسناد غير المسند أو المسند إليك فقط؛ غيره 404).
- إعادة نفس الإسناد لا تفعل شيئاً (200 بلا نشاط ولا إشعار).
- الموظف المُسنَد إليه يصله إشعار `inquiry.assigned` في صندوقه (§26).

| خطأ | السبب |
| --- | --- |
| 422 `INQUIRY_ASSIGNEE_INELIGIBLE` | الموظف غير موجود، أو غير نشط، أو لا يملك `inquiries.view` |
| 409 `INQUIRY_CLOSED` | الاستفسار في مرحلة نهائية |

### 23.4 تغيير المرحلة / الإغلاق بلا صفقة

`POST /admin/inquiries/{inquiry}/stage` · **الصلاحية:** `inquiries.update` + أن يكون مسنداً إليك (أو `inquiries.view_all`)

| الحقل | القواعد |
| --- | --- |
| `stage` | مطلوب: `contacted` \| `viewing` \| `negotiation` \| `deal` \| `closed_without_deal` |
| `note` | اختياري، ≤2000 |
| `reason` | مطلوب إن كان `stage = closed_without_deal`؛ 3–1000 |

**200** ← `{ "inquiry": StaffInquiry }`

| خطأ | السبب |
| --- | --- |
| 409 `INQUIRY_INVALID_STAGE_TRANSITION` | ليست المرحلة التالية مباشرة (استخدم `next_stage`) |
| 409 `INQUIRY_DEAL_REQUIRES_RECORD` | `stage = deal` — استخدم §23.6 |
| 409 `INQUIRY_CLOSED` | الاستفسار نهائي |
| 404 | غير مسند إليك |

### 23.5 إضافة ملاحظة داخلية

`POST /admin/inquiries/{inquiry}/notes` · **الصلاحية:** `inquiries.update` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `note` | مطلوب، 2–2000 |

**201** ← `{ "activity": InquiryActivity }` (`type: "note"`). لا تظهر للباحث. مسموحة حتى على استفسار مغلق.

### 23.6 تسجيل الصفقة

`POST /admin/inquiries/{inquiry}/deal` · **الصلاحية:** `deals.create` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `deal_value` | مطلوب، **نص** مبلغ موجب (انظر أعلاه) |
| `currency` | مطلوب: `SYP` \| `USD` |
| `deal_date` | مطلوب، `YYYY-MM-DD`، اليوم أو قبله |
| `note` | اختياري، ≤2000 |
| `terms_version_id`, `responsible_staff_id`, `commission_percentage` | ممنوعة |

**201** ← `{ "deal": Deal, "inquiry": StaffInquiry }`

- ينقل الاستفسار إلى `deal` (نهائي) ويضبط `closed_at`.
- `responsible_staff_id` = الموظف المُسنَد، وإلا مُسجِّل الصفقة.
- UC-39: إن كان الإعلان منشوراً يُؤرشف تلقائياً بسبب `rented` إن كان غرضه إيجاراً، وإلا `sold`، ويُسجَّل `listing.archived` باسم مُسجِّل الصفقة. إعلان مؤرشف أو غير منشور يبقى كما هو، والصفقة تُسجَّل في كل الأحوال.

| خطأ | السبب |
| --- | --- |
| 409 `DEAL_NOT_ALLOWED_AT_STAGE` | المرحلة ليست `negotiation` (استخدم `can_record_deal`) |
| 409 `DEAL_ALREADY_RECORDED` | سُجّلت صفقة سابقاً |

### 23.7 تسجيل العمولة

`POST /admin/inquiries/{inquiry}/commission` · **الصلاحية:** `commissions.record` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `amount` | مطلوب، **نص** مبلغ موجب |
| `currency` | مطلوب: `SYP` \| `USD` (لا يلزم أن تطابق عملة الصفقة) |
| `percentage`, `status` | ممنوعة (لا حساب نسبة؛ المبلغ يُدخل يدوياً) |

**201** ← `{ "commission": Commission }` بحالة `due`.

| خطأ | السبب |
| --- | --- |
| 409 `COMMISSION_REQUIRES_DEAL` | لا توجد صفقة |
| 409 `COMMISSION_ALREADY_RECORDED` | سُجّلت عمولة سابقاً (للتصحيح §23.8.1) |

### 23.8 تحصيل العمولة (كاملة أو قسط)

`POST /admin/inquiries/{inquiry}/commission/collect` · **الصلاحية:** `commissions.collect` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `collected_at` | مطلوب، `YYYY-MM-DD`، اليوم أو قبله (تاريخ التحصيل الفعلي) |
| `method_note` | مطلوب، 3–500 (كيف حُصّلت: نقداً، حوالة…) |
| `amount` | **اختياري**، نص مبلغ (`^\d{1,16}(\.\d{1,4})?$`). بدونه يُحصَّل **كل المتبقي**؛ معه يُسجَّل قسط >0 و ≤ `remaining_amount` |

**200** ← `{ "commission": Commission }` (`partially_collected` أو `collected`).

- إعادة نفس الطلب (نفس الموظف والمبلغ والتاريخ والملاحظة) خلال دقيقة لا تنشئ قسطاً ثانياً.
- يُسجَّل حدث `commission.collected` لكل قسط، ونشاط `commission_collected` بملاحظة «400.0000 USD — <الملاحظة>». حدث المؤشرات `commission.collected` يُسجَّل فقط عند اكتمال التحصيل.

| خطأ | السبب |
| --- | --- |
| 409 `COMMISSION_NOT_RECORDED` | لم تُسجَّل عمولة |
| 409 `COMMISSION_ALREADY_COLLECTED` | محصّلة بالكامل |
| 422 `COLLECTION_EXCEEDS_BALANCE` | القسط أكبر من المتبقي؛ `details.remaining_amount` |

### 23.8.1 تصحيح مبلغ العمولة

`POST /admin/inquiries/{inquiry}/commission/adjust` · **الصلاحية:** `commissions.adjust` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `amount` | مطلوب، نص مبلغ موجب، **≥ `collected_amount`** |
| `reason` | مطلوب، 3–1000 |
| `currency`, `percentage` | ممنوعة |

**200** ← `{ "commission": Commission }` مع سطر جديد في `adjustments[]` وحالة محسوبة من جديد. المبلغ نفسه لا يسجّل شيئاً. حدث تدقيق `commission.adjusted` (قبل/بعد) ونشاط `commission_adjusted`.

| خطأ | السبب |
| --- | --- |
| 409 `COMMISSION_NOT_RECORDED` | لم تُسجَّل عمولة |
| 422 `COMMISSION_BELOW_COLLECTED` | المبلغ الجديد أقل مما حُصّل؛ `details.collected_amount` |

### 23.8.2 عكس قسط محصّل

`POST /admin/inquiries/{inquiry}/commission/collections/{collection}/reverse` · **الصلاحية:** `commissions.adjust` + الإسناد (أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–1000 |

**200** ← `{ "commission": Commission }`؛ ينقص `collected_amount` بقيمة القسط وتُحسب الحالة من جديد. القسط يبقى في `collections[]` بـ `reversed_at`. حدث تدقيق `commission.collection_reversed` ونشاط `collection_reversed`.

| خطأ | السبب |
| --- | --- |
| 404 | قسط غير موجود أو لعمولة استفسار آخر |
| 409 `COLLECTION_ALREADY_REVERSED` | معكوس سابقاً |

> `commissions.adjust` صلاحية جديدة يملكها `admin` فقط (لا المتابعة)؛ شغّل `php artisan db:seed --force` على الخادم. في `capabilities` يظهر الإجراء `inquiries.actions.adjust_commission`.

### 23.9 كشف رقم الباحث / المالك

`POST /admin/inquiries/{inquiry}/seeker/reveal` · `POST /admin/inquiries/{inquiry}/owner/reveal` · **الصلاحية:** `sensitive_data.reveal` + الإسناد (أو `inquiries.view_all`)

| الحقل | القواعد |
| --- | --- |
| `purpose` | مطلوب، 3–500 |

**200** ← `{ "phone": "+963933123445" }` مع `Cache-Control: no-store`.

- كل كشف يُكتب في `sensitive-access-logs` (`target_type: customer`, `field: phone`, `metadata: { inquiry_id, party }`) وفي سجل الإجراءات (`inquiry.seeker_phone_revealed` / `inquiry.owner_phone_revealed`) ضمن نفس المعاملة.
- 404 إن لم يكن مسنداً إليك أو لم يُعثر على الحساب/العقار.

### 23.10 التقرير الشهري لكل موظف

`GET /admin/brokerage-reports/monthly` · **الصلاحية:** `brokerage_reports.view` · بلا ترقيم

| Query | القواعد |
| --- | --- |
| `month` | مطلوب، `YYYY-MM` |

```json
{
  "data": {
    "report": {
      "month": "2026-12",
      "currencies": ["SYP", "USD"],
      "employees": [
        {
          "staff_id": "uuid",
          "staff_name": "Rami K.",
          "inquiries_assigned": 14,
          "deals_count": 2,
          "deal_value": { "SYP": "300000000.0000", "USD": "0.0000" },
          "commissions_due": { "SYP": "2500000.0000", "USD": "0.0000" },
          "commissions_collected": { "SYP": "0.0000", "USD": "1200.0000" }
        }
      ],
      "totals": {
        "inquiries_assigned": 14,
        "deals_count": 2,
        "deal_value": { "SYP": "300000000.0000", "USD": "0.0000" },
        "commissions_due": { "SYP": "2500000.0000", "USD": "0.0000" },
        "commissions_collected": { "SYP": "0.0000", "USD": "1200.0000" }
      }
    }
  }
}
```

| الحقل | التعريف |
| --- | --- |
| `inquiries_assigned` | استفسارات **مختلفة** أُسندت للموظف خلال الشهر |
| `deals_count`, `deal_value` | صفقات `deal_date` لها ضمن الشهر، منسوبة للموظف المسؤول |
| `commissions_due` | عمولات **سُجّلت** خلال الشهر **وما زالت** `due` |
| `commissions_collected` | عمولات `collected_at` لها ضمن الشهر |

- المبالغ نصوص بـ 4 خانات عشرية، مجمّعة **لكل عملة على حدة** دون أي تحويل أو جمع بين العملات.
- يظهر الموظف فقط إن كان له نشاط في الشهر. الترتيب بالاسم. `staff_name` قد يكون `null`.

### 23.11 تصدير التقرير الشهري CSV

`GET /admin/brokerage-reports/monthly/export?month=YYYY-MM` · **الصلاحية:** `brokerage_reports.view` **و** `brokerage_reports.export` (403 بدونها)

> `brokerage_reports.export` جديدة (قرار المستخدم 2026-12-21)، يملكها دور `admin` فقط عبر الـ seeder؛ على الخادم شغّل `php artisan db:seed --force` لإنشائها. في `GET /admin/dashboard/capabilities` يظهر الإجراء `inquiries.actions.export_reports`.

- ملف `text/csv; charset=UTF-8` مع BOM، اسمه `brokerage-report-YYYY-MM.csv`، `Cache-Control: no-store`.
- الأعمدة: `staff_id, staff_name, inquiries_assigned, deals_count, deal_value_SYP, deal_value_USD, commissions_due_SYP, commissions_due_USD, commissions_collected_SYP, commissions_collected_USD`.
- صف لكل موظف، **بلا صف إجماليات**.
- كل تصدير يُسجَّل كحدث `brokerage_report.exported`.

---

## 24. الخدمات المضافة

طابور طلبات الخدمات المضافة (FR-ADM-08، UC-44) وكتالوج أنواع الخدمات (FR-SRV-01). **لا يوجد أي مسار دفع**: الخدمات تُتابَع هاتفياً وتُحصَّل خارج التطبيق (BR-28). السعر في الكتالوج للعرض فقط.

### 24.0 قواعد عامة

**نطاق السجلات:**

| ما يملكه الموظف | ما يراه | ما يعمل عليه (حالة، ملاحظة، كشف رقم) |
| --- | --- | --- |
| `service_requests.view_all` | كل الطلبات | كل الطلبات |
| `service_requests.view` | غير المسندة + المسندة إليه | المسندة إليه فقط؛ غير المسندة يجب **استلامها** أولاً (§24.3) |
| غير ذلك | لا شيء | لا شيء |

- طلب خارج ما تراه ← **404**.
- طلب تراه (غير مسند) لكن لم تستلمه ← **409 `SERVICE_REQUEST_CLAIM_REQUIRED`** عند تغيير الحالة أو إضافة ملاحظة أو كشف الرقم.

**دورة حياة الطلب:**

```
new ──▶ contacted ──▶ scheduled ──▶ executed (نهائي)
 │          │             │
 └──────────┴─────────────┴──▶ cancelled (نهائي)
```

| من | إلى المسموح |
| --- | --- |
| `new` | `contacted`, `cancelled` |
| `contacted` | `scheduled`, `cancelled` |
| `scheduled` | `executed`, `cancelled` |
| `executed`, `cancelled` | — |

| الحالة | `label_ar` | `label_en` |
| --- | --- | --- |
| `new` | جديد | New |
| `contacted` | تم التواصل | Contacted |
| `scheduled` | مجدول | Scheduled |
| `executed` | منفّذ | Executed |
| `cancelled` | ملغى | Cancelled |

- كل انتقال يكتب سطراً واحداً في `timeline` ويرسل **إشعاراً واحداً** لصاحب الطلب.
- يستطيع العميل إلغاء طلبه من التطبيق قبل التنفيذ؛ يصل إشعار للموظف المسند إن وُجد.

**كائن StaffServiceRequest:**

```json
{
  "id": "uuid",
  "reference": "SRV-261205-7KQ2MX",
  "status": "contacted",
  "status_label_ar": "تم التواصل",
  "status_label_en": "Contacted",
  "allowed_transitions": ["scheduled", "cancelled"],
  "service_type": { "id": "uuid", "code": "inspection", "name_ar": "كشف ومعاينة", "name_en": "Inspection and viewing" },
  "requester": { "id": "uuid", "display_name": "Ahmad", "phone_masked": "+963*******45" },
  "listing_id": null,
  "region": { "id": "uuid", "name_ar": "دمشق", "name_en": "Damascus" },
  "note": "أفضّل المعاينة صباحاً",
  "preferred_contact_time": "بعد الساعة 5",
  "assigned_staff": { "id": "uuid", "full_name": "Sara" },
  "assigned_at": "…",
  "contacted_at": "…",
  "scheduled_at": null,
  "executed_at": null,
  "cancelled_at": null,
  "cancelled_by": null,
  "cancellation_reason": null,
  "created_at": "…",
  "updated_at": "…",
  "timeline": [
    { "id": "uuid", "from_status": null, "to_status": "new", "actor_type": "customer", "actor_id": "uuid", "note": null, "occurred_at": "…" },
    { "id": "uuid", "from_status": "new", "to_status": "contacted", "actor_type": "staff", "actor_id": "uuid", "note": null, "occurred_at": "…" }
  ],
  "notes": [
    { "id": "uuid", "staff_id": "uuid", "body": "اتصلت ولم يرد", "created_at": "…" }
  ]
}
```

- استخدم `allowed_transitions` لعرض أزرار الحالة بدل تكرار الجدول في الواجهة.
- `cancelled_by` ∈ `customer` | `staff` | `null`. `actor_type` في `timeline` ∈ `customer` | `staff`.
- `timeline` و `notes` تظهر في التفاصيل ونتائج العمليات فقط، **لا** في القائمة.

**كائن ServiceType:**

```json
{
  "id": "uuid",
  "code": "inspection",
  "name_ar": "كشف ومعاينة",
  "name_en": "Inspection and viewing",
  "description_ar": "كشف ومعاينة ميدانية للعقار.",
  "description_en": "On-site inspection and viewing of the property.",
  "price": { "amount": "25.0000", "currency": "USD" },
  "is_active": true,
  "display_order": 1
}
```

`price` = `null` إن لم يُحدد سعر (المبلغ والعملة معاً أو لا شيء).

---

### 24.1 طابور الطلبات

`GET /admin/service-requests` · **الصلاحية:** `service_requests.view` أو `service_requests.view_all` (+ النطاق) · **ترقيم:** الشكل A · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `status` | `new` \| `contacted` \| `scheduled` \| `executed` \| `cancelled` |
| `assigned` | `me` \| `unassigned` \| UUID موظف (يضيّق ما تراه أصلاً فقط) |
| `service_type_id` | UUID |
| `page`, `per_page` | per_page 1–100 (افتراضي 20) |

كل عنصر = StaffServiceRequest بدون `timeline` و `notes`.

---

### 24.2 تفاصيل طلب

`GET /admin/service-requests/{serviceRequest}` · **الصلاحية:** `service_requests.view` أو `service_requests.view_all` (+ النطاق)

**200** ← `{ "service_request": StaffServiceRequest }` · **404** خارج النطاق.

---

### 24.3 استلام طلب (Claim)

`POST /admin/service-requests/{serviceRequest}/claim` · **الصلاحية:** (`service_requests.view` أو `view_all`) **و** `service_requests.update` · بلا جسم

يُسند الطلب غير المسند إليك. **200** ← `{ "service_request": … }`

| خطأ | السبب |
| --- | --- |
| 409 `SERVICE_REQUEST_CLOSED` | الطلب `executed` أو `cancelled` |
| 409 `SERVICE_REQUEST_ALREADY_ASSIGNED` | مسند لموظف آخر (سبقك أحد إليه) |

> استلام طلب مسند إليك أصلاً يعود كما هو (200). لا يُرسل إشعار عند الاستلام الذاتي.

---

### 24.4 إسناد طلب

`POST /admin/service-requests/{serviceRequest}/assign` · **الصلاحية:** `service_requests.assign`

| الحقل | القواعد |
| --- | --- |
| `staff_id` | مطلوب، UUID لموظف موجود |

الموظف المسند إليه يجب أن يكون `active` ويملك `service_requests.view` أو `view_all`. يعمل للإسناد وإعادة الإسناد. **200** ← `{ "service_request": … }`

| خطأ | السبب |
| --- | --- |
| 422 `SERVICE_REQUEST_INVALID_ASSIGNEE` | الموظف غير نشط أو لا يملك صلاحية الطابور |
| 409 `SERVICE_REQUEST_CLOSED` | الطلب `executed` أو `cancelled` |

> - هذا المسار لا يطبّق نطاق السجلات: صاحب `service_requests.assign` يسند أي طلب.
> - إشعار للموظف المسند إليه إلا إذا أسندت لنفسك. الإسناد لنفس الموظف الحالي لا يغيّر شيئاً.

---

### 24.5 تغيير الحالة

`POST /admin/service-requests/{serviceRequest}/status` · **الصلاحية:** (`service_requests.view` أو `view_all`) **و** `service_requests.update` · يتطلب أن يكون الطلب مسنداً إليك أو أن تملك `view_all`

| الحقل | القواعد |
| --- | --- |
| `status` | مطلوب: `contacted` \| `scheduled` \| `executed` \| `cancelled` |
| `scheduled_at` | تاريخ/وقت بعد الآن؛ **مطلوب** مع `scheduled` وممنوع مع غيرها (أرسله بإزاحة المنطقة الزمنية، يُخزَّن UTC) |
| `note` | 3–2000؛ **مطلوب** مع `cancelled` (يُحفظ كسبب الإلغاء) |

**200** ← `{ "service_request": … }`

| خطأ | السبب |
| --- | --- |
| 404 | خارج النطاق |
| 409 `SERVICE_REQUEST_CLAIM_REQUIRED` | الطلب غير مسند إليك (استلمه أولاً) |
| 409 `SERVICE_REQUEST_INVALID_TRANSITION` | الانتقال غير مسموح من الحالة الحالية (منها تكرار نفس الحالة) |

> `executed` يحدد `executed_at`؛ `cancelled` يحدد `cancelled_at` و `cancelled_by: staff` و `cancellation_reason`. إشعار للعميل بالحالة الجديدة (`service_request.status_changed`، FR-NTF-04): العنوان «طلب :service_ar :status_phrase_ar» مثل «طلب تصوير احترافي أصبح مجدولاً»، والنص «رقم الطلب :reference». مفاتيح `data`: `service_request_id`, `reference`, `service_code`, `service_ar`, `service_en`, `status`, `status_ar`, `status_en`, `status_phrase_ar`, `status_phrase_en`, `scheduled_at`.

### 24.5.1 تغيير موعد طلب مجدول

`POST /admin/service-requests/{serviceRequest}/reschedule` · **الصلاحية:** (`service_requests.view` أو `view_all`) **و** `service_requests.update` · نفس نطاق §24.5 (المسند إليك أو `view_all`)

| الحقل | القواعد |
| --- | --- |
| `scheduled_at` | مطلوب، تاريخ/وقت **بعد الآن** (بإزاحة المنطقة الزمنية؛ يُخزَّن UTC) |
| `reason` | مطلوب، 3–2000 |

**200** ← `{ "service_request": StaffServiceRequest }`

- يُكتب سطر في `timeline` من `scheduled` إلى `scheduled` مع `note = reason`، وإشعار واحد للعميل `service_request.rescheduled` (data: `service_request_id`, `reference`, `service_code`, `scheduled_at`)، وحدث تدقيق `service_request.rescheduled` (قبل/بعد `scheduled_at`).
- إرسال الموعد نفسه يعيد 200 دون أي أثر.

| خطأ | السبب |
| --- | --- |
| 404 | خارج النطاق (مستلم من غيرك) |
| 409 `SERVICE_REQUEST_CLAIM_REQUIRED` | الطلب غير مستلم |
| 409 `SERVICE_REQUEST_NOT_SCHEDULED` | الحالة ليست `scheduled` |
| 422 | `scheduled_at` أو `reason` غير صالح |

---

### 24.6 إضافة ملاحظة داخلية

`POST /admin/service-requests/{serviceRequest}/notes` · **الصلاحية:** (`service_requests.view` أو `view_all`) **و** `service_requests.update` · نفس شرط الإسناد · **201**

| الحقل | القواعد |
| --- | --- |
| `body` | مطلوب، 2–5000 |

```json
{ "data": { "note": { "id": "uuid", "staff_id": "uuid", "body": "…", "created_at": "…" } } }
```

أخطاء: 404 خارج النطاق، 409 `SERVICE_REQUEST_CLAIM_REQUIRED`. تُضاف حتى على طلب منتهٍ.

---

### 24.7 كشف رقم صاحب الطلب

`POST /admin/service-requests/{serviceRequest}/requester-phone/reveal` · **الصلاحية:** (`service_requests.view` أو `view_all`) **و** `sensitive_data.reveal` · نفس شرط الإسناد

| الحقل | القواعد |
| --- | --- |
| `purpose` | مطلوب، 3–500 |

**200** (مع `Cache-Control: no-store`):

```json
{ "data": { "service_request_id": "uuid", "phone": "+963933123445" } }
```

أخطاء: 404 خارج النطاق، 409 `SERVICE_REQUEST_CLAIM_REQUIRED`.

> يُكتب سجل وصول حساس (`target_type: customer`, `field: phone`, `metadata.service_request_id`) وحدث تدقيق `service_request.requester_phone_revealed` في نفس المعاملة قبل إرجاع الرقم.

---

### 24.8 أنواع الخدمات — القائمة

`GET /admin/service-types` · **الصلاحية:** `service_catalog.manage` أو `service_requests.view` أو `service_requests.view_all` · **بلا ترقيم** · تشمل غير النشطة · الترتيب `display_order`

```json
{ "data": { "items": [ServiceType] } }
```

الكتالوج المبدئي (seeder): `social_media_marketing`, `inspection`, `legal_consultation`, `professional_photography`.

---

### 24.9 أنواع الخدمات — إنشاء

`POST /admin/service-types` · **الصلاحية:** `service_catalog.manage` · **201** ← `{ "service_type": ServiceType }`

| الحقل | القواعد |
| --- | --- |
| `code` | مطلوب، 2–60، `^[a-z][a-z0-9_]*$`، فريد |
| `name_ar`, `name_en` | مطلوب، 2–160 |
| `description_ar`, `description_en` | اختياري/null، ≤2000 |
| `price_amount` | اختياري/null، حتى 4 خانات عشرية، ≥0؛ مطلوب إن أُرسلت `price_currency` |
| `price_currency` | اختياري/null، `^[A-Z]{3}$`؛ مطلوب إن أُرسل `price_amount` |
| `is_active` | اختياري، boolean |
| `display_order` | اختياري، 0–100000 |

---

### 24.10 أنواع الخدمات — تعديل

`PATCH /admin/service-types/{serviceType}` · **الصلاحية:** `service_catalog.manage` · نفس الحقول اختيارياً (`code` فريد مع تجاهل السجل نفسه) ← `{ "service_type": ServiceType }`

> إرسال `price_amount: null` أو `price_currency: null` يمسح السعر بالكامل (المبلغ والعملة معاً). لإخفاء خدمة عن التطبيق استخدم `is_active: false`.

---

### 24.11 أنواع الخدمات — حذف

`DELETE /admin/service-types/{serviceType}` · **الصلاحية:** `service_catalog.manage` ← `{ "deleted": true }`

| خطأ | السبب |
| --- | --- |
| 409 `SERVICE_TYPE_IN_USE` | للنوع طلبات (حالية أو سابقة)؛ عطّله بدل حذفه |

---

## 25. البانرات

المحتوى الذي تديره اللوحة للتطبيق: البانرات، شاشات الافتتاح، الأسئلة الشائعة، والشروط والخصوصية. هذا القسم يبدأ بالبانرات. البانرات الترويجية تظهر في موضع محدد داخل التطبيق خلال فترة عرض (FR-ADM-15 م.ق-1). الصلاحيات: `content.view` للقراءة، و`content.manage` للإنشاء والتعديل واستبدال الصورة والحذف.

**كائن Banner:**

```json
{
  "id": "uuid",
  "title_ar": "عروض الشتاء",
  "title_en": "Winter offers",
  "subtitle_ar": "خصومات حتى 20%",
  "subtitle_en": "Up to 20% off",
  "cta_label_ar": "تصفّح العروض",
  "cta_label_en": "Browse offers",
  "image_url": "https://api.insidesy.com/api/v1/admin/banners/<id>/image",
  "placement": "home_top",
  "link": { "type": "internal", "screen": "listing", "target_id": "uuid", "url": null },
  "starts_at": "2026-12-15T00:00:00.000000Z",
  "ends_at": "2027-01-15T00:00:00.000000Z",
  "is_active": true,
  "status": "scheduled",
  "display_order": 0,
  "created_by": "uuid",
  "updated_by": null,
  "created_at": "…",
  "updated_at": "…"
}
```

- `status` **محسوبة** وليست مخزّنة: `inactive` (`is_active=false`) ← `scheduled` (قبل `starts_at`) ← `expired` (عند `ends_at` أو بعده) ← وإلا `live`.
- `image_url` مسار admin محمي بالتوكن؛ لا يعمل داخل `<img src>` مباشرة. حمّله بـ `responseType: 'blob'` مع `Authorization` ثم `URL.createObjectURL`.
- شكل الرابط `link`:

| `link.type` | `screen` | `target_id` | `url` |
| --- | --- | --- | --- |
| `none` | null | null | null |
| `internal` | أحد الشاشات أدناه | مطلوب فقط مع `listing` و `organization` | null |
| `external` | null | null | رابط `https://` |

الشاشات (`link_screen`): `home`, `search`, `listing`, `organization`, `services`, `packages`, `property_request`.
المواضع (`placement`): `home_top`, `home_middle`, `search_top`.

### 25.1 القائمة

`GET /admin/banners` · **الصلاحية:** `content.view` · **ترقيم:** الشكل A · **الترتيب:** `placement` ثم `display_order` ثم الأحدث بدءاً

| Query | القواعد |
| --- | --- |
| `placement` | `home_top` \| `home_middle` \| `search_top` |
| `status` | `inactive` \| `scheduled` \| `live` \| `expired` |
| `page`, `per_page` | per_page 1–100 (افتراضي 20) |

### 25.2 عرض بانر

`GET /admin/banners/{banner}` · **الصلاحية:** `content.view` ← `{ "banner": Banner }`

### 25.3 صورة البانر

`GET /admin/banners/{banner}/image` · **الصلاحية:** `content.view`

يُرجع **الملف نفسه** (وليس JSON) مع `X-Content-Type-Options: nosniff`، وبأي حالة كان البانر. `404` إن لم يوجد الملف.

### 25.4 إنشاء بانر

`POST /admin/banners` · **الصلاحية:** `content.manage` · **`multipart/form-data`** · **201** ← `{ "banner": Banner }`

| الحقل | القواعد |
| --- | --- |
| `title_ar` | مطلوب، 2–200 |
| `title_en` | اختياري/null، ≤200 |
| `subtitle_ar`, `subtitle_en` | اختياري/null، ≤300 |
| `cta_label_ar`, `cta_label_en` | اختياري/null، ≤60 (نص زر الدعوة) |
| `image` | **مطلوب**، ملف صورة `jpg`/`jpeg`/`png`/`webp`، ≤ **4096 KB** |
| `placement` | مطلوب: `home_top` \| `home_middle` \| `search_top` |
| `link_type` | اختياري: `none` \| `internal` \| `external` (افتراضي `none`) |
| `link_screen` | مطلوب إن كان `link_type=internal`، وممنوع خلاف ذلك؛ إحدى الشاشات |
| `link_target_id` | UUID؛ مطلوب إن كانت الشاشة `listing` أو `organization`؛ ممنوع لغير `internal`؛ ممنوع لبقية الشاشات |
| `link_url` | مطلوب إن كان `link_type=external`، وممنوع خلاف ذلك؛ ≤2048؛ **`https://` فقط**، بلا بيانات دخول (`user:pass@`) وبلا مسافات أو محارف تحكم |
| `starts_at` | مطلوب، تاريخ/وقت |
| `ends_at` | مطلوب، تاريخ/وقت، **بعد** `starts_at` |
| `is_active` | اختياري، boolean (في multipart أرسل `1`/`0`) |
| `display_order` | اختياري، 0–100000 |
| `image_path`, `created_by`, `updated_by` | ممنوعة |

> يتحقق الخادم من وجود `link_target_id` فعلياً (عقار للشاشة `listing`، مكتب للشاشة `organization`)، وإلا يعيد 422 على `link_target_id`. لا يتحقق من أن العقار منشور حالياً.

### 25.5 تعديل بانر

`PATCH /admin/banners/{banner}` · **الصلاحية:** `content.manage` · **JSON** ← `{ "banner": Banner }`

- نفس حقول الإنشاء لكن كلها اختيارية، و**`image` ممنوع** هنا (استخدم §25.6).
- عند تغيير الرابط أرسل `link_type` دائماً: إرساله يعيد كتابة الرابط بالكامل ويمسح الحقول التي لا يستخدمها النوع الجديد. إرسال `link_screen` أو `link_url` بدون `link_type` يُرفض (422).
- إن أرسلت أحد طرفي الفترة فقط، يُقارن بالقيمة المخزّنة للطرف الآخر (422 `ends_at` إن لم تنتهِ الفترة بعد بدايتها).

### 25.6 استبدال الصورة

`POST /admin/banners/{banner}/image` · **الصلاحية:** `content.manage` · **`multipart/form-data`** ← `{ "banner": Banner }`

| الحقل | القواعد |
| --- | --- |
| `image` | مطلوب، `jpg`/`jpeg`/`png`/`webp`، ≤ 4096 KB |

تُحذف الصورة القديمة من التخزين بعد نجاح الاستبدال.

### 25.7 حذف بانر

`DELETE /admin/banners/{banner}` · **الصلاحية:** `content.manage` ← `{ "deleted": true }`

حذف **نهائي** للسجل وصورته (ليس أرشفة). لإيقاف العرض مؤقتاً استخدم `PATCH` مع `is_active: false`.

| خطأ | السبب |
| --- | --- |
| 403 | لا تملك `content.view` / `content.manage` |
| 404 | البانر أو ملف صورته غير موجود |
| 422 | حقل غير صالح: صورة بنوع أو حجم غير مسموح، رابط ليس `https`، شاشة بلا هدف أو هدف لشاشة لا تقبله، `ends_at` ليست بعد `starts_at`، `image` في PATCH |

أحداث التدقيق: `banner.created`, `banner.updated`, `banner.image_replaced`, `banner.deleted`.

### 25.8 شاشات الافتتاح (Splash وWelcome)

شاشتان ثابتتان يقرأهما التطبيق قبل الدخول عبر `GET /api/v1/public/app-screens`. `{screen}` هو `splash` أو `welcome`. تُنشآن تلقائياً بنصوص التصميم المعتمد.

| الطريقة | المسار | الصلاحية | الاستجابة |
| --- | --- | --- | --- |
| GET | `/admin/app-screens` | `content.view` | `{ "items": [AppScreen, AppScreen] }` |
| GET | `/admin/app-screens/{screen}` | `content.view` | `{ "screen": AppScreen }` |
| GET | `/admin/app-screens/{screen}/image` | `content.view` | بايتات الصورة (blob) |
| PATCH | `/admin/app-screens/{screen}` | `content.manage` | `{ "screen": AppScreen }` |
| POST | `/admin/app-screens/{screen}/image` | `content.manage` | `{ "screen": AppScreen }` |

`AppScreen` يحمل `id`، `key`، `image_url` (null إن لم تُرفع صورة)، `updated_by`، `updated_at`، وكل الحقول النصية أدناه بنسختي `_ar` و`_en`.

| الشاشة | الحقول القابلة للتعديل (كلها اختيارية وتقبل null) |
| --- | --- |
| `splash` | `tagline` (200)، `location` (120) |
| `welcome` | `headline` (200)، `body` (300)، `primary_cta` (إنشاء الحساب، 60)، `secondary_cta` (تصفح كزائر، 60)، `tertiary_cta` (تسجيل الدخول، 60) |

إرسال حقل من الشاشة الأخرى يعيد 422. الصورة تُرفع `multipart/form-data` بالحقل `image`: jpg/png/webp حتى 8192 KB.

أحداث التدقيق: `app_screen.updated`, `app_screen.image_replaced`.

### 25.9 الأسئلة الشائعة

الأسئلة التي يقرأها التطبيق في «المساعدة والدعم» عبر `GET /api/v1/public/faqs`. اللوحة تعرض النشط والمخفي معاً. التطبيق يعرض النشط فقط، بترتيب `display_order` ثم تاريخ الإنشاء.

| الطريقة | المسار | الصلاحية | الاستجابة |
| --- | --- | --- | --- |
| GET | `/admin/faqs` | `content.view` | `{ "items": [Faq, …] }` بلا ترقيم |
| POST | `/admin/faqs` | `content.manage` | **201** `{ "faq": Faq }` |
| PATCH | `/admin/faqs/{faq}` | `content.manage` | `{ "faq": Faq }` |
| DELETE | `/admin/faqs/{faq}` | `content.manage` | `{ "deleted": true }` |

| Query في القائمة | القواعد |
| --- | --- |
| `q` | ≤100، يبحث في السؤال والجواب بالعربية والإنجليزية |
| `is_active` | منطقي: النشط فقط أو المخفي فقط |

كائن `Faq` في اللوحة:

```json
{
  "id": "uuid",
  "question_ar": "كيف أنشر عقاري على Inside؟",
  "question_en": "How do I publish my property on INSIDE?",
  "answer_ar": "من «أضف عقار» اختر النوع والغرض…",
  "answer_en": null,
  "display_order": 10,
  "is_active": true,
  "created_at": "2026-12-29T11:16:54.000000Z",
  "updated_at": "2026-12-29T11:16:54.000000Z"
}
```

| الحقل | القواعد عند الإنشاء | عند التعديل |
| --- | --- | --- |
| `question_ar` | مطلوب، 3–300 | اختياري، نفس الحدود |
| `answer_ar` | مطلوب، 3–5000 | اختياري، نفس الحدود |
| `question_en` | اختياري، `null` مسموح، ≤300 | اختياري، نفس الحد |
| `answer_en` | اختياري، `null` مسموح، ≤5000 | اختياري، نفس الحد |
| `display_order` | اختياري، 0–10000، افتراضي 0 | اختياري |
| `is_active` | اختياري، افتراضي `true` | اختياري |

الحذف نهائي. لإخفاء سؤال عن التطبيق دون حذفه أرسل `is_active: false`.

| خطأ | السبب |
| --- | --- |
| 403 | العرض بلا `content.view`، أو التعديل بلا `content.manage` |
| 404 | السؤال غير موجود |
| 422 | سؤال أو جواب أقصر من الحد، أو حقل غير صالح |

أحداث التدقيق: `content.faq_created`, `content.faq_updated`, `content.faq_deleted`.

### 25.10 الشروط والخصوصية

نصوص «الشروط والخصوصية» (Figma 1:7444). اللوحة تكتب نسخة كمسودة ثم تنشرها. التطبيق يقرأ أحدث نسخة منشورة عبر `GET /api/v1/public/legal-documents/{type}`، والموقع يعرضها في `/terms` و`/privacy`. النسخة المنشورة لا تُعدَّل ولا تُحذف: لأي تغيير أنشئ نسخة جديدة وانشرها.

| الطريقة | المسار | الصلاحية | الاستجابة |
| --- | --- | --- | --- |
| GET | `/admin/legal-pages` | `content.view` | `{ "items": [LegalPage, …], "current": { "terms": uuid\|null, "privacy": uuid\|null } }` |
| POST | `/admin/legal-pages` | `content.manage` | **201** `{ "document": LegalPage }` بحالة `draft` |
| GET | `/admin/legal-pages/{page}` | `content.view` | `{ "document": LegalPage }` |
| PATCH | `/admin/legal-pages/{page}` | `content.manage` | `{ "document": LegalPage }` للمسودة فقط |
| POST | `/admin/legal-pages/{page}/publish` | `content.manage` | `{ "document": LegalPage }` بحالة `published` |
| DELETE | `/admin/legal-pages/{page}` | `content.manage` | `{ "deleted": true }` للمسودة فقط |

`GET` القائمة يقبل `type`: `terms` أو `privacy`. العناصر مرتبة بالنوع ثم الأحدث إنشاءً. `current` هو معرّف النسخة المنشورة الحالية لكل نوع، أو `null` إن لم تُنشر نسخة بعد.

كائن `LegalPage` في اللوحة:

```json
{
  "id": "uuid",
  "type": "terms",
  "version": "2026-12-01",
  "title_ar": "شروط الاستخدام",
  "title_en": "Terms of use",
  "body_ar": "1. عن Inside\n…",
  "body_en": null,
  "format": "text",
  "updated_at": "2026-12-29T11:16:54.000000Z",
  "url": "https://inside.example/terms",
  "status": "published",
  "published_at": "2026-12-29T11:16:54.000000Z",
  "created_at": "2026-12-29T11:10:00.000000Z",
  "edited_at": "2026-12-29T11:16:54.000000Z"
}
```

- `format` دائماً `text`. الموقع يعرض النص كما كُتب ويهرب أي وسم، فلا يُنفَّذ HTML.
- `updated_at` للعامة هو وقت النشر. في اللوحة `published_at` هو وقت النشر و`edited_at` آخر تعديل.
- `url` صفحة الموقع لنفس النوع.

| الحقل | القواعد عند الإنشاء | عند تعديل المسودة |
| --- | --- | --- |
| `type` | مطلوب: `terms` أو `privacy` | ممنوع |
| `version` | مطلوب، ≤40، أحرف وأرقام و`.` و`_` و`-`، فريد داخل النوع | اختياري، نفس القواعد |
| `title_ar` | مطلوب، 2–200 | اختياري |
| `title_en` | اختياري، ≤200 | اختياري |
| `body_ar` | مطلوب، 20–100000 | اختياري |
| `body_en` | اختياري، ≤100000 | اختياري |

| خطأ | السبب |
| --- | --- |
| 403 | صلاحية غير كافية |
| 404 | النسخة غير موجودة |
| 409 `LEGAL_PAGE_PUBLISHED` | تعديل أو حذف أو إعادة نشر نسخة منشورة |
| 422 | نوع غير صالح، أو رقم نسخة مكرر، أو نص أقصر من الحد |

أحداث التدقيق: `content.legal_page_created`, `content.legal_page_updated`, `content.legal_page_published`, `content.legal_page_deleted`.

---

## 26. الحملات وإشعارات الموظفين

قسمان: **الحملات** = إشعارات موجّهة للعملاء (داخل التطبيق + push) تُنشأ وتُعاين وتُرسل من اللوحة. **صندوق الموظف** = الإشعارات التشغيلية التي تصل الموظف نفسه، مع عدّادات الشريط الجانبي.

> لا توجد رسائل SMS هنا: SMS محجوزة لرموز OTP فقط.

### 26.0 دورة حياة الحملة

```
draft ──send (فوراً)──► scheduled ──► sending ──► sent
  │     send + scheduled_at ──► scheduled (حتى يحين الموعد)
  └──cancel──► cancelled ◄──cancel── scheduled
```

- التعديل والإرسال **للمسودة فقط**.
- الإلغاء مسموح من `draft` و `scheduled` فقط.
- الحذف (§26.7.1) للمسودة، أو للملغاة قبل بدء إرسالها.
- مهمة مجدولة تعمل **كل دقيقة** (`notifications:dispatch-campaigns`) ترسل الحملات التي حان موعدها، وتستأنف أي حملة بقيت `sending` بعد انقطاع.
- كل عميل يستلم الحملة **مرة واحدة** مهما تكرر الإرسال أو الاستئناف.
- الجمهور يُحسب **مرتين**: عند المعاينة، ثم من جديد لحظة الإرسال (فمن أطفأ التسويق بعد المعاينة لا يصله شيء).

**قواعد الجمهور (audience):**

| المعيار | المعنى |
| --- | --- |
| دائماً | عملاء بحالة `active` فقط |
| `category = marketing` | فقط من فعّل `marketing_opt_in`. `operational` تصل للجميع |
| `languages` | `ar` و/أو `en` (لغة العميل المفضلة) |
| `account_types` | أيٌّ منها (OR): `individual`, `developer`, `investment_company` تُطابق أنواع الحساب المطلوبة في ملف العميل؛ `office` = مالك مكتب **موثّق ونشط** |
| `region_ids`, `purpose_ids`, `property_type_ids` | «اهتمام»: اتحاد (UNION) بين (أ) مالكي عقارات غير مؤرشفة تطابق المعايير، و(ب) باحثين لديهم طلب عقار **مفتوح** يطابقها (المحافظة في طلبات العقار تشمل مناطقها). المعايير داخل كل مصدر تُدمج بـ AND |

المعايير المختلفة تُدمج بـ AND. جمهور فارغ `{}` = كل العملاء النشطين (ومن فعّل التسويق إن كانت `marketing`).

**كائن Campaign:**

```json
{
  "id": "uuid",
  "category": "marketing",
  "title": { "ar": "عروض الشتاء", "en": "Winter offers" },
  "body":  { "ar": "…", "en": "…" },
  "audience": { "account_types": ["individual"], "region_ids": ["uuid"], "languages": ["ar"] },
  "deep_link": { "screen": "listing", "target_id": "uuid" },
  "status": "draft",
  "scheduled_at": null,
  "sent_at": null,
  "cancelled_at": null,
  "statistics": { "recipients": 0, "delivered": 0, "skipped": 0, "opened": 0 },
  "created_at": "…"
}
```

- `statistics.recipients` = العملاء الذين حُدّدوا وقت الإرسال. `delivered` = من وصله الإشعار فعلاً. `skipped` = من رُفض عند التسليم (ألغى الاشتراك التسويقي أو لم يعد حسابه نشطاً أثناء الإرسال)، ودائماً `recipients = delivered + skipped`. `opened` = من قرأ الإشعار في صندوقه. اعرض `delivered` كعدد المستلمين الفعلي.
- `deep_link` قد يكون `null`؛ عند الإرسال تُستخدم `screen` (افتراضياً `notifications`) و `target_id` في بيانات الإشعار.

### 26.1 قائمة الحملات

`GET /admin/campaigns` · **الصلاحية:** `campaigns.view` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · الأحدث إنشاءً أولاً

| Query | القواعد |
| --- | --- |
| `status` | `draft` \| `scheduled` \| `sending` \| `sent` \| `cancelled` |
| `page` | رقم الصفحة |

### 26.2 عرض حملة

`GET /admin/campaigns/{campaign}` · **الصلاحية:** `campaigns.view` ← `{ "campaign": Campaign }`

### 26.3 إنشاء حملة (مسودة)

`POST /admin/campaigns` · **الصلاحية:** `campaigns.manage` · **201** ← `{ "campaign": Campaign }` بحالة `draft`

| الحقل | القواعد |
| --- | --- |
| `category` | مطلوب: `marketing` \| `operational` |
| `title_ar`, `title_en` | مطلوب، 2–200 |
| `body_ar`, `body_en` | مطلوب، 2–1000 |
| `audience` | **يجب أن يكون موجوداً** (قد يكون `{}`)؛ مفاتيحه فقط: `account_types`, `region_ids`, `purpose_ids`, `property_type_ids`, `languages` |
| `audience.account_types` | ≤4، مميزة: `individual` \| `office` \| `developer` \| `investment_company` |
| `audience.region_ids` | ≤50، UUIDs مميزة لمناطق موجودة **ونشطة**. المعطّلة ← 422 على `audience.region_ids.N` |
| `audience.purpose_ids` | ≤10، UUIDs مميزة لأغراض موجودة ونشطة (422 على `audience.purpose_ids.N`) |
| `audience.property_type_ids` | ≤30، UUIDs مميزة لأنواع موجودة ونشطة (422 على `audience.property_type_ids.N`) |
| `audience.languages` | ≤2: `ar` \| `en` |
| `deep_link` | اختياري/null؛ مفاتيحه فقط `screen`, `target_id` |
| `deep_link.screen` | مطلوب مع `deep_link`: `home` \| `listing` \| `office` \| `requests` \| `services` \| `notifications` |
| `deep_link.target_id` | اختياري، UUID. يستخدمه التطبيق مع `listing` (معرّف العقار) ومع `office` (معرّف المكتب، لا الـ slug) فقط، ويتجاهله مع باقي الشاشات |

> لا يُقبل أي استعلام حر ولا قائمة أرقام هواتف. قواعد `audience` نفسها تُطبَّق في التعديل (§26.4) والمعاينة (§26.5).

### 26.4 تعديل مسودة

`PATCH /admin/campaigns/{campaign}` · **الصلاحية:** `campaigns.manage` · نفس الحقول، كلها اختيارية ← `{ "campaign": Campaign }`

409 `CAMPAIGN_NOT_DRAFT` إن لم تكن `draft`.

### 26.5 معاينة حجم الجمهور

`POST /admin/campaigns/preview` · **الصلاحية:** `campaigns.manage`

| الحقل | القواعد |
| --- | --- |
| `category` | مطلوب: `marketing` \| `operational` |
| `audience` | مطلوب وجوده (قد يكون `{}`)، بنفس قواعد §26.3 |

**200** ← `{ "recipients_count": 1240 }` — عدد العملاء الذين ستصلهم الحملة **الآن**. لا ينشئ شيئاً.

### 26.6 إرسال فوري أو جدولة

`POST /admin/campaigns/{campaign}/send` · **الصلاحية:** `campaigns.send`

| الحقل | القواعد |
| --- | --- |
| `scheduled_at` | اختياري/null، تاريخ/وقت **بعد الآن**. غيابه = إرسال فوري |

**200** ← `{ "campaign": Campaign }`

- **جدولة:** الحالة `scheduled` حتى يحين الموعد ثم ترسلها المهمة الدورية.
- **فوري:** تُرسَل **هذه الحملة وحدها** داخل نفس الطلب، فتعود عادة بحالة `sent` مع `sent_at` و `statistics`. الحملات المجدولة الأخرى التي حان موعدها تبقى للمهمة الدورية (كل دقيقة). مع جمهور كبير جداً قد يطول الطلب؛ إن انقطع يكمل المُرسِل الدوري من حيث توقف دون تكرار.
- 409 `CAMPAIGN_NOT_DRAFT` إن لم تكن مسودة (لا يمكن إعادة إرسال حملة).

### 26.7 إلغاء حملة

`POST /admin/campaigns/{campaign}/cancel` · **الصلاحية:** `campaigns.manage` · بلا جسم ← `{ "campaign": Campaign }` بحالة `cancelled`

409 `CAMPAIGN_NOT_CANCELLABLE` إن كانت `sending` أو `sent` أو `cancelled`.

### 26.7.1 حذف حملة

`DELETE /admin/campaigns/{campaign}` · **الصلاحية:** `campaigns.manage` · بلا جسم ← `{ "deleted": true }`

- يُحذف فقط ما لم يصل لأحد: المسودة `draft`، أو الملغاة `cancelled` قبل أن يبدأ إرسالها. هكذا تخرج المسودات المتروكة من القائمة.
- غير ذلك ← 409 `CAMPAIGN_NOT_DELETABLE`. الحملة التي بدأ إرسالها أو أُرسلت تبقى مع إحصاءاتها.
- يُسجَّل في سجل التدقيق الحدث `campaign.deleted` مع الفئة والعنوانين والجمهور قبل الحذف.

---

**صندوق إشعارات الموظف:** كل المسارات التالية تتطلب موظفاً مصادَقاً فقط (لا صلاحية خاصة)، وتعمل على إشعارات الموظف الحالي فقط.

**كائن InboxNotification:**

```json
{
  "id": "uuid",
  "type": "inquiry.assigned",
  "category": "operational",
  "title": { "ar": "…", "en": "…" },
  "body":  { "ar": "…", "en": "…" },
  "data": { "inquiry_id": "uuid", "listing_reference": "LST-00482913" },
  "actions": [],
  "read_at": null,
  "created_at": "…"
}
```

**أنواع إشعارات الموظفين و `data` للتنقل:**

| `type` | متى | `data` |
| --- | --- | --- |
| `inquiry.assigned` | أُسند إليك استفسار | `inquiry_id`, `listing_reference` |
| `inquiry.recontacted` | الباحث تواصل مجدداً على استفسار مسند إليك | `inquiry_id`, `listing_reference`, `channel` |
| `request.assigned` | أُسند إليك طلب عقار | `request_id`, `reference` |
| `request.updated_by_seeker` / `request.closed_by_seeker` | الباحث عدّل/أغلق طلباً مسنداً إليك | `request_id`, `reference` |
| `request.no_response` | الباحث لم يؤكد استمرار البحث | `request_id`, `reference` |
| `offer.want_viewing` / `offer.not_suitable` | رد الباحث على عرض أرسلته | `request_id`, `reference`, `offer_id`, `listing_reference` |
| `service_request.assigned` | أُسند إليك طلب خدمة (من غيرك) | `service_request_id`, `reference` |
| `service_request.cancelled_by_customer` | العميل ألغى طلب خدمة مسنداً إليك | `service_request_id`, `reference` |
| `payment.transfer_receipt_submitted` | (D2، مغلق افتراضياً) رفع دافع إيصال تحويل للمراجعة — لحاملي `payments.reconcile` | `payment_id`, `reference`, `amount`, `currency` |
| `investment.interest_registered` | (D3، مغلق افتراضياً) اهتمام جديد بفرصة — لحاملي `investment_interests.export` | `target_id`, `title` |

### 26.8 قائمة إشعاراتي

`GET /admin/notifications` · **الصلاحية:** موظف مصادَق · **ترقيم:** الشكل A + `unread_count` · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `unread_only` | boolean |
| `page` | ≥1 |
| `per_page` | 1–**50** (افتراضي 20) |

```json
{
  "data": {
    "items": [InboxNotification],
    "unread_count": 3,
    "pagination": { "current_page": 1, "per_page": 20, "total": 41, "last_page": 3 }
  }
}
```

`unread_count` = كل غير المقروء للموظف (لا يتأثر بالفلتر ولا بالصفحة).

### 26.9 تعليم إشعار كمقروء

`POST /admin/notifications/{notification}/read` ← `{ "notification": InboxNotification }`

idempotent (لا يغيّر `read_at` إن كان مقروءاً). إشعار موظف آخر ← 404.

### 26.10 تعليم الكل كمقروء

`POST /admin/notifications/read-all` ← `{ "marked_read": 7 }` (عدد ما تغيّر).

### 26.11 عدّادات الشريط الجانبي

`GET /admin/notifications/counters` · **الصلاحية:** موظف مصادَق؛ كل عدّاد يظهر فقط حسب صلاحياتك (غياب المفتاح ≠ صفر)

```json
{
  "data": {
    "counters": {
      "unread_notifications": 3,
      "inquiries_unassigned": 5,
      "inquiries_assigned_open": 2,
      "reviews_pending": 11,
      "duplicates_pending": 1,
      "reports_pending": 4,
      "office_verifications_pending": 2,
      "listing_contact_tasks": 6,
      "property_requests_pending_review": 8,
      "property_requests_new_responses": 1,
      "property_requests_no_response": 0,
      "service_requests_unassigned": 3,
      "service_requests_assigned_open": 1
    }
  }
}
```

| المفتاح | يظهر عند | يعدّ |
| --- | --- | --- |
| `unread_notifications` | دائماً | إشعاراتك غير المقروءة |
| `inquiries_unassigned` | `inquiries.assign` | استفسارات مفتوحة غير مسندة |
| `inquiries_assigned_open` | `inquiries.view` | استفسارات مفتوحة مسندة إليك |
| `reviews_pending`, `duplicates_pending` | `listings.review` | مهام مراجعة مفتوحة / مكررات مفتوحة |
| `reports_pending` | `listing_reports.manage` | بلاغات مفتوحة |
| `office_verifications_pending` | `organizations.review` | طلبات توثيق مكاتب `pending` |
| `listing_contact_tasks` | `listings.follow_up` | مهام تواصل مع مالكين مفتوحة |
| `property_requests_pending_review` | `requests.view` أو `requests.view_all` | طلبات بانتظار المراجعة ضمن نطاقك |
| `property_requests_new_responses` | نفسه | طلباتك المفتوحة التي عليها ردود جديدة لم تطّلع عليها |
| `property_requests_no_response` | نفسه | طلبات مفتوحة ضمن نطاقك موسومة «لا رد» |
| `service_requests_unassigned` | `service_requests.view` أو `service_requests.view_all` | طلبات خدمة `new` غير مسندة |
| `service_requests_assigned_open` | نفسه | طلبات خدمة مفتوحة مسندة إليك |
| `payments_under_review` | `payments.reconcile` + بوابة الدفع D2 مفتوحة | إيصالات تحويل بانتظار المراجعة |
| `investment_reviews_pending` | `investments.review` + بوابة D3 مفتوحة | مهام مراجعة استثمار مفتوحة |
| `capability_requests_pending` | `organizations.capabilities.review` + بوابة D3 مفتوحة | طلبات قدرات (مطوّر/شركة) معلّقة |

> اقرأ العدّادات دورياً (polling) لتحديث الشارات؛ لا يوجد بث فوري (websocket).

---

## 27. لوحة المؤشرات

مؤشرات تشغيلية لفترة زمنية مع مقارنة بالفترة السابقة المساوية لها، وتقدّم نحو أهداف البرنامج. لا توجد بيانات شخصية في التقرير ولا في التصدير. مؤشرات الدفع والاستثمار غير موجودة (D2/D3).

> **كل المؤشرات تظهر لحامل `analytics.view`**؛ لا يوجد إخفاء لكل مؤشر حسب صلاحية (بخلاف `/dashboard/overview`).

### 27.0 الفترة والمقارنة

| Query | القواعد |
| --- | --- |
| `from` | اختياري، تاريخ؛ يُقرأ من **بداية** اليوم |
| `to` | اختياري، تاريخ بعد `from`؛ يُقرأ حتى **نهاية** اليوم |

- الافتراضي: `to` = الآن، `from` = `to` ناقص 30 يوماً.
- الحد الأقصى للفترة **400 يوم** ← وإلا `422 VALIDATION_ERROR` (بلا `details`).
- إن ضُبط تاريخ الإطلاق (`INSIDE_LAUNCH_AT`) يُقصّ `from` إلى تاريخ الإطلاق، فلا تدخل بيانات ما قبل الإطلاق.
- **الفترة السابقة** = نفس الطول مباشرة قبل `from` (مقصوصة عند الإطلاق أيضاً). إن لم يبقَ منها شيء ← `previous_period` و `previous_metrics` = `null`.

### 27.1 التقرير

`GET /admin/metrics` · **الصلاحية:** `analytics.view` · بلا ترقيم

```json
{
  "data": {
    "period": { "from": "2026-11-14T00:00:00.000000Z", "to": "2026-12-14T23:59:59.999999Z" },
    "previous_period": { "from": "2026-10-15T00:00:00.000000Z", "to": "2026-11-14T00:00:00.000000Z" },
    "launch_at": "2026-10-01T00:00:00.000000Z",
    "targets": {
      "genuine_requests": { "target": 1000, "achieved": 312 },
      "subscribed_offices": { "target": 50, "achieved": 9 }
    },
    "metrics": {
      "genuine_requests": 120,
      "requests_submitted": 164,
      "listings_published": 88,
      "office_contact_clicks": 430,
      "inquiries": 57,
      "deals": 4,
      "commissions_collected": { "SYP": "5000000.0000", "USD": "1200.0000" },
      "offices_verified": 6,
      "trials_started": 5,
      "subscriptions_activated": 2,
      "trial_conversions": 1,
      "average_review_seconds": 1840,
      "average_office_review_seconds": 7200,
      "average_first_offer_seconds": 86400,
      "service_requests": 21,
      "payments_succeeded": 14,
      "payments_collected": { "SYP": "9850000.00" },
      "payments_by_purpose": { "subscription_new": 6, "subscription_renewal": 4, "listing_featuring": 3, "promotion": 1 },
      "investment_projects_published": 2,
      "investment_opportunities_published": 1,
      "investment_interests": 37
    },
    "previous_metrics": { "…": "نفس المفاتيح" }
  }
}
```

**تعريف كل مؤشر (ضمن الفترة):** الفترة نصف مفتوحة `[from, to)` في كل المؤشرات، فالسجل الواقع تماماً على حدّ الفترة يُحسب في فترة واحدة فقط. تاريخ تحصيل العمولة (تاريخ بلا وقت) يُحسب في الفترة التي يقع فيها منتصف ليل ذلك اليوم.

| المفتاح | التعريف | النوع |
| --- | --- | --- |
| `genuine_requests` | طلبات عقار **قُبلت** من الفريق (الطلب الحقيقي) | int |
| `requests_submitted` | طلبات عقار أُرسلت من الباحثين | int |
| `listings_published` | عقارات نُشرت | int |
| `office_contact_clicks` | نقرات «تواصل مع المكتب» على عقارات المكاتب | int |
| `inquiries` | استفسارات جديدة على عقارات المالكين | int |
| `deals` | صفقات سُجّلت | int |
| `commissions_collected` | مجموع **الأقساط** المحصّلة غير المعكوسة **لكل عملة** حسب تاريخ تحصيل كل قسط (فالتحصيل الجزئي يظهر في شهره)؛ `{}` إن لا يوجد | object عملة ← نص |
| `offices_verified` | مكاتب موثّقة حالياً وتاريخ توثيقها ضمن الفترة | int |
| `trials_started` | اشتراكات تجريبية بدأت | int |
| `subscriptions_activated` | اشتراكات غير تجريبية فُعّلت | int |
| `trial_conversions` | مكاتب فُعّل لها اشتراك غير تجريبي ضمن الفترة وكان لها تجربة قبله | int |
| `average_review_seconds` | متوسط زمن مراجعة الإعلانات (مهام حُسمت ضمن الفترة)؛ `null` إن لا يوجد | int\|null |
| `average_office_review_seconds` | متوسط زمن مراجعة طلبات توثيق المكاتب من التقديم حتى القرار (طلبات حُسمت ضمن الفترة، FR-ADM-01 م.ق-3)؛ `null` إن لا يوجد | int\|null |
| `average_first_offer_seconds` | متوسط الزمن من قبول الطلب حتى أول عرض؛ `null` إن لا يوجد | int\|null |
| `service_requests` | طلبات خدمات مضافة جديدة | int |
| `payments_succeeded` | **فقط حين بوابة `payments` مفتوحة:** دفعات نجحت (حسب `paid_at`) | int |
| `payments_collected` | **فقط حين بوابة `payments` مفتوحة:** المحصَّل فعلياً لكل عملة بوابة، دون تحويل | object عملة ← نص بخانتين |
| `payments_by_purpose` | **فقط حين بوابة `payments` مفتوحة:** عدد الدفعات الناجحة لكل غرض | object غرض ← int |
| `investment_projects_published`, `investment_opportunities_published` | **فقط حين بوابة `investments` مفتوحة:** مشاريع/فرص نُشرت (حسب `published_at`) | int |
| `investment_interests` | **فقط حين بوابة `investments` مفتوحة:** تسجيلات اهتمام جديدة | int |

> مفاتيح D2/D3 **تغيب كلياً** ما دامت بوابتها مغلقة، فتقرير D1 يحتفظ بنفس مفاتيحه. `previous_metrics` يحمل نفس المفاتيح. التصدير CSV يكتب القيم من نوع object كـ JSON.

**الأهداف (`targets`)** — تراكمية حتى `to` وليست ضمن الفترة:

| المفتاح | الهدف | `achieved` |
| --- | --- | --- |
| `genuine_requests` | 1000 | الطلبات المقبولة منذ الإطلاق (أو منذ البداية إن لم يُضبط) حتى `to` |
| `subscribed_offices` | 50 | مكاتب لديها **الآن** اشتراك غير تجريبي نشط لم ينتهِ قبل `to` |

> المبالغ لا تُحوَّل ولا تُجمع بين العملات. اعرض `commissions_collected` كقائمة عملة ← مبلغ.

### 27.2 التصدير CSV

`GET /admin/metrics/export` · **الصلاحية:** `analytics.export` (لا يتطلب `analytics.view`) · نفس `from`/`to`

- ملف `text/csv; charset=UTF-8`، `Cache-Control: no-store`، اسمه `inside-metrics-YYYY-MM-DD-YYYY-MM-DD.csv` (من `from` و `to` المطلوبين).
- **بدون BOM** (مفاتيح المؤشرات إنجليزية).
- الأعمدة: `metric, current, previous` — صف لكل مفتاح في `metrics`.
- `commissions_collected` تُكتب كـ JSON داخل الخلية (مثل `{"SYP":"5000000.0000"}`)؛ `previous` فارغة إن لم توجد فترة سابقة أو كانت القيمة `null`.
- الأهداف وحدود الفترة **غير** موجودة في الملف.
- كل تصدير يُسجَّل كحدث `analytics.exported` (مع `from` و `to`).

---

## 28. توثيق قدرات المطوّر وشركة الاستثمار

> ⚠️ **مغلق افتراضياً (D3).** كل مسارات هذا القسم خلف بوابة `inside.features.investments` (`INSIDE_FEATURE_INVESTMENTS`). البوابة تُفحص **قبل** المصادقة، فإن كانت مغلقة يعيد كل مسار `404 NOT_FOUND` حتى مع توكن صالح وصلاحية كاملة.
> المسارات الثابتة (`capability-requests`, `capability-documents`, `document-requirements`) لا تتعارض مع `GET /admin/organizations/{organization}` لأن ذلك المسار يقبل UUID فقط.

يوثَّق المكتب العقاري في §11. هذا القسم خاص بالقدرتين `property_developer` و `investment_company` التي يطلبها صاحب المنظمة من التطبيق، وكل قدرة تُراجَع مستقلة.

**كائن CapabilityRequest:**

```json
{
  "id": "uuid",
  "organization_id": "uuid",
  "capability_type": "property_developer",
  "submission_version": 1,
  "status": "pending",
  "submitted_at": "2026-12-10T09:00:00.000000Z",
  "decided_at": null,
  "decision_reason": null
}
```

**كائن CapabilityDocument (بيانات وصفية فقط):**

```json
{ "id": "uuid", "capability_type": "property_developer", "document_type": "developer_license", "original_name": "license.pdf", "mime_type": "application/pdf", "size_bytes": 204800, "version": 1, "is_current": true, "uploaded_at": "…" }
```

**كائن DocumentRequirement:**

```json
{ "id": "uuid", "organization_type": "investment_company", "code": "investment_license", "name": { "ar": "ترخيص مزاولة النشاط الاستثماري", "en": "Investment activity licence" }, "is_required": true, "is_active": true, "display_order": 10 }
```

### 28.1 طابور طلبات القدرات

`GET /admin/organizations/capability-requests` · **الصلاحية:** `organizations.capabilities.review` · **ترقيم:** الشكل A (20، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم تقديماً أولاً

| Query | القواعد |
| --- | --- |
| `status` | `pending` (افتراضي) \| `approved` \| `rejected` \| `changes_requested` |
| `type` | `property_developer` \| `investment_company` |
| `page` | ≥1 |

كل عنصر = CapabilityRequest + `organization: { id, commercial_name }`.

### 28.2 شاشة مراجعة طلب قدرة

`GET /admin/organizations/capability-requests/{capabilityRequest}` · **الصلاحية:** `organizations.capabilities.review`

```json
{
  "data": {
    "request": CapabilityRequest,
    "organization": StaffOrganization,
    "capabilities": [{ "type": "property_developer", "status": "pending" }, { "type": "real_estate_office", "status": "active" }],
    "documents": [CapabilityDocument]
  }
}
```

`documents` هي **بالضبط** نسخ المستندات المقدَّمة مع هذا الطلب. `StaffOrganization` كما في §11.

### 28.3 قرار طلب القدرة

`POST /admin/organizations/capability-requests/{capabilityRequest}/decision` · **الصلاحية:** `organizations.capabilities.review` (لا يوجد فصل بين صلاحية الموافقة والرفض هنا، بخلاف توثيق المكتب)

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `approved` \| `rejected` \| `changes_requested` |
| `reason` | مطلوب إن لم يكن `approved`؛ 3–2000 (يُهمل ولا يُحفظ عند `approved`) |

**الأثر على القدرة:** `approved` ← `active` · `rejected` ← `rejected` · `changes_requested` ← `changes_requested`. يُرسل إشعار لصاحب المنظمة (`organization.capability_<decision>`)، وعند الموافقة يُسجَّل حدث تحليلات `organization.capability_activated`.

**200** ← `{ "request": CapabilityRequest }`

| خطأ | السبب |
| --- | --- |
| 409 `CAPABILITY_REQUEST_ALREADY_DECIDED` | الطلب ليس `pending`، أو القدرة نفسها لم تعد `pending` (قرار مكرر أو قديم) |
| 422 | `decision` غير صالح أو `reason` ناقص |

### 28.4 تنزيل مستند قدرة

`GET /admin/organizations/capability-documents/{capabilityDocument}` · **الصلاحية:** `organizations.capabilities.review`

- يُرجع **الملف نفسه** مع `Cache-Control: no-store` و `X-Content-Type-Options: nosniff`. حمّله كـ blob.
- كل وصول ناجح يُسجَّل في سجل الوصول الحساس (`target_type: organization_capability_document`, `field: file`) وفي سجل الإجراءات (`organization.capability_document_accessed`). إن لم يوجد الملف في التخزين يعيد `404` ولا يُسجَّل شيء.

### 28.5 قائمة متطلبات المستندات

`GET /admin/organizations/document-requirements` · **الصلاحية:** `organizations.capabilities.review` **أو** `organizations.manage` · **بلا ترقيم** ← `{ "items": [DocumentRequirement] }`

| Query | القواعد |
| --- | --- |
| `organization_type` | `property_developer` \| `investment_company` |

تشمل غير النشط. مرتّبة حسب النوع ثم `display_order` ثم `code`. متطلبات المكتب العقاري لا تظهر هنا (§11.9).

### 28.6 إضافة متطلب

`POST /admin/organizations/document-requirements` · **الصلاحية:** `organizations.manage` · **201** ← `{ "requirement": DocumentRequirement }`

| الحقل | القواعد |
| --- | --- |
| `organization_type` | مطلوب: `property_developer` \| `investment_company` |
| `code` | مطلوب، ≤80، `^[a-z0-9_-]+$`، فريد داخل النوع |
| `name_ar`, `name_en` | مطلوب، ≤160 |
| `is_required` | اختياري، boolean (افتراضي `true`) |
| `display_order` | اختياري، 0–100000. إن تُرك يوضع بعد آخر بند من النوع نفسه |

ينشأ دائماً `is_active: true`. تكرار (`organization_type`, `code`) ← **409 `DOCUMENT_REQUIREMENT_EXISTS`**.

### 28.7 تعديل متطلب

`PATCH /admin/organizations/document-requirements/{requirement}` · **الصلاحية:** `organizations.manage` ← `{ "requirement": DocumentRequirement }`

| الحقل | القواعد |
| --- | --- |
| `name_ar`, `name_en` | اختياري، ≤160 |
| `is_required` | اختياري، boolean |
| `is_active` | اختياري، boolean (لا يوجد حذف؛ عطّل بدلاً منه) |
| `display_order` | اختياري، 0–100000 |
| `code`, `organization_type` | **ممنوعة** (ثابتة كي تحتفظ المستندات المقدَّمة بمعناها) |

متطلب من نوع غير `property_developer`/`investment_company` ← `404`.

أحداث التدقيق: `organization.capability_decided`, `organization.capability_document_accessed`, `organization.document_requirement_created`, `organization.document_requirement_updated`.

---

## 29. النشر على السوشال ميديا (D2 — مغلق افتراضياً)

> ⚠️ **مغلق افتراضياً (D2).** كل مسارات هذا القسم خلف بوابة `inside.features.social_publication` (`INSIDE_FEATURE_SOCIAL_PUBLICATION`). البوابة تُفحص **قبل** المصادقة، فإن كانت مغلقة يعيد كل مسار `404 NOT_FOUND`. قسم اللوحة `social_publications` يختفي من `capabilities` ما دامت البوابة مغلقة.

طابور فريق الدعم لطلبات المكاتب نشرَ عقاراتها على حسابات INSIDE (FR-OFC-08 / FR-ADM-13). المكتب ينشئ الطلبات من التطبيق ضمن حصة شهرية من باقته (طلب لكل عقار)، والموظف يجدولها ثم يسجّل رابط المنشور.

**الصلاحية:** `social_publications.manage` لكل مسارات القسم (مطبّقة على المجموعة كاملة). الدور المدمج `support` يملكها.

**كائن SocialPublication:**

```json
{
  "id": "uuid",
  "reference": "SOC-00428193",
  "listing_id": "uuid",
  "listing": { "id": "uuid", "reference": "INS-000123", "title_ar": "شقة للبيع في المزة", "title_en": "Apartment for sale in Mezzeh" },
  "status": "scheduled",
  "period_start": "2026-12-01T00:00:00.000000Z",
  "scheduled_for": "2026-12-18T15:00:00.000000Z",
  "post_url": null,
  "published_at": null,
  "created_at": "2026-12-14T10:22:00.000000Z",
  "organization_id": "uuid",
  "handled_by": "uuid",
  "staff_note": "بعد حملة الجمعة"
}
```

`listing` ملخّص العقار المطلوب نشره، ليعرض الطابور عنوانه ورقمه، أو `null` إن حُذف العقار. `organization_id` و `handled_by` (آخر موظف جدول أو نشر، أو `null`) و `staff_note` تظهر في كل استجابات اللوحة (القائمة والجدولة والنشر). `staff_note` هي ملاحظة الجدولة الداخلية، ولا تظهر للمكتب في التطبيق أبداً. `period_start` بداية شهر الحصة الذي احتُسب عليه الطلب.

**دورة الحالة:**

| من | إلى | بواسطة |
| --- | --- | --- |
| `new` | `scheduled` | موظف (§29.2) |
| `scheduled` | `scheduled` | موظف (إعادة جدولة) |
| `new` أو `scheduled` | `published` | موظف (§29.3) |
| `new` | `cancelled` | المكتب من التطبيق |

### 29.1 الطابور

`GET /admin/social-publications` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم إنشاءً أولاً

| Query | القواعد |
| --- | --- |
| `status` | `new` \| `scheduled` \| `published` \| `cancelled` (بلا فلتر = كل الحالات) |
| `organization_id` | UUID |
| `from` | تاريخ؛ من بداية اليوم (`created_at`) |
| `to` | تاريخ ≥ `from`؛ حتى نهاية اليوم |
| `page` | ≥1 |

### 29.2 جدولة منشور

`POST /admin/social-publications/{publication}/schedule` ← `{ "item": SocialPublication }`

| الحقل | القواعد |
| --- | --- |
| `scheduled_for` | مطلوب، تاريخ/وقت **في المستقبل** |
| `note` | اختياري/null، ≤1000؛ تُحفظ في `staff_note`، وكل جدولة تستبدل الملاحظة السابقة (بدون `note` تُمسح) |

يُرسل إشعار للمكتب (`social_publication.scheduled`)؛ إعادة الجدولة بوقت مختلف ترسل إشعاراً جديداً.

### 29.3 تسجيل النشر

`POST /admin/social-publications/{publication}/publish` ← `{ "item": SocialPublication }`

| الحقل | القواعد |
| --- | --- |
| `post_url` | مطلوب، ≤500، رابط **`https://`** |

يضبط `published_at` الآن ويُرسل إشعاراً للمكتب (`social_publication.published`) مع رابط المنشور. يمكن النشر مباشرة من `new` دون جدولة.

| خطأ | السبب |
| --- | --- |
| 404 | البوابة مغلقة، أو الطلب غير موجود |
| 403 | لا تملك `social_publications.manage` |
| 409 `SOCIAL_PUBLICATION_INVALID_TRANSITION` | الطلب `published` أو `cancelled` |
| 422 | `scheduled_for` ليس في المستقبل، أو `post_url` ليس رابط https |

أحداث التدقيق: `social_publication.scheduled`, `social_publication.published` (وطلب المكتب `social_publication.requested`).

---

## 30. المشاريع والاستثمار (D3 — مغلق افتراضياً)

> ⚠️ **مغلق افتراضياً (D3).** كل مسارات `/admin/investments/*` خلف بوابة `inside.features.investments` (`INSIDE_FEATURE_INVESTMENTS`). البوابة تُفحص **قبل** المصادقة، فإن كانت مغلقة يعيد كل مسار `404 NOT_FOUND`، ويختفي قسم `investments` من `capabilities`. نفس البوابة تغلق توثيق القدرات (§28).

مشاريع المطوّرين وفرص شركات الاستثمار (FR-INV-01..06، FR-ADM-14): مراجعتها، والنشر باسم INSIDE، ومتابعة تسجيلات الاهتمام، وإدارة نص إخلاء المسؤولية. **لا يوجد أي مسار دفع أو تحصيل أو محفظة**؛ أي حقل دفع (`payment`, `payment_url`, `wallet`, `iban`, `transaction_id`, `card_number`, …) يُرفض بـ 422 بدل تجاهله.

**الصلاحيات:**

| الصلاحية | تفتح |
| --- | --- |
| `investments.view` | قراءة كل المشاريع والفرص وملفاتها |
| `investments.publish_inside` | إنشاء وتعديل ونشر مشاريع وفرص **باسم INSIDE** وإدارة ملفاتها |
| `investments.review` | طابور المراجعة: حجز، تحرير، قرار |
| `investment_interests.export` | قائمة تسجيلات الاهتمام (أرقام مُقنَّعة) وتصديرها CSV |
| `sensitive_data.reveal` | كشف رقم مسجِّل واحد (مع `investment_interests.export`) |
| `investment_disclaimer.manage` | نسخ إخلاء المسؤولية: عرض ونشر |

**دورة حالة المشروع/الفرصة:** `draft` ← (إرسال الناشر) `pending_review` ← (قرار) `published` \| `rejected` \| `changes_requested`. الحالات القابلة للتعديل: `draft`, `rejected`, `changes_requested`. مشروع/فرصة INSIDE تنتقل من `draft` إلى `published` مباشرة عبر `publish` دون مراجعة.

**رفع الملفات (مشاريع وفرص):** `multipart/form-data`، الحقل `file` ≤ **10240 KB**. الصور تُعاد ترميزها إلى **JPEG** (أطول ضلع 2560px، وتُحذف بيانات EXIF مثل الموقع)؛ ملفات PDF تُحفظ كما هي. التخزين خاص، والملفات تُقدَّم فقط عبر المسارات المحمية: حمّلها كـ blob مع `Authorization`.

### كائنات القسم

**Project (رؤية الموظف):**

```json
{
  "id": "uuid",
  "reference": "PRJ-0012",
  "name": "أبراج الياسمين",
  "description": "…",
  "location": {
    "region": { "id": "uuid", "name": { "ar": "دمشق", "en": "Damascus" } },
    "governorate": { "id": "uuid", "name": { "ar": "دمشق", "en": "Damascus" } },
    "neighborhood": { "id": "uuid", "name": { "ar": "المزة", "en": "Mezzeh" } },
    "address_line": "…"
  },
  "current_status_note": "…",
  "construction_status": "under_construction",
  "completion_percentage": 40,
  "progress_updated_at": "2026-12-01T10:00:00.000000Z",
  "delivery_date": "2028-06-30",
  "delivery_precision": "quarter",
  "payment_method": "installments",
  "units": [{ "id": "uuid", "unit_code": "A-12", "property_type": { "id": "uuid", "code": "apartment", "name": { "ar": "شقة", "en": "Apartment" } }, "details": "شقة 3 غرف", "rooms": 3, "area_sqm": "145.00", "price": { "amount": "85000.0000", "currency": "USD" }, "availability": "available" }],
  "unit_property_types": [{ "id": "uuid", "code": "apartment", "name": { "ar": "شقة", "en": "Apartment" } }],
  "units_count": 12,
  "available_units_count": 9,
  "price_ranges": [{ "currency": "USD", "min_price": "62000.0000", "max_price": "120000.0000", "unit_count": 12 }],
  "starting_price": { "amount": "62000.0000", "currency": "USD" },
  "cover_image_url": "…/admin/investments/projects/<id>/media/<media>",
  "media": {
    "current_state": [{ "id": "uuid", "mime_type": "image/jpeg", "url": "…/admin/investments/projects/<id>/media/<media>" }],
    "renders": [],
    "plans": []
  },
  "timeline": [ProgressUpdate (المعتمدة فقط)],
  "publisher": { "type": "developer", "organization_id": "uuid", "name": "شركة …", "contact_number": "+963…", "verified": true, "whatsapp": "+963…" },
  "disclaimer": Disclaimer | null,
  "published_at": null,
  "share_url": "https://…/projects/<id>",
  "publisher_type": "developer",
  "status": "pending_review",
  "submission_version": 2,
  "last_decision_reason": null,
  "submitted_at": "…",
  "views_count": 214,
  "progress_updates": [ProgressUpdate (كل الحالات، الأحدث أولاً)]
}
```

- `reference`: رقم المشروع الظاهر للناس (`PRJ-` ثم 4 أرقام على الأقل).
- `location.governorate`: المحافظة الأم لمنطقة المشروع، أو `null`.
- `units[].property_type` و`unit_property_types`: نوع كل وحدة، والأنواع المختلفة للوحدات بترتيبها (مثل «شقق ومكاتب»). كلاهما `null` أو فارغ إن لم يُحدَّد نوع.
- `views_count`: عدد مشاهدات صفحة المشروع في التطبيق. للموظف فقط.
- `is_favorite` يظهر أيضاً في الرد، وقيمته دائماً `null` في اللوحة.
- `construction_status`: `planned` \| `under_construction` \| `finishing` \| `completed` أو `null`.
- `delivery_precision`: `day` \| `month` \| `quarter` \| `year` (الافتراضي `day`)؛ يحدد دقة عرض `delivery_date` (مثل «الربع الرابع 2028»).
- `progress_updated_at`: وقت آخر تحديث إنجاز معتمد، وإلا `published_at`.
- `units[].availability`: `available` \| `reserved` \| `sold`. يُغيَّر لكل وحدة من §30.8.1 دون إعادة المشروع للمراجعة.
- `price_ranges` مشتقة آلياً من **كل** الوحدات لكل عملة على حدة (لا تحويل بين العملات). أما `starting_price` فأقل سعر بين الوحدات **المتاحة** فقط، بالدولار إن وُجدت وحدة متاحة بالدولار وإلا بالعملة الأخرى، و `null` حين لا تبقى وحدة متاحة.
- `cover_image_url`: أول صورة تصميم (`renders`)، وإلا أول صورة للوضع الحالي، وإلا `null`. مسار admin محمي بالتوكن، فحمّله كـ blob.
- `disclaimer` هي النسخة **الحالية** وقت القراءة، وليست نسخة محفوظة مع المشروع.
- `publisher.verified`: للمطوّر، منظمة نشطة لها قدرة `developer` مفعّلة (§28). لمشاريع INSIDE: `{ "type": "inside", "organization_id": null, "name": "INSIDE", "contact_number": …, "verified": true, "whatsapp": … }`، والرقمان من إعداد الخادم `inside.contact.phone` / `inside.contact.whatsapp` أو `null` إن لم يُضبطا.

**ProgressUpdate:** `{ id, percentage, previous_percentage, note, images: [{id, mime_type, url}], approved_at, status, is_decrease, decrease_reason, decision_reason, submitted_at }` — `status`: `pending_review` \| `approved` \| `rejected`.

**Opportunity (رؤية الموظف):**

```json
{
  "id": "uuid",
  "reference": "OPP-0007",
  "kind": "collective_fund",
  "sector": "residential",
  "title": "صندوق عقاري …",
  "underlying_description": "…",
  "region": { "id": "uuid", "name": { "ar": "…", "en": "…" } },
  "location": { "region": { "id": "uuid", "name": { "ar": "…", "en": "…" } }, "governorate": { "id": "uuid", "name": { "ar": "دمشق", "en": "Damascus" } } },
  "total_cost": { "amount": "500000.0000", "currency": "USD" },
  "minimum_participation": { "amount": "1000.0000", "currency": "USD" },
  "collection_closes_on": "2027-01-31",
  "is_open": true,
  "closed_at": null,
  "investment_starts_on": "2027-02-01",
  "investment_starts_precision": "day",
  "expected_return": { "percentage": "12.50", "max_percentage": "16.00", "note": "سنوي تقديري", "period": "annual", "is_estimated": true },
  "funds_return_on": "2029-02-01",
  "payback_months": 24,
  "completion_percentage": 0,
  "cover_image_url": "…/admin/investments/opportunities/<id>/files/<file>",
  "files": [{ "id": "uuid", "kind": "document", "is_public": false, "original_name": "study.pdf", "mime_type": "application/pdf", "size_bytes": 482133, "url": "…/admin/investments/opportunities/<id>/files/<file>" }],
  "publisher": { "type": "company", "organization_id": "uuid", "name": "شركة …", "verified": true },
  "disclaimer": Disclaimer | null,
  "published_at": null,
  "publisher_type": "company",
  "status": "draft",
  "submission_version": 0,
  "last_decision_reason": null,
  "submitted_at": null,
  "close_reason": null,
  "interest_count": 0,
  "views_count": 0,
  "completion_updates": [{ "id": "uuid", "completion_percentage": 60, "previous_percentage": 40, "note": "…", "status": "pending_review", "decision_reason": null, "submitted_at": "…", "decided_at": null }]
}
```

- `files` في رؤية الموظف تشمل الملفات غير العامة (`is_public: false`). `interest_count` و`views_count` و`close_reason` و`completion_updates` تظهر للموظف فقط.
- `reference`: رقم الفرصة (`OPP-` ثم 4 أرقام على الأقل). `sector`: `residential` \| `commercial` \| `agricultural` \| `tourism` أو `null`. `location`: المنطقة ومحافظتها الأم، و`region` نسخة من `location.region` للتوافق.
- `is_open = false` بعد يوم `collection_closes_on` بتوقيت الخادم، أو حين تغلق الشركة الفرصة مبكراً. عندها `closed_at` وقت الإغلاق، و`close_reason` نص كتبته الشركة أو `null`.
- `expected_return.max_percentage`: الطرف الأعلى لعائد على شكل مجال («12–16%»)، أو `null` لرقم واحد.
- `completion_updates`: تحديثات نسبة الاكتمال التي أرسلتها الشركة، الأحدث أولاً. `status`: `pending_review` \| `approved` \| `rejected`. التحديث المعلّق يُراجَع من §30.17 كموضوع `opportunity_completion_update`.
- `investment_starts_precision`: `day` \| `month` (الافتراضي `day`).
- `expected_return.period`: `annual` \| `total` أو `null`؛ `is_estimated` افتراضياً `true`.
- `payback_months`: عدد الأشهر الكاملة من `investment_starts_on` حتى `funds_return_on`.
- `cover_image_url`: أول ملف `image` **عام** للفرصة، وإلا `null`. مسار admin محمي بالتوكن.
- `publisher.verified`: لشركة الاستثمار، منظمة نشطة لها قدرة `investment_company` مفعّلة (§28). فرص INSIDE دائماً `verified: true` ولا رقم تواصل لها (التسجيل يذهب إلى INSIDE).

**Disclaimer:** `{ "id": "uuid", "version_number": 3, "body": { "ar": "…", "en": "…" }, "published_at": "…" }`

**ReviewTask:**

```json
{
  "id": "uuid",
  "subject_type": "project",
  "subject_id": "uuid",
  "submission_version": 2,
  "project_id": "uuid",
  "opportunity_id": null,
  "status": "open",
  "submitted_at": "…",
  "claimed_by": "uuid",
  "claim_expires_at": "…",
  "read_only": false,
  "decision": null,
  "decision_reason": null,
  "decided_at": null,
  "review_seconds": null
}
```

- `claimed_by` و `claim_expires_at` يظهران فقط أثناء حجز ساري (وإلا `null`).
- `read_only = true` إن كانت المهمة محجوزة لموظف آخر أو لم تعد `open` ← عطّل أزرار القرار.
- `review_seconds` = من التقديم حتى القرار.

**Interest (رؤية الموظف):**

```json
{
  "id": "uuid",
  "reference": "INT-0042",
  "opportunity_id": "uuid",
  "seeker": { "id": "uuid", "display_name": "…", "phone_masked": "+963*******45" },
  "expected_amount": { "amount": "5000.0000", "currency": "USD" },
  "disclaimer_version_id": "uuid",
  "acknowledged_at": "…",
  "registered_at": "…"
}
```

`expected_amount` قد يكون `null`؛ و`seeker` يكون `null` إن حُذف الحساب.

---

### 30.1 قائمة المشاريع

`GET /admin/investments/projects` · **الصلاحية:** `investments.view` · **ترقيم:** الشكل A (20، يقبل `per_page` حتى 100) · **الترتيب:** الأحدث تعديلاً

| Query | القواعد |
| --- | --- |
| `status` | `draft` \| `pending_review` \| `published` \| `rejected` \| `changes_requested` |
| `publisher_type` | `developer` \| `inside` |
| `page` | ≥1 |

كل عنصر كائن Project كامل.

### 30.2 عرض مشروع

`GET /admin/investments/projects/{project}` · **الصلاحية:** `investments.view` ← `{ "project": Project }`

### 30.3 ملف وسائط مشروع

`GET /admin/investments/projects/{project}/media/{media}` · **الصلاحية:** `investments.view`

يُرجع الملف (`Cache-Control: private, no-store`). يشمل صور تحديثات الإنجاز. `404` إن لم يكن الملف تابعاً للمشروع.

### 30.4 إنشاء مشروع باسم INSIDE

`POST /admin/investments/projects` · **الصلاحية:** `investments.publish_inside` · **JSON** · **201** ← `{ "project": Project }` (حالة `draft`، `publisher_type: inside`)

| الحقل | القواعد |
| --- | --- |
| `name` | مطلوب، 3–200 |
| `description` | اختياري/null، ≤5000 |
| `region_id` | مطلوب، UUID لمنطقة **نشطة** |
| `neighborhood_id` | اختياري/null، UUID لحي نشط **تابع لـ `region_id`** (يتطلب إرسال `region_id` في نفس الطلب) |
| `address_line` | اختياري/null، ≤300 |
| `current_status_note` | اختياري/null، ≤2000 |
| `construction_status` | اختياري/null: `planned` \| `under_construction` \| `finishing` \| `completed` |
| `completion_percentage` | مطلوب، 0–100 |
| `delivery_date` | مطلوب، `YYYY-MM-DD` |
| `delivery_precision` | اختياري: `day` \| `month` \| `quarter` \| `year` |
| `payment_method` | مطلوب: `cash` \| `installments` \| `both` |
| `units` | اختياري، ≤200 عنصر؛ **يستبدل** قائمة الوحدات بالكامل عند إرساله |
| `units.*.unit_code` | اختياري/null، ≤40، غير مكرر داخل الطلب (دون تمييز حالة الأحرف) |
| `units.*.property_type_id` | اختياري/null، UUID لنوع عقار **نشط** |
| `units.*.details` | مطلوب، 2–500 |
| `units.*.rooms` | اختياري/null، 0–99 |
| `units.*.area_sqm` | مطلوب، حتى خانتين عشريتين، >0 |
| `units.*.price_amount` | مطلوب، حتى 4 خانات عشرية، >0 |
| `units.*.price_currency` | مطلوب: `SYP` \| `USD` (تُقبل بأحرف صغيرة وتُحوَّل لكبيرة) |
| `units.*.availability` | اختياري: `available` \| `reserved` \| `sold`. إن لم تُرسل، تحتفظ الوحدة بحالة الوحدة السابقة ذات نفس `unit_code`، والوحدة الجديدة `available` |
| `status`, `publisher_type`, `developer_organization_id`, `min_price`, `max_price`, `price_ranges`, `published_at`, `disclaimer`, `disclaimer_version_id` + حقول الدفع | **ممنوعة** |

### 30.5 تعديل مشروع INSIDE

`PATCH /admin/investments/projects/{project}` · **الصلاحية:** `investments.publish_inside` ← `{ "project": Project }`

نفس الحقول اختيارياً. تغيير `region_id` دون إرسال `neighborhood_id` يمسح الحي.

| خطأ | السبب |
| --- | --- |
| 409 `NOT_AN_INSIDE_DRAFT` | المشروع لمطوّر (يُدار عبر المراجعة فقط) |
| 409 `PROJECT_NOT_EDITABLE` | الحالة ليست `draft`/`rejected`/`changes_requested` (مشروع INSIDE **المنشور لا يمكن تعديله**) |

### 30.6 رفع وسائط لمشروع INSIDE

`POST /admin/investments/projects/{project}/media` · **الصلاحية:** `investments.publish_inside` · **multipart** · **201**

| الحقل | القواعد |
| --- | --- |
| `kind` | مطلوب: `current_state` \| `render` \| `plan` |
| `file` | مطلوب، ≤10240 KB؛ `jpg`/`jpeg`/`png`/`webp`، ويُقبل `pdf` إضافةً مع `plan` فقط |

```json
{ "data": { "media": { "id": "uuid", "kind": "current_state", "mime_type": "image/jpeg", "url": "…" } } }
```

| خطأ | السبب |
| --- | --- |
| 409 `NOT_AN_INSIDE_DRAFT` / `PROJECT_NOT_EDITABLE` | كما في §30.5 |
| 422 `MEDIA_LIMIT_REACHED` | بلغ المشروع **40** ملفاً (`details.limit`) |
| 422 `INVALID_MEDIA` | تعذّر فك الصورة |

### 30.7 حذف وسائط

`DELETE /admin/investments/projects/{project}/media/{media}` · **الصلاحية:** `investments.publish_inside` ← `{ "removed": true }`

نفس قيود §30.5؛ `404` إن لم يكن الملف تابعاً للمشروع (صور تحديثات الإنجاز لا تُحذف من هنا).

### 30.7.1 حالة توفر وحدة

`PATCH /admin/investments/projects/{project}/units/{unit}` · **الصلاحية:** `investments.publish_inside` · **JSON** ← `{ "project": Project }`

| الحقل | القواعد |
| --- | --- |
| `availability` | مطلوب: `available` \| `reserved` \| `sold` |

- التوفر بيانات تشغيلية وليس محتوى يُراجع: يعمل في **أي حالة** للمشروع، حتى بعد النشر، ولا يعيده للمراجعة. هذا هو الطريق الوحيد لتحديث مشروع INSIDE منشور.
- كل تغيير فعلي يُسجَّل كحدث تدقيق `investment.project_unit_availability_changed` مع `unit_id` و `from` و `to`. إرسال الحالة نفسها لا يسجّل شيئاً.
- يؤثر فوراً على `available_units_count` و `starting_price`.
- انتبه: إرسال `units` في §30.4/§30.5 يحذف الوحدات ويعيد إنشاءها **بمعرّفات جديدة** (تُحفظ حالة التوفر عبر `unit_code` فقط). أعد تحميل المشروع قبل استدعاء هذا المسار بعد أي تعديل للوحدات.

| خطأ | السبب |
| --- | --- |
| 409 `NOT_AN_INSIDE_DRAFT` | مشروع مطوّر (المطوّر يحدّث وحداته من التطبيق) |
| 404 `PROJECT_UNIT_NOT_FOUND` | الوحدة لا تتبع هذا المشروع |

### 30.8 نشر مشروع INSIDE

`POST /admin/investments/projects/{project}/publish` · **الصلاحية:** `investments.publish_inside` · بلا جسم ← `{ "project": Project }`

ينشر مباشرة (`published`) دون طابور مراجعة، ويُسجَّل كإجراء موظف.

| خطأ | السبب |
| --- | --- |
| 409 `DISCLAIMER_NOT_PUBLISHED` | لا توجد أي نسخة إخلاء مسؤولية (§30.26) |
| 409 `PROJECT_NOT_EDITABLE` | ليس في حالة قابلة للتعديل (منشور أصلاً أو قيد المراجعة) |
| 409 `NOT_AN_INSIDE_DRAFT` | مشروع مطوّر |
| 422 `PROJECT_UNITS_REQUIRED` | لا توجد وحدات |
| 422 `PROJECT_INCOMPLETE` | لا توجد صورة `current_state` واحدة على الأقل (`details.missing: ["current_state_images"]`) |

### 30.8.1 تحديث إنجاز لمشروع INSIDE منشور

`POST /admin/investments/projects/{project}/progress-updates` · **الصلاحية:** `investments.publish_inside` · **multipart** · **201** ← `{ "project": Project }`

| الحقل | القواعد |
| --- | --- |
| `percentage` | مطلوب، 0–100 |
| `note` | مطلوب، 3–2000 |
| `images[]` | مطلوب، 1–10 صور `jpg`/`jpeg`/`png`/`webp`، كل صورة ≤8192 KB |
| `confirm_decrease` | اختياري، `1`/`0`؛ مطلوب `1` إن كانت النسبة أقل من الحالية |
| `decrease_reason` | 3–1000؛ مطلوب عند الانخفاض |
| `status` | ممنوع |

- INSIDE هو الناشر، فالتحديث **يُعتمد فوراً** دون طابور مراجعة: يظهر في `timeline` و `progress_updates` بحالة `approved`، وتتغير `completion_percentage` العامة مباشرة.
- يُسجَّل حدث تدقيق `investment.progress_update_published` باسم الموظف، وحدث مؤشرات `investment.progress_update_approved`.

| خطأ | السبب |
| --- | --- |
| 409 `NOT_AN_INSIDE_DRAFT` | المشروع لمطوّر (تحديثاته من التطبيق وتمر بالمراجعة) |
| 409 `PROJECT_NOT_PUBLISHED` | المشروع غير منشور بعد |
| 422 `PROGRESS_DECREASE_NOT_CONFIRMED` | انخفاض دون `confirm_decrease=1` و `decrease_reason`؛ `details.current_percentage` (يُفحص قبل حالة المشروع، فقد يظهر لمشروع غير منشور) |
| 422 `INVALID_MEDIA` | تعذّر فك إحدى الصور |

### 30.9 قائمة الفرص

`GET /admin/investments/opportunities` · **الصلاحية:** `investments.view` · **ترقيم:** الشكل A (20، يقبل `per_page` حتى 100) · الأحدث تعديلاً

| Query | القواعد |
| --- | --- |
| `status` | `draft` \| `pending_review` \| `published` \| `rejected` \| `changes_requested` |
| `publisher_type` | `company` \| `inside` |
| `page` | ≥1 |

### 30.10 عرض فرصة

`GET /admin/investments/opportunities/{opportunity}` · **الصلاحية:** `investments.view` ← `{ "opportunity": Opportunity }`

### 30.11 ملف فرصة

`GET /admin/investments/opportunities/{opportunity}/files/{file}` · **الصلاحية:** `investments.view` · يُرجع الملف (`private, no-store`)، العام وغير العام.

### 30.12 إنشاء فرصة باسم INSIDE

`POST /admin/investments/opportunities` · **الصلاحية:** `investments.publish_inside` · **201** ← `{ "opportunity": Opportunity }` (`draft`, `publisher_type: inside`)

| الحقل | القواعد |
| --- | --- |
| `kind` | مطلوب: `deal` \| `collective_fund` |
| `sector` | اختياري/null: `residential` \| `commercial` \| `agricultural` \| `tourism` |
| `title` | مطلوب، 3–200 |
| `underlying_description` | مطلوب، 10–5000 (وصف المشروع أو العقار محل الاستثمار) |
| `region_id` | اختياري/null، منطقة نشطة |
| `currency` | مطلوب: `SYP` \| `USD` (تُحوَّل لأحرف كبيرة) |
| `total_cost_amount` | مطلوب، حتى 4 خانات، >0 |
| `minimum_participation_amount` | مطلوب، حتى 4 خانات، >0، و **≤ `total_cost_amount`** |
| `collection_closes_on` | مطلوب، `YYYY-MM-DD`، **≤ `investment_starts_on`** |
| `investment_starts_on` | مطلوب، `YYYY-MM-DD` |
| `investment_starts_precision` | اختياري: `day` \| `month` |
| `expected_return_percentage` | مطلوب، 0–1000، حتى خانتين |
| `expected_return_max_percentage` | اختياري/null، 0–1000، حتى خانتين. الطرف الأعلى حين يكون العائد مجالاً |
| `expected_return_note` | اختياري/null، ≤500 |
| `return_period` | اختياري/null: `annual` \| `total` |
| `return_is_estimated` | اختياري، منطقي |
| `funds_return_on` | مطلوب، `YYYY-MM-DD`، **بعد** `investment_starts_on` |
| `completion_percentage` | اختياري، 0–100 |
| `status`, `publisher_type`, `company_organization_id`, `published_at`, `disclaimer`, `disclaimer_version_id`, `interests`, `reference`, `closed_at`, `payment_method` + حقول الدفع | **ممنوعة** |

| خطأ 422 | السبب |
| --- | --- |
| `FUNDS_RETURN_BEFORE_INVESTMENT_START` | تاريخ إرجاع الأموال ليس بعد بدء الاستثمار |
| `COLLECTION_CLOSES_AFTER_INVESTMENT_START` | إغلاق الجمع بعد بدء الاستثمار |
| `MINIMUM_PARTICIPATION_EXCEEDS_COST` | الحد الأدنى للمشاركة أكبر من الكلفة الكاملة |

### 30.13 تعديل فرصة INSIDE

`PATCH /admin/investments/opportunities/{opportunity}` · **الصلاحية:** `investments.publish_inside` ← `{ "opportunity": Opportunity }`

نفس الحقول اختيارياً؛ قواعد الترتيب أعلاه تُفحص على السجل بعد الدمج. أخطاء إضافية: 409 `NOT_AN_INSIDE_DRAFT`، 409 `OPPORTUNITY_NOT_EDITABLE` (منشورة أو قيد المراجعة).

### 30.14 رفع ملف لفرصة INSIDE

`POST /admin/investments/opportunities/{opportunity}/files` · **الصلاحية:** `investments.publish_inside` · **multipart** · **201**

| الحقل | القواعد |
| --- | --- |
| `kind` | مطلوب: `image` \| `document` |
| `is_public` | اختياري، boolean؛ الافتراضي `true` للصورة و `false` للمستند |
| `file` | مطلوب، ≤10240 KB؛ `image`: `jpg`/`jpeg`/`png`/`webp` · `document`: `pdf` أو صورة |

```json
{ "data": { "file": { "id": "uuid", "kind": "document", "is_public": false, "url": "…" } } }
```

أخطاء: 409 `NOT_AN_INSIDE_DRAFT` / `OPPORTUNITY_NOT_EDITABLE`، 422 `MEDIA_LIMIT_REACHED` (**30** ملفاً)، 422 `INVALID_MEDIA`.

### 30.15 حذف ملف فرصة

`DELETE /admin/investments/opportunities/{opportunity}/files/{file}` · **الصلاحية:** `investments.publish_inside` ← `{ "removed": true }` · نفس قيود §30.13.

### 30.16 نشر فرصة INSIDE

`POST /admin/investments/opportunities/{opportunity}/publish` · **الصلاحية:** `investments.publish_inside` · بلا جسم ← `{ "opportunity": Opportunity }`

أخطاء: 409 `DISCLAIMER_NOT_PUBLISHED`، 409 `OPPORTUNITY_NOT_EDITABLE`، 409 `NOT_AN_INSIDE_DRAFT`، وأخطاء ترتيب التواريخ والمبالغ (422) من §30.12.

---

### 30.17 طابور المراجعة

`GET /admin/investments/reviews` · **الصلاحية:** `investments.review` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · **الترتيب:** الأقدم تقديماً أولاً

| Query | القواعد |
| --- | --- |
| `subject_type` | `project` \| `progress_update` \| `opportunity` \| `opportunity_completion_update` |
| `status` | `open` (افتراضي) \| `decided` |
| `page` | ≥1 |

كل عنصر ReviewTask.

### 30.18 شاشة المراجعة

`GET /admin/investments/reviews/{task}` · **الصلاحية:** `investments.review`

| `subject_type` | الاستجابة |
| --- | --- |
| `project` | `{ "task": ReviewTask, "project": Project }` |
| `opportunity` | `{ "task": ReviewTask, "opportunity": Opportunity }` |
| `progress_update` | `{ "task": ReviewTask, "project": Project, "progress_update_id": "uuid" }` — ابحث عن التحديث داخل `project.progress_updates` |
| `opportunity_completion_update` | `{ "task": ReviewTask, "opportunity": Opportunity, "completion_update_id": "uuid" }` — ابحث عن التحديث داخل `opportunity.completion_updates`. في ReviewTask يكون `opportunity_id` معبّأً |

العرض لا يحجز المهمة؛ احجزها صراحةً (§30.19).

### 30.19 حجز مهمة

`POST /admin/investments/reviews/{task}/claim` · **الصلاحية:** `investments.review` · بلا جسم

```json
{ "data": { "task": ReviewTask, "claim_token": "64 hex", "claim_expires_at": "…" } }
```

- الحجز **15 دقيقة**. احتفظ بـ `claim_token` في الذاكرة؛ مطلوب للقرار ولا يُعاد مرة أخرى.
- إعادة الحجز من نفس الموظف تمدّد المدة وتُصدر **توكناً جديداً** يُبطل السابق.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_ALREADY_DECIDED` | المهمة ليست `open` |
| 409 `REVIEW_LOCKED_BY_ANOTHER_REVIEWER` | محجوزة حالياً لموظف آخر |

### 30.20 تحرير الحجز

`POST /admin/investments/reviews/{task}/release` · **الصلاحية:** `investments.review` ← `{ "task": ReviewTask }`

لا يفعل شيئاً (ودون خطأ) إن لم تكن المهمة محجوزة لك أو لم تعد `open`.

### 30.21 قرار المراجعة

`POST /admin/investments/reviews/{task}/decision` · **الصلاحية:** `investments.review` ← `{ "task": ReviewTask }`

| الحقل | القواعد |
| --- | --- |
| `decision` | مطلوب: `approve` \| `reject` \| `request_changes` |
| `claim_token` | مطلوب، 64 حرفاً (من §30.19) |
| `reason` | مطلوب إن لم يكن `approve`؛ 3–2000 |

**الأثر:**

| الموضوع | `approve` | `reject` | `request_changes` |
| --- | --- | --- | --- |
| project / opportunity | `published` (+`published_at`) | `rejected` | `changes_requested` |
| progress_update | `approved` ويصبح `completion_percentage` للمشروع هو نسبة التحديث | `rejected` (النسبة العامة لا تتغير) | **غير مسموح** |
| opportunity_completion_update | `approved` ويصبح `completion_percentage` للفرصة هو نسبة التحديث | `rejected` (النسبة العامة لا تتغير) | **غير مسموح** |

يُرسل إشعار للناشر بالنتيجة.

| خطأ | السبب |
| --- | --- |
| 409 `REVIEW_ALREADY_DECIDED` | المهمة أو الموضوع لم يعد بانتظار هذه النسخة من المراجعة |
| 409 `REVIEW_CLAIM_REQUIRED` | لا تملك حجزاً سارياً، أو التوكن خاطئ/قديم |
| 422 `REVIEW_DECISION_NOT_ALLOWED` | `request_changes` على تحديث إنجاز مشروع أو تحديث نسبة اكتمال فرصة |

---

### 30.22 تسجيلات الاهتمام

`GET /admin/investments/interests` · **الصلاحية:** `investment_interests.export` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `opportunity_id` | UUID |
| `page` | ≥1 |

كل عنصر Interest (الهاتف مُقنَّع).

### 30.23 تصدير التسجيلات CSV

`GET /admin/investments/interests/export` · **الصلاحية:** `investment_interests.export`

| Query | القواعد |
| --- | --- |
| `opportunity_id` | **مطلوب**، UUID لفرصة موجودة (404 خلاف ذلك) |
| `purpose` | **مطلوب**، 3–500 (سبب التصدير، يُسجَّل) |

- ملف `text/csv; charset=UTF-8` مع BOM، `Cache-Control: no-store`، اسمه `investment-interests-<opportunity_id>-YYYYMMDD-HHMMSS.csv`.
- الأعمدة: `interest_id, opportunity_id, opportunity_title, seeker_name, seeker_phone, expected_amount, currency, disclaimer_version, registered_at` — **الأرقام كاملة غير مُقنَّعة**.
- حد أقصى **10,000** صف (الأقدم أولاً). الهيدر `X-Export-Row-Count` يحمل عدد الصفوف المصدَّرة، و `X-Export-Truncated: true` يعني أن التسجيلات تجاوزت الحد. ويُحفظ `truncated` أيضاً في بيانات حدث التدقيق.
- يُكتب سجل وصول حساس **لكل صف** (`target_type: investment_interest`, `field: phone`) + حدث `investment.interests_exported`.

### 30.24 كشف رقم مسجِّل

`POST /admin/investments/interests/{interest}/reveal-phone` · **الصلاحية:** `investment_interests.export` **و** `sensitive_data.reveal`

| الحقل | القواعد |
| --- | --- |
| `purpose` | مطلوب، 3–500 |

**200** ← `{ "phone": "+963933123445" }` · يُسجَّل في سجل الوصول الحساس + حدث `investment.interest_phone_revealed`. `404` إن حُذف حساب المسجِّل.

---

### 30.25 نسخ إخلاء المسؤولية

`GET /admin/investments/disclaimers` · **الصلاحية:** `investment_disclaimer.manage` · **بلا ترقيم**

```json
{
  "data": {
    "current_version_id": "uuid",
    "items": [{ "id": "uuid", "version_number": 3, "body": { "ar": "…", "en": "…" }, "published_at": "…", "published_by": "uuid" }]
  }
}
```

`items` مرتّبة من الأحدث؛ النسخة الحالية = الأعلى رقماً. `current_version_id` يكون `null` إن لم تُنشر أي نسخة.

### 30.26 نشر نسخة جديدة

`POST /admin/investments/disclaimers` · **الصلاحية:** `investment_disclaimer.manage` · **201** ← `{ "disclaimer": Disclaimer }`

| الحقل | القواعد |
| --- | --- |
| `body_ar` | مطلوب، 10–5000 |
| `body_en` | مطلوب، 10–5000 |

كل نشر يُنشئ نسخة **غير قابلة للتعديل** برقم تالٍ وتصبح الحالية فوراً؛ لا يوجد تعديل ولا حذف. المشاريع والفرص تعرض دائماً النسخة الحالية، وتسجيلات الاهتمام تحفظ النسخة التي أقرّ بها المسجِّل. بدون أي نسخة منشورة يفشل إرسال/نشر المشاريع والفرص بـ `409 DISCLAIMER_NOT_PUBLISHED`.

---

**أخطاء عامة لهذا القسم:**

| HTTP | السبب |
| --- | --- |
| 404 | البوابة مغلقة، أو السجل/الملف غير موجود أو لا يتبع الأب |
| 403 | لا تملك الصلاحية المطلوبة |
| 422 `VALIDATION_ERROR` | حقل غير صالح، أو حقل دفع/حقل ممنوع مُرسل |

أحداث التدقيق: `investment.project_draft_created`, `investment.project_draft_updated`, `investment.project_media_added`, `investment.project_media_removed`, `investment.project_published_as_inside`, `investment.project_unit_availability_changed`, `investment.progress_update_published`, `investment.opportunity_draft_created`, `investment.opportunity_draft_updated`, `investment.opportunity_file_added`, `investment.opportunity_file_removed`, `investment.opportunity_published_as_inside`, `investment.review_decided`, `investment.interests_exported`, `investment.interest_phone_revealed`, `investment.disclaimer_published`.

---

## 31. الدفعات والإيصالات وحركات الحسابات (D2 — مغلق افتراضياً)

> ⚠️ **مغلق افتراضياً.** كل مسارات هذا القسم خلف البوابة `INSIDE_FEATURE_PAYMENTS` (الافتراضي `false`) وتعيد 404 ما دامت مغلقة. قسم `payments` في `GET /admin/dashboard/capabilities` يغيب كذلك.
>
> **شام كاش يعمل بالتحويل اليدوي** (`collection: manual_transfer`): ترفع الإدارة رمز QR لحسابها (§31.8)، ويمسح الدافع الرمز ويحوّل المبلغ ثم يرفع صورة الإيصال، ويؤكد الموظف الدفعة أو يرفضها (§31.9). قبل رفع رمز QR تبقى الوسيلة `available: false`.
>
> Paymera معطّلة افتراضياً بمشغّل `unavailable` حتى يتوفر توثيقها الرسمي (GAP-012).

**ما يُدفع إلكترونياً (FR-PAY-03):** اشتراك المكتب الجديد، وتجديده، وترقيته (فرق السعر عن المدة المتبقية)، وتمييز الإعلان (للمالك وللمكتب)، والترويج المدفوع للمكتب أو لعقاره (D3، خلف `INSIDE_FEATURE_PAID_PROMOTIONS` إضافة لبوابة الدفع). العمولات والخدمات المضافة لا تُدفع في التطبيق.

**مسار التحويل اليدوي:**

```
التطبيق: checkout ← دفعة pending ← الدافع يمسح QR ويحوّل مع كتابة reference في ملاحظة التحويل
       ← يرفع الإيصال ← under_review ← إشعار المراجعين ← الموظف يتحقق من وصول المبلغ إلى حساب الإدارة
       ← approve: succeeded + إيصال + حركة حساب + تفعيل المشترى
       ← reject: failed + إشعار الدافع بالسبب
```

**مسار البوابة الإلكترونية:**

```
التطبيق: checkout ← دفعة pending + رابط البوابة ← الدافع يدفع ← البوابة ترسل تأكيداً (callback) للخادم
       ← الدفعة succeeded ← إيصال + حركة حساب ← تفعيل المشترى (اشتراك/تمييز) ← إشعار الدافع
```

- لا يُفعَّل أي شيء قبل تأكيد البوابة (FR-PAY-01 م.ق-1). التأكيد المكرر يُسجَّل ولا يُطبَّق مرتين (UC-26 ر2).
- مهلة رفع إيصال التحويل اليدوي 1440 دقيقة افتراضياً (`PAYMENT_MANUAL_PROOF_WINDOW_MINUTES`، الحد الأدنى 10). الدفعة `under_review` لا تنتهي صلاحيتها.
- الدفعة غير المؤكدة خلال مهلتها (30 دقيقة للبوابة، `PAYMENT_CHECKOUT_EXPIRY_MINUTES`) تصبح `expired` بمهمة دورية كل 5 دقائق (`payments:expire-pending`)؛ إن أمكن سؤال البوابة يُسأل أولاً.
- نجاح يصل **بعد** انتهاء المهلة أو بعد فشل/إلغاء يُحترم (الدافع خُصم منه) ويُعلَّم `reconciliation_status: mismatch` للمراجعة.
- الأسعار بالدولار وتُحصَّل بالليرة السورية بأحدث سعر صرف ساري (BR-31)، مقرَّبة لأقرب ليرة. بلا سعر صرف ← 422 `EXCHANGE_RATE_MISSING`.

**قرارات تسعير (GAP-011، بانتظار اعتماد العمل):**

| النوع | السعر |
| --- | --- |
| اشتراك جديد / تجديد | سعر نسخة الباقة، مطروحاً منه عرض الخصم الخاص الساري للمكتب على **النسخة نفسها** (نسبة أو مبلغ بالعملة نفسها، لا يتجاوز السعر). يُستهلك الخصم (`used_count + 1`) عند نجاح الدفع |
| ترقية | فرق السعر × الأيام المتبقية ÷ مدة الفترة، مقرَّب لخانتين (نفس عرض السعر في التطبيق). **لا خصم** |
| تخفيض | لا يُدفع؛ يُجدول للتجديد (§14.1.2 والتطبيق) ← 422 `PACKAGE_CHANGE_NOT_PAYABLE` |
| تمييز | سعر المدة المختارة بالدولار من إعدادات §31.7 |
| ترويج مدفوع (D3) | سعر (الموضع، نوع الهدف، المدة) بالدولار من إعدادات §31.7، ضمن سعة الموضع |

**أثر الدفع الناجح:**

| الغرض `purpose` | الأثر |
| --- | --- |
| `subscription_new` | اشتراك `active` بـ `origin: paid` يبدأ الآن لمدة النسخة |
| `subscription_renewal` | اشتراك `scheduled` يبدأ عند نهاية الحالي (أو الآن إن انتهى). تخفيض منتظر لنفس النسخة يُطبَّق (`applied`)، ولغيرها يُلغى |
| `subscription_upgrade` | الاشتراك الجاري يأخذ مزايا الباقة الأعلى **فوراً** بنفس الفترة، والمستهلك يبقى محسوباً. تخفيض منتظر يُلغى |
| `listing_featuring` | تمييز يبدأ الآن (أو بعد نهاية تمييز جارٍ) للأيام المدفوعة؛ **لا يمكن إلغاؤه** من التطبيق (409 `FEATURING_PAID_NOT_CANCELLABLE`) |
| `promotion` (D3) | ترويج `source: paid` للمكتب أو لعقاره في الموضع والمدة المدفوعين، يبدأ عند التأكيد أو في الموعد المختار. `subject = {placement, target_type, target_id, promotion_days, starts_at}`، والنتيجة `fulfillment = {type: "promotion", id, summary: {placement, target_type, target_id, starts_at, ends_at}}` |

أحداث سجل الاشتراك الجديدة (§14.1.1): `subscription.activated_by_payment`، `subscription.renewed_by_payment`، `subscription.upgraded_by_payment`، `subscription.downgrade_applied`، `subscription.started` (بدء تجديد مجدول).

**كائن StaffPayment:**

```json
{
  "id": "uuid",
  "reference": "PAY-261221-000042",
  "purpose": "subscription_new",
  "status": "succeeded",
  "description": { "ar": "اشتراك في باقة ذهبية", "en": "Package subscription: Gold" },
  "subject": { "package_version_id": "uuid", "subscription_id": null, "special_discount_id": "uuid" },
  "price": { "price": "100.0000", "discount": "20.0000", "amount": "80.0000", "currency": "USD" },
  "gateway_amount": { "amount": "1040000.00", "currency": "SYP", "rate": "13000", "rate_effective_at": "…" },
  "method": "sham_cash",
  "collection": "manual_transfer",
  "checkout_url": null,
  "transfer": null,
  "proof": { "image_url": "https://…/api/v1/admin/payments/uuid/proof", "mime_type": "image/png", "size_bytes": 184320, "submitted_at": "…", "note": "حوّلت المبلغ" },
  "review": { "decision": "approved", "note": null, "reviewed_by": "uuid", "reviewed_at": "…" },
  "expires_at": "…",
  "paid_at": "…",
  "failure_reason": null,
  "fulfilled": true,
  "receipt": Receipt,
  "created_at": "…",
  "payer": { "id": "uuid", "display_name": "أحمد", "phone_masked": "+963*******45" },
  "organization": { "id": "uuid", "commercial_name": "مكتب النور" },
  "gateway_reference": "SC-99812",
  "gateway_amount_received": "1040000.00",
  "failed_at": null,
  "reconciliation_status": "matched",
  "reconciled_at": "…",
  "last_gateway_check_at": null,
  "fulfilled_at": "…",
  "fulfillment": { "type": "subscription", "id": "uuid", "summary": { "kind": "subscription_new", "status": "active", "starts_at": "…", "ends_at": "…" } },
  "fulfillment_error": null
}
```

- `status`: `pending` \| `under_review` \| `succeeded` \| `failed` \| `cancelled` \| `expired`.
- `collection`: `manual_transfer` \| `gateway`. `transfer` دائماً `null` في اللوحة.
- `proof`: إيصال التحويل الذي رفعه الدافع، أو `null`. `review`: قرار الموظف (`approved` \| `rejected`)، أو `null`. `reviewed_by` معرّف الموظف.
- `reconciliation_status`: `unmatched` (لم يُقارن بعد) \| `matched` (البوابة أكدت نفس المبلغ والعملة) \| `mismatch` (مبلغ/عملة مختلفة، أو نجاح متأخر).
- `fulfillment_error`: سبب تعذّر تطبيق المشترى رغم نجاح الدفع (مثلاً حصل المكتب على باقة يدوية في الأثناء، أو أُرشف الإعلان). عالجه ثم §31.5.
- `organization` = `null` لدفع مالك (تمييز عقار مالك).

**كائن Receipt (FR-PAY-04 م.ق-1):** `{ "number": "RCP-2026-000001", "issued_at", "item": {ar, en}, "price_usd", "discount_usd", "amount_usd", "exchange_rate", "amount_collected": { "amount", "currency" }, "method", "gateway_reference" }`. ترقيم الإيصالات متسلسل بلا فجوات لكل سنة.

### 31.1 قائمة الدفعات

`GET /admin/payments` · **الصلاحية:** `payments.view` · **ترقيم:** الشكل A (25، يقبل `per_page` حتى 100) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `organization_id`, `payer_user_id` | UUID |
| `status` | `pending` \| `under_review` \| `succeeded` \| `failed` \| `cancelled` \| `expired` |
| `method` | `sham_cash` \| `paymera` |
| `collection` | `manual_transfer` \| `gateway` |
| `purpose` | `subscription_new` \| `subscription_renewal` \| `subscription_upgrade` \| `listing_featuring` \| `promotion` |
| `reconciliation_status` | `unmatched` \| `matched` \| `mismatch` |
| `needs_attention` | `1`: غير المطابقة **أو** `under_review` **أو** الناجحة التي لم يُطبَّق مشتراها |
| `search` | 2–120، جزئي في `reference` و `gateway_reference` |
| `from`, `to` | تواريخ إنشاء (`to` ≥ `from`، شاملة لليوم) |

### 31.2 تصدير الدفعات CSV

`GET /admin/payments/export` · **الصلاحية:** `payments.export` · نفس فلاتر §31.1

- ملف CSV (UTF-8 مع BOM)، حتى **10 000** صف، مع `X-Export-Row-Count` و `X-Export-Truncated`.
- الأعمدة: `reference, status, purpose, method, payer_user_id, organization_id, description_en, price_usd, discount_usd, amount_usd, exchange_rate, amount_gateway, gateway_currency, gateway_reference, receipt_number, reconciliation_status, created_at, paid_at`.
- كل تصدير يُسجَّل `payment.exported`.

### 31.3 تفاصيل دفعة

`GET /admin/payments/{payment}` · **الصلاحية:** `payments.view`

```json
{
  "data": {
    "payment": StaffPayment,
    "gateway_events": [
      { "id": "uuid", "source": "callback", "reported_status": "succeeded", "reported_amount": "1040000.00", "reported_currency": "SYP", "duplicate": false, "outcome": "succeeded", "received_at": "…" }
    ],
    "account_transactions": [AccountTransaction],
    "proof_matches": [{ "id": "uuid", "reference": "PAY-261220-000031", "status": "failed", "payer_user_id": "uuid" }]
  }
}
```

`proof_matches` = حتى 20 دفعة أخرى رُفعت لها صورة الإيصال نفسها. اعرضها تحذيراً للمراجع.

`gateway_events` = كل ما أبلغت به البوابة (تأكيد `callback` أو استعلام `status_query` أو اعتماد يدوي `manual_review`)، الأحدث أولاً. `outcome`: `succeeded` \| `late_success` \| `already_succeeded` \| `failed` \| `cancelled` \| `pending` \| `unchanged` \| `duplicate`.

### 31.4 مطابقة دفعة مع البوابة (UC-49 أ1)

`POST /admin/payments/{payment}/reconcile` · **الصلاحية:** `payments.reconcile` · بلا جسم ← `{ "payment": StaffPayment }`

يسأل البوابة عن حالة الدفعة ويطبّقها (قد تنجح دفعة معلّقة وتُفعَّل). **503 `PAYMENT_GATEWAY_UNAVAILABLE`** ما دام مشغّل الوسيلة غير متاح. دفعات التحويل اليدوي تعيد **409 `PAYMENT_REVIEWED_MANUALLY`**؛ استخدم §31.9. يُسجَّل `payment.reconciled`.

### 31.5 إعادة تطبيق المشترى

`POST /admin/payments/{payment}/fulfil` · **الصلاحية:** `payments.reconcile` · بلا جسم ← `{ "payment": StaffPayment }`

لدفعة `succeeded` فيها `fulfillment_error` بعد معالجة السبب. التطبيق idempotent. **409 `PAYMENT_NOT_FULFILLABLE`** إن لم تكن ناجحة أو طُبّقت مسبقاً. يُسجَّل `payment.fulfilment_retried`.

### 31.6 حركات الحسابات

`GET /admin/account-transactions` · **الصلاحية:** `payments.view` · **ترقيم:** الشكل A (25) · الأحدث أولاً

| Query | القواعد |
| --- | --- |
| `organization_id` | UUID (كشف حساب مكتب) |
| `payer_user_id` | UUID |
| `from`, `to` | تواريخ |

**كائن AccountTransaction:** `{ "id", "type": "payment", "payer_user_id", "organization_id", "payment_id", "description": {ar, en}, "amount_usd": "80.0000", "amount_collected": { "amount": "1040000.00", "currency": "SYP" }, "occurred_at" }`. كل دفعة ناجحة تكتب حركة `payment` واحدة.

### 31.7 إعدادات الدفع (أسعار التمييز)

`GET /admin/payments/settings` · **الصلاحية:** `payments.view`
`PUT /admin/payments/settings` · **الصلاحية:** `payments.manage`

```json
{
  "data": {
    "featuring_options": [{ "days": 7, "price_usd": "10.00" }, { "days": 14, "price_usd": "18.50" }],
    "promotion_options": [{ "placement": "home", "target_type": "organization", "days": 7, "price_per_day_usd": "6.00", "price_usd": "42.00" }],
    "promotion_capacity": { "home": 5, "search": null },
    "gateway_currency": "SYP",
    "checkout_expiry_minutes": 30,
    "manual_proof_window_minutes": 1440,
    "methods": [
      { "method": "sham_cash", "enabled": true, "available": true, "driver": "manual_transfer", "collection": "manual_transfer", "qr_image_url": "https://…/api/v1/admin/payments/methods/sham_cash/qr?v=3f9a1c0b7d2e", "qr_updated_at": "…" },
      { "method": "paymera", "enabled": false, "available": false, "driver": "unavailable", "collection": "gateway", "qr_image_url": null, "qr_updated_at": null }
    ]
  }
}
```

جسم PUT:

| الحقل | القواعد |
| --- | --- |
| `featuring_options` | مطلوب (قد تكون فارغة)، ≤10 |
| `featuring_options.*.days` | مطلوب، 1–365، غير مكرر |
| `featuring_options.*.price_usd` | مطلوب، حتى خانتين، >0، ≤100000 |
| `promotion_options` | **اختياري** (D3)، ≤40؛ إن أُرسل يستبدل القائمة |
| `promotion_options.*.placement` | مطلوب: `home` \| `search` |
| `promotion_options.*.target_type` | مطلوب: `organization` \| `listing` |
| `promotion_options.*.days` | مطلوب، 1–365 |
| `promotion_options.*.price_per_day_usd` | مطلوب، حتى خانتين، >0، ≤10000. السعر اليومي («6 USD يومياً») |
| `promotion_options.*.price_usd` | **ممنوع** في الإرسال (422). الخادم يحسبه = السعر اليومي × `days` ويعيده في الرد |

قاعدتان على `promotion_options` (422 على الحقل نفسه): لا تتكرر المدة نفسها لنفس (الموضع، نوع الهدف)، ولكل (موضع، نوع هدف) سعر يومي واحد لكل مدده. لتغيير السعر غيّره في كل صفوف الزوج معاً.
| `promotion_capacity` | **اختياري**: `{ "home": 1–1000 \| null, "search": 1–1000 \| null }`؛ أقصى عدد ترويجات تعمل معاً في الموضع، و `null` بلا حد |

- **لا أسعار افتراضية:** حتى يضبطها المدير لا يمكن شراء التمييز (422 `FEATURING_OPTION_UNKNOWN`) ولا الترويج (422 `PROMOTION_OPTION_UNKNOWN`).
- `featuring_options` إلزامي الإرسال في كل PUT (يمكن أن يكون فارغاً)؛ `promotion_options` و `promotion_capacity` لا يتغيران إن لم يُرسلا. كل مفتاح يُرسل يُسجَّل في حدث `payment.settings_updated` خاص به (`metadata.key`).
- `methods` للقراءة فقط: التفعيل والمشغّل من `.env` (`PAYMENT_SHAM_CASH_ENABLED`, `PAYMENT_SHAM_CASH_DRIVER`, `PAYMENT_PAYMERA_ENABLED`, `PAYMENT_PAYMERA_DRIVER`). Paymera معطّلة افتراضياً حتى تؤكد دعم الدفع داخل التطبيقات (FR-PAY-02).
- يُسجَّل `payment.settings_updated` بالقيم قبل/بعد.

### 31.8 رمز QR للتحويل اليدوي

| المسار | الصلاحية | الاستجابة |
| --- | --- | --- |
| `GET /admin/payments/methods/{method}/qr` | `payments.view` | بايتات الصورة (`Cache-Control: no-store`) |
| `POST /admin/payments/methods/{method}/qr` | `payments.manage` | `{ "method": PaymentMethod }` |
| `DELETE /admin/payments/methods/{method}/qr` | `payments.manage` | `{ "method": PaymentMethod }` |

- `POST` بجسم `multipart/form-data` وحقل `image`: jpg أو png أو webp حتى 2 ميغابايت. يستبدل الرمز السابق.
- `DELETE` يسحب الرمز فتصبح الوسيلة غير متاحة في التطبيق.
- `PaymentMethod` هو عنصر `methods` في §31.7.
- 404 لوسيلة غير معروفة أو عند عرض رمز غير موجود. **409 `PAYMENT_METHOD_NOT_MANUAL`** لوسيلة تعمل ببوابة إلكترونية.
- يُسجَّل `payment.method_qr_replaced` أو `payment.method_qr_removed`.

### 31.9 مراجعة إيصال التحويل

`GET /admin/payments/{payment}/proof` · **الصلاحية:** `payments.view`

بايتات صورة الإيصال (`Cache-Control: no-store`). 404 إن لم يُرفع إيصال. حمّلها كـ blob مع `Authorization`.

`POST /admin/payments/{payment}/approve` · **الصلاحية:** `payments.reconcile` ← `{ "payment": StaffPayment }`

| الحقل | القواعد |
| --- | --- |
| `amount_received` | اختياري، رقم عشري حتى خانتين، >0، بعملة التحصيل. الافتراضي `gateway_amount.amount` |
| `transaction_reference` | اختياري، ≤120. رقم عملية شام كاش، ويصبح `gateway_reference` |
| `note` | اختياري، ≤500. ملاحظة داخلية تظهر في `review.note` للموظفين، ولا يراها الدافع |

- اعتمد بعد التحقق من وصول المبلغ إلى حساب الإدارة.
- يُقبل لأي دفعة يدوية غير ناجحة. المبلغ المختلف أو الدفعة المغلقة مسبقاً يُعلَّمان `reconciliation_status: mismatch`.
- **409 `PAYMENT_NOT_MANUAL_TRANSFER`** لدفعة بوابة، **409 `PAYMENT_NOT_REVIEWABLE`** لدفعة ناجحة، **409 `PAYMENT_PROOF_ALREADY_USED`** إذا استُخدم `transaction_reference` في دفعة أخرى للوسيلة نفسها.
- يُسجَّل `payment.transfer_approved` ويصل الدافع `payment.succeeded`.

`POST /admin/payments/{payment}/reject` · **الصلاحية:** `payments.reconcile` ← `{ "payment": StaffPayment }`

| الحقل | القواعد |
| --- | --- |
| `reason` | مطلوب، 3–500. يقرؤه الدافع |

- لدفعة `under_review` فقط، وإلا **409 `PAYMENT_NOT_REVIEWABLE`**. **409 `PAYMENT_NOT_MANUAL_TRANSFER`** لدفعة بوابة.
- تصبح الدفعة `failed` بـ `failure_reason: transfer_not_confirmed`، ويصل الدافع `payment.transfer_rejected`. يُسجَّل `payment.transfer_rejected`.

### 31.10 ما يراه التطبيق (للعلم)

مسارات التطبيق (`/mobile/payments/*`) موثقة في §23 من `FLUTTER_API.md`: الوسائل ورمز QR، خيارات التمييز والترويج، فتح الدفع، رفع إيصال التحويل، متابعة الحالة، الإيصال، وإلغاء دفعة معلّقة. تأكيد البوابة `POST /api/v1/payments/callbacks/{method}` خادم-لخادم فقط.

---

## ملحق أ: القيم المعدودة (Enums)

| الحقل | القيم |
| --- | --- |
| Staff `status` | `active`, `suspended` |
| Customer `status` | `active`, `suspended`, `deletion_pending` |
| Organization `verification_status` | `draft`, `pending`, `verified`, `rejected`, `changes_requested` |
| Organization `account_status` | `active`, `suspended` |
| VerificationRequest `status` | `pending`, `approved`, `rejected`, `changes_requested` |
| Region `kind` | `governorate`, `region`, `city`, `district` |
| Attribute `value_type` | `numeric`, `text`, `select`, `boolean` |
| PackageVersion `status` | `draft`, `published`, `retired` |
| Subscription `status` | `scheduled`, `active`, `expired`, `cancelled` |
| Subscription `origin` | `trial`, `manual`, `paid` |
| Discount `discount_type` | `percentage`, `fixed_amount` |
| Promotion `placement` | `home`, `search` |
| Promotion `status` | `scheduled`, `active`, `ended`, `cancelled` |
| Promotion `target_type` / `source` | `organization`, `listing` / `manual`, `paid` |
| Payment `status` | `pending`, `under_review`, `succeeded`, `failed`, `cancelled`, `expired` |
| Payment `purpose` | `subscription_new`, `subscription_renewal`, `subscription_upgrade`, `listing_featuring`, `promotion` |
| Payment `collection` / `reconciliation_status` | `manual_transfer`, `gateway` / `unmatched`, `matched`, `mismatch` |
| TermsVersion `status` | `draft`, `published`, `retired` |
| ReviewTask `queue` / `status` / `decision` | `new`, `edited` / `open`, `decided`, `cancelled` / `approve`, `reject`, `request_changes` |
| DuplicateCandidate `status` | `open`, `confirmed`, `dismissed` |
| ListingReport `reason` | `unavailable`, `incorrect_price`, `images_not_matching`, `duplicate`, `suspected_fraud`, `other` |
| ListingReport `status` / `resolution` | `open`, `resolved` / `dismissed`, `listing_hidden` |
| Listing `status` | `draft`, `pending_review`, `published`, `rejected`, `changes_requested` |
| Listing `publisher_type` | `owner`, `office` |
| Listing `hidden_reasons[]` | `availability`, `subscription`, `moderation`, `over_limit`, `account`, `office_suspended` |
| Listing `archive_reason` | `sold`, `rented`, `account_deleted` |
| فلتر `visibility` للعقارات | `public`, `hidden`, `archived` |
| ListingRevision `status` | `draft`, `submitted`, `approved`, `rejected`, `changes_requested`, `superseded` |
| ListingContactTask `status` / `outcome` | `open`, `done` / `available`, `sold`, `rented`, `no_answer` |
| furnishing | `furnished`, `semi_furnished`, `unfurnished` |
| finishing (طلبات العقار) | `super_deluxe`, `deluxe`, `standard`, `unfinished` |
| PropertyRequest `status` | `pending_review`, `searching`, `offers_received`, `viewing`, `closed`, `rejected` |
| PropertyRequest `rejection.reason_code` | `not_serious`, `incomplete_data`, `out_of_coverage`, `duplicate`, `unrealistic_budget`, `other` |
| PropertyRequest `closure.reason` | `found_via_inside`, `found_elsewhere`, `no_longer_searching` (موظف/باحث)، `merged`, `account_deleted` (النظام فقط) |
| Offer `response` | `want_viewing`, `not_suitable` |
| Inquiry `stage` | `new`, `contacted`, `viewing`, `negotiation`, `deal`, `closed_without_deal` (الأخيرتان نهائيتان) |
| Inquiry `channel` | `call`, `whatsapp` |
| Commission `status` | `due`, `partially_collected`, `collected` |
| العملات (طلبات، صفقات، عمولات، استثمار) | `SYP`, `USD` |
| ServiceRequest `status` | `new`, `contacted`, `scheduled`, `executed`, `cancelled` |
| Banner `placement` | `home_top`, `home_middle`, `search_top` |
| Banner `link.type` / `status` | `none`, `internal`, `external` / `inactive`, `scheduled`, `live`, `expired` |
| Campaign `status` | `draft`, `scheduled`, `sending`, `sent`, `cancelled` |
| Campaign/Inbox `category` | `marketing`, `operational` |
| Campaign `audience.account_types` | `individual`, `office`, `developer`, `investment_company` |
| Capability `type` / `status` | `property_developer`, `investment_company` / `inactive`, `pending`, `active`, `rejected`, `changes_requested` |
| SocialPublication `status` | `new`, `scheduled`, `published`, `cancelled` |
| Project/Opportunity `status` | `draft`, `pending_review`, `published`, `rejected`, `changes_requested` |
| Opportunity `kind` | `deal`, `collective_fund` |

## ملحق ب: أنواع أحداث التدقيق

مفيدة لقائمة فلتر `event_type`:

| المجال | الأحداث |
| --- | --- |
| دخول الموظفين | `staff.login_succeeded`, `staff.login_failed`, `staff.login_rate_limited`, `staff.logout`, `staff.mfa_enrollment_started`, `staff.mfa_verification_succeeded`, `staff.mfa_verification_failed`, `staff.password_changed` |
| إدارة الموظفين | `staff.created`, `staff.updated`, `staff.suspended`, `staff.reactivated`, `staff.roles_assigned`, `staff.sessions_revoked`, `staff.mfa_reset`, `staff.bootstrap_created`, `staff.invited`, `staff.invitation_resent`, `staff.invitation_revoked`, `staff.invitation_accepted` |
| الأدوار | `role.created`, `role.updated`, `role.deleted`, `role.permissions_changed` |
| العملاء | `customer.account_created`, `customer.login_success`, `customer.profile_updated`, `customer.phone_changed`, `customer.deletion_requested`, `customer.session_revoked`, `customer.suspended`, `customer.reactivated`, `customer.phone_revealed` |
| OTP | `otp.rate_limit_exceeded`, `otp.verification_locked`, `otp.delivery_unavailable` |
| المكاتب | `organization.registered`, `organization.profile_updated`, `organization.verification_submitted`, `organization.verification_decided`, `organization.document_accessed`, `organization.suspended`, `organization.reactivated`, `organization.closed_by_account_deletion` (بلا فاعل: حذف حساب المالك يوقف المكتب), `organization.profile_change_decided`, `organization.document_requirement_created`, `organization.document_requirement_updated` |
| الكتالوج | `catalog.created`, `catalog.updated`, `catalog.attribute_mapping_changed` |
| الباقات والاشتراكات | `subscription_package.created`, `subscription_package.updated`, `subscription_package_version.drafted`, `subscription_package_version.updated`, `subscription_package_version.published`, `subscription.trial_claimed`, `subscription.activated_manually`, `subscription.downgrade_scheduled`، `subscription.downgrade_cancelled` (D2) |
| الخصومات والترويج | `special_discount.created`, `special_discount.revoked`, `promotion.activated_manually`, `promotion.activated_by_payment`, `promotion.cancelled` |
| شروط الوساطة | `brokerage_terms.drafted`, `brokerage_terms.updated`, `brokerage_terms.published`, `brokerage_terms.draft_deleted`, `brokerage_terms.accepted` |
| الإعدادات | `settings.authentication.updated`, `settings.support_contact_updated`, `exchange_rate.created` |
| التدقيق | `audit.exported` |
| مراجعة الإعلانات | `listing.review_decided`, `listing.reports_resolved`, `listing.duplicate_decided`, `rejection_reason.created`, `rejection_reason.updated` |
| العقارات | `listing.original_image_accessed`, `listing.hidden_by_staff`, `listing.unhidden_by_staff`, `listing.transferred_to_office`, `listing.settings_updated`, `listing.contact_task_resolved` |
| طلبات العقار | `property_request.accepted`, `property_request.rejected`, `property_request.merged`, `property_request.assigned`, `property_request.note_added`, `property_request.closed`, `property_request.offers_sent`, `property_request_settings.updated` |
| الاستفسارات | `inquiry.created`, `inquiry.assigned`, `inquiry.auto_assigned`, `inquiry.stage_changed`, `deal.recorded`, `commission.recorded`, `commission.collected`, `commission.adjusted`, `commission.collection_reversed`, `inquiry.seeker_phone_revealed`, `inquiry.owner_phone_revealed`, `brokerage_report.exported` |
| الخدمات | `service_request.claimed`, `service_request.assigned`, `service_request.status_changed`, `service_request.rescheduled`, `service_request.note_added`, `service_request.requester_phone_revealed`, `service_type.created`, `service_type.updated`, `service_type.deleted` |
| البانرات | `banner.created`, `banner.updated`, `banner.image_replaced`, `banner.deleted` |
| شاشات الافتتاح | `app_screen.updated`, `app_screen.image_replaced` |
| الأسئلة والشروط | `content.faq_created`, `content.faq_updated`, `content.faq_deleted`, `content.legal_page_created`, `content.legal_page_updated`, `content.legal_page_published`, `content.legal_page_deleted` |
| الحملات والمؤشرات | `campaign.created`, `campaign.updated`, `campaign.scheduled`, `campaign.cancelled`, `analytics.exported` |
| القدرات (D3) | `organization.capability_decided`, `organization.capability_document_accessed`, `organization.document_requirement_created`, `organization.document_requirement_updated` |
| السوشال (D2) | `social_publication.requested`, `social_publication.scheduled`, `social_publication.published` |
| الدفعات (D2) | `payment.succeeded`, `payment.exported`, `payment.reconciled`, `payment.fulfilment_failed`, `payment.fulfilment_retried`, `payment.settings_updated`, `payment.method_qr_replaced`, `payment.method_qr_removed`, `payment.transfer_receipt_submitted`, `payment.transfer_approved`, `payment.transfer_rejected` |
| الاستثمار (D3) | `investment.project_draft_created`, `investment.project_draft_updated`, `investment.project_media_added`, `investment.project_media_removed`, `investment.project_published_as_inside`, `investment.project_unit_availability_changed`, `investment.progress_update_published`, `investment.opportunity_draft_created`, `investment.opportunity_draft_updated`, `investment.opportunity_file_added`, `investment.opportunity_file_removed`, `investment.opportunity_published_as_inside`, `investment.review_decided`, `investment.interests_exported`, `investment.interest_phone_revealed`, `investment.disclaimer_published` |

## ملحق ج: ملاحظات وقيود معروفة

هذه نقاط ظهرت أثناء قراءة الكود؛ يجب أن تعرفها الواجهة، وبعضها يحتاج إصلاحاً في الـ backend:

1. ~~`GET /admin/catalog/attributes` يفشل بـ 500 على MySQL/MariaDB~~ — **أُصلح (2026-12-14):** القائمة تُرتَّب الآن بـ `code`.
2. ~~هيدرات غير مكشوفة عبر CORS~~ — **أُصلح (2026-12-14):** صارت `Content-Disposition` و `Retry-After` و `X-Export-Row-Count` و `X-Export-Truncated` مكشوفة مع `X-Request-ID` (§2.3).
3. **أشكال ترقيم غير موحّدة** (§4). ~~حجم صفحة ثابت~~ — **أُصلح (2026-12-21):** كل قائمة مرقّمة تقبل `per_page` (1–100) مع حجمها الافتراضي، وقائمة العقارات تقبل بحثاً جزئياً `search` (§21.1)، وسجل الموافقات يُبحث بالمالك أو بالعقار (§17.8). يبقى: أربعة أشكال لجسم القائمة (اكتب adapter واحداً). ~~الكتالوج وقائمة نسخ الشروط بلا فلاتر~~ — **أُصلح (2026-12-22):** الكتالوج يقبل `search` و `is_active` وفلتر الأب لكل مورد (§12.1)، ونسخ الشروط تقبل `status` (§17.1). أسعار الصرف تقبل `base_currency` و `quote_currency` (§18.3).
4. ~~409 بدون كود تجاري~~ — **أُصلح (2026-12-15):** لم يبقَ أي `abort(409)` عام؛ كل تعارض حالة يحمل كوداً ثابتاً (§3.3).
5. ~~مخرجات خام~~ — **أُصلح (2026-12-21):** الكتالوج وأسعار الصرف وقرار التوثيق تُعاد بحقول ثابتة (§12، §18.3، §11.6).
6. ~~أقسام مخفية عن أصحاب صلاحيات صحيحة~~ — **أُصلح (2026-12-14):** أقسام `requests` و `inquiries` و `service_requests` تظهر الآن بكل صلاحية يقبلها مسار قائمتها (`*.view_all` و `inquiries.assign`). يبقى أن صلاحية «إجراء» وحدها لا تُظهر القسم: `analytics.export` بدون `analytics.view`، و `organizations.capabilities.review` بدون `investments.view`، و `brokerage_reports.view` بدون `inquiries.view`. أعطِ هذه الأدوار صلاحية العرض أيضاً.
7. ~~الطلبات الجديدة غير المسندة محجوبة عن من لا يملك `view_all`~~ — **أُصلح (2026-12-21):** أصحاب `requests.accept`/`reject`/`merge` يرون الجديدة غير المسندة، والقبول يسندها إليهم (§22.0، §22.6). يبقى أن إغلاق الطلب محكوم بـ `offers.send` ولا صلاحية خاصة له.
8. ~~تسريب عدد في `GET /reviews/summary`~~ — **أُصلح (2026-12-14):** `queues.offices` يتطلب `organizations.review`، و `queues.reported` يتطلب `listing_reports.manage`. المفتاح يغيب كلياً عمّن لا يملك الصلاحية (§20.1).
9. ~~مهام مراجعة عالقة~~ — **أُصلح (2026-12-14):** أرشفة الإعلان (من الناشر أو بحذف الحساب) تنقل مهمته المفتوحة إلى `cancelled` وتلغي حجزها، فتخرج من الطابور والعدّادات (§20.2).
10. **أذونات غير متوقعة:** رفض مرشح تكرار (`dismissed`) يتطلب `listings.reject`. ~~وعرض متطلبات المستندات يتطلب `organizations.capabilities.review` بينما تعديلها يتطلب `organizations.manage`~~ — **أُصلح (2026-12-22):** القائمة تقبل أياً من الصلاحيتين (§28.5)، والتعديل يبقى لـ `organizations.manage`.
11. **المبالغ نصوص:** `deal_value` ومبلغ العمولة يجب إرسالهما كسلاسل JSON (`"1500.00"`). الرقم المجرّد يُرفض بـ 422.
12. ~~عدّ مزدوج على حدّ الفترة في المؤشرات~~ — **أُصلح (2026-12-14):** كل المؤشرات تستخدم فترة نصف مفتوحة `[from, to)` (§27).
13. ~~**الحملات (§26):** `statistics.recipients` يشمل مستلمين لم يُسلَّم لهم، والإرسال الفوري يعالج كل الحملات المستحقة~~ — **أُصلح:** الإحصاءات تفصل `delivered` عن `skipped` (2026-12-15)، والإرسال الفوري يرسل حملته وحدها وتبقى المستحقة الأخرى للمهمة الدورية (2026-12-21).
14. **ملفات محمية:** صور البانرات والعقارات الأصلية ومستندات التوثيق وملفات الاستثمار تتطلب `Authorization`. حمّلها كـ blob ثم `URL.createObjectURL`، ولا تضعها في `<img src>` مباشرة. وفي `multipart` أرسل القيم المنطقية كـ `1`/`0`.
15. ~~تصدير تسجيلات الاهتمام مقطوع بصمت~~ — **أُصلح (2026-12-14):** التصدير يحمل `X-Export-Row-Count` و `X-Export-Truncated` (§30).
16. ~~صلاحيات غير منفصلة~~ — **أُصلح (2026-12-21):** تصدير التقرير الشهري يتطلب `brokerage_reports.export` (§23.11).
17. **الدفع (§31):** خلف بوابة D2. شام كاش يعمل بالتحويل اليدوي بعد رفع رمز QR، وPaymera بلا مشغّل بعد (GAP-012). قرارات التسعير في §31 بانتظار الاعتماد (GAP-011).
18. **رابط لوحة التحكم:** روابط دعوات الموظفين تُبنى من `INSIDE_DASHBOARD_URL`؛ اضبطه لكل بيئة وأنشئ صفحة `/accept-invitation` في اللوحة (§6.8).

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
| 8 | POST | `/auth/invitations/accept` | — (رمز الدعوة) |
| 9 | GET | `/dashboard/capabilities` | مصادَق |
| 10 | GET | `/dashboard/overview` | مصادَق (عدّادات حسب الصلاحية) |
| 11 | GET | `/staff` | `staff.view` |
| 12 | POST | `/staff` | `staff.create` |
| 13 | GET | `/staff/{id}` | `staff.view` |
| 14 | PATCH | `/staff/{id}` | `staff.update` |
| 15 | POST | `/staff/{id}/suspend` | `staff.suspend` |
| 16 | POST | `/staff/{id}/reactivate` | `staff.reactivate` |
| 17 | PUT | `/staff/{id}/roles` | `staff.roles.assign` |
| 18 | POST | `/staff/{id}/sessions/revoke` | `staff.sessions.revoke` |
| 19 | POST | `/staff/{id}/mfa/reset` | `staff.mfa.reset` |
| 20 | POST | `/staff/{id}/invitation/resend` | `staff.create` |
| 21 | GET | `/roles` | `roles.view` |
| 22 | POST | `/roles` | `roles.manage` (+`permissions.assign`) |
| 23 | GET | `/roles/{id}` | `roles.view` |
| 24 | PATCH | `/roles/{id}` | `roles.manage` |
| 25 | DELETE | `/roles/{id}` | `roles.manage` |
| 26 | PUT | `/roles/{id}/permissions` | `roles.manage` + `permissions.assign` |
| 27 | GET | `/permissions` | `permissions.view` |
| 28 | GET | `/customers` | `customers.view` |
| 29 | GET | `/customers/{id}` | `customers.view` |
| 30 | POST | `/customers/{id}/suspend` | `customers.suspend` |
| 31 | POST | `/customers/{id}/reactivate` | `customers.reactivate` |
| 32 | POST | `/customers/{id}/phone/reveal` | `customers.view` + `sensitive_data.reveal` |
| 33 | GET | `/organizations` | `organizations.view` |
| 34 | GET | `/organizations/{id}` | `organizations.view` |
| 35 | POST | `/organizations/{id}/suspend` | `organizations.manage` |
| 36 | POST | `/organizations/{id}/reactivate` | `organizations.manage` |
| 37 | GET | `/organizations/verifications` | `organizations.review` |
| 38 | GET | `/organizations/verifications/{id}` | `organizations.review` |
| 39 | POST | `/organizations/verifications/{id}/claim` | `organizations.review` |
| 40 | POST | `/organizations/verifications/{id}/release` | `organizations.review` |
| 41 | POST | `/organizations/verifications/{id}/decision` | `organizations.review` + approve/reject |
| 42 | GET | `/organizations/documents/{id}` | `organizations.documents.view` |
| 43 | GET | `/organizations/{id}/logo` | `organizations.view` أو `organizations.review` |
| 44 | GET | `/organizations/{id}/cover` | `organizations.view` أو `organizations.review` |
| 45 | GET | `/catalog/{resource}` | `catalog.view` |
| 46 | POST | `/catalog/{resource}` | `catalog.manage` |
| 47 | PATCH | `/catalog/{resource}/{id}` | `catalog.manage` |
| 48 | PUT | `/catalog/property-types/{id}/attributes` | `catalog.manage` |
| 49 | GET | `/packages` | `packages.view` |
| 50 | GET | `/packages/{id}` | `packages.view` |
| 51 | POST | `/packages` | `packages.manage` |
| 52 | PATCH | `/packages/{id}` | `packages.manage` |
| 53 | POST | `/packages/{id}/versions` | `packages.manage` |
| 54 | PATCH | `/packages/versions/{id}` | `packages.manage` |
| 55 | POST | `/packages/versions/{id}/publish` | `packages.manage` |
| 56 | GET | `/subscriptions` | `subscriptions.view` |
| 57 | GET | `/subscriptions/{id}` | `subscriptions.view` |
| 58 | DELETE | `/subscriptions/{id}/scheduled-change` | `subscriptions.activate_manually` · D2 |
| 59 | POST | `/subscriptions/manual-activation` | `subscriptions.activate_manually` |
| 60 | GET | `/discounts` | `discounts.view` |
| 61 | GET | `/discounts/{id}` | `discounts.view` |
| 62 | POST | `/discounts` | `discounts.create` |
| 63 | POST | `/discounts/{id}/revoke` | `discounts.create` |
| 64 | GET | `/promotions` | `promotions.view` |
| 65 | GET | `/promotions/{id}` | `promotions.view` |
| 66 | POST | `/promotions` | `promotions.activate_manually` |
| 67 | POST | `/promotions/{id}/cancel` | `promotions.activate_manually` |
| 68 | GET | `/brokerage-terms` | `brokerage_terms.view` |
| 69 | POST | `/brokerage-terms` | `brokerage_terms.manage` |
| 70 | GET | `/brokerage-terms/{id}` | `brokerage_terms.view` |
| 71 | PATCH | `/brokerage-terms/{id}` | `brokerage_terms.manage` |
| 72 | DELETE | `/brokerage-terms/{id}` | `brokerage_terms.manage` |
| 73 | POST | `/brokerage-terms/{id}/publish` | `brokerage_terms.publish` |
| 74 | GET | `/brokerage-terms/{id}/consents` | `brokerage_terms.view` |
| 75 | GET | `/brokerage-terms/consents` | `brokerage_terms.view` |
| 76 | GET | `/settings/authentication` | `settings.view` |
| 77 | PATCH | `/settings/authentication` | `settings.manage` |
| 78 | GET | `/settings/exchange-rates` | `exchange_rates.view` |
| 79 | POST | `/settings/exchange-rates` | `exchange_rates.manage` |
| 80 | GET | `/audit-logs` | `audit.view` |
| 81 | GET | `/audit-logs/export` | `audit.view` + `audit.export` |
| 82 | GET | `/sensitive-access-logs` | `audit.view` |
| 83 | GET | `/sensitive-access-logs/export` | `audit.view` + `audit.export` |
| 84 | GET | `/reviews/summary` | `listings.review` |
| 85 | GET | `/reviews` | `listings.review` |
| 86 | GET | `/reviews/{id}` | `listings.review` |
| 87 | POST | `/reviews/{id}/claim` | `listings.review` |
| 88 | POST | `/reviews/{id}/release` | `listings.review` |
| 89 | POST | `/reviews/{id}/decision` | `listings.review` + `listings.approve`/`listings.reject` |
| 90 | GET | `/reviews/duplicates` | `listings.review` |
| 91 | POST | `/reviews/duplicates/{id}/claim` | `listings.reject` |
| 92 | POST | `/reviews/duplicates/{id}/release` | `listings.reject` |
| 93 | POST | `/reviews/duplicates/{id}/decision` | `listings.reject` |
| 94 | GET | `/reviews/reports` | `listing_reports.manage` |
| 95 | POST | `/reviews/reports/{id}/claim` | `listing_reports.manage` |
| 96 | POST | `/reviews/reports/{id}/release` | `listing_reports.manage` |
| 97 | POST | `/reviews/reports/{id}/resolve` | `listing_reports.manage` |
| 98 | GET | `/reviews/rejection-reasons` | `listings.review` |
| 99 | POST | `/reviews/rejection-reasons` | `rejection_reasons.manage` |
| 100 | PATCH | `/reviews/rejection-reasons/{id}` | `rejection_reasons.manage` |
| 101 | GET | `/listings` | `listings.view` |
| 102 | GET | `/listings/{id}` | `listings.view` |
| 103 | GET | `/listings/settings` | `listings.view` |
| 104 | PUT | `/listings/settings` | `listings.settings.manage` |
| 105 | GET | `/listings/{id}/images/{image}/original` | `listings.originals.view` |
| 106 | POST | `/listings/{id}/hide` | `listings.manage` |
| 107 | POST | `/listings/{id}/unhide` | `listings.manage` |
| 108 | POST | `/listings/transfer-to-office` | `listings.manage` |
| 109 | GET | `/listings/contact-tasks` | `listings.follow_up` |
| 110 | POST | `/listings/contact-tasks/{id}/resolve` | `listings.follow_up` |
| 111 | GET | `/requests` | `requests.view` \| `requests.view_all` |
| 112 | GET | `/requests/settings` | `settings.view` |
| 113 | PUT | `/requests/settings` | `settings.manage` |
| 114 | GET | `/requests/{id}` | `requests.view` \| `requests.view_all` |
| 115 | GET | `/requests/{id}/matches` | `requests.view` \| `requests.view_all` |
| 116 | POST | `/requests/{id}/notes` | `requests.view` \| `requests.view_all` |
| 117 | POST | `/requests/{id}/accept` | `requests.accept` |
| 118 | POST | `/requests/{id}/reject` | `requests.reject` |
| 119 | POST | `/requests/{id}/merge` | `requests.merge` |
| 120 | POST | `/requests/{id}/assign` | `requests.assign` |
| 121 | POST | `/requests/{id}/offers` | `offers.send` |
| 122 | POST | `/requests/{id}/close` | `offers.send` |
| 123 | POST | `/requests/{id}/seeker-phone/reveal` | `sensitive_data.reveal` |
| 124 | GET | `/inquiries` | `inquiries.view` \| `.view_all` \| `.assign` |
| 125 | GET | `/inquiries/{id}` | `inquiries.view` \| `.view_all` \| `.assign` |
| 126 | POST | `/inquiries/{id}/assign` | `inquiries.assign` |
| 127 | POST | `/inquiries/{id}/stage` | `inquiries.update` |
| 128 | POST | `/inquiries/{id}/notes` | `inquiries.update` |
| 129 | POST | `/inquiries/{id}/deal` | `deals.create` |
| 130 | POST | `/inquiries/{id}/commission` | `commissions.record` |
| 131 | POST | `/inquiries/{id}/commission/collect` | `commissions.collect` |
| 132 | POST | `/inquiries/{id}/commission/adjust` | `commissions.adjust` |
| 133 | POST | `/inquiries/{id}/commission/collections/{collection}/reverse` | `commissions.adjust` |
| 134 | POST | `/inquiries/{id}/seeker/reveal` | `sensitive_data.reveal` |
| 135 | POST | `/inquiries/{id}/owner/reveal` | `sensitive_data.reveal` |
| 136 | GET | `/brokerage-reports/monthly` | `brokerage_reports.view` |
| 137 | GET | `/brokerage-reports/monthly/export` | `brokerage_reports.view` |
| 138 | GET | `/service-requests` | `service_requests.view` \| `.view_all` |
| 139 | GET | `/service-requests/{id}` | `service_requests.view` \| `.view_all` |
| 140 | POST | `/service-requests/{id}/claim` | viewer + `service_requests.update` |
| 141 | POST | `/service-requests/{id}/assign` | `service_requests.assign` |
| 142 | POST | `/service-requests/{id}/status` | viewer + `service_requests.update` |
| 143 | POST | `/service-requests/{id}/reschedule` | viewer + `service_requests.update` |
| 144 | POST | `/service-requests/{id}/notes` | viewer + `service_requests.update` |
| 145 | POST | `/service-requests/{id}/requester-phone/reveal` | viewer + `sensitive_data.reveal` |
| 146 | GET | `/service-types` | `service_catalog.manage` \| `service_requests.view*` |
| 147 | POST | `/service-types` | `service_catalog.manage` |
| 148 | PATCH | `/service-types/{id}` | `service_catalog.manage` |
| 149 | DELETE | `/service-types/{id}` | `service_catalog.manage` |
| 150 | GET | `/banners` | `content.view` |
| 151 | POST | `/banners` | `content.manage` |
| 152 | GET | `/banners/{id}` | `content.view` |
| 153 | GET | `/banners/{id}/image` | `content.view` |
| 154 | PATCH | `/banners/{id}` | `content.manage` |
| 155 | POST | `/banners/{id}/image` | `content.manage` |
| 156 | DELETE | `/banners/{id}` | `content.manage` |
| 157 | GET | `/campaigns` | `campaigns.view` |
| 158 | POST | `/campaigns` | `campaigns.manage` |
| 159 | POST | `/campaigns/preview` | `campaigns.manage` |
| 160 | GET | `/campaigns/{id}` | `campaigns.view` |
| 161 | PATCH | `/campaigns/{id}` | `campaigns.manage` |
| 162 | POST | `/campaigns/{id}/send` | `campaigns.send` |
| 163 | POST | `/campaigns/{id}/cancel` | `campaigns.manage` |
| 164 | GET | `/notifications` | مصادَق |
| 165 | GET | `/notifications/counters` | مصادَق (العدّادات حسب الصلاحية) |
| 166 | POST | `/notifications/read-all` | مصادَق |
| 167 | POST | `/notifications/{id}/read` | مصادَق |
| 168 | GET | `/metrics` | `analytics.view` |
| 169 | GET | `/metrics/export` | `analytics.export` |
| 170 | GET | `/organizations/capability-requests` | `organizations.capabilities.review` · D3 |
| 171 | GET | `/organizations/capability-requests/{id}` | `organizations.capabilities.review` · D3 |
| 172 | POST | `/organizations/capability-requests/{id}/decision` | `organizations.capabilities.review` · D3 |
| 173 | GET | `/organizations/capability-documents/{id}` | `organizations.capabilities.review` · D3 |
| 174 | GET | `/organizations/document-requirements` | `organizations.capabilities.review` أو `organizations.manage` · D3 |
| 175 | POST | `/organizations/document-requirements` | `organizations.manage` · D3 |
| 176 | PATCH | `/organizations/document-requirements/{id}` | `organizations.manage` · D3 |
| 177 | GET | `/social-publications` | `social_publications.manage` · D2 |
| 178 | POST | `/social-publications/{id}/schedule` | `social_publications.manage` · D2 |
| 179 | POST | `/social-publications/{id}/publish` | `social_publications.manage` · D2 |
| 180 | GET | `/investments/projects` | `investments.view` · D3 |
| 181 | POST | `/investments/projects` | `investments.publish_inside` · D3 |
| 182 | GET | `/investments/projects/{id}` | `investments.view` · D3 |
| 183 | PATCH | `/investments/projects/{id}` | `investments.publish_inside` · D3 |
| 184 | POST | `/investments/projects/{id}/media` | `investments.publish_inside` · D3 |
| 185 | GET | `/investments/projects/{id}/media/{media}` | `investments.view` · D3 |
| 186 | DELETE | `/investments/projects/{id}/media/{media}` | `investments.publish_inside` · D3 |
| 187 | PATCH | `/investments/projects/{id}/units/{unit}` | `investments.publish_inside` · D3 |
| 188 | POST | `/investments/projects/{id}/publish` | `investments.publish_inside` · D3 |
| 189 | POST | `/investments/projects/{id}/progress-updates` | `investments.publish_inside` · D3 |
| 190 | GET | `/investments/opportunities` | `investments.view` · D3 |
| 191 | POST | `/investments/opportunities` | `investments.publish_inside` · D3 |
| 192 | GET | `/investments/opportunities/{id}` | `investments.view` · D3 |
| 193 | PATCH | `/investments/opportunities/{id}` | `investments.publish_inside` · D3 |
| 194 | POST | `/investments/opportunities/{id}/files` | `investments.publish_inside` · D3 |
| 195 | GET | `/investments/opportunities/{id}/files/{file}` | `investments.view` · D3 |
| 196 | DELETE | `/investments/opportunities/{id}/files/{file}` | `investments.publish_inside` · D3 |
| 197 | POST | `/investments/opportunities/{id}/publish` | `investments.publish_inside` · D3 |
| 198 | GET | `/investments/reviews` | `investments.review` · D3 |
| 199 | GET | `/investments/reviews/{id}` | `investments.review` · D3 |
| 200 | POST | `/investments/reviews/{id}/claim` | `investments.review` · D3 |
| 201 | POST | `/investments/reviews/{id}/release` | `investments.review` · D3 |
| 202 | POST | `/investments/reviews/{id}/decision` | `investments.review` · D3 |
| 203 | GET | `/investments/interests` | `investment_interests.export` · D3 |
| 204 | GET | `/investments/interests/export` | `investment_interests.export` · D3 |
| 205 | POST | `/investments/interests/{id}/reveal-phone` | `investment_interests.export` + `sensitive_data.reveal` · D3 |
| 206 | GET | `/investments/disclaimers` | `investment_disclaimer.manage` · D3 |
| 207 | POST | `/investments/disclaimers` | `investment_disclaimer.manage` · D3 |
| 208 | GET | `/payments` | `payments.view` · D2 |
| 209 | GET | `/payments/export` | `payments.export` · D2 |
| 210 | GET | `/payments/settings` | `payments.view` · D2 |
| 211 | PUT | `/payments/settings` | `payments.manage` · D2 |
| 212 | GET | `/payments/{id}` | `payments.view` · D2 |
| 213 | POST | `/payments/{id}/reconcile` | `payments.reconcile` · D2 |
| 214 | POST | `/payments/{id}/fulfil` | `payments.reconcile` · D2 |
| 215 | GET | `/account-transactions` | `payments.view` · D2 |
| 216 | GET | `/app-screens` | `content.view` |
| 217 | GET | `/app-screens/{screen}` | `content.view` |
| 218 | GET | `/app-screens/{screen}/image` | `content.view` |
| 219 | PATCH | `/app-screens/{screen}` | `content.manage` |
| 220 | POST | `/app-screens/{screen}/image` | `content.manage` |
| 221 | GET | `/payments/methods/{method}/qr` | `payments.view` · D2 |
| 222 | POST | `/payments/methods/{method}/qr` | `payments.manage` · D2 |
| 223 | DELETE | `/payments/methods/{method}/qr` | `payments.manage` · D2 |
| 224 | GET | `/payments/{id}/proof` | `payments.view` · D2 |
| 225 | POST | `/payments/{id}/approve` | `payments.reconcile` · D2 |
| 226 | POST | `/payments/{id}/reject` | `payments.reconcile` · D2 |
| 227 | GET | `/organizations/office-document-requirements` | `organizations.review` أو `organizations.manage` |
| 228 | POST | `/organizations/office-document-requirements` | `organizations.manage` |
| 229 | PATCH | `/organizations/office-document-requirements/{id}` | `organizations.manage` |
| 230 | GET | `/organizations/profile-changes` | `organizations.review` |
| 231 | POST | `/organizations/{id}/profile-changes/{change}/decision` | `organizations.review` |
| 232 | GET | `/settings/support-contact` | `settings.view` |
| 233 | PATCH | `/settings/support-contact` | `settings.manage` |
| 234 | GET | `/faqs` | `content.view` |
| 235 | POST | `/faqs` | `content.manage` |
| 236 | PATCH | `/faqs/{id}` | `content.manage` |
| 237 | DELETE | `/faqs/{id}` | `content.manage` |
| 238 | GET | `/legal-pages` | `content.view` |
| 239 | POST | `/legal-pages` | `content.manage` |
| 240 | GET | `/legal-pages/{id}` | `content.view` |
| 241 | PATCH | `/legal-pages/{id}` | `content.manage` |
| 242 | POST | `/legal-pages/{id}/publish` | `content.manage` |
| 243 | DELETE | `/legal-pages/{id}` | `content.manage` |
| 244 | GET | `/catalog/property-types/{id}/attributes` | `catalog.view` |
| 245 | DELETE | `/campaigns/{id}` | `campaigns.manage` |
| 246 | POST | `/listings` | `listings.create` |
| 247 | PATCH | `/listings/{id}/draft` | `listings.create` |
| 248 | POST | `/listings/{id}/images` | `listings.create` |
| 249 | PUT | `/listings/{id}/images/order` | `listings.create` |
| 250 | DELETE | `/listings/{id}/images/{image}` | `listings.create` |
| 251 | POST | `/listings/{id}/publish` | `listings.create` |

> **D2 / D3** = خلف بوابة مرحلة مغلقة افتراضياً (`INSIDE_FEATURE_SOCIAL_PUBLICATION` و `INSIDE_FEATURE_PAYMENTS` و `INSIDE_FEATURE_SUBSCRIPTION_CHANGES` / `INSIDE_FEATURE_INVESTMENTS`): المسار يعيد 404 حتى تُفتح البوابة. المسارات 227–251 تعمل مع أقسام D1 ولا تحتاج بوابة مرحلة.

---

**مراجع ذات صلة:** [API_CONVENTIONS.md](API_CONVENTIONS.md) · [PERMISSION_MATRIX.md](PERMISSION_MATRIX.md) · [AUTHENTICATION_SETTINGS.md](AUTHENTICATION_SETTINGS.md) · [ORGANIZATION_VERIFICATION_FLOW.md](ORGANIZATION_VERIFICATION_FLOW.md) · [STATE_TRANSITIONS.md](STATE_TRANSITIONS.md) · Postman: `INSIDE.Dashboard.postman_collection.json` + `INSIDE.Dashboard.local.postman_environment.json` (كل مسارات اللوحة، بترتيب أقسام هذا الملف)
