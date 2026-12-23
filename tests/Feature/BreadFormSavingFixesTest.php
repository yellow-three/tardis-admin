<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tardis\Bread\BreadManager;
use Tardis\Bread\BreadSaver;
use Tardis\Bread\DefinitionHealth;
use Tardis\Bread\FieldValidationRules;
use Tardis\Bread\MissingColumnsException;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Diagnostics\DoctorReport;
use Tardis\Formfields\FormfieldManager;

class FormSavingPost extends Model
{
    protected $table = 'form_saving_posts';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'published_at' => 'datetime',
        'published_on' => 'date',
        'starts_at' => 'datetime',
        'tags' => 'array',
        'choices' => 'array',
    ];

    public function categories()
    {
        return $this->belongsToMany(FormSavingCategory::class, 'form_saving_post_category', 'post_id', 'category_id');
    }
}

class FormSavingCategory extends Model
{
    protected $table = 'form_saving_categories';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::dropIfExists('form_saving_post_category');
    Schema::dropIfExists('form_saving_posts');
    Schema::dropIfExists('form_saving_categories');

    Schema::create('form_saving_categories', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    Schema::create('form_saving_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('email')->nullable();
        $table->decimal('price', 8, 2)->default(0);
        $table->date('published_on')->nullable();
        $table->dateTime('published_at')->nullable();
        $table->dateTime('starts_at')->nullable();
        $table->time('alarm_at')->nullable();
        $table->json('tags')->nullable();
        $table->json('choices')->nullable();
        $table->string('color')->nullable();
        $table->string('plain_tags')->nullable();
    });

    Schema::create('form_saving_post_category', function (Blueprint $table) {
        $table->unsignedBigInteger('post_id');
        $table->unsignedBigInteger('category_id');
    });

    $this->breadPath = sys_get_temp_dir().'/tardis-form-saving-'.uniqid();
    app()->instance(JsonBreadSource::class, $this->source = new JsonBreadSource($this->breadPath));

    $this->source->save([
        'slug' => 'posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required']],
            ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'validation' => ['nullable']],
            ['name' => 'price', 'type' => 'number', 'label' => 'Price', 'validation' => ['nullable']],
            ['name' => 'published_on', 'type' => 'date', 'label' => 'Published on', 'validation' => ['nullable']],
            ['name' => 'published_at', 'type' => 'datetime', 'label' => 'Published at', 'validation' => ['nullable']],
            ['name' => 'alarm_at', 'type' => 'time', 'label' => 'Alarm at', 'validation' => ['nullable']],
            ['name' => 'tags', 'type' => 'tags', 'label' => 'Tags', 'validation' => ['nullable']],
            ['name' => 'choices', 'type' => 'checkbox', 'label' => 'Choices', 'options' => ['a' => 'A', 'b' => 'B'], 'validation' => ['nullable']],
            ['name' => 'color', 'type' => 'color', 'label' => 'Color', 'validation' => ['nullable']],
            ['name' => 'plain_tags', 'type' => 'tags', 'label' => 'Plain tags', 'validation' => ['nullable']],
            ['name' => 'categories', 'type' => 'belongs_to_many', 'label' => 'Categories', 'relation' => 'categories', 'model' => FormSavingCategory::class, 'label_column' => 'name', 'validation' => ['nullable']],
        ],
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->breadPath);
});

test('belongs_to_many create form initializes empty selection and stores only checked ids', function () {
    $a = FormSavingCategory::create(['name' => 'A']);
    $b = FormSavingCategory::create(['name' => 'B']);

    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts']);
    $component->assertSet('form.categories', []);

    $component
        ->set('form.title', 'Hello')
        ->set('form.categories', [$b->id])
        ->call('save')
        ->assertHasNoErrors();

    $post = FormSavingPost::where('title', 'Hello')->firstOrFail();
    expect(DB::table('form_saving_post_category')->where('post_id', $post->id)->pluck('category_id')->all())->toBe([$b->id]);
});

test('belongs_to_many ignores boolean submitted value', function () {
    $a = FormSavingCategory::create(['name' => 'A']);
    $post = FormSavingPost::create(['title' => 'T']);

    $field = app(FormfieldManager::class)->make('belongs_to_many', 'categories');
    $field->relation = 'categories';

    $field->stored(true, $post);

    expect(DB::table('form_saving_post_category')->count())->toBe(0);
});

test('date and datetime fields format cast values for edit forms', function () {
    $post = FormSavingPost::create([
        'title' => 'Dated',
        'published_on' => '2026-12-24 00:00:00',
        'published_at' => '2026-12-24 15:30:00',
        'alarm_at' => '07:05:00',
    ]);

    $fresh = FormSavingPost::findOrFail($post->id);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->assertSet('form.published_on', '2026-12-24')
        ->assertSet('form.published_at', '2026-12-24T15:30')
        ->assertSet('form.alarm_at', '07:05');
});

