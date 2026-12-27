<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tardis\Database\Seeders\PermissionSeeder;
use Tardis\Menu\MenuManager;
use Tardis\Menu\MenuOverlay;
use Tardis\Models\ActivityLog;
use Tardis\Models\Permission;
use Tardis\Models\Role;
use Tardis\Plugins\PluginManager;
use Tests\Browser\Support\BrowserUser;

/*
 * Problems found by trying every screen in a real browser: actions that did
 * nothing, or failed without telling the user.
 */
beforeEach(function () {
    $this->artisan('migrate');
    (new PermissionSeeder)->run();

    config()->set('tardis.media.disk', 'public');
    config()->set('tardis.media.path', 'media');
    Storage::fake('public');
    app(MenuOverlay::class)->reset();
});

afterEach(fn () => app(MenuOverlay::class)->reset());

test('a closed modal does not carry the class that locks page scrolling', function () {
    $html = Blade::render('<x-tardis::modal name="confirm">Really?</x-tardis::modal>');

    expect($html)->toContain('class="modal"')->toContain("'modal-open': open");
});

test('the header theme button is an Alpine component, so its click handler runs', function () {
    $html = Blade::render('<x-tardis::admin-header />');

    expect($html)->toMatch('/<button[^>]*\sx-data[^>]*\$store\.theme\.cycle\(\)/');
});

test('a form tab gives up its active class when another tab is chosen', function () {
    $source = file_get_contents(__DIR__.'/../../resources/views/components/form-tabs.blade.php');

    // A string binding never removes the class the server rendered.
    expect($source)->not->toContain("? 'tab-active' : ''\"\n                    :class=\"active ===")
        ->and($source)->toContain("'tab-active': active ===");
});

test('creating a permission shows what is wrong with the input', function () {
    Permission::create(['name' => 'Taken', 'slug' => 'taken slug']);

    Livewire::test('tardis::pages.permissions')
        ->set('showAddModal', true)
        ->call('createPermission')
        ->assertSee('The '.strtolower(__('tardis::permissions.permission_name')).' field is required.')
        ->set('newName', 'Again')
        ->set('newSlug', 'taken slug')
        ->call('createPermission')
        ->assertSee('has already been taken')
        ->assertSeeHtml('type="submit"');
});

test('creating a role shows what is wrong with the input', function () {
    Livewire::test('tardis::pages.roles')
        ->set('showAddModal', true)
        ->call('createRole')
        ->assertSee('field is required')
        ->assertSeeHtml('type="submit"');
});

test('only permissions that can be deleted offer the delete button', function () {
    $core = Permission::where('group', 'admin')->firstOrFail();
    $own = Permission::create(['name' => 'Mine', 'slug' => 'my own']);

    Livewire::test('tardis::pages.permissions')
        ->assertDontSeeHtml("confirmDelete({$core->id})")
        ->assertSeeHtml("confirmDelete({$own->id})");
});

test('role buttons that show only an icon have a name', function () {
    Role::create(['name' => 'Editor', 'slug' => 'editor']);

    $html = Livewire::test('tardis::pages.roles')->html();

    expect($html)->toContain('aria-label="'.__('tardis::roles.edit_role_permissions').'"')
        ->toContain('aria-label="'.__('tardis::roles.delete_role').'"');
});

test('the system page offers to run the checks again', function () {
    Livewire::test('tardis::pages.system')->assertSee(__('tardis::system.run_checks'));
});

test('no screen passes the page header a slot it does not render', function () {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        preg_match_all('/<x-tardis::page-header(?:(?!\/>|<\/x-tardis::page-header>).)*<\/x-tardis::page-header>/s', file_get_contents($file->getPathname()), $headers);

        foreach ($headers[0] as $header) {
            expect($header)->not->toMatch('/<x-slot(:actions| name="actions")/', $file->getPathname());
        }
    }
});

