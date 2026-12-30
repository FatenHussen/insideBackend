# INSIDE — حالة واجهات لوحة التحكم (Admin APIs)

**التاريخ:** 2026-12-29
**الجمهور:** صاحبة المشروع وفريق لوحة التحكم (React).
**المصدر:** جدول المسارات الفعلي في الخادم (`php artisan route:list --path=api/v1/admin`)، وليس تقديراً.

## الجواب المختصر

**نعم، واجهات لوحة التحكم مكتملة في الخادم: 251 مساراً تحت `/api/v1/admin`، ومغطّاة باختبارات آلية.**

- **198 مساراً** تعمل الآن لكل أقسام D1.
- **53 مساراً** مبنية ومختبرة لكنها **مغلقة افتراضياً** خلف بوابات المراحل اللاحقة، وتُرجع 404 حتى تُفتح البوابة في `.env`:
  - الاستثمار (D3): 28 مساراً.
  - توثيق قدرات المطوّر وشركة الاستثمار (D3): 7 مسارات.
  - الدفعات والإيصالات وحركات الحسابات ومطابقة البوابة والتحويل اليدوي (D2): 14 مساراً.
  - النشر على السوشال ميديا (D2): 3 مسارات.
  - إلغاء تخفيض الباقة المجدول (D2): مسار واحد.
- **لم يبقَ في الخادم شيء غير مبني.** الظهور المروّج المدفوع (D3) مبني أيضاً، ومساراته في التطبيق لا في اللوحة. ما ينقص بيانات من جهات خارجية فقط: وثيقة بوابة الدفع، ووثيقة بوابة الرسائل النصية، وملف اعتماد Firebase (التفاصيل أدناه).

**واجهة اللوحة (React) تغطي المسارات الـ 243 التي سبقت آخر إصلاحات.** فحص آلي في 2026-12-29 وجد لكل منها استدعاءً في `inside-dashboard/src`، وشاشة أو زراً يستخدمه. نجح تدقيق الأنواع، و550 اختباراً، والبناء الكامل. لم تُجرَّب الشاشات الجديدة بعد مع الخادم الحقيقي في المتصفح. المساران (قراءة ربط الخصائص، وحذف مسودة حملة) ومسارات «إضافة عقار من الإدارة» الستة (2026-12-30، §21.10) لم تستخدمها اللوحة بعد. ما تبقّى كله، مع خطوات التحقق، في `docs/ADMIN_REMAINING.md`.

## الحالة حسب أقسام القائمة الجانبية

| القسم في اللوحة | المسارات | الحالة | المتطلبات | التوثيق التفصيلي في `DASHBOARD_API.md` |
| --- | --- | --- | --- | --- |
| المصادقة والجلسة | 8 | ✅ جاهز (منها قبول دعوة الموظف) | FR-ADM-12، UC-48 | §6 |
| المؤشرات والرئيسية | 4 | ✅ جاهز | FR-ADM-10 | §7، §27 |
| المراجعة والعقارات | 33 | ✅ جاهز (منها حجز البلاغات ومرشّحي التكرار وتحريرها، وإضافة عقار باسم مالك أو مكتب ونشره فوراً) | FR-ADM-01، FR-LST-04/06/10، FR-SRCH-09 | §20، §21 |
| صندوق الطلبات | 13 | ✅ جاهز | FR-ADM-02، FR-REQ-01..06 | §22 |
| الاستفسارات والصفقات | 22 | ✅ جاهز (منها تصحيح العمولة وعكس التحصيل) | FR-ADM-03، FR-ADM-11، FR-SRCH-06 | §17، §23 |
| الخدمات المضافة | 12 | ✅ جاهز | FR-ADM-08، FR-SRV-01/02 | §24 |
| المكاتب والباقات | 43 | ✅ جاهز (منها حجز طلب التوثيق وتحريره، ومتطلبات مستندات المكتب، ومراجعة تعديل الاسم ورقم السجل، و7 مسارات لقدرات المطوّر والشركة خلف بوابة D3، ومسار تخفيض الباقة خلف بوابة D2) | FR-OFC-01..06، FR-ADM-05..07، FR-INV-01 | §11، §13–§16، §28 |
| المالية (D2) | 17 | ⚠️ مبني ومغلق: الدفعات (14، منها اعتماد التحويل اليدوي ورفضه ورمز QR لطرق الدفع) والنشر على السوشال ميديا (3) | FR-OFC-08، FR-ADM-13، FR-PAY-01..04 | §29، §31 |
| الاستثمار (D3) | 28 | ⚠️ مبني ومغلق | FR-INV-01..06، FR-ADM-14 | §30 |
| المحتوى والتواصل | 34 | ✅ جاهز (منها الأسئلة الشائعة والشروط والخصوصية) | FR-ADM-09، FR-ADM-15، FR-NTF-05 | §25، §26 |
| الإعدادات والكتالوج | 11 | ✅ جاهز (منها قنوات المساعدة والدعم) | FR-ADM-04 | §12، §18 |
| الفريق والعملاء | 22 | ✅ جاهز (منها إعادة إرسال دعوة الموظف) | FR-ADM-12، FR-ADM-15، UC-48 | §8–§10 |
| سجل التدقيق | 4 | ✅ جاهز | FR-ADM-12 | §19 |
| **المجموع** | **251** | | | |

سبعة عشر مساراً أُضيفت إلى التوثيق في 2026-12-29، وكلها مبنية في الخادم: 3 لمتطلبات مستندات المكتب، و2 لمراجعة تعديل صفحة المكتب، و2 لقنوات الدعم، و4 للأسئلة الشائعة، و6 للشروط والخصوصية. المرجع التفصيلي هو `DASHBOARD_API.md` §11.9 و§11.10 و§18.5 و§25.9 و§25.10.

## البوابات المغلقة وكيف تُفتح

