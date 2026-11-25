# ADR 0001 — حدود الموديولات والتحميل

الحالة: معتمد هندسياً ضمن نطاق Foundation المطلوب. التاريخ: 2026-11-25.

السياق: التطبيق Laravel 13 موجود فعلاً، والمواصفة تطلب Modular Monolith وNwidart ^13.0 وتمنع global domain موازية والمجلدات الفارغة. وثائق SRS تحدد D1/D2/D3 ولا تطلب Microservices.

القرار: Nwidart 13.4.0؛ كل موديول يملك manifest وComposer وnamespace `Modules\<Name>\` إلى `app/`. Composer الجذري يجمعها بواسطة merge-plugin. يفعّل `modules_statuses.json` الموجود فقط. سجل التصميم يصف الموديولات الثمانية عشر دون توليد هياكلها جميعاً. Identity هو دليل تشغيل أولي فقط.

المولد يستخدم stubs backend صغيرة بلا Views/Assets/Vite/CRUD، وبلا مجلدات فارغة. مزوّد Laravel خفيف يسجل مزوّد مسارات فقط؛ يضاف تسجيل بقية القدرات صراحة عند الحاجة. Nwidart يسجل migrations تلقائياً للموديولات المفعلة. API version prefix في RouteServiceProvider، والمسارات نفسها تحدد public/mobile/admin/office والحماية المناسبة.

النتائج: حدود واضحة وautoload قابل للتحقق، مع تكلفة تحديث registry والعقود/الاعتماديات عند إضافة موديول. لا يعني تمكين الموديول اكتمال ميزته. لا يعاد تسجيل مزوّده في bootstrap. يحافظ الاعتماد على Application Contracts والأحداث وقراءات موثقة على DAG بلا دورات.

المصدر: [Nwidart v13 installation and autoloading](https://laravelmodules.com/docs/13/getting-started/installation-and-setup)، وملفات المولد المثبتة داخل `vendor/nwidart/laravel-modules`.
