# حدود الموديولات والتبعيات

المصدر الآلي للحواف المتزامنة المخططة هو `config/inside.php:module_registry.*.requires`. اتجاه `A → B` يعني أن A يستهلك عقد B. لا تعني الحافة ملكية جداول B، ولا تبيح الاستعلام المباشر داخل نماذجه. Phase 02 يفعّل أيضًا Catalog وOrganizations؛ Organizations يعتمد على هوية العميل، بينما Catalog مستقل. تسجيل التدقيق يتم عبر عقد Shared ولا يعكس اتجاه ملكية إلى Audit.

## Graph للعقود المتزامنة

```mermaid
flowchart TD
  Settings --> Identity
  Audit --> Identity
  AccessControl --> Identity
  Organizations --> Identity
  Subscriptions --> Organizations
  Subscriptions --> Settings
  Brokerage --> Identity
  Brokerage --> AccessControl
  Listings --> Identity
  Listings --> Catalog
  Listings --> Organizations
  Listings --> Subscriptions
  Listings --> Brokerage
  Search --> Listings
  Search --> Catalog
  Search --> Organizations
  Search --> Subscriptions
  Moderation --> AccessControl
  Moderation --> Listings
  Moderation --> Organizations
  PropertyRequests --> Identity
  PropertyRequests --> Catalog
  PropertyRequests --> Search
  PropertyRequests --> AccessControl
  Payments --> Subscriptions
  Payments --> Settings
  Services --> Identity
  Services --> AccessControl
  Investments --> Identity
  Investments --> Organizations
  Investments --> Catalog
  Notifications --> Identity
  Content --> Subscriptions
  Analytics
  Audit
```

ترتيب صالح للبناء: Identity/Catalog/Settings/Audit، ثم AccessControl/Organizations، ثم Brokerage Terms/Subscriptions، ثم Listings، ثم Search/Moderation، ثم PropertyRequests/Brokerage workflows/Services/Notifications/Content/Analytics. Payments D2 وInvestments D3. تقسيم Brokerage مبكراً للشروط ثم استكمال المتابعة لاحقاً يمنع اعتماد النشر على موديول غير جاهز.

## واجهات الاستهلاك المخططة

| المستهلك | المالك | العقد/القراءة | القيد |
| --- | --- | --- | --- |
| AccessControl | Identity | هوية Staff موثوقة | صلاحيات guard الموظفين فقط؛ لا ثقة بتوكن العميل |
| Organizations | Identity | معرف صاحب الحساب والتحويل | تطوير واستثمار هو خصائص جهة؛ لا هوية فردية مكررة |
| Listings | Catalog | schema خصائص صالح ومرشحات | Catalog يملك تعريفها وقواعدها |
| Listings | Brokerage | صلاحية موافقة شروط الوساطة والإصدار | Brokerage يملك النص والموافقة؛ لا يتغير التاريخ بإصدار جديد |
| Listings/Search | Subscriptions | Eligibility/Quota/Snapshot | الاستهلاك تحت transaction؛ Search يعيد أهلية الظهور بالاستعلام |
| Moderation | Listings/Organizations | قرار بإصدار متوقع وعقد انتقال حالة | القرار داخل transaction يعيد فحص الإصدار والقفل؛ لا تحديث جداول عشوائي |
| Search | Listings/Catalog | query منشورات مؤهلة مع pagination | واجهة قراءة موثقة مستقرة، no N+1 |
| PropertyRequests | Search | قراءة عقارات مؤهلة للمطابقة | لا كشف لطلبات الباحثين للمكاتب أو الجمهور |
| Payments | Subscriptions | Checkout snapshot/reference | الحدث الموثق من الخادم وحده يصلح لتفعيل اشتراك |
| Content | Subscriptions | استحقاق الموضع والمدة | D3 للترويج المتقدم؛ لا تفعيل قبل التسليم |
| Notifications | Identity | وجهات الإرسال المصرح بها | احترام opt-out؛ SMS محصور برمز الدخول |

تضاف عقود قراءة Investments إلى Search وModeration في D3 فقط، عبر Adapter في Composition Root ومنافذ يملكها المستهلك؛ لا يستلزم D1 تحميل موديول D3. لا تضف عضويات/موظفين متعددين للمكتب؛ SRS يستبعد ذلك من هذه النسخة.

## الأحداث واتجاه الاعتماد

الأحداث التالية تصميم مستقبلي، وليست classes أو Jobs منفذة حالياً. الحدث يحمل UUID ومعرف الحدث وإصدار payload ووقت UTC وأقل بيانات لازمة. المرسل لا يستورد Listener المستهلك. ربط Adapters/Listeners العابر للموديولات يتم في Composition Root تحت `app/Providers` أو Integration Provider صريح؛ لا ينشأ `app/Domain`.

| الحدث | المصدر | المستهلكون |
| --- | --- | --- |
| ListingSubmitted / ListingRevisionSubmitted | Listings | Moderation queue |
| ListingPublished / ListingVisibilityChanged | Listings | Search projection، PropertyRequests matching، Brokerage listing projection، Analytics |
| OrganizationVerificationChanged | Organizations | Subscriptions eligibility، Listings visibility، Notifications |
| SubscriptionEligibilityChanged | Subscriptions | Listings publication، Search projection، Notifications |
| PaymentVerified | Payments | Subscriptions عبر listener يملك فعل التفعيل، Analytics، Notifications |
| RequestAccepted / OfferSent / DealCompleted | PropertyRequests / Brokerage | Analytics، Notifications، Audit |
| AdministrativeAction / SensitiveDataViewed | مالك العملية | Audit append-only sink |

قد تعود نتيجة العمل إلى موديول ناشر حدث دون وجود حافة برمجية راجعة: Listings ينشر طلب مراجعة وModeration يعتمد على عقد Listings لاتخاذ القرار. Brokerage يملك projection محلية من ListingPublished للاستفسارات، بينما Listings يعتمد فقط على عقد Brokerage للشروط. Subscriptions يستهلك PaymentVerified بواسطة الربط في Composition Root، فلا يعتمد على Payments. هكذا لا تتشكل دورات `Listings↔Moderation` أو `Listings↔Brokerage` أو `Subscriptions↔Payments`.

تسجل أحداث الأعمال المؤكدة بعد نجاح transaction؛ للتسليم المضمون استخدم Outbox ومعالجة Inbox ذات unique event ID في مرحلة تنفيذ سير العمل. استدعاء Queue قبل commit غير مقبول. Redis للأقفال والتسريع عند توفره، وليس بديلاً عن constraints وtransactions.

## ضوابط الحدود

1. ملكية schema وwrite actions لموديول واحد. كل FK عابر للملكية موثق في ERD قبل migration.
2. لا يستورد كود الأعمال Controller/Request/Model داخلياً من موديول آخر؛ يستورد Application Contract/DTO/Event أو query read contract معتمد.
3. Audit وAnalytics مستهلكان بلا اعتماد على نماذج الموديولات. لا يحمل payload كلمات مرور أو OTP أو MFA أو Tokens أو وثائق خاصة.
4. كل حافة جديدة تحدث registry وgraph واختبار غياب الدورات ومراجعة المرحلة. لا تستخدم event bus لإخفاء قاعدة تحتاج atomic transaction.
5. الموديول المفعّل في runtime يجب أن يملك كل dependencies اللازمة لمساراته. السجل التصميمي لا يفعّلها تلقائياً. Identity الحالي ليس مكتملاً؛ لا يعلن توابع أو مسارات أعمال.