test('datetime field keeps non-zero seconds for edit forms', function () {
    $post = FormSavingPost::create([
        'title' => 'Seconds',
        'published_at' => '2026-12-24 15:30:45',
    ]);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->assertSet('form.published_at', '2026-12-24T15:30:45');
});

test('time inputs accept the seconds the edit form fills in', function () {
    $post = FormSavingPost::create([
        'title' => 'Seconds',
        'published_at' => '2026-12-24 15:30:45',
        'alarm_at' => '07:05:09',
    ]);

    // Without a step a browser only accepts whole minutes, so it refuses to
    // submit a form that already holds a value with seconds.
    $html = Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])->html();

    expect($html)->toMatch('/<input type="datetime-local"[^>]*step="any"/')
        ->toMatch('/<input type="time"[^>]*step="any"/');
});

test('an inline number input accepts decimals', function () {
    $definition = $this->source->find('posts')->toArray();
    $definition['fields'] = array_map(
        fn (array $field) => $field['name'] === 'price' ? [...$field, 'browse' => true, 'edit' => true, 'inline' => true] : $field,
        $definition['fields'],
    );
    $this->source->save($definition);
    FormSavingPost::create(['title' => 'Priced', 'price' => 12.5]);

    $html = Livewire::test('tardis::pages.bread.index', ['slug' => 'posts'])->html();

    expect($html)->toMatch('/<input[^>]*type="number"[^>]*step="any"[^>]*data-inline-input/');
});

test('unique rule without ignore allows updating the same record', function () {
    $first = FormSavingPost::create(['title' => 'A', 'email' => 'a@example.com']);
    $second = FormSavingPost::create(['title' => 'B', 'email' => 'b@example.com']);

    $rules = FieldValidationRules::for([
        ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'validation' => ['required', 'unique:form_saving_posts,email']],
    ], ['email' => 'a@example.com'], null, 'edit', $first);

    $validator = validator(['form' => ['email' => 'a@example.com']], $rules);
    expect($validator->fails())->toBeFalse();
});

test('bare unique rule is completed and ignores edited record', function () {
    $post = FormSavingPost::create(['title' => 'A', 'email' => 'a@example.com']);

    $rules = FieldValidationRules::for([
        ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'validation' => ['required', 'unique'], 'model_class' => FormSavingPost::class],
    ], ['email' => 'a@example.com'], null, 'edit', $post);

    expect($rules['form.email'])->toContain('required');
    $unique = collect($rules['form.email'])->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'unique:'));
    expect($unique)->toBeString()->toContain('form_saving_posts')->toContain('email')->toContain((string) $post->id);

    $validator = validator(['form' => ['email' => 'a@example.com']], $rules);
    expect($validator->fails())->toBeFalse();
});

test('parameterless non-unique rule is dropped instead of crashing', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'max']],
    ], ['title' => 'ok'], null, 'add');

    expect($rules['form.title'])->toBe(['required']);
    $validator = validator(['form' => ['title' => 'ok']], $rules);
    expect($validator->fails())->toBeFalse();
});

test('create omits null for NOT NULL column with database default', function () {
    $model = app(BreadSaver::class)->create('posts', FormSavingPost::class, [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'price', 'type' => 'number'],
    ], ['title' => 'No price', 'price' => null]);

    expect((float) $model->fresh()->price)->toBe(0.0);
});

test('update rejects null for NOT NULL column with database default', function () {
    $post = FormSavingPost::create(['title' => 'Has price', 'price' => 5]);

    expect(fn () => app(BreadSaver::class)->update('posts', $post, [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'price', 'type' => 'number'],
    ], ['title' => 'Has price', 'price' => null]))->toThrow(MissingColumnsException::class);
});

test('validation attributes use the field label instead of form.name', function () {
    $this->source->save([
        'slug' => 'posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Başlık', 'validation' => ['required']],
        ],
    ]);

    Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->set('form.title', '')
        ->call('save')
        ->assertHasErrors(['form.title']);

    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->set('form.title', '')
        ->call('save');

    $errors = $component->errors()->get('form.title');
    expect($errors[0] ?? '')->toContain('Başlık')->not->toContain('form.title');
});

test('required true is enforced when validation list is empty', function () {
    $this->source->save([
        'slug' => 'posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true, 'validation' => []],
        ],
    ]);

    Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->set('form.title', '')
        ->call('save')
        ->assertHasErrors(['form.title']);

    expect(FormSavingPost::count())->toBe(0);
});

