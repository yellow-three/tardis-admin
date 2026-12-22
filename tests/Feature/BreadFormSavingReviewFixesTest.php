<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Livewire;
use Tardis\Bread\BreadSaver;
use Tardis\Bread\FieldValidationRules;
use Tardis\Bread\MissingColumnsException;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Formfields\FormfieldManager;
use Tardis\Formfields\Types\TagsField;

class ReviewFormNote extends Model
{
    protected $table = 'review_form_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class ReviewFormTagged extends Model
{
    protected $table = 'review_form_tagged';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'tags_object' => AsArrayObject::class,
        'tags_collection' => AsCollection::class,
    ];
}

class CountingReviewSaver extends BreadSaver
{
    public int $schemaCalls = 0;

    protected function schemaColumns(string $modelClass): array
    {
        $this->schemaCalls++;

        return parent::schemaColumns($modelClass);
    }
}

beforeEach(function () {
    Schema::create('review_form_notes', function (Blueprint $table) {
        $table->id();
        $table->string('title')->default('');
        $table->integer('count')->default(7);
        $table->decimal('price', 8, 2)->default(0);
    });

    Schema::create('review_form_tagged', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->json('tags_object')->nullable();
        $table->json('tags_collection')->nullable();
    });
});

test('unique rule keeps where clause parameters on add and edit', function () {
    $record = ReviewFormNote::create(['title' => 'one']);
    $field = [
        'name' => 'title',
        'type' => 'text',
        'label' => 'Title',
        'validation' => ['required', 'unique:review_form_notes,title,NULL,id,account_id,1'],
        'model_class' => ReviewFormNote::class,
    ];

    $add = FieldValidationRules::for([$field], ['title' => 'x'], null, 'add');
    $edit = FieldValidationRules::for([$field], ['title' => 'one'], null, 'edit', $record);

    expect($add['form.title'])->toContain('unique:review_form_notes,title,NULL,id,account_id,1')
        ->and($edit['form.title'])->toContain('unique:review_form_notes,title,'.$record->id.',id,account_id,1');

    $plain = ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'unique:review_form_notes,title'], 'model_class' => ReviewFormNote::class];
    expect(FieldValidationRules::for([$plain], ['title' => 'x'], null, 'add')['form.title'])
        ->toBe(['required', 'unique:review_form_notes,title']);
});

test('unique rule only ignores the edited record when its table is the bread model table', function () {
    $record = ReviewFormNote::create(['title' => 'one']);

    $other = ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'unique:review_other,title'], 'model_class' => ReviewFormNote::class];
    expect(FieldValidationRules::for([$other], ['title' => 'x'], null, 'edit', $record)['form.title'])
        ->toContain('unique:review_other,title')
        ->not->toContain((string) $record->id);

    $classRule = ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'unique:'.ReviewFormNote::class.',title'], 'model_class' => ReviewFormNote::class];
    expect(FieldValidationRules::for([$classRule], ['title' => 'one'], null, 'edit', $record)['form.title'])
        ->toContain('unique:'.ReviewFormNote::class.',title,'.$record->id.',id');

    $connection = $record->getConnection()->getName();
    $prefixedRule = ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'validation' => ['required', 'unique:'.$connection.'.review_form_notes,title'], 'model_class' => ReviewFormNote::class];
    expect($prefixedRule['validation'][1])->toBe('unique:'.$connection.'.review_form_notes,title')
        ->and(FieldValidationRules::for([$prefixedRule], ['title' => 'one'], null, 'edit', $record)['form.title'])
        ->toContain('unique:'.$connection.'.review_form_notes,title,'.$record->id.',id');
});

test('update can clear a NOT NULL text column with a default but rejects empty non-text columns', function () {
    $record = ReviewFormNote::create(['title' => 'Old', 'count' => 5]);

    app(BreadSaver::class)->update('review_form_notes', $record, [['name' => 'title', 'type' => 'text']], ['title' => '']);
    expect($record->fresh()->title)->toBe('');

    expect(fn () => app(BreadSaver::class)->update('review_form_notes', $record, [['name' => 'count', 'type' => 'text']], ['count' => '']))
        ->toThrow(MissingColumnsException::class);

    expect(fn () => app(BreadSaver::class)->update('review_form_notes', $record, [['name' => 'title', 'type' => 'text']], ['title' => null]))
        ->toThrow(MissingColumnsException::class);
});

test('create treats an empty string like null for non-text defaulted columns and keeps text empty strings', function () {
    $note = app(BreadSaver::class)->create('review_form_notes', ReviewFormNote::class, [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'count', 'type' => 'text'],
        ['name' => 'price', 'type' => 'text'],
    ], ['title' => '', 'count' => '', 'price' => '']);

    expect($note->fresh()->title)->toBe('')
        ->and((int) $note->fresh()->count)->toBe(7)
        ->and((float) $note->fresh()->price)->toBe(0.0);
});

test('the colour control keeps its id so the label points to it', function () {
    $path = sys_get_temp_dir().'/tardis-review-color-'.uniqid();
    app()->instance(JsonBreadSource::class, new JsonBreadSource($path));

    (new JsonBreadSource($path))->save([
        'slug' => 'notes',
        'model' => ReviewFormNote::class,
        'name' => 'Note',
        'name_plural' => 'Notes',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title'],
            ['name' => 'count', 'type' => 'color', 'label' => 'Colour'],
        ],
    ]);

    try {
        $html = Livewire::test('tardis::pages.bread.create', ['slug' => 'notes'])->html();

        expect($html)->toMatch('/<input[^>]*type="color"[^>]*id="field_form_count"[^>]*>/');
    } finally {
        File::deleteDirectory($path);
    }
});

