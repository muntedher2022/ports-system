<?php

namespace App\Filament\Pages;

use App\Enums\NavigationGroup;
use App\Models\User;
use App\Services\ActivityLogger;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class SetupTotp extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'إعداد تطبيق المصادقة (TOTP)';

    protected static ?string $navigationLabel = 'إعداد المصادقة الثنائية';

    protected static ?int $navigationSort = 3;

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::SystemAdmin;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check();
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return Heroicon::OutlinedQrCode;
    }

    protected string $view = 'filament.pages.setup-totp';

    public ?string $code = '';

    public string $qrCodeUrl = '';

    public string $qrCodeSvgDataUri = '';

    public string $secretKey = '';

    public string $encryptedSecret = '';

    public bool $isEnabled = false;

    private function getGoogle2FA(): Google2FA
    {
        return new Google2FA;
    }

    /**
     * توليد رمز QR محلياً بصيغة SVG بدون إرسال المفتاح السري لأي جهة خارجية
     */
    private function generateLocalQrDataUri(string $otpAuthUrl): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(220, 2),
            new SvgImageBackEnd
        );
        $writer = new Writer($renderer);
        $svg = $writer->writeString($otpAuthUrl);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    // خاصية computed للمفتاح المعروض للمستخدم
    public function getSecretKeyProperty(): string
    {
        if (! empty($this->secretKey)) {
            return $this->secretKey;
        }
        if (! empty($this->encryptedSecret)) {
            try {
                return decrypt($this->encryptedSecret);
            } catch (\Exception $e) {
                return '';
            }
        }

        return '';
    }

    public function mount(): void
    {
        if (! auth()->check()) {
            redirect()->to(filament()->getPanel('admin')->getLoginUrl());

            return;
        }

        $user = auth()->user();

        $this->isEnabled = method_exists($user, 'hasTotpEnabled') ? $user->hasTotpEnabled() : (method_exists($user, 'hasTotpSetup') ? $user->hasTotpSetup() : false);

        if (! $this->isEnabled) {
            $google2fa = $this->getGoogle2FA();

            // نربط المفتاح السري بحساب المستخدم في قاعدة البيانات مباشرة لمنع تداخل الجلسات
            if (! empty($user->two_factor_secret)) {
                try {
                    $secret = decrypt($user->two_factor_secret);
                } catch (\Exception $e) {
                    $secret = $google2fa->generateSecretKey();
                    $user->forceFill(['two_factor_secret' => encrypt($secret)])->save();
                }
            } else {
                $secret = $google2fa->generateSecretKey();
                $user->forceFill(['two_factor_secret' => encrypt($secret)])->save();
            }

            $this->secretKey = $secret;
            $this->encryptedSecret = encrypt($secret);

            $this->qrCodeUrl = $google2fa->getQRCodeUrl(
                config('app.name', 'نظام إدارة الطاقة الإنتاجية'),
                $user->email,
                $secret
            );
            $this->qrCodeSvgDataUri = $this->generateLocalQrDataUri($this->qrCodeUrl);
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            TextInput::make('code')
                ->label('رمز التحقق من التطبيق')
                ->required()
                ->numeric()
                ->maxLength(6)
                ->minLength(6)
                ->placeholder('أدخل الرمز المكون من 6 أرقام')
                ->extraInputAttributes([
                    'style' => 'text-align: center; font-size: 24px; font-family: monospace; letter-spacing: 8px;',
                ]),
        ]);
    }

    public function enable(): void
    {
        $user = auth()->user();
        $throttleKey = 'setup-totp:'.($user?->id ?? 'guest').'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            Notification::make()
                ->title('تم تجاوز الحد المسموح للمحاولات')
                ->body("يرجى الانتظار {$seconds} ثانية قبل المحاولة مجدداً.")
                ->danger()
                ->send();

            return;
        }

        $google2fa = $this->getGoogle2FA();

        // استخراج الكود إما من حالة الفورم أو من الخاصية مباشرة
        $formData = [];
        try {
            $formData = $this->form->getState();
        } catch (\Exception $e) {
            // تجاهل خطأ الفاليديشن هنا ونفحصه بالأسفل
        }
        $code = trim((string) ($formData['code'] ?? $this->code));

        if (empty($code)) {
            $this->validate(['code' => 'required|digits:6']);
            $code = trim((string) $this->code);
        }

        // جلب المفتاح السري مباشرة من قاعدة بيانات المستخدم
        if (empty($user->two_factor_secret)) {
            Notification::make()->title('خطأ')->body('لا يوجد مفتاح سري مسجل لحسابك، يرجى إعادة تحميل الصفحة.')->danger()->send();

            return;
        }

        try {
            $secret = decrypt($user->two_factor_secret);
        } catch (\Exception $e) {
            Notification::make()->title('خطأ')->body('بيانات المفتاح تالفة، يرجى إعادة تحميل الصفحة.')->danger()->send();

            return;
        }

        // نافذة خطوتين (±1 دقيقة) للأمان
        $valid = $google2fa->verifyKey($secret, $code, 2);

        if ($valid) {
            RateLimiter::clear($throttleKey);

            // حفظ وتأكيد المفتاح
            $user->forceFill([
                'is_totp_required' => true,
                'two_factor_confirmed_at' => now(),
            ])->save();

            session()->regenerate();
            session(['totp_verified' => true]);
            session()->forget('totp_setup_secret');

            ActivityLogger::log('2fa_enabled', 'تم تفعيل وربط المصادقة الثنائية (TOTP)', User::class, $user->id);

            Notification::make()
                ->title('✅ تم تفعيل المصادقة الثنائية بنجاح!')
                ->body('تم ربط تطبيق المصادقة بنجاح، مرحباً بك في لوحة الإدارة.')
                ->success()
                ->send();

            redirect()->to(filament()->getPanel('admin')->getUrl());

            return;
        } else {
            RateLimiter::hit($throttleKey, 300);
            ActivityLogger::log('2fa_setup_failed', 'محاولة فاشلة لتأكيد إعداد المصادقة الثنائية (TOTP)', User::class, $user->id);

            Notification::make()
                ->title('رمز غير صحيح')
                ->body('الرمز الذي أدخلته غير مطابق أو انتهت صلاحيته. تأكد من ضبط ساعة الهاتف تلقائياً واختيار الحساب المطابق في التطبيق.')
                ->danger()
                ->send();
        }
    }

    public function disable(): void
    {
        $user = auth()->user();

        if ($user->isTotpRequired() && ! $user->isGeneralManager()) {
            Notification::make()
                ->title('غير مسموح')
                ->body('المصادقة الثنائية إلزامية لحسابك من قِبل الإدارة ولا يمكن تعطيلها يدوياً.')
                ->danger()
                ->send();

            return;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        session()->forget('totp_setup_secret');
        ActivityLogger::log('2fa_disabled', 'تم تعطيل المصادقة الثنائية (TOTP)', User::class, $user->id);

        $google2fa = $this->getGoogle2FA();
        $secret = $google2fa->generateSecretKey();
        $user->forceFill(['two_factor_secret' => encrypt($secret)])->save();
        $this->secretKey = $secret;
        $this->encryptedSecret = encrypt($secret);

        $this->qrCodeUrl = $google2fa->getQRCodeUrl(
            config('app.name', 'نظام إدارة الطاقة الإنتاجية'),
            $user->email,
            $secret
        );
        $this->qrCodeSvgDataUri = $this->generateLocalQrDataUri($this->qrCodeUrl);
        $this->isEnabled = false;
        $this->code = '';

        Notification::make()
            ->title('تم تعطيل المصادقة الثنائية')
            ->body('يمكنك إعادة تفعيلها في أي وقت.')
            ->warning()
            ->send();
    }
}
