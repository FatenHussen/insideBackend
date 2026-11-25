# معمارية INSIDE — Foundation وPhase 01

التطبيق Modular Monolith على Laravel 13، مع REST API بإصدار v1. الهدف الحالي تأسيس حدود قابلة للاختبار قبل تنفيذ الهوية والأعمال. الوثائق المرجعية هي INS-SRS-001 وINS-UCS-002 وINS-ROL-101..107 والمواصفة الهندسية المرفقة؛ اختلافاتها تسجّل في `REQUIREMENTS_GAPS.md`. لا تعني الخطة أو الرسم أو تثبيت المكتبة اكتمال متطلب أعمال.

## ما يوجد الآن

- Laravel المثبت احتُفظ به؛ لم ينشأ تطبيق جديد ولم تنفذ migration مدمرة.
- Nwidart 13.4.0 يكتشف Identity وAccessControl وAudit وSettings بواسطة manifests ومزوّداتها. المولد مخصص لـBackend.
- Composer merge-plugin يجمع autoload الموديولات من manifests الخاصة بها؛ لا catch-all لـModules.
- Foundation يملك `/api/v1/health` وعقد الاستجابة والأخطاء ومعرفات الطلبات وCORS والاختبارات. تفاصيل العقد في `API_CONVENTIONS.md` و`openapi.yaml`.
- Phase 01 يضيف UUID customer/staff identities وOTP وSanctum وعزل Staff sessions وMFA وRBAC وإدارة الموظفين وAudit وTyped Settings.
- الجداول الافتراضية القديمة محفوظة دون تحويل مدمر. الحالة الفعلية لاتصال MariaDB ونتائج الترحيل والاختبارات موثقة في تقرير المرحلة؛ MySQL 8.4 هدف التحقق الإنتاجي، وRedis اختياري محلياً.

## الطبقات والملكية

```mermaid
flowchart LR
  HTTP[Http Controllers / Requests / Resources] --> Application[Application Actions / Queries / DTOs]
  Application --> Domain[Domain Rules / Contracts / Events]
  Infrastructure[Infrastructure Persistence / Integrations] --> Domain
  Provider[Module Provider / Composition Root] --> Application
  Provider --> Infrastructure
```

المجلد `Modules/<Name>/app` هو جذر namespace الموديول؛ لا يوجد جزء `App` إضافي في namespace. تنشأ طبقات Domain/Application/Infrastructure عندما يكون فيها تنفيذ فعلي. لا نفرض Repository على كل model، ولا نفصل كيان Eloquent عن نموذج persistence إلا عند حاجة واضحة. تظل قواعد الأعمال والأفعال الانتقالية صريحة ومملوكة للموديول؛ Controllers تربط HTTP بالتطبيق فقط.

`app/Shared` يحتوي عقود بنية مشتركة قليلة مثل استجابة API ومعرف الطلب والساعة عند الحاجة. منطق الحصص والوساطة والتوثيق والدفع لا ينقل إلى Shared. `app/Providers` هو نقطة تركيب الاعتمادات العابرة للموديولات. الرسم الكامل للحدود في `MODULE_DEPENDENCIES.md`.

## الأمن والواجهات

المساحات المحجوزة هي `/api/v1/public/*` و`mobile/*` و`admin/*` و`office/*`. حجز الاصطلاح لا ينشئ مسارات تجريبية. Office مؤجل إلى D3. لا يرد Health ببيانات هوية أو بيئة أو إصدارات أو إعدادات أو أسرار. Health يقيس liveness للتطبيق؛ اختبار قاعدة البيانات/Redis والجاهزية منفصل ولا يُدّعى اكتماله من استجابة 200.

قبل إضافة أول endpoint إداري: Staff guard مستقل وجلسة وCSRF وإكمال MFA وinactivity timeout وصلاحية دقيقة ونطاق السجل. Mobile Sanctum token لا يصلح للموظفين. فصل User وStaffUser وUUID موضح في ADR وتصميم البيانات؛ الجداول الافتراضية الحالية لا تمثل التصميم النهائي. لا يطبق دور seeker/owner كنوعين متعارضين.

## التشغيل والموثوقية

UTC للتخزين، UUID للمعرفات المستقبلية وفق تصميم متسق، decimal وISO currency للمال، إصدارات immutable للشروط والمراجعات والباقات. Locks التشغيلية تكمل row locks وunique constraints. جدولة وQueue Jobs مستقبلية يجب أن تكون قابلة لإعادة المحاولة دون تكرار، وتسجّل القياسات من أحداث مؤكدة فقط. لا توجد بعد وعود أداء SLA أو اختبارات MySQL/Redis أو استعادة نسخ احتياطية.

## نقطة المراجعة

يتوقف Phase 01 عند مراجعة IAM. تبقى SMS الإنتاجية وتكاملات الحذف العابرة للأعمال غير مكتملة حتى توفر الموديولات والمزود. لا يبدأ Listings أو PropertyRequests أو أي موديول تجاري آخر. راجع نتائج الاختبارات وحدود SQL/Redis والمزود في تقرير المرحلة قبل اعتمادها إنتاجياً.