test('formfield manager preserves non-string rules and does not reuse the type variable', function () {
    $rule = Rule::in(['a', 'b']);
    $closure = static fn ($attribute, $value, $fail) => null;

    $field = app(FormfieldManager::class)->fields([[
        'name' => 'title',
        'type' => 'text',
        'rules' => ['required', $rule, $closure],
    ]])[0];

    expect($field->rules)->toHaveCount(3)
        ->and($field->rules[0])->toBe('required')
        ->and($field->rules[1])->toBe($rule)
        ->and($field->rules[2])->toBe($closure);
});

test('a save reads the table schema once', function () {
    $saver = new CountingReviewSaver(app(FormfieldManager::class));

    $note = $saver->create('review_form_notes', ReviewFormNote::class, [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'count', 'type' => 'text'],
    ], ['title' => 'x', 'count' => 3]);

    expect($saver->schemaCalls)->toBe(1);

    $saver->schemaCalls = 0;
    $saver->update('review_form_notes', $note, [['name' => 'title', 'type' => 'text']], ['title' => 'y']);
    expect($saver->schemaCalls)->toBe(1);
});

test('field validation rules attaches the model class to every field', function () {
    $fields = FieldValidationRules::withModelClass([
        ['name' => 'a', 'type' => 'text'],
        ['name' => 'b', 'type' => 'text', 'model_class' => 'Other'],
    ], ReviewFormNote::class);

    expect($fields[0]['model_class'])->toBe(ReviewFormNote::class)
        ->and($fields[1]['model_class'])->toBe('Other');
});

test('field validation rules parses rule names and parameters in one place', function () {
    expect(FieldValidationRules::parseRule('max:5'))
        ->toMatchArray(['name' => 'max', 'has_parameter' => true, 'parameters' => '5'])
        ->and(FieldValidationRules::parseRule('  Unique '))
        ->toMatchArray(['name' => 'unique', 'has_parameter' => false, 'parameters' => null]);
});

test('tags treats encrypted and object casts as lists', function () {
    $casts = [
        'encrypted:array',
        'encrypted:json',
        'encrypted:collection',
        AsArrayObject::class,
        AsArrayObject::class.':SomeClass',
        AsCollection::class,
        AsCollection::class.':SomeClass',
    ];

    foreach ($casts as $cast) {
        $field = new TagsField('tags');
        $field->modelCast = $cast;
        expect($field->store('a, b, a'))->toBe(['a', 'b'], "cast {$cast}");
    }

    $plain = new TagsField('tags');
    $plain->modelCast = 'string';
    expect($plain->store('a, b'))->toBe('a, b');
});

test('saving tags on array object and collection casts stores a json list', function () {
    $model = app(BreadSaver::class)->create('review_form_tagged', ReviewFormTagged::class, [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'tags_object', 'type' => 'tags'],
        ['name' => 'tags_collection', 'type' => 'tags'],
    ], ['title' => 'Tagged', 'tags_object' => 'a, b, a', 'tags_collection' => 'x, y']);

    $fresh = $model->fresh();

    expect(json_decode((string) $fresh->getRawOriginal('tags_object'), true))->toBe(['a', 'b'])
        ->and(json_decode((string) $fresh->getRawOriginal('tags_collection'), true))->toBe(['x', 'y']);
});

class ForeignConnectionNote extends Model
{
    protected $connection = 'foreign';

    protected $table = 'foreign_notes';

    protected $guarded = [];

    public $timestamps = false;
}

test('a bare unique rule prefixes the model connection', function () {
    $field = [
        'name' => 'title',
        'type' => 'text',
        'label' => 'Title',
        'validation' => ['required', 'unique'],
        'model_class' => ForeignConnectionNote::class,
    ];

    $add = FieldValidationRules::for([$field], ['title' => 'x'], null, 'add');
    $unique = collect($add['form.title'])->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'unique:'));
    expect($unique)->toStartWith('unique:foreign.foreign_notes,title');

    $record = new ForeignConnectionNote(['id' => 12]);
    $record->id = 12;
    $edit = FieldValidationRules::for([$field], ['title' => 'x'], null, 'edit', $record);
    $unique = collect($edit['form.title'])->first(fn ($rule) => is_string($rule) && str_starts_with($rule, 'unique:'));
    expect($unique)->toStartWith('unique:foreign.foreign_notes,title,12,id');
});

test('the create page initialises a colour field to null and saves untouched as null', function () {
    $path = sys_get_temp_dir().'/tardis-review-color-null-'.uniqid();
    app()->instance(JsonBreadSource::class, new JsonBreadSource($path));

    (new JsonBreadSource($path))->save([
        'slug' => 'notes',
        'model' => ReviewFormNote::class,
        'name' => 'Note',
        'name_plural' => 'Notes',
        'fields' => [
            ['name' => 'title', 'type' => 'text', 'label' => 'Title'],
            ['name' => 'count', 'type' => 'color', 'label' => 'Colour'],
        ],
    ]);

    try {
        $component = Livewire::test('tardis::pages.bread.create', ['slug' => 'notes']);
        expect(array_key_exists('count', $component->instance()->form))->toBeTrue()
            ->and($component->instance()->form['count'])->toBeNull();

        $component->set('form.title', 'Untouched')
            ->call('save')
            ->assertHasNoErrors();

        $note = ReviewFormNote::where('title', 'Untouched')->firstOrFail();
        expect((int) $note->count)->toBe(7);
    } finally {
        File::deleteDirectory($path);
    }
});
