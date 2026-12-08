<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Izin "Masuk sebagai" (filament-impersonate). Instalasi lama belum punya izin ini sampai PermissionSeeder dijalankan
     * ulang. Dibuat bila belum ada lalu diberikan ke role super admin bila role itu ada. Role lain tidak diubah.
     */
    public function up(): void
    {
        $permission = Permission::findOrCreate('Impersonate:User', 'web');

        Role::query()->where('name', config('filament-shield.super_admin.name'))->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Izin dibiarkan; mencabutnya bisa mengambil hak yang sudah diatur lewat menu Role. */
    public function down(): void {}
};