| البوابة في `.env` | ما تفتحه في اللوحة | متى تُفتح |
| --- | --- | --- |
| `INSIDE_FEATURE_SOCIAL_PUBLICATION=true` | طابور طلبات النشر على السوشال ميديا (جدولة، ثم نشر برابط المنشور) | عند بدء المرحلة D2 |
| `INSIDE_FEATURE_INVESTMENTS=true` | المشاريع، الفرص، مراجعتها، النشر باسم INSIDE، تسجيلات الاهتمام وتصديرها، نص التنبيه، توثيق قدرات المطوّر وشركة الاستثمار (35 مساراً) | عند بدء المرحلة D3 |
| `INSIDE_FEATURE_SUBSCRIPTION_CHANGES=true` | إلغاء تخفيض باقة جدوله مكتب، وإظهار التخفيض المجدول في كائن الاشتراك | مع الدفع في D2 |
| `INSIDE_FEATURE_PAYMENTS=true` | الدفعات وتفاصيلها، المطابقة مع البوابة، إعادة تطبيق الشراء، التصدير، حركات الحسابات، أسعار التمييز والظهور المروّج، والتحويل اليدوي (14 مساراً)؛ وفي التطبيق: شراء الباقة وتمييز العقار | عند بدء D2، وبعد كتابة مشغّل بوابة الدفع |
| `INSIDE_FEATURE_PAID_PROMOTIONS=true` | شراء الظهور المروّج من التطبيق (3 مسارات في التطبيق، ولا مسار جديد في اللوحة). يحتاج بوابة الدفع مفتوحة أيضاً | عند بدء D3 |

إعداد تشغيلي ليس بوابة مرحلة: `INSIDE_BROKERAGE_AUTO_ASSIGN_INQUIRIES=true` يسند كل استفسار جديد تلقائياً لموظف المتابعة الأقل حملاً (الافتراضي `false`: الإسناد يدوي).

بعد تغيير أي بوابة على الخادم: `php artisan config:cache`. أقسام البوابات المغلقة تختفي تلقائياً من قائمة اللوحة (`GET /admin/dashboard/capabilities`) حتى للمدير.

## ما ينتظر جهات خارجية

الكود في الخادم كامل لهذه البنود ومختبر، لكنها لا تعمل فعلياً قبل وصول بيانات من خارج الفريق:

| البند | المرحلة | حالة الكود | المطلوب للتشغيل |
| --- | --- | --- | --- |
| الدفع الإلكتروني والإيصالات (FR-PAY-01..04، FR-ADM-13) والظهور المروّج المدفوع (FR-OFC-09) | D2 / D3 | مبني ومختبر بمشغّل بوابة تجريبي. كل طريقة دفع تستخدم المشغّل `unavailable`، فيُرفض الدفع بـ 503 دون تسجيل شيء | وثيقة API رسمية وحساب sandbox من شام كاش أو Paymera لكتابة المشغّل، واعتماد قواعد التسعير والتقريب (GAP-011، GAP-012) |
| إرسال رمز الدخول بالرسائل النصية | D1 | جاهز (`SMS_DRIVER=http`) | وثيقة API الموقّعة من سيرياتيل أو MTN سوريا واسم المرسِل |
| الإشعارات الفورية (Push) | D1 | مشغّل Firebase (FCM) جاهز (`PUSH_DRIVER=fcm`). الإشعار يُحفظ في صندوق الإشعارات في كل الأحوال | ملف اعتماد حساب خدمة Firebase (`FCM_PROJECT_ID`، `FCM_CREDENTIALS`) |

## ملاحظات بناء الشاشات: أُصلحت في الخادم

ظهرت هذه البنود أثناء بناء شاشات اللوحة في 2026-12-29، وأُصلحت كلها في الخادم في اليوم نفسه. `DASHBOARD_API.md` يصف السلوك الجديد. مجموعة `INSIDE.Dashboard.remaining.postman_collection.json` (المجلد 01) تفحص كل بند على أي خادم، فتبيّن هل وصله الإصلاح.

| # | الوحدة | كان | صار | ما بقي على اللوحة |
| --- | --- | --- | --- | --- |
| 1 | الكتالوج | `display_order` مع الخاصية يعيد 500 | 422 على `display_order` (§12.2) | لا شيء: اللوحة لا ترسله |
| 2 | الكتالوج | المنطقة تقبل أن تكون أمّاً لنفسها أو لأمّها | 422 على `parent_id`، والمحافظة بلا أب (§12.2) | لا شيء: الاختيار يخفي هذه القيم أصلاً |
| 3 | الكتالوج | لا مسار للموظفين يقرأ ربط الخصائص | `GET /admin/catalog/property-types/{id}/attributes` يشمل المعطّل (§12.4) | استخدام المسار الجديد بدل المسار العام |
| 4 | الإعدادات | سعر الصرف الصحيح `13000` يُرفض | يُقبل (§18.4) | لا شيء: `"13000.0"` ما زال مقبولاً |
| 5 | الباقات | الخصم يقبل نسخة مسودة أو منسحبة | المنشورة فقط، وغيرها 422 (§15.2) | لا شيء: الاختيار يعرض المنشورة فقط |
| 6 | الباقات والترويج | القوائم تعيد `organization_id` فقط | `organization { id, commercial_name }`، والترويج أيضاً `listing` (§14.1، §15.1، §16.1) | عرض اسم المكتب بدل الرقم المختصر |
| 7 | الحملات | الجمهور يقبل قيماً معطّلة | النشطة فقط، وغيرها 422 (§26.3) | لا شيء: الاختيار يعرض النشطة فقط |
| 8 | الحملات | لا حذف لمسودة حملة | `DELETE /admin/campaigns/{id}` للمسودة أو الملغاة قبل الإرسال (§26.7.1) | زر حذف للمسودة والملغاة |

يبقى قرار واحد: **فكّ ربط خاصية بنوع عقار** غير متاح، لأن العقارات القائمة تحفظ قيمها لكل خاصية. التفاصيل والاقتراح في `docs/ADMIN_REMAINING.md` §1.2.

## قيود معروفة على واجهات اللوحة

القائمة المحدّثة للقيود الصغيرة (أشكال الترقيم، صلاحيات غير منفصلة، الملفات المحمية، المبالغ كنصوص…) في **ملحق ج** من `docs/DASHBOARD_API.md`. أبرز ما لم يُنفّذ عمداً في المنطق نفسه:

