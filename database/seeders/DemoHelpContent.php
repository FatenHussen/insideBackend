<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Starter text for the help screen (1:7327) and the in-app terms and privacy
 * tabs (1:7444), seeded by {@see DemoAccountSeeder} while the dashboard has
 * none. Every entry is edited or replaced from the dashboard; the purge
 * removes only what nobody edited.
 */
final class DemoHelpContent
{
    /** @return list<array{question_ar: string, answer_ar: string, question_en: string, answer_en: string}> */
    public static function faqs(): array
    {
        return [
            [
                'question_ar' => 'كيف أنشر عقاري على Inside؟',
                'answer_ar' => 'من «أضف عقار» اختر النوع والغرض، عبّئ التفاصيل وارفع 3 صور على الأقل، ثم أرسله للمراجعة. يظهر العقار للناس بعد موافقة فريق Inside.',
                'question_en' => 'How do I publish my property on INSIDE?',
                'answer_en' => 'From «Add property» choose the type and purpose, fill in the details, upload at least 3 photos and send it for review. It goes live once the INSIDE team approves it.',
            ],
            [
                'question_ar' => 'قديش بتاخد مراجعة الإعلان؟',
                'answer_ar' => 'عادةً خلال يوم عمل. بيوصلك إشعار عند القبول، أو سبب الرفض لتعدّل الإعلان وتعيد إرساله.',
                'question_en' => 'How long does the review take?',
                'answer_en' => 'Usually within one working day. You get a notification when it is approved, or the reason it was rejected so you can edit and resend it.',
            ],
            [
                'question_ar' => 'كم عقار بقدر انشر كمالك؟',
                'answer_ar' => 'المالك الفردي بينشر لحد 3 عقارات بنفس الوقت. المكاتب العقارية بتنشر حسب حد باقتها.',
                'question_en' => 'How many properties can I publish as an owner?',
                'answer_en' => 'An individual owner can have up to 3 published properties at a time. Real-estate offices publish up to their package limit.',
            ],
            [
                'question_ar' => 'شو هو «طلب عقار»؟',
                'answer_ar' => 'إذا ما لقيت يلي بدك ياه، اكتب طلبك (النوع، المنطقة، الميزانية) وبيوصلك عروض مطابقة من فريق Inside والمكاتب. فيك يكون عندك لحد 3 طلبات مفتوحة.',
                'question_en' => 'What is a property request?',
                'answer_en' => 'If you cannot find what you need, describe it (type, area, budget) and receive matching offers from the INSIDE team and offices. You can have up to 3 open requests.',
            ],
            [
                'question_ar' => 'كيف بتواصل مع صاحب العقار؟',
                'answer_ar' => 'من صفحة العقار: اتصال أو واتساب مع المكتب أو المالك، أو «اطلب وساطة Inside» للعقارات يلي بيتابعها فريقنا.',
                'question_en' => 'How do I contact the publisher?',
                'answer_en' => 'From the property page: call or WhatsApp the office or owner, or request INSIDE brokerage for the properties our team handles.',
            ],
            [
                'question_ar' => 'شو يعني «مكتب موثّق»؟',
                'answer_ar' => 'مكتب قدّم وثائقه وراجعها فريق Inside، وعنده باقة فعّالة. الشارة بتطلع على صفحته وعلى عقاراته.',
                'question_en' => 'What does «verified office» mean?',
                'answer_en' => 'An office whose documents the INSIDE team reviewed and that has an active package. The badge shows on its page and listings.',
            ],
            [
                'question_ar' => 'كيف بدفع اشتراك المكتب؟',
                'answer_ar' => 'من «الباقات» اختر الباقة، حوّل المبلغ عبر شام كاش لرمز QR الظاهر، وارفع صورة الإيصال. بيتفعّل الاشتراك بعد تأكيد الفريق.',
                'question_en' => 'How do I pay for an office subscription?',
                'answer_en' => 'From «Packages» choose a package, transfer the amount with Sham Cash to the QR code shown, and upload the receipt. The subscription starts once the team confirms it.',
            ],
            [
                'question_ar' => 'هل Inside بيستلم مصاري عن البيع أو الإيجار؟',
                'answer_ar' => 'لا. الاتفاق والدفع بين الطرفين مباشرة. Inside بيستلم بس رسوم الاشتراكات والتمييز والترويج.',
                'question_en' => 'Does INSIDE take money for a sale or rent?',
                'answer_en' => 'No. The parties agree and pay each other directly. INSIDE only charges for subscriptions, featuring and promotion.',
            ],
            [
                'question_ar' => 'كيف بحذف حسابي؟',
                'answer_ar' => 'من الإعدادات ← حذف الحساب. عقاراتك بتنخفى فوراً، وبياناتك الشخصية بتنمسح بعد 30 يوم.',
                'question_en' => 'How do I delete my account?',
                'answer_en' => 'From Settings → Delete account. Your properties are hidden at once and your personal data is erased after 30 days.',
            ],
        ];
    }