test('an unknown icon is refused in the menu builder', function () {
    Livewire::test('tardis::pages.menu-builder')
        ->set('linkTitle', 'Docs')
        ->set('linkUrl', '/docs')
        ->set('linkIcon', 'no-such-icon')
        ->call('addLink')
        ->assertHasErrors('linkIcon');

    expect(app(MenuOverlay::class)->custom())->toBe([]);
});

test('a stored link with an unknown icon falls back instead of breaking every page', function () {
    app(MenuOverlay::class)->addCustom(['title' => 'Docs', 'url' => '/docs', 'icon' => 'no-such-icon']);

    app()->forgetInstance(MenuManager::class);
    $menu = app(MenuManager::class);
    $menu->collectFromPlugins(app(PluginManager::class));

    $link = $menu->all()->first(fn ($item) => $item->resolvedTitle() === 'Docs');

    expect($link->icon)->toBe('heroicon-o-link');
});

test('a refused upload says why and leaves no upload in progress', function () {
    Livewire::test('tardis::pages.media-browser')
        ->set('newUploads', [UploadedFile::fake()->create('evil.php', 1, 'text/x-php')])
        ->assertHasErrors()
        ->assertSet('newUploads', [])
        ->assertSee('evil.php')
        ->assertDontSee(trans_choice('tardis::media.uploading', 1, ['count' => 1]));

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('renaming a file does not overwrite another one', function () {
    Storage::disk('public')->put('media/a.jpg', 'first');
    Storage::disk('public')->put('media/b.jpg', 'second');

    Livewire::test('tardis::pages.media-browser')
        ->call('confirmRename', 'a.jpg')
        ->set('renameNewName', 'b.jpg')
        ->call('renameFile')
        ->assertHasErrors('renameNewName');

    expect(Storage::disk('public')->get('media/a.jpg'))->toBe('first')
        ->and(Storage::disk('public')->get('media/b.jpg'))->toBe('second');
});

test('the info panel follows a rename and closes on delete', function () {
    Storage::disk('public')->put('media/a.jpg', 'x');

    $page = Livewire::test('tardis::pages.media-browser')
        ->call('showFileInfo', 'a.jpg')
        ->call('confirmRename', 'a.jpg')
        ->set('renameNewName', 'c.jpg')
        ->call('renameFile')
        ->assertHasNoErrors();

    expect($page->get('infoFile')['relative_path'])->toBe('c.jpg');

    $page->call('confirmDelete', 'c.jpg')->call('deleteFile')->assertSet('infoFile', null);
});

test('the media delete dialog title is translated', function () {
    app()->setLocale('tr');
    Storage::disk('public')->put('media/a.jpg', 'x');

    Livewire::test('tardis::pages.media-browser')
        ->call('confirmDelete', 'a.jpg')
        ->assertDontSee('Delete File')
        ->assertSee(__('tardis::media.delete_file'));
});

test('list pagination uses the theme colours and names its buttons', function () {
    $paginator = new LengthAwarePaginator(range(1, 10), 200, 10, 5);
    $html = view('tardis::partials.pagination', ['paginator' => $paginator, 'elements' => [[4 => '#', 5 => '#', 6 => '#'], '...', [20 => '#']]])->render();

    expect($html)->toContain('join-item')->not->toContain('bg-white')
        ->toContain("gotoPage(6, 'page')")
        ->toContain('aria-current="page"')
        ->toContain('aria-label="'.__('tardis::media.next_page').'"');
});

test('a setting error names the setting', function () {
    $setting = collect(Tardis\Facades\Tardis::settings()->all())->first(fn ($s) => str_contains((string) (is_array($s->validation) ? implode('|', $s->validation) : $s->validation), 'required'));

    Livewire::test('tardis::pages.settings')
        ->set('values.'.$setting->group.'.'.$setting->key, '')
        ->call('save')
        ->assertDispatched('settings-errors', fn ($event, $params) => ! str_contains(implode(' ', $params['errors']), 'The value field'))
        ->assertHasErrors('values.'.$setting->group.'.'.$setting->key);
});

test('the export dialog copies without a broken selector', function () {
    Livewire::test('tardis::pages.settings')
        ->call('openExportModal')
        ->assertDontSeeHtml('model=exportJson]')
        ->assertSeeHtml('x-ref="exportJson"');
});

test('the theme name pattern is valid for the regular expression flag browsers use', function () {
    // Browsers compile pattern with the v flag, where a trailing dash in a class must be escaped.
    Livewire::test('tardis::pages.theme-editor')->assertSeeHtml('pattern="[a-z0-9][a-z0-9\-]*"');
});

test('the activity log shows who did it', function () {
    Schema::dropIfExists('users');
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('email');
    });
    DB::table('users')->insert(['id' => 7, 'name' => 'Grace Hopper', 'email' => 'grace@example.test']);
    config()->set('auth.providers.users.model', BrowserUser::class);

    DB::table(ActivityLog::TABLE)->insert([
        ['action' => 'created', 'model_type' => 'x', 'model_id' => 1, 'user_id' => 7, 'created_at' => now()],
        ['action' => 'created', 'model_type' => 'x', 'model_id' => 2, 'user_id' => 99, 'created_at' => now()],
    ]);

    Livewire::test('tardis::pages.activity-log')->assertSee('Grace Hopper')->assertSee('99');
});

