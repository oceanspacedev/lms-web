<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Unduh dan hapus berkas di Log Laravel kini punya izin sendiri (lihat App\Support\ObservabilityAccess), sama dengan
     * aplikasi lain. Sebelumnya siapa pun yang boleh membuka Log Laravel bisa mengunduh dan menghapus berkasnya.
     * Izin dibuat bila belum ada lalu diberikan ke role super admin bila role itu ada. Role lain tidak diubah.
     */
    public function up(): void
    {
        $permissions = collect(['Download:LogViewer', 'Delete:LogViewer'])
            ->map(fn (string $name): Permission => Permission::findOrCreate($name, 'web'));

        Role::query()->where('name', config('filament-shield.super_admin.name'))->where('guard_name', 'web')->first()?->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Izin dibiarkan; mencabutnya bisa mengambil hak yang sudah diatur lewat menu Role. */
    public function down(): void {}
};