- لا إسناد تلقائي لطلبات العقار. الإسناد يدوي من صاحب `requests.assign`، وقبول طلب غير مسند يسنده لمن قبله.
- أسعار الظهور المروّج وسعة كل موضع لا قيمة افتراضية لها: لا يمكن شراء الظهور حتى يحددها المدير.

## قرارات اعتُمدت في 2026-12-21

- **صندوق الطلبات:** موظف المتابعة (من يملك `requests.accept` أو `requests.reject` أو `requests.merge`) يرى الطلبات الجديدة غير المسندة إلى جانب طلباته، ويقبلها أو يرفضها. قبول طلب غير مسند يسنده تلقائياً لمن قبله. إرسال العروض والإغلاق وكشف رقم الباحث تبقى للموظف المسند إليه (أو لصاحب `requests.view_all`).
- **تقرير الوساطة الشهري:** تصديره يتطلب صلاحية منفصلة `brokerage_reports.export` يملكها المدير فقط. تُنشأ على الخادم بتشغيل `php artisan db:seed --force`.
- **موعد طلب الخدمة:** يمكن تغيير الموعد بعد الجدولة عبر `POST /admin/service-requests/{serviceRequest}/reschedule` بموعد مستقبلي وسبب؛ يُسجَّل في سجل الحالات ويُشعَر العميل.
- **شكل ثابت للبيانات:** الكتالوج وأسعار الصرف وقرار توثيق المكتب تُعاد الآن بقائمة حقول ثابتة موثقة، لا كسجل قاعدة البيانات الخام.

## قرارات اعتُمدت في 2026-12-22

- **سجل العمولة:**
  - التحصيل يمكن أن يكون على دفعات: الحقل `amount` اختياري في `.../commission/collect`، ومن دونه يُحصَّل كامل المتبقي. حالة العمولة: `due` ثم `partially_collected` ثم `collected`.
  - تصحيح المبلغ عبر `POST /admin/inquiries/{inquiry}/commission/adjust` بسبب، ولا ينزل المبلغ عن المحصَّل.
  - عكس دفعة عبر `POST /admin/inquiries/{inquiry}/commission/collections/{collection}/reverse` بسبب.
  - الصلاحية الجديدة `commissions.adjust` للمدير فقط، وتُنشأ بتشغيل `php artisan db:seed --force`.
  - التقرير الشهري والمؤشرات تحسب المحصَّل من الدفعات غير المعكوسة بتاريخ تحصيلها.
- **إسناد الاستفسارات التلقائي:** اختياري ومغلق افتراضياً. حين يُفعَّل يذهب كل استفسار جديد إلى موظف نشط يتابع الاستفسارات ولا يوزّعها (يملك `inquiries.view` و `inquiries.update` ولا يملك `inquiries.assign`)، ويُختار الأقل استفسارات مفتوحة. يظهر في السجل بفاعل `system`، ويُشعَر الموظف.
- **الظهور المروّج المدفوع (FR-OFC-09):**
  - المكتب الذي لديه باقة سارية يشتري ظهوراً لصفحته أو لأحد عقاراته المنشورة، في الرئيسية أو أعلى البحث.
  - المدير يحدد الأسعار لكل موضع ونوع هدف ومدة، وسعة كل موضع، عبر `PUT /admin/payments/settings` بالحقلين `promotion_options` و `promotion_capacity`.
  - إن امتلأ الموضع يقترح الخادم أقرب تاريخ متاح.
  - الظهور يبدأ بعد تأكيد البوابة فقط، ويظهر في `GET /admin/promotions` بمصدر `paid` ورقم الدفعة.
  - شاشة الإدارة تستخدم المسارات الحالية: `GET /admin/promotions` يقبل الآن الفلاتر `source` (`manual` أو `paid`) و `target_type` (`organization` أو `listing`) و `payment_id`، والإلغاء عبر `POST /admin/promotions/{promotion}/cancel`.
  - العقار المروّج يتصدر نتائج البحث ويحمل `is_promoted: true`، والعقارات المروّجة في الرئيسية تأتي في القسم `promoted`.
- **مؤشرات D2/D3 في `GET /admin/metrics`:** تظهر فقط حين تُفتح بوابتها، فيبقى تقرير D1 بنفس المفاتيح.
  - مع بوابة الدفع: `payments_succeeded` (عدد الدفعات المؤكدة في الفترة)، و `payments_collected` (المبلغ المحصّل فعلاً لكل عملة بوابة)، و `payments_by_purpose` (العدد لكل غرض).
  - مع بوابة الاستثمار: `investment_projects_published` و `investment_opportunities_published` و `investment_interests`.
- **أسعار الصرف:** إدخال سعر ثانٍ لنفس الزوج ونفس وقت السريان يعيد الآن خطأ تحقق 422 على `effective_at` بدل 500.
- **إعادة تشغيل الـ seeder لا تلغي قرارات المدير:** الدور المدمج الذي عدّل المدير صلاحياته من اللوحة يحتفظ بها. يضاف إليه فقط ما استجد في النسخة. الدور غير المعدّل يتبع الافتراضي. كل تغيير يُسجَّل بالحدث `role.permissions_seeded`. عند كل رفع يكفي `php artisan db:seed --class="Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder" --force` (انظر `DEPLOYMENT.md` §6).
- **فلاتر قوائم بلا مسارات جديدة:**
  - `GET /admin/catalog/{resource}` يقبل `search` و `is_active`، وفلتر الأب لكل مورد: `parent_id` و `kind` للمناطق، و `region_id` للأحياء، و `attribute_definition_id` لخيارات الخصائص.
  - `GET /admin/brokerage-terms` يقبل `status`.
- **متطلبات مستندات القدرات (D3):** القائمة تُقرأ بـ `organizations.capabilities.review` أو `organizations.manage`، فمن يعدّلها يراها.

## قرارات اعتُمدت في 2026-12-28