test('tags stored as array when model casts to array and shown as comma-separated text', function () {
    $post = FormSavingPost::create(['title' => 'Tagged', 'tags' => ['one', 'two']]);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->assertSet('form.tags', 'one, two')
        ->set('form.tags', 'a, b, a,, c ')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->tags)->toBe(['a', 'b', 'c']);
});

test('plain tags keep comma-separated string when not cast as array', function () {
    $post = FormSavingPost::create(['title' => 'Plain', 'plain_tags' => 'x, y']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->assertSet('form.plain_tags', 'x, y')
        ->set('form.plain_tags', 'a, b')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->plain_tags)->toBe('a, b');
});

test('checkbox group starts as a list on create and edit even when stored null', function () {
    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts']);
    $component->assertSet('form.choices', [])
        ->set('form.title', 'Checks')
        ->set('form.choices', ['b'])
        ->call('save')
        ->assertHasNoErrors();

    $post = FormSavingPost::where('title', 'Checks')->firstOrFail();
    expect($post->choices)->toBe(['b']);

    $post->forceFill(['choices' => null])->save();

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'posts', 'id' => $post->id])
        ->assertSet('form.choices', []);
});

test('date fields edit and add hook normalizes formats and keeps timezone and unparsable strings', function () {
    $manager = app(FormfieldManager::class);
    $date = $manager->make('date', 'd');
    $datetime = $manager->make('datetime', 'dt');
    $dateOnly = (clone $datetime)->withTime(false);
    $time = $manager->make('time', 't');

    $zoned = Carbon::createFromFormat('Y-m-d H:i:s', '2026-12-24 23:30:45', 'America/New_York');

    expect($date->edit($zoned))->toBe('2026-12-24')
        ->and($date->add('2026-12-24T00:00:00+00:00'))->toBe('2026-12-24')
        ->and($date->edit($zoned->toIso8601String()))->toBe('2026-12-24')
        ->and($date->edit('not-a-date'))->toBe('not-a-date')
        ->and($datetime->edit($zoned))->toBe('2026-12-24T23:30:45')
        ->and($datetime->edit('2026-12-24 15:30:00'))->toBe('2026-12-24T15:30')
        ->and($datetime->edit('bad-date'))->toBe('bad-date')
        ->and($datetime->add('2026-12-24T00:00:00+00:00'))->toBe('2026-12-24T00:00')
        ->and($dateOnly->edit($zoned))->toBe('2026-12-24')
        ->and($time->edit($zoned))->toBe('23:30:45')
        ->and($time->edit('07:05:00'))->toBe('07:05');
});

test('duplicate form normalizes cast date values through the edit hook', function () {
    $post = FormSavingPost::create([
        'title' => 'Copy me',
        'published_on' => '2026-12-24 00:00:00',
        'published_at' => '2026-12-24 15:30:00',
        'choices' => ['a'],
    ]);

    Livewire::withQueryParams(['duplicate' => (string) $post->id])
        ->test('tardis::pages.bread.create', ['slug' => 'posts'])
        ->assertSet('form.published_on', '2026-12-24')
        ->assertSet('form.published_at', '2026-12-24T15:30')
        ->assertSet('form.categories', [])
        ->assertSet('form.choices', ['a']);
});

test('an explicit unique ignore id is left untouched', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'validation' => ['required', 'unique:form_saving_posts,email,99'], 'model_class' => FormSavingPost::class],
    ], ['email' => 'a@example.com'], null, 'edit', 5);

    expect($rules['form.email'])->toContain('unique:form_saving_posts,email,99');
});

test('edit page allows saving a record with its own value under a unique rule', function () {
    $this->source->save([
        'slug' => 'unique-posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required']],
            ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'validation' => ['required', 'unique:form_saving_posts,email'], 'inline' => true],
        ],
    ]);

    $post = FormSavingPost::create(['title' => 'First', 'email' => 'same@example.com']);

    Livewire::test('tardis::pages.bread.edit', ['slug' => 'unique-posts', 'id' => $post->id])
        ->set('form.title', 'Changed')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->title)->toBe('Changed');

    Livewire::test('tardis::pages.bread.index', ['slug' => 'unique-posts'])
        ->call('updateInline', $post->id, 'email', 'same@example.com')
        ->assertReturned(true);

    expect($post->fresh()->email)->toBe('same@example.com');
});

