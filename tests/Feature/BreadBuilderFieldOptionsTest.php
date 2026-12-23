<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\Sources\JsonBreadSource;

class BuilderOptionsPost extends Model
{
    protected $table = 'builder_options_posts';

    protected $fillable = ['title', 'status', 'cover'];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::dropIfExists('builder_options_posts');
    Schema::create('builder_options_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('status')->nullable();
        $table->string('cover')->nullable();
    });

    $this->path = sys_get_temp_dir().'/tardis-builder-options-'.uniqid();
    $this->source = new JsonBreadSource($this->path);
    app()->instance(JsonBreadSource::class, $this->source);
});

afterEach(fn () => File::deleteDirectory($this->path));

function builderOptionsBread(array $fieldOverride = []): array
{
    return [
        'slug' => 'builder-options-posts',
        'model' => BuilderOptionsPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            'title' => array_replace([
                'name' => 'title',
                'type' => 'text',
                'label' => 'Title',
                'required' => false,
                'browse' => true,
                'read' => true,
                'edit' => true,
                'add' => true,
                'validation' => ['required'],
            ], $fieldOverride),
            'status' => [
                'name' => 'status',
                'type' => 'select',
                'label' => 'Status',
                'required' => false,
                'browse' => true,
                'read' => true,
                'edit' => true,
                'add' => true,
                'validation' => [],
                'options' => ['draft' => 'Draft', 'published' => 'Published'],
            ],
        ],
        'layout' => [
            'browse' => [
                'title' => ['visible' => true, 'sortable' => true, 'searchable' => false],
                'status' => ['visible' => true, 'sortable' => true, 'searchable' => false],
            ],
            'read' => ['title', 'status'],
            'edit' => [],
            'field_order' => ['title', 'status'],
        ],
    ];
}

test('the field options drawer opens from step 2 with a cog button per row', function () {
    $component = Livewire::test('tardis::pages.bread-builder')
        ->set('model', BuilderOptionsPost::class)
        ->call('detectFields')
        ->assertSet('step', 2);

    expect($component->html())->toContain('openFieldOptions(');

    $component->call('openFieldOptions', 'title')
        ->assertSet('drawerField', 'title')
        ->assertSee(__('tardis::builder.validation_rules'))
        ->assertSee(__('tardis::builder.more_settings'));
});

test('select options are edited as value:Label lines and shown back the same way', function () {
    $this->source->save(builderOptionsBread());

    $component = Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'status')
        ->assertSet('optionsText', "draft:Draft\npublished:Published");

    $component->set('optionsText', "draft:Draft\narchived:Archived\nplain")
        ->call('save')
        ->assertHasNoErrors();

    expect($this->source->find('builder-options-posts')->fields['status']['options'])->toBe([
        'draft' => 'Draft',
        'archived' => 'Archived',
        'plain' => 'plain',
    ]);

    Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'status')
        ->assertSet('optionsText', "draft:Draft\narchived:Archived\nplain");

    // The options textarea is only offered for choice fields.
    Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'title')
        ->assertDontSeeHtml('id="drawer-field-options"');
});

test('the validation rules input edits the full rule list and the max checkbox stores max:255', function () {
    $bread = builderOptionsBread(['validation' => ['required', 'max:10']]);
    $this->source->save($bread);

    $component = Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'title')
        ->assertSet('rulesText', "required\nmax:10")
        ->set('rulesText', "required\nmax:255\nregex:/a|b/");

    expect($component->get('fieldConfig.title.validation'))->toBe(['required', 'max:255', 'regex:/a|b/']);

    $component->call('save')->assertHasNoErrors();
    expect($this->source->find('builder-options-posts')->fields['title']['validation'])
        ->toBe(['required', 'max:255', 'regex:/a|b/']);

    $component = Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->set('fieldConfig.title.validation', ['required', 'max:10']);

    $component->call('toggleValidationRule', 'title', 'max');
    expect($component->get('fieldConfig.title.validation'))->toBe(['required']);

    $component->call('toggleValidationRule', 'title', 'max');
    expect($component->get('fieldConfig.title.validation'))->toBe(['required', 'max:255']);

    $component->call('toggleValidationRule', 'title', 'unique');
    expect($component->get('fieldConfig.title.validation'))->toBe(['required', 'max:255', 'unique']);

    $component->call('toggleValidationRule', 'title', 'unique');
    expect($component->get('fieldConfig.title.validation'))->toBe(['required', 'max:255']);
});