- **قفل عناصر المراجعة (FR-ADM-01 م.ق-4):** البلاغات ومرشّحو التكرار وطلبات توثيق المكاتب تُحجز الآن مثل مهام مراجعة الإعلانات.
  - المسارات: `POST .../claim` و `POST .../release` تحت `/admin/reviews/reports/{report}` و `/admin/reviews/duplicates/{candidate}` و `/admin/organizations/verifications/{verification}`.
  - مدة الحجز 15 دقيقة، وإعادة الحجز تمددها.
  - الحجز اختياري ولا يحتاج `claim_token`: العنصر غير المحجوز يُحسم مباشرة كما كان، أما المحجوز لمراجع آخر فيُرفض حسمه بـ 409 `REVIEW_TASK_LOCKED`.
  - حجز بلاغ واحد يحجز كل البلاغات المفتوحة على نفس الإعلان، لأن معالجتها تتم معاً.
  - القوائم والردود تحمل `claimed_by` و `claim_expires_at` و `read_only`.
- **قياس زمن المراجعة (FR-ADM-01 م.ق-3):**
  - كل عنصر في الطوابير الثلاثة يحمل `review_seconds` من الإرسال حتى القرار.
  - المؤشر الجديد `average_office_review_seconds` في `GET /admin/metrics`.
  - صاحب المكتب لا يرى حالة الحجز ولا زمن المراجعة.
- **الترويج اليدوي لعقار (FR-ADM-07، UC-43 أ1):** `POST /admin/promotions` يقبل `target_type: listing` لأي عقار منشور ظاهر للعامة. سعة المواضع المدفوعة لا تحدّه، ويتصدّر العقار البحث بعلامة `is_promoted`.
- **الصفقة تؤرشف العقار (UC-39):** تسجيل الصفقة يؤرشف الإعلان المنشور بسبب `rented` للإيجار أو `sold` لغيره.
- **تاريخ سريان شروط الوساطة (UC-47):** الحقل `effective_on` اختياري في المسودة، ويأخذ يوم النشر إن لم يُحدد.
- **سجل التدقيق قبل/بعد (FR-ADM-12):** قرارات التوثيق والمراجعة والبلاغات والتكرار، ونشر الباقات وتعديلها، وإلغاء الترويج والخصم، وإنشاء الكتالوج وربط الخصائص، وشروط الوساطة، كلها تحفظ القيم قبل التغيير وبعده.
- **تصحيحات عقد:**
  - `decision.decided_at` في التوثيق بصيغة ISO-8601.
  - `scheduled_at` في طلبات الخدمة يجب أن يكون في المستقبل.
  - الباقات والخصومات بالدولار فقط (BR-31).
- **مهام التواصل مع المالكين:** الإغلاق يقبل `outcome` (`available`، `sold`، `rented`، `no_answer`) ويطبّق جواب الإتاحة نيابة عن المالك.
- **سبب رفض طلب عقار جديد:** `unrealistic_budget` (الميزانية أقل بكثير من أسعار المنطقة).
- **ترحيل قاعدة بيانات جديد:** `php artisan migrate --force` يضيف أعمدة الحجز للبلاغات ومرشّحي التكرار، و `effective_on` لشروط الوساطة.

## التحقق السريع

1. تسجيل الدخول: `POST /admin/auth/login` بالحقلين `login` و `password`، ثم خطوة MFA (`mfa/enroll` و `mfa/confirm` أول مرة، أو `mfa/verify`). التفاصيل في §6.
2. `GET /admin/dashboard/capabilities` يعيد الأقسام والأزرار المسموحة لهذا الموظف؛ المدير يرى كل أقسام D1.
3. كل مسار في الملحق أدناه يعيد الغلاف الموحّد `{ success, data, meta }` أو `{ success: false, error }`.

---

## ملحق: كل المسارات حسب القسم

الصلاحية المذكورة هي صلاحية المسار نفسه. بعض الإجراءات تتحقق داخلياً من صلاحية إضافية أو من الإسناد (مثل قرار المراجعة: `listings.approve` للقبول و `listings.reject` للرفض). عمود «البوابة» يشير إلى مسار مغلق افتراضياً.

### المصادقة والجلسة — 8 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `POST` | `/admin/auth/login` | auth.login | عام (رمز تحدي MFA أو بلا مصادقة) | — |
| `POST` | `/admin/auth/logout` | auth.logout | موظف مصادَق | — |
| `GET` | `/admin/auth/me` | auth.me | موظف مصادَق | — |
| `POST` | `/admin/auth/invitations/accept` | auth.invitations.accept | عام (رمز الدعوة المرسل بالبريد) | — |
| `POST` | `/admin/auth/mfa/confirm` | auth.mfa.confirm | عام (رمز تحدي MFA أو بلا مصادقة) | — |
| `POST` | `/admin/auth/mfa/enroll` | auth.mfa.enroll | عام (رمز تحدي MFA أو بلا مصادقة) | — |
| `POST` | `/admin/auth/mfa/verify` | auth.mfa.verify | عام (رمز تحدي MFA أو بلا مصادقة) | — |
| `POST` | `/admin/auth/password/change` | auth.password.change | موظف مصادَق | — |

### المؤشرات والرئيسية — 4 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/dashboard/capabilities` | dashboard.capabilities | موظف مصادَق | — |
| `GET` | `/admin/dashboard/overview` | dashboard.overview | موظف مصادَق | — |
| `GET` | `/admin/metrics` | metrics.show | `analytics.view` | — |
| `GET` | `/admin/metrics/export` | metrics.export | `analytics.export` | — |

