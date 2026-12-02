<?php

namespace App\Providers;

use App\Licensing\HardwareFingerprint;
use App\Licensing\LicensingService;
use App\Licensing\VerifyLicenseMiddleware;
use App\Models\Activity;
use App\Models\Report;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ------------------ حماية التراخيص عند إقلاع الخدمات ------------------
        if (! app()->runningInConsole()) {
            $check = LicensingService::check();
            if (! $check['valid']) {
                $currentPath = trim(request()->path(), '/');
                $excludedPaths = [
                    'api/license',
                    'license/reset',
                    'license/deactivate',
                    'intercom/api/license',
                    'intercomsaas/api/license',
                    'intercom_saas/api/license',
                    'api/health/uploads',
                    'activate',
                ];

                $isExcluded = false;
                foreach ($excludedPaths as $path) {
                    if ($currentPath === $path || str_starts_with($currentPath, $path)) {
                        $isExcluded = true;
                        break;
                    }
                }

                if (! $isExcluded) {
                    if (request()->is('api/*') || request()->is('*/api/*') || request()->expectsJson()) {
                        abort(response()->json([
                            'status' => 'license_error',
                            'reason' => $check['reason'],
                            'hwid' => $check['hwid'] ?? HardwareFingerprint::get(),
                            'message' => $check['message'],
                            'activation_url' => url('/activate'),
                        ], 402));
                    }

                    $hwid = $check['hwid'] ?? HardwareFingerprint::get();
                    $message = $check['message'];
                    $activateUrl = url('api/license/activate');

                    $html = VerifyLicenseMiddleware::getActivationPageHtml($hwid, $message, $activateUrl);
                    abort(response($html, 402)->header('Content-Type', 'text/html; charset=utf-8'));
                }
            }
        }
        // ---------------------------------------------------------------------

        if (! class_exists('Report')) {
            class_alias(Report::class, 'Report');
        }

        // فرض روابط HTTPS عند التصفح الآمن أو عند تفعيل FORCE_HTTPS في الإنتاج
        if (! app()->runningInConsole() && (request()->isSecure() || filter_var(env('FORCE_HTTPS', false), FILTER_VALIDATE_BOOLEAN))) {
            URL::forceScheme('https');
        }

        // تسجيل أحداث المصادقة الأمنية (الدخول الناجح/الفاشل/الحظر/الخروج) دون تسجيل كلمات المرور
        Event::listen(Login::class, function (Login $event) {
            try {
                $user = $event->user;
                ActivityLogger::log(
                    'login_success',
                    'تسجيل دخول ناجح للمستخدم: '.($user->email ?? $user->name ?? 'unknown'),
                    $user ? get_class($user) : User::class,
                    $user?->getAuthIdentifier()
                );
            } catch (\Throwable $e) {
            }
        });

        Event::listen(Failed::class, function (Failed $event) {
            try {
                $identifier = $event->credentials['email'] ?? $event->credentials['phone'] ?? 'unknown';
                ActivityLogger::log(
                    'login_failed',
                    'محاولة تسجيل دخول فاشلة للحساب: '.$identifier,
                    $event->user ? get_class($event->user) : User::class,
                    $event->user?->getAuthIdentifier() ?? 0
                );
            } catch (\Throwable $e) {
            }
        });

        Event::listen(Lockout::class, function (Lockout $event) {
            try {
                ActivityLogger::log(
                    'login_lockout',
                    'تم تقييد محاولات الدخول مؤقتاً بسبب تجاوز الحد المسموح من IP: '.$event->request->ip(),
                    User::class,
                    0
                );
            } catch (\Throwable $e) {
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            try {
                $user = $event->user;
                if ($user && Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_id', $user->getAuthIdentifier())
                        ->where('tokenable_type', get_class($user))
                        ->delete();
                }

                ActivityLogger::log(
                    'logout',
                    'تسجيل خروج المستخدم: '.($user->email ?? $user->name ?? 'unknown'),
                    $user ? get_class($user) : User::class,
                    $user?->getAuthIdentifier() ?? 0
                );
            } catch (\Throwable $e) {
            }
        });

        // مشاركة إحصائيات الأقسام وشريط الأخبار العاجلة مع كافة صفحات البوابة الإخبارية
        View::composer('layouts.news', function ($view) {
            $categoriesStats = Activity::where('is_confidential', false)
                ->selectRaw('category, count(*) as count')
                ->groupBy('category')
                ->pluck('count', 'category')
                ->toArray();

            $totalPublicActivities = Activity::where('is_confidential', false)->count();

            $breakingNews = Activity::where('is_confidential', false)
                ->latest('id')
                ->take(10)
                ->get();

            $view->with(compact('categoriesStats', 'totalPublicActivities', 'breakingNews'));
        });
    }
}
