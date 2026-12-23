<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Settings\SettingsManager;

class AdminPanelSettingsUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::dropIfExists('users');
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name')->nullable();
        $table->string('email')->nullable();
        $table->string('password')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    $this->actingAs(AdminPanelSettingsUser::create([
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'password' => 'x',
    ]));

    $this->settingsFile = storage_path('tardis/settings/settings.json');
    File::delete($this->settingsFile);
    app()->forgetInstance(SettingsManager::class);
});

afterEach(function () {
    File::delete($this->settingsFile ?? storage_path('tardis/settings/settings.json'));
    app()->forgetInstance(SettingsManager::class);
});

test('admin title setting is used in the admin layout and header', function () {
    app(SettingsManager::class)->set('admin.title', 'My Control Room');

    $html = $this->get('/admin/dashboard')->assertOk()->getContent();

    expect($html)->toContain('My Control Room')
        ->and($html)->toContain('<title>')
        ->and($html)->toContain(' - My Control Room</title>');
});

test('admin title setting is used on the login page', function () {
    auth()->logout();

    app(SettingsManager::class)->set('admin.title', 'My Control Room');

    $html = $this->get('/admin/login')->assertOk()->getContent();

    expect($html)->toContain(' - My Control Room</title>')
        ->and($html)->toContain('My Control Room</h1>');
});

test('sidebar title and description settings are shown in the sidebar', function () {
    app(SettingsManager::class)->set('admin.sidebar-title', 'Acme Ops');
    app(SettingsManager::class)->set('admin.sidebar-description', 'Mission Control');

    $html = $this->get('/admin/dashboard')->assertOk()->getContent();

    expect($html)->toContain('Acme Ops')
        ->and($html)->toContain('Mission Control');
});

test('admin icon size setting is applied to sidebar menu icons', function () {
    app(SettingsManager::class)->set('admin.icon-size', 7);

    $html = $this->get('/admin/dashboard')->assertOk()->getContent();

    expect($html)->toContain('width: calc(var(--spacing) * 7); height: calc(var(--spacing) * 7)');
});

test('missing admin settings fall back to the current translations and icon size', function () {
    File::ensureDirectoryExists(dirname($this->settingsFile));
    File::put($this->settingsFile, '[]');
    app()->forgetInstance(SettingsManager::class);

    $html = $this->get('/admin/dashboard')->assertOk()->getContent();

    expect($html)->toContain(' - '.__('tardis::shell.brand.name').'</title>')
        ->and($html)->toContain(__('tardis::shell.brand.name'))
        ->and($html)->toContain(__('tardis::shell.brand.panel'))
        ->and($html)->not->toContain('width: calc(var(--spacing) *');
})->skip(onDatabaseState(), 'reads and writes the state file itself');

test('missing admin title falls back on the login page', function () {
    auth()->logout();

    File::ensureDirectoryExists(dirname($this->settingsFile));
    File::put($this->settingsFile, '[]');
    app()->forgetInstance(SettingsManager::class);

    $html = $this->get('/admin/login')->assertOk()->getContent();

    expect($html)->toContain(' - '.__('tardis::shell.brand.name').'</title>')
        ->and($html)->toContain(__('tardis::shell.brand.admin').'</h1>');
})->skip(onDatabaseState(), 'reads and writes the state file itself');

test('preset values keep the built-in name and icon size', function () {
    // Nothing saved: the shipped preset is served, and must not change the panel.
    $html = $this->get(route('tardis.dashboard'))->assertOk()->getContent();

    expect($html)->toContain(__('tardis::shell.brand.panel'))
        ->toContain('w-5 h-5 shrink-0')
        ->not->toContain('calc(var(--spacing)');
});

test('a value changed from the preset is used', function () {
    app(SettingsManager::class)->set('admin.sidebar-title', 'Acme Console');
    app(SettingsManager::class)->set('admin.icon-size', 5);

    $html = $this->get(route('tardis.dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Acme Console')->not->toContain('calc(var(--spacing)');
});

test('the settings header actions wrap on a phone', function () {
    $html = $this->get('/admin/settings')->assertOk()->getContent();

    expect($html)->toContain('class="flex flex-wrap items-center justify-between gap-4 mb-6"')
        ->and($html)->toContain('class="flex flex-wrap gap-2"');
});

test('saving invalid settings dispatches an error event instead of saved', function () {
    app(SettingsManager::class)->create([
        'key' => 'required_value',
        'group' => 'test',
        'type' => 'text',
        'name' => 'Required value',
        'value' => 'ok',
        'validation' => ['required'],
    ]);

    $component = Livewire::test('tardis::pages.settings');

    $component->set('values.test.required_value', '')
        ->call('save')
        ->assertDispatched('settings-errors')
        ->assertNotDispatched('settings-saved');

    $component->set('values.test.required_value', 'filled')
        ->call('save')
        ->assertDispatched('settings-saved')
        ->assertNotDispatched('settings-errors');
})->skip(onDatabaseState(), 'reads and writes the state file itself');

test('Ctrl+S waits for the save result before showing a toast', function () {
    $html = $this->get('/admin/settings')->assertOk()->getContent();

    expect($html)->toContain("\$wire.\$on('settings-saved'")
        ->and($html)->toContain("\$wire.\$on('settings-errors'")
        ->and($html)->not->toMatch('/\$wire\.save\(\);\s*showNotification/');
});