### المراجعة والعقارات — 33 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/listings` | listings.index | `listings.view` | — |
| `POST` | `/admin/listings` | listings.store | `listings.create` | — |
| `GET` | `/admin/listings/contact-tasks` | listings.contact-tasks.index | `listings.follow_up` | — |
| `POST` | `/admin/listings/contact-tasks/{task}/resolve` | listings.contact-tasks.resolve | `listings.follow_up` | — |
| `GET` | `/admin/listings/settings` | listings.settings.show | `listings.view` | — |
| `PUT` | `/admin/listings/settings` | listings.settings.update | `listings.settings.manage` | — |
| `POST` | `/admin/listings/transfer-to-office` | listings.transfer | `listings.manage` | — |
| `GET` | `/admin/listings/{listing}` | listings.show | `listings.view` | — |
| `PATCH` | `/admin/listings/{listing}/draft` | listings.draft.update | `listings.create` | — |
| `POST` | `/admin/listings/{listing}/hide` | listings.hide | `listings.manage` | — |
| `POST` | `/admin/listings/{listing}/images` | listings.images.store | `listings.create` | — |
| `PUT` | `/admin/listings/{listing}/images/order` | listings.images.order | `listings.create` | — |
| `DELETE` | `/admin/listings/{listing}/images/{image}` | listings.images.destroy | `listings.create` | — |
| `GET` | `/admin/listings/{listing}/images/{image}/original` | listings.images.original | `listings.originals.view` | — |
| `POST` | `/admin/listings/{listing}/publish` | listings.publish | `listings.create` | — |
| `POST` | `/admin/listings/{listing}/unhide` | listings.unhide | `listings.manage` | — |
| `GET` | `/admin/reviews` | reviews.index | `listings.review` | — |
| `GET` | `/admin/reviews/duplicates` | reviews.duplicates.index | `listings.review` | — |
| `POST` | `/admin/reviews/duplicates/{candidate}/claim` | reviews.duplicates.claim | `listings.reject` | — |
| `POST` | `/admin/reviews/duplicates/{candidate}/decision` | reviews.duplicates.decision | `listings.reject` | — |
| `POST` | `/admin/reviews/duplicates/{candidate}/release` | reviews.duplicates.release | `listings.reject` | — |
| `GET` | `/admin/reviews/rejection-reasons` | reviews.rejection-reasons.index | `listings.review` | — |
| `POST` | `/admin/reviews/rejection-reasons` | reviews.rejection-reasons.store | `rejection_reasons.manage` | — |
| `PATCH` | `/admin/reviews/rejection-reasons/{reason}` | reviews.rejection-reasons.update | `rejection_reasons.manage` | — |
| `GET` | `/admin/reviews/reports` | reviews.reports.index | `listing_reports.manage` | — |
| `POST` | `/admin/reviews/reports/{report}/claim` | reviews.reports.claim | `listing_reports.manage` | — |
| `POST` | `/admin/reviews/reports/{report}/release` | reviews.reports.release | `listing_reports.manage` | — |
| `POST` | `/admin/reviews/reports/{report}/resolve` | reviews.reports.resolve | `listing_reports.manage` | — |
| `GET` | `/admin/reviews/summary` | reviews.summary | `listings.review` | — |
| `GET` | `/admin/reviews/{task}` | reviews.show | `listings.review` | — |
| `POST` | `/admin/reviews/{task}/claim` | reviews.claim | `listings.review` | — |
| `POST` | `/admin/reviews/{task}/decision` | reviews.decision | `listings.review` | — |
| `POST` | `/admin/reviews/{task}/release` | reviews.release | `listings.review` | — |

### صندوق الطلبات — 13 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/requests` | requests.index | `requests.view أو requests.view_all` | — |
| `GET` | `/admin/requests/settings` | requests.settings.show | `settings.view` | — |
| `PUT` | `/admin/requests/settings` | requests.settings.update | `settings.manage` | — |
| `GET` | `/admin/requests/{propertyRequest}` | requests.show | `requests.view أو requests.view_all` | — |
| `POST` | `/admin/requests/{propertyRequest}/accept` | requests.accept | `requests.accept` | — |
| `POST` | `/admin/requests/{propertyRequest}/assign` | requests.assign | `requests.assign` | — |
| `POST` | `/admin/requests/{propertyRequest}/close` | requests.close | `offers.send` | — |
| `GET` | `/admin/requests/{propertyRequest}/matches` | requests.matches | `requests.view أو requests.view_all` | — |
| `POST` | `/admin/requests/{propertyRequest}/merge` | requests.merge | `requests.merge` | — |
| `POST` | `/admin/requests/{propertyRequest}/notes` | requests.notes.store | `requests.view أو requests.view_all` | — |
| `POST` | `/admin/requests/{propertyRequest}/offers` | requests.offers.store | `offers.send` | — |
| `POST` | `/admin/requests/{propertyRequest}/reject` | requests.reject | `requests.reject` | — |
| `POST` | `/admin/requests/{propertyRequest}/seeker-phone/reveal` | requests.seeker-phone.reveal | `sensitive_data.reveal` | — |

### الاستفسارات والصفقات — 22 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/brokerage-reports/monthly` | brokerage-reports.monthly | `brokerage_reports.view` | — |
| `GET` | `/admin/brokerage-reports/monthly/export` | brokerage-reports.monthly.export | `brokerage_reports.view` + `brokerage_reports.export` | — |
| `GET` | `/admin/brokerage-terms` | brokerage-terms.index | `brokerage_terms.view` | — |
| `POST` | `/admin/brokerage-terms` | brokerage-terms.store | `brokerage_terms.manage` | — |
| `GET` | `/admin/brokerage-terms/consents` | brokerage-terms.consents.index | `brokerage_terms.view` | — |
| `DELETE` | `/admin/brokerage-terms/{version}` | brokerage-terms.destroy | `brokerage_terms.manage` | — |
| `GET` | `/admin/brokerage-terms/{version}` | brokerage-terms.show | `brokerage_terms.view` | — |
| `PATCH` | `/admin/brokerage-terms/{version}` | brokerage-terms.update | `brokerage_terms.manage` | — |
| `GET` | `/admin/brokerage-terms/{version}/consents` | brokerage-terms.consents | `brokerage_terms.view` | — |
| `POST` | `/admin/brokerage-terms/{version}/publish` | brokerage-terms.publish | `brokerage_terms.publish` | — |
| `GET` | `/admin/inquiries` | inquiries.index | `inquiries.view أو inquiries.view_all أو inquiries.assign` | — |
| `GET` | `/admin/inquiries/{inquiry}` | inquiries.show | `inquiries.view أو inquiries.view_all أو inquiries.assign` | — |
| `POST` | `/admin/inquiries/{inquiry}/assign` | inquiries.assign | `inquiries.assign` | — |
| `POST` | `/admin/inquiries/{inquiry}/commission` | inquiries.commission.store | `commissions.record` | — |
| `POST` | `/admin/inquiries/{inquiry}/commission/adjust` | inquiries.commission.adjust | `commissions.adjust` | — |
| `POST` | `/admin/inquiries/{inquiry}/commission/collect` | inquiries.commission.collect | `commissions.collect` | — |
| `POST` | `/admin/inquiries/{inquiry}/commission/collections/{collection}/reverse` | inquiries.commission.collections.reverse | `commissions.adjust` | — |
| `POST` | `/admin/inquiries/{inquiry}/deal` | inquiries.deal.store | `deals.create` | — |
| `POST` | `/admin/inquiries/{inquiry}/notes` | inquiries.notes.store | `inquiries.update` | — |
| `POST` | `/admin/inquiries/{inquiry}/owner/reveal` | inquiries.owner.reveal | `sensitive_data.reveal` | — |
| `POST` | `/admin/inquiries/{inquiry}/seeker/reveal` | inquiries.seeker.reveal | `sensitive_data.reveal` | — |
| `POST` | `/admin/inquiries/{inquiry}/stage` | inquiries.stage | `inquiries.update` | — |

