<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Browser\Support\BrowserUser;

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });

    config()->set('auth.providers.users.model', BrowserUser::class);
    $this->path = sys_get_temp_dir().'/tardis-browser-'.uniqid();
    config()->set('tardis.bread.path', $this->path);

    BrowserUser::create(['name' => 'Ada', 'email' => 'ada@example.test', 'password' => Hash::make('correct horse')]);
});

afterEach(fn () => File::deleteDirectory($this->path));

/*
 * One test that signs in (see BreadFlowTest): Escape and the theme button are
 * wired in JavaScript only, which no Livewire::test() call exercises.
 */
test('escape closes a dialog and the header button changes the theme', function () {
    $page = visit('/admin/login')
        ->type('#email', 'ada@example.test')
        ->type('#password', 'correct horse')
        ->press(__('tardis::auth.log_in'))
        ->assertPathIs('/admin/dashboard');

    $before = $page->script('document.documentElement.dataset.theme');
    $page->click('header button[aria-label="'.__('tardis::shell.toggle_theme').'"]');
    $page->click('header button[aria-label="'.__('tardis::shell.toggle_theme').'"]');

    expect($page->script('window.Alpine.store("theme").mode'))->not->toBeNull()
        ->and($page->script('document.documentElement.dataset.theme'))->not->toBe($before);

    $page->navigate('/admin/media')
        ->click(__('tardis::media.create_folder'))
        ->assertSee(__('tardis::media.create_new_folder'))
        ->keys('.modal-box input', 'Escape')
        ->wait(1)
        ->assertDontSee(__('tardis::media.create_new_folder'))
        ->assertNoJavaScriptErrors();
});
