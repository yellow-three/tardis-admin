<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tardis\Bread\ModelReflector;

class ReflectorDetectModel extends Model
{
    protected $table = 'reflector_detect_items';

    protected $guarded = [];

    protected $fillable = [
        'name', 'slug', 'password', 'email', 'avatar', 'quantity', 'views', 'price', 'score',
        'is_active', 'published_on', 'published_at', 'launched_at', 'opens_at', 'body', 'meta', 'tiny_flag', 'status',
    ];

    protected $casts = [
        'published_at' => 'datetime:Y-m-d H:i:s',
        'price' => 'decimal:2',
        'meta' => 'AsArrayObject',
        'settings' => 'collection',
        'is_active' => 'bool',
        'count' => 'int',
        'score' => 'double',
        'published_on' => 'immutable_date',
        'starts_on' => 'immutable_date',
        'launched_at' => 'timestamp',
        'payload' => 'encrypted:array',
        'real_score' => 'real',
    ];
}

beforeEach(function () {
    Schema::dropIfExists('reflector_detect_items');
    Schema::create('reflector_detect_items', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('slug');
        $table->string('password')->nullable();
        $table->string('email')->nullable();
        $table->string('avatar')->nullable();
        $table->integer('quantity')->default(0);
        $table->bigInteger('views')->default(0);
        $table->decimal('price', 8, 2);
        $table->float('score')->nullable();
        $table->boolean('is_active')->default(false);
        $table->date('published_on')->nullable();
        $table->dateTime('published_at')->nullable();
        $table->timestamp('launched_at')->nullable();
        $table->time('opens_at')->nullable();
        $table->text('body')->nullable();
        $table->json('meta')->nullable();
        $table->boolean('tiny_flag')->default(false);
        $table->enum('status', ['draft', 'published'])->default('draft');
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('reflector_detect_items');
});

test('guessFieldType resolves cast names including modifiers and common aliases', function () {
    $method = new ReflectionMethod(ModelReflector::class, 'guessFieldType');
    $method->setAccessible(true);

    $casts = [
        'published_at' => 'datetime:Y-m-d H:i:s',
        'price' => 'decimal:2',
        'meta' => 'AsArrayObject',
        'settings' => 'collection',
        'is_active' => 'bool',
        'count' => 'int',
        'score' => 'double',
        'published_on' => 'immutable_datetime',
        'starts_on' => 'immutable_date',
        'launched_at' => 'timestamp',
        'payload' => 'encrypted:array',
        'real_score' => 'real',
    ];

    expect($method->invoke(null, 'published_at', $casts))->toBe('datetime')
        ->and($method->invoke(null, 'price', $casts))->toBe('number')
        ->and($method->invoke(null, 'meta', $casts))->toBe('simple_array')
        ->and($method->invoke(null, 'settings', $casts))->toBe('simple_array')
        ->and($method->invoke(null, 'is_active', $casts))->toBe('toggle')
        ->and($method->invoke(null, 'count', $casts))->toBe('number')
        ->and($method->invoke(null, 'score', $casts))->toBe('number')
        ->and($method->invoke(null, 'published_on', $casts))->toBe('datetime')
        ->and($method->invoke(null, 'starts_on', $casts))->toBe('date')
        ->and($method->invoke(null, 'launched_at', $casts))->toBe('datetime')
        ->and($method->invoke(null, 'payload', $casts))->toBe('simple_array')
        ->and($method->invoke(null, 'real_score', $casts))->toBe('number');
});

test('getFields uses schema column types and strong name hints', function () {
    $fields = ModelReflector::getFields(ReflectorDetectModel::class);

    expect($fields['quantity']['type'])->toBe('number')
        ->and($fields['views']['type'])->toBe('number')
        ->and($fields['price']['type'])->toBe('number')
        ->and($fields['score']['type'])->toBe('number')
        ->and($fields['is_active']['type'])->toBe('toggle')
        ->and($fields['published_on']['type'])->toBe('date')
        ->and($fields['published_at']['type'])->toBe('datetime')
        ->and($fields['opens_at']['type'])->toBe('time')
        ->and($fields['body']['type'])->toBe('textarea')
        ->and($fields['meta']['type'])->toBe('simple_array')
        ->and($fields['slug']['type'])->toBe('slug')
        ->and($fields['password']['type'])->toBe('password')
        ->and($fields['email']['type'])->toBe('text')
        ->and($fields['avatar']['type'])->toBe('image')
        ->and($fields['tiny_flag']['type'])->toBe('toggle');

});

test('guessField parses enum column values into select options', function () {
    $result = ModelReflector::guessField('status', [], [
        'name' => 'status',
        'type' => "enum('draft','published')",
        'type_name' => 'enum',
    ]);

    expect($result['type'])->toBe('select')
        ->and($result['options'])->toBe(['draft' => 'Draft', 'published' => 'Published']);
});

test('getFields marks required from schema only when NOT NULL without default and not auto increment', function () {
    $fields = ModelReflector::getFields(ReflectorDetectModel::class);

    expect($fields['name']['required'])->toBeTrue()
        ->and($fields['slug']['required'])->toBeTrue()
        ->and($fields['password']['required'])->toBeFalse() // nullable
        ->and($fields['quantity']['required'])->toBeFalse() // has default
        ->and($fields['status']['required'])->toBeFalse() // has default
        ->and($fields['is_active']['required'])->toBeFalse(); // toggle
});

test('getFields tolerates missing table', function () {
    $model = new class extends Model
    {
        protected $table = 'no_such_table_xyz';

        protected $guarded = [];

        protected $fillable = ['name'];
    };

    $fields = ModelReflector::getFields($model::class);

    expect($fields['name']['type'])->toBe('text')
        ->and($fields['name']['required'])->toBeFalse();
});

test('getRelationships never calls a zero-argument method that has side effects', function () {
    Schema::dropIfExists('reflector_side_effect_rows');
    Schema::create('reflector_side_effect_rows', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('parent_id')->nullable();
    });

    $class = new class extends Model
    {
        protected $table = 'reflector_side_effect_rows';

        protected $guarded = [];

        public $timestamps = false;

        public static bool $ran = false;

        public function cleanup(): void
        {
            self::$ran = true;
            self::query()->where('id', '>', 0)->update(['name' => 'changed']);
        }

        public function children()
        {
            return $this->hasMany(self::class, 'parent_id');
        }
    };

    $class::create(['name' => 'Original']);

    $relationships = ModelReflector::getRelationships(new $class);

    expect(array_keys($relationships))->toBe(['children'])
        ->and($class::$ran)->toBeFalse()
        ->and($class::first()->name)->toBe('Original');

    Schema::dropIfExists('reflector_side_effect_rows');
});

test('getFields maps a BackedEnum cast to select options from its cases', function () {
    enum ReflectorDetectState: string
    {
        case Draft = 'draft';
        case InProgress = 'in_progress';
    }

    Schema::dropIfExists('reflector_enum_items');
    Schema::create('reflector_enum_items', function (Blueprint $table) {
        $table->id();
        $table->string('state');
    });

    $model = new class extends Model
    {
        protected $table = 'reflector_enum_items';

        protected $guarded = [];

        protected $fillable = ['state'];

        protected $casts = ['state' => ReflectorDetectState::class];
    };

    $fields = ModelReflector::getFields($model::class);

    expect($fields['state']['type'])->toBe('select')
        ->and($fields['state']['options'])->toBe([
            'draft' => 'Draft',
            'in_progress' => 'In Progress',
        ]);

    Schema::dropIfExists('reflector_enum_items');
});

test('enum options keep the case and quotes of the stored values', function () {
    $guess = ModelReflector::guessField('status', [], [
        'type' => "enum('Draft','In Review','it''s')",
        'type_name' => 'enum',
    ]);

    expect($guess['type'])->toBe('select')
        ->and(array_keys($guess['options']))->toBe(['Draft', 'In Review', "it's"]);
});
