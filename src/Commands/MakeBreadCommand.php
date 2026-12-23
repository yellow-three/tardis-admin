<?php

declare(strict_types=1);

namespace Tardis\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tardis\Bread\BreadDefinition;
use Tardis\Bread\BreadManager;
use Tardis\Bread\ModelReflector;
use Tardis\Bread\ReorderColumn;
use Tardis\Bread\Sources\JsonBreadSource;
use Tardis\Formfields\FormfieldManager;

class MakeBreadCommand extends Command
{
    /**
     * The pre-0.2 name keeps working until 2.0.
     *
     * @var list<string>
     */
    protected $aliases = ['tardis:make-bread'];

    protected $signature = 'tardis:make:bread
        {model : The fully qualified model class (e.g., App\\Models\\Post)}
        {slug? : BREAD slug (default: plural snake case of the model basename)}';

    protected $description = 'Create a BREAD definition file from an Eloquent model';

    public function handle(JsonBreadSource $source): int
    {
        $model = $this->argument('model');

        if (! class_exists($model)) {
            $this->components->error("Model class [{$model}] does not exist.");

            return self::FAILURE;
        }

        $slug = $this->argument('slug')
            ?: Str::plural(Str::snake(class_basename($model)));

        $analysis = ModelReflector::analyze($model);
        $fields = $this->normalizeFields(ModelReflector::getFields($model));
        $searchKey = ModelReflector::defaultSearchKey(array_keys($fields));

        $table = $analysis['table'] ?? null;
        $columns = is_string($table) && $table !== '' && Schema::hasTable($table) ? Schema::getColumns($table) : [];
        $orderColumn = ReorderColumn::defaultOrderColumn($columns, (string) ($analysis['key'] ?? 'id'));

        $definition = BreadDefinition::fromArray([
            'slug' => $slug,
            'model' => $model,
            'name' => Str::headline(class_basename($model)),
            'name_plural' => Str::headline(Str::plural(class_basename($model))),
            'fields' => $fields,
            'soft_delete' => $analysis['softDelete'] ?? false,
            'order_column' => $orderColumn,
            'order_direction' => 'asc',
            'search_key' => $searchKey,
        ]);

        app(BreadManager::class)->save($definition);

        $target = $source->path().'/'.$slug.'.json';

        $this->components->info("BREAD definition [{$slug}] created successfully.");
        $this->components->twoColumnDetail('Definition File', $target);
        $this->components->twoColumnDetail('Model', $model);
        $this->components->twoColumnDetail('Fields Detected', (string) count($fields));

        $this->newLine();
        $this->components->bulletList([
            "Edit {$target} to tweak fields, labels, validation and layout.",
            'The BREAD screens pick the definition up automatically from the JSON file.',
            'A timestamped backup of the previous version is kept before every save.',
        ]);

        return self::SUCCESS;
    }

    /**
     * Map reflector-only/legacy names onto supported registered field types.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>>
     */
    protected function normalizeFields(array $fields): array
    {
        $formfields = app(FormfieldManager::class);

        foreach ($fields as $name => $field) {
            $type = (string) ($field['type'] ?? 'text');
            $field['type'] = $formfields->normalize($type);
            $fields[$name] = $field;
        }

        return $fields;
    }
}
