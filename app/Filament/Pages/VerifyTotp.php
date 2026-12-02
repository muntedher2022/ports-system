<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\ActivityLogger;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class VerifyTotp extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'التحقق الثنائي';

    protected static ?string $navigationLabel = 'التحقق الثنائي';

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-shield-check';
    }

    protected string $view = 'filament.pages.verify-totp';

    protected static string $layout = 'filament-panels::components.layout.simple';

    public ?string $code = '';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            TextInput::make('code')
                ->label('رمز التحقق')
                ->required()
                ->numeric()
                ->maxLength(6)
                ->minLength(6)
                ->placeholder('******')
                ->extraInputAttributes([
                    'style' => 'text-align: center; font-size: 28px; font-family: monospace; letter-spacing: 8px;',
                    'autofocus' => 'autofocus',
                ]),
        ]);
    }

    public function mount(): void
    {
        if (! auth()->check()) {
            redirect()->to(filament()->getPanel('admin')->getLoginUrl());

            return;
        }

        $user = auth()->user();

        // إذا لم يكن المستخدم ملزماً بـ TOTP، نمرره للوحة مباشرة
        if (! $user->isTotpRequired()) {
            session(['totp_verified' => true]);
            redirect()->to(filament()->getPanel('admin')->getUrl());

            return;
        }

        // إذا كان ملزماً لكن لم يربط جهازه بعد، نرسله لشاشة الإعداد
        if (! $user->hasTotpSetup()) {
            redirect()->route('filament.admin.pages.setup-totp');

            return;
        }

        // إذا تم التحقق مسبقاً في هذه الجلسة
        if (session('totp_verified') === true) {
            redirect()->to(filament()->getPanel('admin')->getUrl());

            return;
        }
    }

    public function verify(): void
    {
        $user = auth()->user();
        $throttleKey = 'verify-totp:'.($user?->id ?? 'guest').'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            Notification::make()
                ->title('تم تجاوز الحد المسموح للمحاولات')
                ->body("يرجى الانتظار {$seconds} ثانية قبل المحاولة مجدداً.")
                ->danger()
                ->send();

            return;
        }

        $formData = [];
        try {
            $formData = $this->form->getState();
        } catch (\Exception $e) {
            //
        }
        $code = trim((string) ($formData['code'] ?? $this->code));

        if (empty($code)) {
            $this->validate(['code' => 'required|digits:6']);
            $code = trim((string) $this->code);
        }

        if (! $user->hasTotpSetup()) {
            session(['totp_verified' => true]);
            redirect()->to(filament()->getPanel('admin')->getUrl());

            return;
        }

        $google2fa = new Google2FA;
        $secret = decrypt($user->two_factor_secret);

        // نافذة خطوتين (±1 دقيقة) للأمان ومنع إعادة استخدام الرموز القديمة
        $valid = $google2fa->verifyKey($secret, $code, 2);

        if ($valid) {
            RateLimiter::clear($throttleKey);
            session()->regenerate();
            session(['totp_verified' => true]);

            ActivityLogger::log('2fa_verified', 'تم التحقق الثنائي بنجاح عبر تطبيق المصادقة (TOTP)', User::class, $user->id);

            Notification::make()
                ->title('تم التحقق بنجاح')
                ->body('مرحباً بك في لوحة الإدارة.')
                ->success()
                ->send();

            redirect()->to(filament()->getPanel('admin')->getUrl());
        } else {
            RateLimiter::hit($throttleKey, 300);
            $this->code = '';
            ActivityLogger::log('2fa_failed', 'محاولة فاشلة للتحقق الثنائي عبر تطبيق المصادقة (TOTP)', User::class, $user->id);

            Notification::make()
                ->title('رمز غير صحيح')
                ->body('الرمز الذي أدخلته غير صحيح أو انتهت صلاحيته. يرجى التأكد من الرمز والمحاولة مجدداً.')
                ->danger()
                ->send();
        }
    }
}