### الخدمات المضافة — 12 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/service-requests` | service-requests.index | `service_requests.view أو service_requests.view_all` | — |
| `GET` | `/admin/service-requests/{serviceRequest}` | service-requests.show | `service_requests.view أو service_requests.view_all` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/assign` | service-requests.assign | `service_requests.assign` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/claim` | service-requests.claim | `service_requests.view أو service_requests.view_all` + `service_requests.update` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/notes` | service-requests.notes.store | `service_requests.view أو service_requests.view_all` + `service_requests.update` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/reschedule` | service-requests.reschedule | `service_requests.view أو service_requests.view_all` + `service_requests.update` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/requester-phone/reveal` | service-requests.requester-phone.reveal | `service_requests.view أو service_requests.view_all` + `sensitive_data.reveal` | — |
| `POST` | `/admin/service-requests/{serviceRequest}/status` | service-requests.status | `service_requests.view أو service_requests.view_all` + `service_requests.update` | — |
| `GET` | `/admin/service-types` | service-types.index | `service_catalog.manage أو service_requests.view أو service_requests.view_all` | — |
| `POST` | `/admin/service-types` | service-types.store | `service_catalog.manage` | — |
| `DELETE` | `/admin/service-types/{serviceType}` | service-types.destroy | `service_catalog.manage` | — |
| `PATCH` | `/admin/service-types/{serviceType}` | service-types.update | `service_catalog.manage` | — |

### المكاتب والباقات — 38 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/discounts` | discounts.index | `discounts.view` | — |
| `POST` | `/admin/discounts` | discounts.store | `discounts.create` | — |
| `GET` | `/admin/discounts/{discount}` | discounts.show | `discounts.view` | — |
| `POST` | `/admin/discounts/{discount}/revoke` | discounts.revoke | `discounts.create` | — |
| `GET` | `/admin/organizations` | organizations.index | `organizations.view` | — |
| `GET` | `/admin/organizations/capability-documents/{capabilityDocument}` | organizations.capability-documents.show | `organizations.capabilities.review` | `investments` ⚠️ |
| `GET` | `/admin/organizations/capability-requests` | organizations.capability-requests.index | `organizations.capabilities.review` | `investments` ⚠️ |
| `GET` | `/admin/organizations/capability-requests/{capabilityRequest}` | organizations.capability-requests.show | `organizations.capabilities.review` | `investments` ⚠️ |
| `POST` | `/admin/organizations/capability-requests/{capabilityRequest}/decision` | organizations.capability-requests.decision | `organizations.capabilities.review` | `investments` ⚠️ |
| `GET` | `/admin/organizations/document-requirements` | organizations.document-requirements.index | `organizations.capabilities.review` | `investments` ⚠️ |
| `POST` | `/admin/organizations/document-requirements` | organizations.document-requirements.store | `organizations.manage` | `investments` ⚠️ |
| `PATCH` | `/admin/organizations/document-requirements/{requirement}` | organizations.document-requirements.update | `organizations.manage` | `investments` ⚠️ |
| `GET` | `/admin/organizations/documents/{document}` | organizations.documents.show | `organizations.documents.view` | — |
| `GET` | `/admin/organizations/verifications` | organizations.verifications.index | `organizations.review` | — |
| `GET` | `/admin/organizations/verifications/{verification}` | organizations.verifications.show | `organizations.review` | — |
| `POST` | `/admin/organizations/verifications/{verification}/claim` | organizations.verifications.claim | `organizations.review` | — |
| `POST` | `/admin/organizations/verifications/{verification}/decision` | organizations.verifications.decision | `organizations.review` | — |
| `POST` | `/admin/organizations/verifications/{verification}/release` | organizations.verifications.release | `organizations.review` | — |
| `GET` | `/admin/organizations/{organization}` | organizations.show | `organizations.view` | — |
| `GET` | `/admin/organizations/{organization}/cover` | organizations.cover | `organizations.view أو organizations.review` | — |
| `GET` | `/admin/organizations/{organization}/logo` | organizations.logo | `organizations.view أو organizations.review` | — |
| `POST` | `/admin/organizations/{organization}/reactivate` | organizations.reactivate | `organizations.manage` | — |
| `POST` | `/admin/organizations/{organization}/suspend` | organizations.suspend | `organizations.manage` | — |
| `GET` | `/admin/packages` | packages.index | `packages.view` | — |
| `POST` | `/admin/packages` | packages.store | `packages.manage` | — |
| `PATCH` | `/admin/packages/versions/{version}` | packages.versions.update | `packages.manage` | — |
| `POST` | `/admin/packages/versions/{version}/publish` | packages.versions.publish | `packages.manage` | — |
| `GET` | `/admin/packages/{package}` | packages.show | `packages.view` | — |
| `PATCH` | `/admin/packages/{package}` | packages.update | `packages.manage` | — |
| `POST` | `/admin/packages/{package}/versions` | packages.versions.store | `packages.manage` | — |
| `GET` | `/admin/promotions` | promotions.index | `promotions.view` | — |
| `POST` | `/admin/promotions` | promotions.store | `promotions.activate_manually` | — |
| `GET` | `/admin/promotions/{promotion}` | promotions.show | `promotions.view` | — |
| `POST` | `/admin/promotions/{promotion}/cancel` | promotions.cancel | `promotions.activate_manually` | — |
| `GET` | `/admin/subscriptions` | subscriptions.index | `subscriptions.view` | — |
| `POST` | `/admin/subscriptions/manual-activation` | subscriptions.manual-activation | `subscriptions.activate_manually` | — |
| `GET` | `/admin/subscriptions/{subscription}` | subscriptions.show | `subscriptions.view` | — |
| `DELETE` | `/admin/subscriptions/{subscription}/scheduled-change` | subscriptions.scheduled-change.destroy | `subscriptions.activate_manually` | `subscription_changes` ⚠️ |

