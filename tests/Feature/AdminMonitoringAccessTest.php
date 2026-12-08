<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ObservabilityAccess;
use BezhanSalleh\FilamentShield\Resources\Roles\Pages\EditRole;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminMonitoringAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_can_open_monitoring_links_from_the_panel(): void
    {
        $user = User::factory()->create();
        $role = Role::findOrCreate('super_admin', 'web');
        $role->givePermissionTo(['View:Horizon', 'View:LogViewer']);
        $user->assignRole($role);
        $this->actingAs($user);

        $items = collect(Filament::getPanel('admin')->getNavigationItems())->keyBy(fn ($item): string => $item->getLabel());

        foreach (['Horizon' => 'horizon.index', 'Log Laravel' => 'log-viewer.index'] as $label => $routeName) {
            $item = $items->get($label);
            $this->assertNotNull($item);
            $this->assertTrue($item->isVisible());
            $this->assertTrue($item->shouldOpenUrlInNewTab());
            $this->assertSame(route($routeName), $item->getUrl());
            $this->get($item->getUrl())->assertOk();
        }
    }

    public function test_regular_users_and_guests_cannot_access_monitoring(): void
    {
        $items = Filament::getPanel('admin')->getNavigationItems();

        foreach ($items as $item) {
            $this->assertFalse($item->isVisible());
        }

        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertForbidden();

        $this->actingAs(User::factory()->create());

        foreach ($items as $item) {
            $this->assertFalse($item->isVisible());
        }

        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertForbidden();
    }

    public function test_shield_custom_checkboxes_enable_and_disable_each_monitoring_menu(): void
    {
        foreach (['ViewAny:Role', 'Update:Role'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $editor = User::factory()->create();
        $editor->givePermissionTo(['ViewAny:Role', 'Update:Role']);
        $role = Role::findOrCreate('monitoring', 'web');
        $user = User::factory()->create();
        $user->assignRole($role);
        $items = collect(Filament::getPanel('admin')->getNavigationItems())->keyBy(fn ($item): string => $item->getLabel());

        $this->actingAs($editor);
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertSee('Horizon')->assertSee('Log Laravel')
            ->fillForm(['custom_permissions_tab' => ['View:Horizon']])
            ->call('save')->assertHasNoFormErrors();

        $this->actingAs($user->fresh());
        $this->assertTrue($items['Horizon']->isVisible());
        $this->assertFalse($items['Log Laravel']->isVisible());
        $this->get(route('horizon.index'))->assertOk();
        $this->get(route('log-viewer.index'))->assertForbidden();

        $this->actingAs($editor);
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['custom_permissions_tab' => ['View:LogViewer']])
            ->call('save')->assertHasNoFormErrors();

        $this->actingAs($user->fresh());
        $this->assertFalse($items['Horizon']->isVisible());
        $this->assertTrue($items['Log Laravel']->isVisible());
        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertOk();

        $this->actingAs($editor);
        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['custom_permissions_tab' => []])
            ->call('save')->assertHasNoFormErrors();

        $this->actingAs($user->fresh());
        $this->assertFalse($items['Horizon']->isVisible());
        $this->assertFalse($items['Log Laravel']->isVisible());
        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertForbidden();
    }

    public function test_super_admin_without_monitoring_permissions_is_denied_even_locally(): void
    {
        $this->app['env'] = 'local';
        $user = User::factory()->create();
        // PermissionSeeder memberi super_admin semua permission; di sini perannya sengaja dikosongkan.
        $user->assignRole(Role::findOrCreate('super_admin', 'web')->syncPermissions([]));
        $this->actingAs($user);

        foreach (Filament::getPanel('admin')->getNavigationItems() as $item) {
            $this->assertFalse($item->isVisible());
        }

        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertForbidden();
    }

    public function test_downloading_and_deleting_log_files_each_need_their_own_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('View:LogViewer');

        foreach (['downloadLogFile', 'downloadLogFolder', 'deleteLogFile', 'deleteLogFolder'] as $ability) {
            $this->assertFalse(Gate::forUser($user)->allows($ability), $ability);
        }

        $user->givePermissionTo('Download:LogViewer');
        $this->assertTrue(Gate::forUser($user->fresh())->allows('downloadLogFile'));
        $this->assertTrue(Gate::forUser($user->fresh())->allows('downloadLogFolder'));
        $this->assertFalse(Gate::forUser($user->fresh())->allows('deleteLogFile'));

        $user->givePermissionTo('Delete:LogViewer');
        $this->assertTrue(Gate::forUser($user->fresh())->allows('deleteLogFile'));
        $this->assertTrue(Gate::forUser($user->fresh())->allows('deleteLogFolder'));

        // Tanpa izin lihat, izin unduh dan hapus tidak berarti apa-apa.
        $user->revokePermissionTo('View:LogViewer');
        $this->assertFalse(ObservabilityAccess::canDownloadLogs($user->fresh()));
        $this->assertFalse(ObservabilityAccess::canDeleteLogs($user->fresh()));
    }

    public function test_deactivated_account_is_refused_even_with_the_permissions(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['View:Horizon', 'View:LogViewer']);
        $this->assertTrue(ObservabilityAccess::allowed($user));

        $user->forceFill(['deactivated_at' => now()])->save();
        $this->actingAs($user->fresh());

        $this->assertFalse(ObservabilityAccess::allowed($user->fresh()));
        $this->get(route('horizon.index'))->assertForbidden();
        $this->get(route('log-viewer.index'))->assertForbidden();
    }

    public function test_shield_lists_the_four_monitoring_permissions_and_the_migration_grants_the_new_ones_to_super_admin_only(): void
    {
        $this->assertSame(
            ['View:Horizon', 'View:LogViewer', 'Download:LogViewer', 'Delete:LogViewer'],
            array_keys(ObservabilityAccess::shieldPermissions()),
        );
        $this->assertSame([], array_diff_key(ObservabilityAccess::shieldPermissions(), config('filament-shield.custom_permissions')));

        Permission::whereIn('name', ['Download:LogViewer', 'Delete:LogViewer'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $staff = Role::findOrCreate('staff_legal', 'web');
        $staff->givePermissionTo('View:LogViewer');

        $migration = require database_path('migrations/2026_12_08_130000_grant_log_file_permissions_to_super_admin.php');
        $migration->up();
        $migration->up();

        $superAdmin = Role::findByName('super_admin', 'web');
        foreach (['Download:LogViewer', 'Delete:LogViewer'] as $name) {
            $this->assertSame(1, Permission::where('name', $name)->count(), $name);
            $this->assertTrue($superAdmin->hasPermissionTo($name), $name);
            $this->assertFalse($staff->fresh()->hasPermissionTo($name), $name);
        }
    }

    public function test_production_panel_accepts_assigned_roles_and_permissions_but_rejects_unassigned_users(): void
    {
        $this->app['env'] = 'production';
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('filament.admin.pages.dashboard'))->assertForbidden();
        $user->assignRole(Role::findOrCreate('legal', 'web'));
        $this->get(route('filament.admin.pages.dashboard'))->assertOk();
        $user->syncRoles([]);
        $user->givePermissionTo('View:Horizon');
        $this->get(route('filament.admin.pages.dashboard'))->assertOk();
    }
}
