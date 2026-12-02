<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements Auditable, FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    use \OwenIt\Auditing\Auditable;

    /**
     * استثناء الحقول الحساسة من سجل التدقيق (Audits)
     *
     * @var array<int, string>
     */
    protected $auditExclude = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'port_id',
        'user_type',
        'is_totp_required',
        'two_factor_secret',
        'two_factor_confirmed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected static function booted(): void
    {
        // عند تغيير كلمة المرور: إبطال جميع الجلسات والرموز القديمة للمستخدم فوراً
        static::updated(function (self $user) {
            if ($user->wasChanged('password')) {
                try {
                    if (Schema::hasTable('sessions')) {
                        $query = DB::table('sessions')->where('user_id', $user->id);
                        if (auth()->id() === $user->id && session()->getId()) {
                            $query->where('id', '!=', session()->getId());
                        }
                        $query->delete();
                    }

                    if (Schema::hasTable('personal_access_tokens')) {
                        DB::table('personal_access_tokens')
                            ->where('tokenable_id', $user->id)
                            ->where('tokenable_type', self::class)
                            ->delete();
                    }
                } catch (\Throwable $e) {
                    // لا نوقف الحفظ في حال عدم توفر جدول الجلسات في بيئة الاختبار
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_totp_required' => 'boolean',
        ];
    }

    /**
     * السماح بالوصول للوحة Filament بحسب نوع اللوحة ودور المستخدم
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'gm-activities') {
            return $this->isGeneralManager()
                || $this->hasAnyRole(['مسؤول المتابعة المركزية والعمليات', 'operations_manager'])
                || $this->user_type === 'operations_manager';
        }

        return true;
    }

    /**
     * هل المستخدم هو المدير العام أو المشرف الأعلى للنظام؟
     */
    public function isGeneralManager(): bool
    {
        return $this->hasAnyRole(['super_admin', 'المدير العام', 'general_manager', 'director_general'])
            || $this->user_type === 'general_manager';
    }

    public function port(): BelongsTo
    {
        return $this->belongsTo(Port::class);
    }

    /**
     * هل المستخدم مقيَّد بميناء واحد؟
     */
    public function isPortRestricted(): bool
    {
        return $this->port_id !== null
            && ($this->hasRole(['مدخل بيانات الميناء', 'port_data_entry']) || $this->user_type === 'port_data_entry');
    }

    public function hasTotpSetup(): bool
    {
        return ! empty($this->two_factor_secret) && ! empty($this->two_factor_confirmed_at);
    }

    public function isTotpRequired(): bool
    {
        return (bool) ($this->is_totp_required ?? false);
    }

    public function isAdmin(): bool
    {
        if ($this->isGeneralManager()) {
            return true;
        }

        if (method_exists($this, 'hasRole')) {
            return $this->hasRole('super_admin') || $this->hasRole('admin');
        }

        return (bool) ($this->is_admin ?? false);
    }

    public function hasTotpEnabled(): bool
    {
        return $this->hasTotpSetup();
    }
}
