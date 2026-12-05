<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>رمز التحقق</title>
</head>
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #111;">
    <p>مرحباً،</p>
    <p>رمز التحقق من <strong>البريد الإلكتروني</strong> لإنشاء حساب طالب على {{ config('app.name') }}:</p>
    <p style="font-size: 28px; letter-spacing: 6px; font-weight: bold;">{{ $code }}</p>
    <p>صالح لمدة 30 دقيقة. إن لم تطلب هذا الرمز فتجاهل الرسالة.</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>