test('more settings JSON edits uncontrolled keys, refuses name/type changes and preserves key order', function () {
    $field = [
        'name' => 'cover',
        'type' => 'image',
        'label' => 'Cover',
        'required' => false,
        'browse' => true,
        'read' => true,
        'edit' => true,
        'add' => true,
        'validation' => [],
        'directory' => 'uploads',
        'mimes' => ['jpg'],
        'thumbnails' => [['name' => 'small', 'width' => 100]],
        'custom_first' => 'kept',
    ];
    $bread = builderOptionsBread();
    $bread['fields']['cover'] = $field;
    $this->source->save($bread);

    $component = Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'cover');

    $json = json_decode($component->get('moreSettingsJson'), true);
    expect($json)->toBe([
        'directory' => 'uploads',
        'mimes' => ['jpg'],
        'thumbnails' => [['name' => 'small', 'width' => 100]],
        'custom_first' => 'kept',
    ]);

    $component->set('moreSettingsJson', '{"directory":"media","mimes":["png"],"thumbnails":[{"name":"small"}],"quality":80,"name":"hacked","type":"file"}')
        ->assertHasNoErrors();

    $updated = $component->get('fieldConfig.cover');

    expect($updated['name'])->toBe('cover')
        ->and($updated['type'])->toBe('image')
        ->and($updated['directory'])->toBe('media')
        ->and($updated['quality'])->toBe(80)
        ->and(array_keys($updated))->toBe([
            'name', 'type', 'label', 'required', 'browse', 'read', 'edit', 'add',
            'validation', 'directory', 'mimes', 'thumbnails', 'quality',
        ]);
});

test('invalid more settings JSON shows an error and is not saved', function () {
    $bread = builderOptionsBread();
    $bread['fields']['cover'] = [
        'name' => 'cover', 'type' => 'image', 'label' => 'Cover', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true,
        'directory' => 'uploads',
    ];
    $this->source->save($bread);

    $component = Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'cover')
        ->set('moreSettingsJson', '{not json')
        ->assertHasErrors('moreSettingsJson');

    expect($component->get('fieldConfig.cover.directory'))->toBe('uploads');

    $component->call('save')
        ->assertHasErrors('moreSettingsJson');

    expect($this->source->find('builder-options-posts')->fields['cover'])->toBe([
        'name' => 'cover', 'type' => 'image', 'label' => 'Cover', 'browse' => true, 'read' => true, 'edit' => true, 'add' => true,
        'directory' => 'uploads',
    ]);

    // An array is not a JSON object either.
    $component->set('moreSettingsJson', '["no"]')->assertHasErrors('moreSettingsJson');
});

test('opening and saving an existing definition keeps every field key and its order', function () {
    $field = [
        'name' => 'title',
        'type' => 'text',
        'label' => 'Title',
        'required' => false,
        'browse' => true,
        'read' => true,
        'edit' => true,
        'add' => true,
        'validation' => ['required'],
        'help' => 'A help text',
        'inline' => true,
        'translatable' => true,
        'custom_key' => ['a' => 1],
    ];
    $bread = builderOptionsBread($field);
    $this->source->save($bread);

    Livewire::test('tardis::pages.bread-builder', ['slug' => 'builder-options-posts'])
        ->call('openFieldOptions', 'title')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->source->find('builder-options-posts')->fields['title'])->toBe($field)
        ->and(array_keys($this->source->find('builder-options-posts')->fields['title']))->toBe(array_keys($field));
});