### المالية (D2) — 17 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/account-transactions` | account-transactions.index | `payments.view` | `payments` ⚠️ |
| `GET` | `/admin/payments` | payments.index | `payments.view` | `payments` ⚠️ |
| `GET` | `/admin/payments/export` | payments.export | `payments.export` | `payments` ⚠️ |
| `GET` | `/admin/payments/methods/{method}/qr` | payments.methods.qr.show | `payments.view` | `payments` ⚠️ |
| `POST` | `/admin/payments/methods/{method}/qr` | payments.methods.qr.store | `payments.manage` | `payments` ⚠️ |
| `DELETE` | `/admin/payments/methods/{method}/qr` | payments.methods.qr.destroy | `payments.manage` | `payments` ⚠️ |
| `GET` | `/admin/payments/settings` | payments.settings.show | `payments.view` | `payments` ⚠️ |
| `PUT` | `/admin/payments/settings` | payments.settings.update | `payments.manage` | `payments` ⚠️ |
| `GET` | `/admin/payments/{payment}` | payments.show | `payments.view` | `payments` ⚠️ |
| `POST` | `/admin/payments/{payment}/approve` | payments.approve | `payments.reconcile` | `payments` ⚠️ |
| `POST` | `/admin/payments/{payment}/fulfil` | payments.fulfil | `payments.reconcile` | `payments` ⚠️ |
| `GET` | `/admin/payments/{payment}/proof` | payments.proof | `payments.view` | `payments` ⚠️ |
| `POST` | `/admin/payments/{payment}/reconcile` | payments.reconcile | `payments.reconcile` | `payments` ⚠️ |
| `POST` | `/admin/payments/{payment}/reject` | payments.reject | `payments.reconcile` | `payments` ⚠️ |
| `GET` | `/admin/social-publications` | social-publications.index | `social_publications.manage` | `social_publication` ⚠️ |
| `POST` | `/admin/social-publications/{publication}/publish` | social-publications.publish | `social_publications.manage` | `social_publication` ⚠️ |
| `POST` | `/admin/social-publications/{publication}/schedule` | social-publications.schedule | `social_publications.manage` | `social_publication` ⚠️ |

### الاستثمار (D3) — 28 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/investments/disclaimers` | investments.disclaimers.index | `investment_disclaimer.manage` | `investments` ⚠️ |
| `POST` | `/admin/investments/disclaimers` | investments.disclaimers.store | `investment_disclaimer.manage` | `investments` ⚠️ |
| `GET` | `/admin/investments/interests` | investments.interests.index | `investment_interests.export` | `investments` ⚠️ |
| `GET` | `/admin/investments/interests/export` | investments.interests.export | `investment_interests.export` | `investments` ⚠️ |
| `POST` | `/admin/investments/interests/{interest}/reveal-phone` | investments.interests.reveal-phone | `investment_interests.export` + `sensitive_data.reveal` | `investments` ⚠️ |
| `GET` | `/admin/investments/opportunities` | investments.opportunities.index | `investments.view` | `investments` ⚠️ |
| `POST` | `/admin/investments/opportunities` | investments.opportunities.store | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/opportunities/{opportunity}` | investments.opportunities.show | `investments.view` | `investments` ⚠️ |
| `PATCH` | `/admin/investments/opportunities/{opportunity}` | investments.opportunities.update | `investments.publish_inside` | `investments` ⚠️ |
| `POST` | `/admin/investments/opportunities/{opportunity}/files` | investments.opportunities.files.store | `investments.publish_inside` | `investments` ⚠️ |
| `DELETE` | `/admin/investments/opportunities/{opportunity}/files/{file}` | investments.opportunities.files.destroy | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/opportunities/{opportunity}/files/{file}` | investments.opportunities.files.show | `investments.view` | `investments` ⚠️ |
| `POST` | `/admin/investments/opportunities/{opportunity}/publish` | investments.opportunities.publish | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/projects` | investments.projects.index | `investments.view` | `investments` ⚠️ |
| `POST` | `/admin/investments/projects` | investments.projects.store | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/projects/{project}` | investments.projects.show | `investments.view` | `investments` ⚠️ |
| `PATCH` | `/admin/investments/projects/{project}` | investments.projects.update | `investments.publish_inside` | `investments` ⚠️ |
| `POST` | `/admin/investments/projects/{project}/media` | investments.projects.media.store | `investments.publish_inside` | `investments` ⚠️ |
| `DELETE` | `/admin/investments/projects/{project}/media/{media}` | investments.projects.media.destroy | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/projects/{project}/media/{media}` | investments.projects.media.show | `investments.view` | `investments` ⚠️ |
| `POST` | `/admin/investments/projects/{project}/progress-updates` | investments.projects.progress-updates.store | `investments.publish_inside` | `investments` ⚠️ |
| `POST` | `/admin/investments/projects/{project}/publish` | investments.projects.publish | `investments.publish_inside` | `investments` ⚠️ |
| `PATCH` | `/admin/investments/projects/{project}/units/{unit}` | investments.projects.units.update | `investments.publish_inside` | `investments` ⚠️ |
| `GET` | `/admin/investments/reviews` | investments.reviews.index | `investments.review` | `investments` ⚠️ |
| `GET` | `/admin/investments/reviews/{task}` | investments.reviews.show | `investments.review` | `investments` ⚠️ |
| `POST` | `/admin/investments/reviews/{task}/claim` | investments.reviews.claim | `investments.review` | `investments` ⚠️ |
| `POST` | `/admin/investments/reviews/{task}/decision` | investments.reviews.decision | `investments.review` | `investments` ⚠️ |
| `POST` | `/admin/investments/reviews/{task}/release` | investments.reviews.release | `investments.review` | `investments` ⚠️ |

### المحتوى والتواصل — 24 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/app-screens` | app-screens.index | `content.view` | — |
| `GET` | `/admin/app-screens/{screen}` | app-screens.show | `content.view` | — |
| `PATCH` | `/admin/app-screens/{screen}` | app-screens.update | `content.manage` | — |
| `GET` | `/admin/app-screens/{screen}/image` | app-screens.image | `content.view` | — |
| `POST` | `/admin/app-screens/{screen}/image` | app-screens.image.replace | `content.manage` | — |
| `GET` | `/admin/banners` | banners.index | `content.view` | — |
| `POST` | `/admin/banners` | banners.store | `content.manage` | — |
| `DELETE` | `/admin/banners/{banner}` | banners.destroy | `content.manage` | — |
| `GET` | `/admin/banners/{banner}` | banners.show | `content.view` | — |
| `PATCH` | `/admin/banners/{banner}` | banners.update | `content.manage` | — |
| `GET` | `/admin/banners/{banner}/image` | banners.image | `content.view` | — |
| `POST` | `/admin/banners/{banner}/image` | banners.image.replace | `content.manage` | — |
| `GET` | `/admin/campaigns` | campaigns.index | `campaigns.view` | — |
| `POST` | `/admin/campaigns` | campaigns.store | `campaigns.manage` | — |
| `POST` | `/admin/campaigns/preview` | campaigns.preview | `campaigns.manage` | — |
| `GET` | `/admin/campaigns/{campaign}` | campaigns.show | `campaigns.view` | — |
| `PATCH` | `/admin/campaigns/{campaign}` | campaigns.update | `campaigns.manage` | — |
| `DELETE` | `/admin/campaigns/{campaign}` | campaigns.destroy | `campaigns.manage` | — |
| `POST` | `/admin/campaigns/{campaign}/cancel` | campaigns.cancel | `campaigns.manage` | — |
| `POST` | `/admin/campaigns/{campaign}/send` | campaigns.send | `campaigns.send` | — |
| `GET` | `/admin/notifications` | notifications.index | موظف مصادَق | — |
| `GET` | `/admin/notifications/counters` | notifications.counters | موظف مصادَق | — |
| `POST` | `/admin/notifications/read-all` | notifications.read-all | موظف مصادَق | — |
| `POST` | `/admin/notifications/{notification}/read` | notifications.read | موظف مصادَق | — |

