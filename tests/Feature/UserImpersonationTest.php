<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\AuditedImpersonateManager;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use Database\Seeders\PermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use STS\FilamentImpersonate\Facades\Impersonation;
use Tests\TestCase;

/**
 * "Masuk sebagai" (filament-impersonate), polanya sama dengan dnd-web, gais-web, helpdesk-web, dan ontime-web.
 */
class UserImpersonationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(PermissionSeeder::class);
    }

    /** @param list<string> $permissions */
    private function userWithRole(string $role, array $permissions = ['ViewAny:Document']): User
    {
        Role::findOrCreate($role, 'web')->syncPermissions($permissions);

        return User::factory()->create()->assignRole($role);
    }

    private function impersonator(): User
    {
        return $this->userWithRole('pengelola_user', ['ViewAny:User', 'View:User', 'Update:User', 'ViewAny:Document', 'Impersonate:User']);
    }

    public function test_shield_exposes_impersonate_as_a_user_permission_with_an_indonesian_label(): void
    {
        $permissions = FilamentShield::getResourcePolicyActionsWithPermissions(UserResource::class);

        $this->assertSame('Impersonate:User', $permissions['impersonate'] ?? null);
        $this->assertContains('Impersonate:User', PermissionSeeder::permissionNames());

        app()->setLocale('id');
        $this->assertSame('Masuk sebagai akun lain', FilamentShield::getAffixLabel('impersonate'));
        $this->assertSame('Masuk sebagai', __('filament-impersonate::action.label'));
        $this->assertSame('Kembali ke akun saya', __('filament-impersonate::banner.leave'));
    }

    public function test_migration_adds_the_permission_to_an_existing_install_for_super_admin_only(): void
    {
        Permission::where('name', 'Impersonate:User')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $staff = Role::findOrCreate('staff_legal', 'web');

        $migration = require database_path('migrations/2026_12_08_120000_grant_impersonate_permission_to_super_admin.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, Permission::where('name', 'Impersonate:User')->count());
        $this->assertTrue(Role::findByName(config('filament-shield.super_admin.name'), 'web')->hasPermissionTo('Impersonate:User'));
        $this->assertFalse($staff->fresh()->hasPermissionTo('Impersonate:User'));
    }

    public function test_the_impersonation_manager_is_the_audited_one(): void
    {
        $this->assertInstanceOf(AuditedImpersonateManager::class, Impersonation::getFacadeRoot());
    }

    public function test_impersonate_requires_the_permission_and_an_active_account(): void
    {
        $this->assertFalse($this->userWithRole('tanpa_izin', ['ViewAny:User'])->canImpersonate());

        $impersonator = $this->impersonator();
        $this->assertTrue($impersonator->canImpersonate());

        $impersonator->forceFill(['deactivated_at' => now()])->save();
        $this->assertFalse($impersonator->fresh()->canImpersonate());
    }

    public function test_target_must_be_an_active_panel_user_and_not_a_super_admin(): void
    {
        $this->actingAs($this->impersonator());

        $this->assertTrue($this->userWithRole('pembaca')->canBeImpersonated());
        $this->assertFalse(User::factory()->create()->canBeImpersonated(), 'Akun tanpa peran tidak bisa masuk panel.');
        $this->assertFalse(User::factory()->create()->assignRole(config('filament-shield.super_admin.name'))->canBeImpersonated());

        $inactive = $this->userWithRole('pembaca');
        $inactive->forceFill(['deactivated_at' => now()])->save();
        $this->assertFalse($inactive->fresh()->canBeImpersonated());
    }

    public function test_target_holding_a_permission_the_impersonator_lacks_cannot_be_impersonated(): void
    {
        // Peran yang dicakup pelaku dihitung sekali per request, jadi semua peran dibuat lebih dulu.
        $subset = $this->userWithRole('pembaca', ['ViewAny:Document']);
        $wider = $this->userWithRole('pengelola_dokumen', ['ViewAny:Document', 'Delete:Document']);
        $direct = $this->userWithRole('pembaca');
        $direct->givePermissionTo('Create:Company');

        $this->actingAs($this->impersonator());

        $this->assertTrue($subset->canBeImpersonated());
        $this->assertFalse($wider->canBeImpersonated());
        $this->assertFalse($direct->canBeImpersonated());
    }

    public function test_super_admin_may_impersonate_any_non_super_admin(): void
    {
        $wider = $this->userWithRole('pengelola_dokumen', ['ViewAny:Document', 'Delete:Document']);
        $superAdmin = User::factory()->create()->assignRole(config('filament-shield.super_admin.name'));

        $this->actingAs($superAdmin);

        $this->assertTrue($superAdmin->canImpersonate());
        $this->assertTrue($wider->canBeImpersonated());
    }

    public function test_table_and_edit_actions_are_hidden_without_the_permission(): void
    {
        $target = $this->userWithRole('pembaca');
        $this->actingAs($this->userWithRole('pengelola_tanpa_izin', ['ViewAny:User', 'View:User', 'Update:User', 'ViewAny:Document']));

        Livewire::test(ListUsers::class)->assertActionHidden(TestAction::make('impersonate')->table($target));
        Livewire::test(EditUser::class, ['record' => $target->getKey()])->assertActionHidden('impersonate');
    }

    public function test_table_action_signs_in_as_the_selected_user_and_leaving_returns_both_logged(): void
    {
        Log::spy();
        $impersonator = $this->impersonator();
        $target = $this->userWithRole('pembaca');
        $this->actingAs($impersonator);

        Livewire::test(ListUsers::class)
            ->assertActionVisible(TestAction::make('impersonate')->table($target))
            ->callAction(TestAction::make('impersonate')->table($target))
            ->assertRedirect(Filament::getUrl());

        $this->assertTrue(Impersonation::isImpersonating());
        $this->assertSame($target->getKey(), auth()->id());
        Log::shouldHaveReceived('info')->with('Impersonation started.', \Mockery::subset(['impersonator_id' => $impersonator->getKey(), 'impersonated_id' => $target->getKey()]))->once();

        $this->get(route('filament-impersonate.leave'))->assertRedirect(UserResource::getUrl('index'));

        $this->assertFalse(Impersonation::isImpersonating());
        $this->assertSame($impersonator->getKey(), auth()->id());
        Log::shouldHaveReceived('info')->with('Impersonation ended.', \Mockery::subset(['impersonator_id' => $impersonator->getKey()]))->once();
    }

    public function test_edit_header_action_signs_in_as_the_user(): void
    {
        $target = $this->userWithRole('pembaca');
        $this->actingAs($this->impersonator());

        Livewire::test(EditUser::class, ['record' => $target->getKey()])
            ->assertActionVisible('impersonate')
            ->callAction('impersonate');

        $this->assertSame($target->getKey(), auth()->id());
    }

    public function test_leave_ends_the_session_when_the_impersonator_was_deactivated_meanwhile(): void
    {
        $impersonator = $this->impersonator();
        $target = $this->userWithRole('pembaca');
        $this->actingAs($impersonator);

        Livewire::test(ListUsers::class)->callAction(TestAction::make('impersonate')->table($target));
        $impersonator->forceFill(['deactivated_at' => now()])->save();

        $this->get(route('filament-impersonate.leave'))->assertRedirect(Filament::getLoginUrl());

        $this->assertGuest();
        $this->assertFalse(Impersonation::isImpersonating());
    }

    public function test_banner_shows_both_accounts_while_impersonating_and_is_absent_otherwise(): void
    {
        $impersonator = $this->impersonator();
        $target = $this->userWithRole('pembaca');

        $this->actingAs($target)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('id="impersonate-banner"', false)
            ->assertDontSee('Kembali ke akun saya');

        $this->actingAs($impersonator);
        Livewire::test(ListUsers::class)->callAction(TestAction::make('impersonate')->table($target));

        $this->get('/admin')
            ->assertOk()
            ->assertSee('id="impersonate-banner"', false)
            ->assertSeeInOrder([
                'Anda sedang masuk sebagai',
                $target->name,
                'Akun Anda:',
                $impersonator->name,
                route('filament-impersonate.leave'),
                'Kembali ke akun saya',
            ]);
    }
}
