<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tardis\Auth\Abilities;
use Tardis\Auth\Impersonation;
use Tardis\Auth\RoleAuthorizationPlugin;
use Tardis\Auth\TwoFactor\Totp;
use Tardis\Auth\TwoFactor\TwoFactorAuthentication;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Models\Permission;
use Tardis\Models\Role;
use Tardis\Plugins\PluginManager;
use Tardis\Settings\SettingsManager;

class TwoFactorRequirementUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

beforeEach(function () {
    // A code is only valid around its own 30-second step: hold the clock still.
    $this->freezeTime();

    Schema::dropIfExists('users');
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', TwoFactorRequirementUser::class);
    $this->artisan('migrate');

    $manager = app(PluginManager::class);
    $manager->register('tardis-authorization', RoleAuthorizationPlugin::class);
    $manager->enableByDefault('tardis-authorization');

    $this->seed(PermissionSeeder::class);

    $role = Role::create(['name' => 'Staff', 'slug' => 'staff-2fa']);
    $role->permissions()->attach(Permission::where('slug', Abilities::ACCESS)->value('id'));

    $this->user = TwoFactorRequirementUser::create([
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'password' => Hash::make('secret-pass'),
    ]);

    DB::table('tardis_role_user')->insert(['role_id' => $role->id, 'user_id' => $this->user->id]);
});

function confirmTwoFactorFor(TwoFactorRequirementUser $user): void
{
    $service = app(TwoFactorAuthentication::class);
    $seed = $service->start($user);
    $service->confirm($user, Totp::code($seed, Totp::currentStep() - 1));
}

test('a panel request redirects users without two-factor to the profile when required', function () {
    app(SettingsManager::class)->set('auth.two-factor', true);

    $this->actingAs($this->user)
        ->get(route('tardis.dashboard'))
        ->assertRedirect(route('tardis.profile'))
        ->assertSessionHas('warning', __('tardis::profile.two_factor_required'));
});

test('the profile page, logout and assets are reachable while two-factor is required', function () {
    app(SettingsManager::class)->set('auth.two-factor', true);
    app(SettingsManager::class)->set('auth.redirect-after-logout', '/goodbye');

    $this->actingAs($this->user)->get(route('tardis.profile'))->assertOk();
    $this->actingAs($this->user)->post(route('tardis.logout'))->assertRedirect(url('/goodbye'));
    $this->actingAs($this->user)->get(route('tardis.assets', ['hash' => str_repeat('a', 16), 'extension' => 'css']))->assertNotFound();
});

test('a user with confirmed two-factor is not redirected when required', function () {
    app(SettingsManager::class)->set('auth.two-factor', true);
    confirmTwoFactorFor($this->user);

    $this->actingAs($this->user)
        ->get(route('tardis.dashboard'))
        ->assertOk();
});

test('users are not redirected when the two-factor requirement is off', function () {
    app(SettingsManager::class)->set('auth.two-factor', false);

    $this->actingAs($this->user)
        ->get(route('tardis.dashboard'))
        ->assertOk();
});

test('the two-factor requirement does nothing when two-factor is disabled in config', function () {
    config()->set('tardis.two_factor.enabled', false);
    app(SettingsManager::class)->set('auth.two-factor', true);

    $this->actingAs($this->user)
        ->get(route('tardis.dashboard'))
        ->assertOk();
});

test('the two-factor requirement is skipped while impersonating', function () {
    app(SettingsManager::class)->set('auth.two-factor', true);

    $this->actingAs($this->user)
        ->withSession([Impersonation::SESSION_KEY => ['id' => 999, 'guard' => 'web']])
        ->get(route('tardis.dashboard'))
        ->assertOk();
});
