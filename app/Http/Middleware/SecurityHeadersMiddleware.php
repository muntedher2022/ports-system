<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // فرض التحويل إلى HTTPS إذا تم تفعيل FORCE_HTTPS صراحة في الإنتاج
        if (
            app()->environment('production')
            && filter_var(env('FORCE_HTTPS', false), FILTER_VALIDATE_BOOLEAN)
            && ! $request->isSecure()
        ) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        /** @var Response $response */
        $response = $next($request);

        // إخفاء بصمة PHP والسيرفر
        @header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');

        // حماية من Clickjacking و MIME Sniffing و Referrer Leakage و Browser Features
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()', false);

        // تفعيل HSTS عند الاتصال عبر HTTPS
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        // سياسة أمان المحتوى (CSP) متوافقة مع Filament / Livewire / Alpine.js / ApexCharts / Google Fonts
        if (! $response->headers->has('Content-Security-Policy')) {
            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net https://cdn.jsdelivr.net",
                "font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net",
                "img-src 'self' data: blob: https://ui-avatars.com",
                "connect-src 'self'",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
            ]);

            $response->headers->set('Content-Security-Policy', $csp, false);
        }

        return $response;
    }
}
