<?php

declare(strict_types=1);

namespace Tardis\Bread\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Tardis\Bread\Action;
use Tardis\Bread\ForeignKeyViolation;
use Tardis\Bread\RecordInUseException;
use Tardis\Events\BreadRecordDeleted;

class DeleteAction extends Action
{
    public string $icon = 'trash';

    public string $tone = 'error';

    public ?string $permission = 'delete';

    public bool $bulk = true;

    public function getTitle(): string
    {
        return __('tardis::bread.delete');
    }

    public function getConfirmMessage(): ?string
    {
        return __('tardis::bread.confirm_delete_record');
    }

    public function getSuccessMessage(): string
    {
        return __('tardis::bread.item_deleted');
    }

    public function appliesTo(Model $record): bool
    {
        return ! (method_exists($record, 'trashed') && $record->trashed());
    }

    public function handle(Model $record, string $slug): mixed
    {
        try {
            $deleted = $record->delete();
        } catch (\Throwable $e) {
            if ($e instanceof QueryException && ForeignKeyViolation::is($e)) {
                throw RecordInUseException::make();
            }

            throw $e;
        }

        BreadRecordDeleted::dispatch($slug, $record);

        return $deleted;
    }
}
