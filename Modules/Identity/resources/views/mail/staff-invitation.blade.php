<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>INSIDE</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Tahoma,Arial,sans-serif;color:#1f2933;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;">
    <tr>
        <td dir="rtl" lang="ar" style="padding:24px;text-align:right;line-height:1.8;">
            <p>مرحباً {{ $fullName }}،</p>
            <p>تمت دعوتك للانضمام إلى لوحة تحكم INSIDE باسم المستخدم <strong dir="ltr">{{ $username }}</strong>.</p>
            <p>اضغط الزر أدناه لتعيين كلمة المرور. بعد ذلك سجّل الدخول وفعّل التحقق بخطوتين باستخدام تطبيق المصادقة.</p>
            <p style="text-align:center;margin:24px 0;">
                <a href="{{ $acceptUrl }}" style="display:inline-block;padding:12px 24px;background:#1d4ed8;color:#ffffff;text-decoration:none;border-radius:6px;">قبول الدعوة</a>
            </p>
            <p>تنتهي صلاحية هذا الرابط في <span dir="ltr">{{ $expiresAtUtc }}</span>، ولا يمكن استخدامه إلا مرة واحدة.</p>
            <p>إذا لم تكن تتوقع هذه الدعوة فتجاهل هذه الرسالة.</p>
        </td>
    </tr>
    <tr>
        <td style="padding:0 24px;"><hr style="border:none;border-top:1px solid #e4e7eb;"></td>
    </tr>
    <tr>
        <td dir="ltr" lang="en" style="padding:24px;text-align:left;line-height:1.6;">
            <p>Hello {{ $fullName }},</p>
            <p>You have been invited to the INSIDE dashboard with the username <strong>{{ $username }}</strong>.</p>
            <p>Use the button below to set your password. Then sign in and set up two-factor authentication with an authenticator app.</p>
            <p style="text-align:center;margin:24px 0;">
                <a href="{{ $acceptUrl }}" style="display:inline-block;padding:12px 24px;background:#1d4ed8;color:#ffffff;text-decoration:none;border-radius:6px;">Accept invitation</a>
            </p>
            <p>This link expires on {{ $expiresAtUtc }} and can be used only once.</p>
            <p>If you were not expecting this invitation, you can ignore this email.</p>
            <p style="font-size:12px;color:#616e7c;word-break:break-all;">{{ $acceptUrl }}</p>
        </td>
    </tr>
</table>
</body>
</html>