    /**
     * «شروط الاستخدام» as the approved screen (1:7444) shows it.
     *
     * @return array{title_ar: string, title_en: string, body_ar: string, body_en: string}
     */
    public static function terms(): array
    {
        return [
            'title_ar' => 'شروط الاستخدام',
            'title_en' => 'Terms of Use',
            'body_ar' => implode("\n\n", [
                '1. عن Inside',
                'Inside منصة عقارية سورية بتربط الباحثين عن عقارات مع المالكين والمكاتب والمطوّرين. Inside ما بتملك العقارات المعروضة، وكل إعلان بيمر بمراجعة الفريق قبل نشره.',
                '2. حسابك',
                'بتسجّل برقم هاتفك ورمز تحقق. أنت مسؤول عن صحة بياناتك، وفيك تحذف حسابك بأي وقت من الإعدادات.',
                '3. الإعلانات',
                'لازم تكون المعلومات والصور حقيقية وحديثة. الإعلانات المكررة أو المضللة بتنحذف، وممكن يتوقف الحساب.',
                '4. الدفع',
                'الدفع الإلكتروني بس للاشتراكات والتمييز، وبإيصال لكل دفعة. العمولة والخدمات المضافة بتندفع خارج التطبيق.',
                '5. الاستثمار',
                'الأرقام بالمشاريع والفرص مسؤولية ناشرها، وInside ما بتستلم أموال عبر التطبيق.',
            ]),
            'body_en' => implode("\n\n", [
                '1. About INSIDE',
                'INSIDE is a Syrian real-estate platform that connects people looking for property with owners, offices and developers. INSIDE does not own the listed properties, and the team reviews every listing before it is published.',
                '2. Your account',
                'You sign up with your phone number and a verification code. You are responsible for your details and can delete your account at any time from Settings.',
                '3. Listings',
                'Information and photos must be real and current. Duplicate or misleading listings are removed, and the account may be suspended.',
                '4. Payment',
                'Online payment is only for subscriptions and featuring, with a receipt for every payment. Commission and value-added services are paid outside the app.',
                '5. Investment',
                'Figures in projects and opportunities are their publisher\'s responsibility, and INSIDE receives no money through the app.',
            ]),
        ];
    }

    /**
     * Starter brokerage terms (08-4, 1:9897: «يتولى فريق Inside عرض عقارك…»).
     *
     * @return array{title_ar: string, title_en: string, body_ar: string, body_en: string}
     */
    public static function brokerage(): array
    {
        return [
            'title_ar' => 'شروط الوساطة',
            'title_en' => 'Brokerage terms',
            'body_ar' => implode("\n\n", [
                'يتولى فريق Inside عرض عقارك والتواصل مع المهتمين وتنظيم المعاينات نيابةً عنك، ويبقى القرار النهائي بالبيع أو الإيجار وبالسعر لك.',
                '1. تؤكد أن العقار ملكك أو أنك مفوّض بعرضه، وأن المعلومات والصور صحيحة.',
                '2. تُستحق عمولة الوساطة عند إتمام الصفقة فقط، وبالنسبة التي يتفق عليها فريق Inside معك قبل أول معاينة. تُدفع العمولة خارج التطبيق.',
                '3. يحق لك سحب العقار من الوساطة بأي وقت قبل إتمام الصفقة.',
                '4. تُسجّل موافقتك مع رقم الإصدار ووقت الموافقة.',
            ]),
            'body_en' => implode("\n\n", [
                'The INSIDE team presents your property, talks to interested people and arranges viewings on your behalf; the final decision on the sale or rent and its price stays yours.',
                '1. You confirm the property is yours or that you are authorised to list it, and that its details and photos are accurate.',
                '2. The brokerage commission is due only when a deal is completed, at the rate the INSIDE team agrees with you before the first viewing. It is paid outside the app.',
                '3. You may withdraw the property from brokerage at any time before a deal is completed.',
                '4. Your acceptance is recorded with the version number and the time you accepted.',
            ]),
        ];
    }

    /** @return array{title_ar: string, title_en: string, body_ar: string, body_en: string} */
    public static function privacy(): array
    {
        return [
            'title_ar' => 'سياسة الخصوصية',
            'title_en' => 'Privacy Policy',
            'body_ar' => implode("\n\n", [
                'توضّح هذه السياسة ما نجمعه من بيانات في Inside وكيف نستخدمه.',
                '1. ما نجمعه: رقم الهاتف، والاسم، والبريد الإلكتروني إن أضفته، ومنطقة السكن، وصورتك، والإعلانات والطلبات التي تنشرها، وإيصالات الدفع التي ترفعها.',
                '2. لماذا: لتسجيل دخولك، ونشر إعلاناتك ومراجعتها، وإيصال العروض المطابقة لطلباتك، وإرسال الإشعارات، وتأكيد الدفعات.',
                '3. ما يظهر للآخرين: اسم المكتب أو المالك وأرقام التواصل المعروضة على الإعلان فقط. لا نعرض رقم هاتفك الشخصي إلا إذا اخترته رقماً للتواصل.',
                '4. المشاركة: لا نبيع بياناتك. نشاركها فقط مع مزوّدي الخدمة اللازمين لتشغيل التطبيق (مثل إرسال رسائل التحقق) أو عندما يطلبها القانون.',
                '5. الحذف: عند حذف حسابك تُخفى إعلاناتك فوراً، وتُمسح بياناتك الشخصية بعد 30 يوماً، ويبقى ما يلزم من السجلات المالية دون ما يعرّف بك.',
                '6. التواصل: لأي سؤال عن بياناتك تواصل معنا من شاشة «المساعدة والدعم».',
            ]),
            'body_en' => implode("\n\n", [
                'This policy explains what data INSIDE collects and how it is used.',
                '1. What we collect: your phone number, name, email if you add one, home area, photo, the listings and requests you publish, and the payment receipts you upload.',
                '2. Why: to sign you in, publish and review your listings, deliver offers matching your requests, send notifications and confirm payments.',
                '3. What others see: only the office or owner name and the contact numbers shown on a listing. Your personal phone number is shown only if you choose it as a contact number.',
                '4. Sharing: we do not sell your data. We share it only with the service providers needed to run the app (such as sending verification codes) or when the law requires it.',
                '5. Deletion: when you delete your account your listings are hidden at once, your personal data is erased after 30 days, and the financial records that must stay are kept without anything that identifies you.',
                '6. Contact: for any question about your data, reach us from the «Help and support» screen.',
            ]),
        ];
    }
}