test('media, image and file settings open the media library', function (string $type) {
    Livewire::test('tardis::pages.settings')
        ->set('newKey', 'logo')->set('newGroup', 'brand')->set('newName', 'Logo')->set('newType', $type)
        ->call('createSetting')
        ->assertHasNoErrors()
        ->call('setActiveGroup', 'brand')
        // Without this event the button is drawn but does nothing.
        ->assertSeeHtml("\$dispatch('media-picker-open', { model: 'values.brand.logo'")
        ->assertSeeLivewire('tardis::components.media-picker');
})->with(['media_picker', 'image', 'file']);

test('no confirmation question is written in English in a view', function () {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/views')) as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php')) {
            expect(file_get_contents($file->getPathname()))->not->toMatch('/wire:confirm="[A-Za-z]/', $file->getPathname());
        }
    }
});

test('escape in the crop confirmation closes it and keeps the selection', function () {
    $source = file_get_contents(__DIR__.'/../../resources/views/livewire/pages/media-edit/media-edit-crop.blade.php');

    // Two window listeners would both run: the dialog closed and the selection was lost.
    expect(substr_count($source, 'keydown.escape.window'))->toBe(1)
        ->and($source)->toContain('confirmOpen ? confirmOpen = false : clear()');
});

test('the reset form says when the two passwords differ', function () {
    Livewire::test('tardis::pages.reset-password', ['token' => 'abc'])
        ->set('email', 'ada@example.test')
        ->set('password', 'long-enough-1')
        ->set('passwordConfirmation', 'something-else')
        ->call('resetPassword')
        ->assertHasErrors('passwordConfirmation')
        ->assertSee('must match');
});

test('the panel header leaves the page heading to the page', function () {
    // The title in the bar and the page's own heading made two h1 per page.
    expect(Blade::render('<x-tardis::admin-header title="Products" />'))->toContain('Products')->not->toContain('<h1');
});

test('every menu builder change tells the page to refresh its sidebar', function () {
    $page = Livewire::test('tardis::pages.menu-builder')
        ->set('linkTitle', 'Docs')->set('linkUrl', '/docs')
        ->call('addLink')->assertDispatched('tardis-menu-changed');

    $id = collect(app(MenuOverlay::class)->custom())->keys()->first();
    $page->call('toggle', (string) $id)->assertDispatched('tardis-menu-changed')
        ->call('resetMenu')->assertDispatched('tardis-menu-changed');
});