test('row and element validation drop bare parameterless rules and doctor reports them', function () {
    $rules = FieldValidationRules::for([
        ['name' => 'tags', 'type' => 'tags', 'label' => 'Tags', 'validation' => ['nullable'], 'element_validation' => ['max', 'unique', 'string']],
        ['name' => 'rows', 'type' => 'repeater', 'label' => 'Rows', 'validation' => ['nullable'], 'fields' => [
            ['name' => 'code', 'type' => 'text', 'validation' => ['max', 'unique']],
        ]],
    ], ['tags' => ['x'], 'rows' => [['code' => 'a']]]);

    expect($rules['form.tags.*'])->toBe(['nullable', 'string'])
        ->and($rules)->not->toHaveKey('form.rows.*.code');

    $definition = [
        'slug' => 'posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'tags', 'type' => 'tags', 'label' => 'Tags', 'validation' => ['nullable'], 'element_validation' => ['max']],
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'unique']],
            ['name' => 'rows', 'type' => 'repeater', 'label' => 'Rows', 'validation' => ['nullable'], 'fields' => [
                ['name' => 'code', 'type' => 'text', 'validation' => ['unique']],
            ]],
        ],
    ];

    expect(DefinitionHealth::invalidValidationRules($definition))
        ->toContain('tags: max')
        ->toContain('title: unique')
        ->toContain('code: unique');

    app(BreadManager::class)->save($definition);
    $check = collect(DoctorReport::run()->checks)->firstWhere('name', 'BREAD definitions');

    expect($check->toArray()['status'])->toBe('warn')
        ->and($check->toArray()['message'])->toContain('tags: max')
        ->and($check->toArray()['message'])->toContain('title: unique');
});

test('inline edit reports missing required column as an error toast instead of throwing', function () {
    $post = FormSavingPost::create(['title' => 'Inline']);
    $this->source->save([
        'slug' => 'inline-posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'inline' => true, 'validation' => ['nullable']],
        ],
    ]);

    Livewire::test('tardis::pages.bread.index', ['slug' => 'inline-posts'])
        ->call('updateInline', $post->id, 'title', '')
        ->assertReturned(false)
        ->assertDispatched('tardis-toast', type: 'error');

    expect($post->fresh()->title)->toBe('Inline');
});

test('validation attributes cover translatable, element and row sub-field labels', function () {
    $attributes = FieldValidationRules::attributes([
        ['name' => 'title', 'type' => 'text', 'label' => ['en' => 'Title', 'tr' => 'Başlık'], 'translatable' => true, 'locales' => ['en', 'tr']],
        ['name' => 'tags', 'type' => 'tags', 'label' => 'Etiketler', 'element_validation' => ['string']],
        ['name' => 'rows', 'type' => 'repeater', 'label' => 'Rows', 'fields' => [
            ['name' => 'code', 'type' => 'text', 'label' => 'Kod'],
        ]],
    ], null, 'add');

    expect($attributes)
        ->toMatchArray([
            'form.title' => 'Title',
            'form.title.en' => 'Title',
            'form.title.tr' => 'Title',
            'form.tags.*' => 'Etiketler',
            'form.rows.*.code' => 'Kod',
        ])
        ->and(FieldValidationRules::attributes([
            ['name' => 'title', 'type' => 'text', 'label' => ['en' => 'Title', 'tr' => 'Başlık']],
        ], 'tr')['form.title'])->toBe('Başlık');
});

test('required true adds required and red star unless nullable wins, booleans are exempt', function () {
    $this->source->save([
        'slug' => 'required-posts',
        'model' => FormSavingPost::class,
        'name' => 'Post',
        'name_plural' => 'Posts',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true, 'validation' => []],
            ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'required' => true, 'validation' => ['nullable']],
            ['name' => 'price', 'type' => 'text', 'label' => 'Flag', 'required' => true, 'validation' => []],
        ],
    ]);

    $rules = FieldValidationRules::for([
        ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true, 'validation' => []],
        ['name' => 'email', 'type' => 'text', 'label' => 'Email', 'required' => true, 'validation' => ['nullable']],
        ['name' => 'toggle', 'type' => 'toggle', 'label' => 'Active', 'required' => true, 'validation' => []],
        ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'required' => true, 'validation' => []],
    ], [], null, 'edit', ['id' => 1]);

    expect($rules['form.title'])->toContain('required')
        ->and($rules['form.email'])->not->toContain('required')
        ->and($rules['form.toggle'])->not->toContain('required')
        ->and($rules['form.password'])->not->toContain('required');

    $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'required-posts']);
    $fieldObjects = collect($component->instance()->formfields)->keyBy(fn ($field) => $field->name);

    expect($fieldObjects['title']->rules)->toContain('required')
        ->and($fieldObjects['email']->rules)->not->toContain('required')
        ->and($fieldObjects['price']->rules)->toContain('required')
        ->and($component->html())->toContain('text-error');
});

test('color control does not bind an empty value with wire:model on the color input', function () {
    $html = Livewire::test('tardis::pages.bread.create', ['slug' => 'posts'])->html();

    expect($html)->toContain('type="color"')
        ->toContain('x-bind:value="color || \'#000000\'"')
        ->not->toMatch('/<input type="color"[^>]*wire:model/');
});
