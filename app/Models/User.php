<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Trashable;
use App\Services\WaghubService;
use App\Support\ActiveReference;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, Trashable;

    public function trashSubject(): string
    {
        return 'user';
    }

    public function trashLabel(): string
    {
        return (string) $this->name;
    }

    /**
     * Kode login yang belum dipakai hangus saat nomor WhatsApp atau email diganti, agar tidak bisa dipakai pemilik lama.
     */
    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if ($user->wasChanged('phone')) {
                WhatsappOtp::where('user_id', $user->getKey())->whereNull('verified_at')->update(['expires_at' => now()]);
            }

            if ($user->wasChanged('email')) {
                EmailOtp::where('user_id', $user->getKey())->whereNull('verified_at')->update(['expires_at' => now()]);
            }
        });
    }

    /** User nonaktif atau di tempat sampah tidak bisa masuk (password maupun OTP) dan sesi yang masih terbuka ditolak oleh middleware panel. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->isActive()
            && ! $this->trashed()
            && ($this->roles()->exists() || $this->getAllPermissions()->isNotEmpty());
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** Nomor WhatsApp untuk pesan ke user ini, atau null bila user di tempat sampah: user di tempat sampah tidak pernah menerima WhatsApp. */
    public function whatsAppRecipientPhone(): ?string
    {
        return $this->trashed() ? null : $this->phone;
    }

    /**
     * Nomor WhatsApp (sudah dinormalisasi) yang hanya dimiliki user di tempat sampah. Dipakai saat mengirim pesan yang
     * penerimanya sudah tersimpan (payload antre atau gagal), supaya pesan itu tidak pernah sampai ke user di tempat sampah.
     */
    public static function phoneBelongsOnlyToTrashedUsers(?string $normalizedPhone): bool
    {
        if ($normalizedPhone === null || strlen($normalizedPhone) < 3) {
            return false;
        }

        $waghub = app(WaghubService::class);
        $owners = static::withTrashed()->where('phone', 'like', '%'.substr($normalizedPhone, 2))->get(['id', 'phone', 'deleted_at'])
            ->filter(fn (User $user): bool => $waghub->normalizePhone($user->phone) === $normalizedPhone);

        return $owners->isNotEmpty() && $owners->every(fn (User $user): bool => $user->trashed());
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(config('filament-shield.super_admin.name'));
    }

    /**
     * Filament Impersonate ("Masuk sebagai"): diatur izin Shield `Impersonate:User`. Akun nonaktif atau di tempat sampah
     * juga tidak boleh kembali ke akunnya (lihat EnsureImpersonatorMayReturn).
     */
    public function canImpersonate(): bool
    {
        return $this->isActive() && ! $this->trashed() && $this->can('impersonate', self::class);
    }

    /**
     * Filament Impersonate. Akun tujuan harus bisa masuk panel, bukan super admin, dan tidak memegang izin yang tidak
     * dimiliki orang yang masuk; kalau tidak, "Masuk sebagai" menjadi jalan menaikkan hak akses sendiri.
     * Diperiksa untuk tiap baris tabel user, jadi jawabannya disimpan selama satu request.
     */
    public function canBeImpersonated(): bool
    {
        return once(function (): bool {
            if ($this->isSuperAdmin() || ! $this->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
                return false;
            }

            $impersonator = Filament::auth()->user();

            if (! $impersonator instanceof self) {
                return false;
            }

            return $impersonator->isSuperAdmin() || $impersonator->coversPermissionsOf($this);
        });
    }

    /** Semua izin akun tujuan, lewat peran maupun langsung, juga dimiliki user ini. */
    private function coversPermissionsOf(self $target): bool
    {
        $held = $this->impersonationPermissionCover();

        return array_diff($target->roles->modelKeys(), $held['roles']) === []
            && array_diff($target->permissions->modelKeys(), $held['permissions']) === [];
    }

    /**
     * Id izin milik sendiri dan peran yang hanya berisi izin-izin itu. Dua query per request, berapa pun baris tabelnya.
     *
     * @return array{permissions: list<int|string>, roles: list<int|string>}
     */
    private function impersonationPermissionCover(): array
    {
        return once(function (): array {
            $permissionIds = $this->getAllPermissions()->modelKeys();

            return [
                'permissions' => $permissionIds,
                'roles' => Role::query()
                    ->whereDoesntHave('permissions', fn (Builder $query): Builder => $query->whereKeyNot($permissionIds))
                    ->pluck('id')
                    ->all(),
            ];
        });
    }

    /** @param Builder<User> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('deactivated_at'));
    }

    /**
     * User aktif, ditambah user yang sedang tersimpan pada form (walau sudah nonaktif atau di tempat sampah) agar data lama tetap bisa disimpan.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActiveOrKeep(Builder $query, int|string|null $keepId): Builder
    {
        return ActiveReference::constrain($query, $keepId, ['deactivated_at' => null]);
    }

    public function deactivatedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'deactivated_by');
    }

    /**
     * Nomor WhatsApp dipakai untuk login OTP, jadi satu nomor hanya boleh milik satu user aktif.
     * User nonaktif diabaikan supaya nomornya bisa dipakai staf baru.
     */
    public static function phoneIsTaken(string $normalizedPhone, int|string|null $ignoreId = null): bool
    {
        return static::active()->where('phone', $normalizedPhone)->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
