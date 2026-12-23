<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Illuminate\Database\Eloquent\Model;
use Tardis\Formfields\Concerns\SearchesRelatedRecords;
use Tardis\Formfields\Formfield;

class BelongsToManyField extends Formfield
{
    use SearchesRelatedRecords;

    protected array $configurable = ['relation', 'model', 'label_column' => 'labelColumn'];

    public ?string $relation = null;

    public ?string $model = null;

    public string $labelColumn = 'name';

    public function isRelation(): bool
    {
        return true;
    }

    public function add(mixed $value): mixed
    {
        return $this->edit($value);
    }

    /**
     * @return array<int, mixed>
     */
    public function edit(mixed $value): mixed
    {
        return $this->normalizeIds($value);
    }

    public function stored(mixed $value, Model $model): void
    {
        if (! $this->relation || ! $model->exists) {
            return;
        }

        $ids = $this->normalizeIds($value);

        $model->{$this->relation}()->sync($this->resolvableIds($model, $ids));
    }

    /**
     * A checkbox group posts an array of ids; a buggy/missing init can submit a
     * single boolean. Treat booleans as "no selection" instead of casting true
     * to id 1.
     *
     * @return array<int, mixed>
     */
    protected function normalizeIds(mixed $value): array
    {
        if (is_bool($value) || $value === null || $value === '') {
            return [];
        }

        if (! is_array($value)) {
            $value = [$value];
        }

        return array_values(array_filter($value, fn ($id) => $id !== null && $id !== '' && ! is_bool($id)));
    }

    /**
     * Reduce the submitted ids to the ones the relation can actually resolve.
     *
     * sync() writes whatever it is handed straight into the pivot table, so an
     * id naming no record — or one the related model's own scope excludes, such
     * as a soft-deleted row — became a dangling pivot row that the read side
     * then hid, leaving the selection quietly out of sync with the database.
     *
     * The same allowlist as the picker guards the write: a record the related
     * BREAD's scope or the user's browse ability hides must not be attachable
     * by submitting its id directly.
     *
     * @param  array<int, mixed>  $ids
     * @return array<int, mixed>
     */
    protected function resolvableIds(Model $model, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $selectable = array_map('strval', $this->selectableIds($ids));

        if ($selectable === []) {
            return [];
        }

        $relation = $model->{$this->relation}();
        $related = $relation->getRelated();
        $keyName = $related->getKeyName();

        // Deliberately the related model's own query rather than the relation's:
        // a BelongsToMany constrains its query to the rows already attached to
        // this parent, which on create is nothing at all. Global scopes still
        // apply, so an excluded record stays excluded.
        $resolvable = array_flip(array_map(
            'strval',
            $related->newQuery()->whereIn($keyName, $selectable)->pluck($keyName)->all(),
        ));

        // Keep the submitted values rather than the ones read back, so custom
        // and string primary keys survive the round trip untouched.
        return array_values(array_filter(
            $ids,
            static fn ($id): bool => isset($resolvable[(string) $id]),
        ));
    }

    public function relation(string $relation): self
    {
        $this->relation = $relation;

        return $this;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'belongs_to_many';
    }

    public function render(): string
    {
        return 'tardis::formfields.belongs-to-many';
    }

    protected function extraViewData(): array
    {
        return [
            'relation' => $this->relation,
            'relatedModel' => $this->model,
            'labelColumn' => $this->labelColumn,
        ];
    }
}
