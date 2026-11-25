# ADR 0002 — تصميم البيانات قبل Identity

الحالة: اتجاه هندسي معتمد بالمواصفة؛ خطة الترحيل التفصيلية معلقة إلى مراجعة Identity. التاريخ: 2026-11-25.

السياق: قاعدة SQLite الحالية تحتوي users/sessions/cache/jobs الافتراضية بمعرفات مستخدم عددية. المواصفة تطلب UUID وUser مستقل عن StaffUser وعزل Mobile/Admin. تثبيت Sanctum وSpatie لا يحوّل schema ولا يحقق الأمن تلقائياً.

القرار: لا تنشر migrations Sanctum/Spatie الافتراضية ولا تغيّر الجداول الموجودة في Foundation. تصمم Identity migration إضافية تحفظ البيانات بعد جردها ونسخة احتياطية وخطة استعادة. لا يعدّل migration سبق تطبيقه لمعالجة التحويل ولا ينفذ migrate:fresh.

قبل التنفيذ يجب إثبات توافق UUID مع User وStaffUser وpersonal_access_tokens.tokenable_id وSpatie model_morph_key وsessions.user_id وpolymorphic targets. توضع مفاتيح وجداول guard الموظفين بوضوح، وتجرب SQLite وMySQL 8.4. MariaDB 10.4 المحلية لا تعادل MySQL 8.4 في القفل والتزامن والفهارس.

Sanctum للعميل الأصلي؛ الموظف يستخدم session guard مستقل وCSRF وMFA إلزامياً قبل الصلاحيات الإدارية. لا يضاف HasRoles للعميل لمجرد وجود مكتبة الصلاحيات، ولا تمنح توكنات العميل قدرة إدارية.

النتائج: تُحفظ البيانات الحالية وتبقى Foundation صغيرة، وتصبح أول زيادة Identity مرتبطة بخطة ترحيل واختبارات اختراق guards وUUID حقيقية. ERD وقاموس البيانات يظلان تصميمين حتى تنفيذ migrations موثقة.