### الإعدادات والكتالوج — 9 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/catalog/property-types/{propertyType}/attributes` | catalog.attributes.index | `catalog.view` | — |
| `PUT` | `/admin/catalog/property-types/{propertyType}/attributes` | catalog.attributes.map | `catalog.manage` | — |
| `GET` | `/admin/catalog/{resource}` | catalog.index | `catalog.view` | — |
| `POST` | `/admin/catalog/{resource}` | catalog.store | `catalog.manage` | — |
| `PATCH` | `/admin/catalog/{resource}/{id}` | catalog.update | `catalog.manage` | — |
| `GET` | `/admin/settings/authentication` | settings.authentication.show | `settings.view` | — |
| `PATCH` | `/admin/settings/authentication` | settings.authentication.update | `settings.manage` | — |
| `GET` | `/admin/settings/exchange-rates` | settings.exchange-rates.index | `exchange_rates.view` | — |
| `POST` | `/admin/settings/exchange-rates` | settings.exchange-rates.store | `exchange_rates.manage` | — |

### الفريق والعملاء — 22 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/customers` | customers.index | `customers.view` | — |
| `GET` | `/admin/customers/{customer}` | customers.show | `customers.view` | — |
| `POST` | `/admin/customers/{customer}/phone/reveal` | customers.phone.reveal | `customers.view` + `sensitive_data.reveal` | — |
| `POST` | `/admin/customers/{customer}/reactivate` | customers.reactivate | `customers.reactivate` | — |
| `POST` | `/admin/customers/{customer}/suspend` | customers.suspend | `customers.suspend` | — |
| `GET` | `/admin/permissions` | permissions.index | موظف مصادَق | — |
| `GET` | `/admin/roles` | roles.index | موظف مصادَق | — |
| `POST` | `/admin/roles` | roles.store | موظف مصادَق | — |
| `DELETE` | `/admin/roles/{role}` | roles.destroy | موظف مصادَق | — |
| `GET` | `/admin/roles/{role}` | roles.show | موظف مصادَق | — |
| `PATCH` | `/admin/roles/{role}` | roles.update | موظف مصادَق | — |
| `PUT` | `/admin/roles/{role}/permissions` | roles.permissions.assign | موظف مصادَق | — |
| `GET` | `/admin/staff` | staff.index | موظف مصادَق | — |
| `POST` | `/admin/staff` | staff.store | موظف مصادَق | — |
| `GET` | `/admin/staff/{staff}` | staff.show | موظف مصادَق | — |
| `PATCH` | `/admin/staff/{staff}` | staff.update | موظف مصادَق | — |
| `POST` | `/admin/staff/{staff}/invitation/resend` | staff.invitation.resend | موظف مصادَق | — |
| `POST` | `/admin/staff/{staff}/mfa/reset` | staff.mfa.reset | موظف مصادَق | — |
| `POST` | `/admin/staff/{staff}/reactivate` | staff.reactivate | موظف مصادَق | — |
| `PUT` | `/admin/staff/{staff}/roles` | staff.roles.assign | موظف مصادَق | — |
| `POST` | `/admin/staff/{staff}/sessions/revoke` | staff.sessions.revoke | موظف مصادَق | — |
| `POST` | `/admin/staff/{staff}/suspend` | staff.suspend | موظف مصادَق | — |

### سجل التدقيق — 4 endpoint

| الطريقة | المسار | الاسم | الصلاحية | البوابة |
| --- | --- | --- | --- | --- |
| `GET` | `/admin/audit-logs` | audit-logs.index | `audit.view` | — |
| `GET` | `/admin/audit-logs/export` | audit-logs.export | `audit.view` + `audit.export` | — |
| `GET` | `/admin/sensitive-access-logs` | sensitive-access-logs.index | `audit.view` | — |
| `GET` | `/admin/sensitive-access-logs/export` | sensitive-access-logs.export | `audit.view` + `audit.export` | — |

