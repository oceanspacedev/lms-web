<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Akses Horizon dan Log Laravel (Log Viewer), diatur lewat izin Filament Shield di tab Kustom halaman Hak Akses.
 * Polanya sama dengan dnd-web, gais-web, helpdesk-web, dan ontime-web.
 */
final class ObservabilityAccess
{
    public const VIEW_HORIZON = 'View:Horizon';

    public const VIEW_LOG_VIEWER = 'View:LogViewer';

    public const DOWNLOAD_LOGS = 'Download:LogViewer';

    public const DELETE_LOGS = 'Delete:LogViewer';

    /**
     * Izin kustom Shield (config/filament-shield.php → custom_permissions) beserta labelnya.
     *
     * @return array<string, string>
     */
    public static function shieldPermissions(): array
    {
        return [
            self::VIEW_HORIZON => 'Horizon',
            self::VIEW_LOG_VIEWER => 'Log Laravel',
            self::DOWNLOAD_LOGS => 'Unduh berkas Log Laravel',
            self::DELETE_LOGS => 'Hapus berkas Log Laravel',
        ];
    }

    /** Bisa membuka setidaknya satu dari keduanya. */
    public static function allowed(?Authenticatable $user): bool
    {
        return self::canViewHorizon($user) || self::canViewLogViewer($user);
    }

    public static function canViewHorizon(?Authenticatable $user): bool
    {
        return self::granted($user, self::VIEW_HORIZON);
    }

    public static function canViewLogViewer(?Authenticatable $user): bool
    {
        return self::granted($user, self::VIEW_LOG_VIEWER);
    }

    public static function canDownloadLogs(?Authenticatable $user): bool
    {
        return self::canViewLogViewer($user) && self::granted($user, self::DOWNLOAD_LOGS);
    }

    public static function canDeleteLogs(?Authenticatable $user): bool
    {
        return self::canViewLogViewer($user) && self::granted($user, self::DELETE_LOGS);
    }

    /** Gate yang dipakai Horizon dan Log Viewer. Dipanggil dari AppServiceProvider::boot(). */
    public static function register(): void
    {
        $user = fn (mixed $user): ?Authenticatable => $user instanceof Authenticatable ? $user : null;

        Gate::define('viewHorizon', fn ($actor = null): bool => self::canViewHorizon($user($actor)));
        Gate::define('viewLogViewer', fn ($actor = null): bool => self::canViewLogViewer($user($actor)));
        Gate::define('downloadLogFile', fn ($actor = null): bool => self::canDownloadLogs($user($actor)));
        Gate::define('downloadLogFolder', fn ($actor = null): bool => self::canDownloadLogs($user($actor)));
        Gate::define('deleteLogFile', fn ($actor = null): bool => self::canDeleteLogs($user($actor)));
        Gate::define('deleteLogFolder', fn ($actor = null): bool => self::canDeleteLogs($user($actor)));
    }

    /**
     * Log dan payload job memuat data semua pihak, jadi akun nonaktif atau di tempat sampah ditolak walau sesinya
     * masih terbuka. Role super admin tidak dikecualikan: ia pun harus memegang izinnya.
     */
    private static function granted(?Authenticatable $user, string $permission): bool
    {
        return $user instanceof User
            && $user->isActive()
            && ! $user->trashed()
            && $user->checkPermissionTo($permission);
    }
}
