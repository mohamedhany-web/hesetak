<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\SecurityService;
use Symfony\Component\HttpFoundation\Response;

class InputSanitizationMiddleware
{
    protected $securityService;

    public function __construct(SecurityService $securityService)
    {
        $this->securityService = $securityService;
    }

    /**
     * Handle an incoming request.
     * تنظيف وتأمين جميع المدخلات
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Webhooks خارجية (n8n، تسجيلات البث، رجوع NeoLeap) — لا تُمسّ trandata المشفّر
        if (
            $request->is('api/n8n/*')
            || $request->is('api/live-recordings/register')
            || $request->is('checkout/neoleap/return')
            || $request->is('checkout/neoleap/error')
        ) {
            return $next($request);
        }

        // حقول نصية طويلة — فحص SQL/XSS يوقف الطلب بالخطأ على نصوص طويلة
        $longTextFields = ['experience', 'bio', 'skills', 'rejection_reason', 'bio_ar', 'bio_en', 'body', 'message', 'content', 'description'];
        // روابط/حقول تقنية — تُتحقق بـ Laravel validation؛ htmlspecialchars يكسر & في URL
        $urlSafeFields = [
            'link_url', 'url', 'website', 'cta_url', 'redirect_url', 'image_url',
            'callback_url', 'webhook_url', 'avatar_url', 'photo_url', 'video_url',
            'href', 'src',
        ];

        // التحقق من SQL Injection
        foreach ($request->all() as $key => $value) {
            if (is_string($value)) {
                // تخطي CSRF token
                if ($key === '_token') {
                    continue;
                }
                // تخطي الحقول النصية الطويلة المعروفة (تحصل على التنظيف فقط دون إيقاف الطلب)
                if (in_array($key, $longTextFields, true) || in_array($key, $urlSafeFields, true)) {
                    continue;
                }

                // التحقق من SQL Injection
                if ($this->securityService->detectSQLInjection($value)) {
                    $this->securityService->logSuspiciousActivity('SQL Injection Attempt', $request, "Field: {$key}");
                    abort(403, 'طلب غير صالح');
                }

                // التحقق من XSS
                if ($this->securityService->detectXSS($value)) {
                    $this->securityService->logSuspiciousActivity('XSS Attempt', $request, "Field: {$key}");
                    abort(403, 'طلب غير صالح');
                }
            }
        }

        // تنظيف المدخلات النصية
        $input = $request->all();
        foreach ($input as $key => $value) {
            if (! is_string($value) || $key === '_token' || $key === 'password' || $key === 'password_confirmation') {
                continue;
            }
            if (in_array($key, $urlSafeFields, true)) {
                $input[$key] = trim($value);
                continue;
            }
            $input[$key] = $this->securityService->sanitizeInput($value);
        }
        $request->merge($input);

        return $next($request);
    }
}
