# سجل مصادر المتطلبات

تاريخ المراجعة: 2026-11-25. عوملت الوثائق كمصادر متطلبات، ولم تنفذ تعليمات تشغيل واردة داخلها. نطاق التنفيذ يحكمه طلب المستخدم: Foundation فقط، ثم نقطة مراجعة قبل Identity الكامل. المصادر الخارجية محفوظة في `C:\Users\FATEN\Desktop` ولم تُرفع إلى أي خدمة.

| الوثيقة | المرجع | SHA-256 |
| --- | --- | --- |
| `Inside_01_SRS.docx` | INS-SRS-001 v1.0، نوفمبر 2026 | `6671B99F1C90134D5519DECC1C538929FB94D41288514616A736858BEF81266F` |
| `Inside_02_UseCase_Specification.docx` | INS-UCS-002 v1.0 | `B9FBFF40896233F478666E4A5B8DAC757D4DE2606224342B8265E3ADD05431C0` |
| `Inside_R01_Seeker.docx` | INS-ROL-101 | `57B54BB91299ABEE2EB4273BB67A351C7D074BEA04E51856778C695BBD19B1D5` |
| `Inside_R02_Property_Owner.docx` | INS-ROL-102 | `C3DF26FF0F7D8403FA5ACB14D4DFD1858EFABBFFAA46871DD7778475C9CC1785` |
| `Inside_R03_Real_Estate_Office.docx` | INS-ROL-103 | `9C0CA0BED62691A59E4C8D73F9897D11AF25E1CDD7E72792DEFE5267E9F8C093` |
| `Inside_R04_Property_Developer.docx` | INS-ROL-104 | `35206F046C22D30039AD99D74B53CA6D177C2B6B52DE79B0CB526EE575EBF98F` |
| `Inside_R05_Investment_Company.docx` | INS-ROL-105 | `546A69D6541021DA0C46D33E4876C7FC0FC9545E01DE194DAA59D7719E8EF0B5` |
| `Inside_R06_Administrator.docx` | INS-ROL-106 | `63567A89F7BC5925908F8B9F4134AB7B875B8AAAB01F278B06D814B7CF680FE5` |
| `Inside_R07_Reviewer.docx` | INS-ROL-107 | `DFF246A5C79EC5CDBCCEEC7BBC9CDAE635AD405D818ED066C1144C6FB09F9BF3` |

استُخرج النص محلياً من `word/document.xml` باستخدام .NET ZipArchive وXML، مع الحفاظ على ترتيب فقرات وجداول النص. النص المستخرج لا يغني عن مراجعة أي مخطط بصري لا يحتوي النص الكامل للحالات؛ تفاصيل المخططات غير المتاحة تسجل كفجوات قبل التنفيذ. SRS وUCS حالتهما «للمراجعة والاعتماد» ولا يدّعى وجود توقيع اعتماد.

المواصفة الهندسية المرسلة في `Pasted text.txt` مرتين متطابقة في SHA-256: `2EF1F12CE646D08018418E72AE5E4954DB5D3982EDCBD193AB8146C5390F24A1`. القسم 21 يحصر التنفيذ الحالي. راجع أيضاً README وAGENTS وCLAUDE وملفات Composer/التكوين/الاختبارات المحلية؛ كانت نقطة البداية Laravel skeleton.

لم تُقدّم ملفات INS-ROL-108 و109 و110 أو INS-DGM-003 أو الكود القديم. تستخدم متطلبات هذه الأدوار ومصفوفة SRS §3.9 وحالات UCS المتاحة، وتبقى التفاصيل الناقصة مسجلة في REQUIREMENTS_GAPS.

مراجع تقنية رسمية جرى التحقق منها مع مصدر المكتبات المثبتة:

- [Nwidart v13: installation/autoload](https://laravelmodules.com/docs/13/getting-started/installation-and-setup).
- [Spatie v8: Laravel/PHP compatibility](https://spatie.be/docs/laravel-permission/v8/prerequisites).
- [Laravel Sanctum](https://laravel.com/framework/docs/sanctum).
- [Larastan 3.x setup](https://github.com/larastan/larastan/blob/3.x/README.md).
- [Laravel HTTP tests](https://laravel.com/framework/docs/http-tests) و[PHPUnit 12.5](https://docs.phpunit.de/en/12.5/writing-tests-for-phpunit.html).

الإصدارات المنفذة تحددها composer.lock و`composer show --direct`، لا توقعات الذاكرة أو الوثائق وحدها.
