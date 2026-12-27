<?php

use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tardis\Auth\Abilities;
use Tardis\Auth\BreadAuthorization;
use Tardis\Media\MediaBreadcrumbs;
use Tardis\Media\MediaManager;
use Tardis\Media\MediaSettings;
use Tardis\Media\MediaUsage;
use Tardis\Support\ModelResolver;

new #[Title('tardis::shell.titles.media')] #[Layout('tardis::layouts.admin')] class extends Component
{
    use WithFileUploads;

    public string $currentPath = '';

    public array $files = [];

    public array $selectedFiles = [];

    public string $viewMode = 'grid';

    public ?string $newDirectoryName = null;

    public bool $showNewDirModal = false;

    public ?string $renamePath = null;

    public string $renameNewName = '';

    public bool $showRenameModal = false;

    public ?string $deletePath = null;

    public bool $deleteIsDirectory = false;

    public bool $deleteIsBulk = false;

    public bool $showDeleteModal = false;

    public $newUploads = [];

    /**
     * Bumped after every successful upload so the file input is re-created with an
     * empty native value. Without it the browser keeps the previously chosen file
     * in the input, and re-selecting that same file fires no change event, so the
     * second upload is silently ignored.
     */
    public int $uploadInputKey = 0;

    public string $mimeTypeFilter = '';

    /** The page of the current folder; $files holds only that page. */
    public int $page = 1;

    /** Entries in the current folder after the filters, over all pages. */
    public int $totalFiles = 0;

    /** @var array<string, int> MIME category => files, over all pages */
    public array $mimeCategories = [];

    public string $searchQuery = '';

    public string $dateFilter = '';

    public string $sizeFilter = '';

    public string $sortBy = 'name';

    public bool $showFilters = false;

    public bool $showSort = false;

    public bool $showInfoSection = true;

    public ?array $infoFile = null;

    /** @var list<array{source: string, label: string, url: ?string}> where the file in the info or delete dialog is used */
    public array $fileUsage = [];

    public bool $showInfoModal = false;

    /**
     * Runs on every request, not only on mount: Livewire keeps component state
     * between updates, so a permission revoked after the page opened must
     * still stop the next action.
     */
    public function boot(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_BROWSE);
    }

    public function mount(): void
    {
        $this->loadFiles();
    }

    /** The buttons follow the same abilities the actions below check. */
    public function canUpload(): bool
    {
        return app(BreadAuthorization::class)->allowsAbility(Abilities::MEDIA_UPLOAD);
    }

    public function canRename(): bool
    {
        return app(BreadAuthorization::class)->allowsAbility(Abilities::MEDIA_RENAME);
    }

    public function canDelete(): bool
    {
        return app(BreadAuthorization::class)->allowsAbility(Abilities::MEDIA_DELETE);
    }

    public function loadFiles(): void
    {
        $manager = app(MediaManager::class);
        $files = $manager->listFiles($this->currentPath);

        if ($this->mimeTypeFilter) {
            $files = $files->filter(fn ($f) => $f['type'] !== 'directory' && str_starts_with($f['type'], $this->mimeTypeFilter.'/')
            );
        }

        if ($this->dateFilter) {
            $now = now();
            $files = $files->filter(function ($f) {
                if ($f['type'] === 'directory' || ! isset($f['last_modified'])) {
                    return true;
                }

                return match ($this->dateFilter) {
                    'today' => Carbon::createFromTimestamp($f['last_modified'])->isToday(),
                    'week' => Carbon::createFromTimestamp($f['last_modified'])->isThisWeek(),
                    'month' => Carbon::createFromTimestamp($f['last_modified'])->isThisMonth(),
                    'year' => Carbon::createFromTimestamp($f['last_modified'])->isThisYear(),
                    default => true,
                };
            });
        }

        if ($this->sizeFilter) {
            $files = $files->filter(function ($f) {
                if ($f['type'] === 'directory') {
                    return true;
                }
                $sizeKB = $f['size'] / 1024;

                return match ($this->sizeFilter) {
                    'small' => $sizeKB < 1024,
                    'medium' => $sizeKB >= 1024 && $sizeKB < 10240,
                    'large' => $sizeKB >= 10240 && $sizeKB < 102400,
                    'xlarge' => $sizeKB >= 102400,
                    default => true,
                };
            });
        }

        if ($this->searchQuery) {
            $files = $files->filter(fn ($f) => str_contains(strtolower($f['name']), strtolower($this->searchQuery))
            );
        }

        $files = match ($this->sortBy) {
            'name' => $files->sortBy('name'),
            'size' => $files->sortBy('size'),
            'type' => $files->sortBy('type'),
            'updated' => $files->sortBy('last_modified', SORT_REGULAR, true),
            default => $files->sortBy('name'),
        };

        $all = $files->values();
        $this->totalFiles = $all->count();
        $this->mimeCategories = $all->reject(fn ($f) => $f['type'] === 'directory')
            ->countBy(fn ($f) => explode('/', $f['type'])[0])
            ->sortKeys()
            ->all();
        $this->page = max(1, min($this->page, $this->lastPage()));
        $this->files = $all->forPage($this->page, $this->perPage())->values()->toArray();
    }

    public function perPage(): int
    {
        return max(1, (int) config('tardis.media.per_page', 60));
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->totalFiles / $this->perPage()));
    }

    /**
     * A selection belongs to the page it was made on: the actions resolve
     * folders against the entries on screen.
     */
    public function goToPage(int $page): void
    {
        $this->page = $page;
        $this->selectedFiles = [];
        $this->loadFiles();
    }

    public function formatSize(int $bytes): string
    {
        if ($bytes > 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        } elseif ($bytes > 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function updatedMimeTypeFilter(): void
    {
        $this->selectedFiles = [];
        $this->page = 1;
        $this->loadFiles();
    }

    public function updatedDateFilter(): void
    {
        $this->selectedFiles = [];
        $this->page = 1;
        $this->loadFiles();
    }

    public function updatedSizeFilter(): void
    {
        $this->selectedFiles = [];
        $this->page = 1;
        $this->loadFiles();
    }

    public function updatedSortBy(): void
    {
        $this->page = 1;
        $this->loadFiles();
    }

    public function updatedSearchQuery(): void
    {
        $this->page = 1;
        $this->loadFiles();
    }

    public function toggleFilters(): void
    {
        $this->showFilters = ! $this->showFilters;
        $this->showSort = false;
    }

    public function toggleSort(): void
    {
        $this->showSort = ! $this->showSort;
        $this->showFilters = false;
    }

    public function navigateTo(string $path): void
    {
        $this->currentPath = $path;
        $this->selectedFiles = [];
        $this->page = 1;
        $this->loadFiles();
    }

    public function goToParent(): void
    {
        $parent = dirname($this->currentPath);
        if ($parent === '.' || $parent === '') {
            $parent = '';
        }
        $this->navigateTo($parent);
    }

    public function updatedNewUploads(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_UPLOAD);

        $files = is_array($this->newUploads) ? $this->newUploads : [$this->newUploads];

        $mediaSettings = app(MediaSettings::class);
        $allowed = implode(',', $mediaSettings->allowedExtensions());

        $rules = [
            'newUploads.*' => array_values(array_filter([
                'required',
                'file',
                'max:'.$mediaSettings->maxFileSizeKb(),
                // The disk is usually public: without an allow-list a .php or
                // .html upload is served (or executed) from the web root.
                $allowed !== '' ? 'extensions:'.$allowed : null,
                $allowed !== '' ? 'mimes:'.$allowed : null,
            ])),
        ];

        // Messages name the file: with several chosen, "newUploads.2" says nothing.
        $names = [];
        foreach ($files as $index => $file) {
            $names["newUploads.{$index}"] = $file->getClientOriginalName();
        }

        try {
            $this->validate($rules, [], $names);
        } catch (ValidationException $exception) {
            // The refused files must not stay behind as an upload in progress.
            $this->newUploads = [];
            $this->uploadInputKey++;

            throw $exception;
        }

        $manager = app(MediaManager::class);
        foreach ($files as $file) {
            $manager->upload($file, $this->currentPath);
        }

        $count = count($files);
        $this->newUploads = [];
        $this->uploadInputKey++;
        $this->loadFiles();
        session()->flash('message', __('tardis::media.uploaded', ['count' => $count]));
    }

    public function showFileInfo(string $path): void
    {
        $manager = app(MediaManager::class);
        $info = $manager->getFileInfo($path);

        if ($info) {
            $this->fileUsage = $this->usageOf($path);
            // A file put on the disk by other means has no row to edit.
            $this->infoFile = $info + ['media_id' => ModelResolver::media()::query()->where('path', $info['path'])->value('id')];
            $this->showInfoModal = true;
        }
    }

    public function closeFileInfo(): void
    {
        $this->showInfoModal = false;
        $this->infoFile = null;
    }

    public function getMimeTypeCategories(): array
    {
        return $this->mimeCategories;
    }

    public function createDirectory(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_UPLOAD);

        $this->validate([
            'newDirectoryName' => ['required', 'string', 'max:255', 'not_regex:/\.\./', 'not_regex:/[\/\\\\]/'],
        ]);

        $manager = app(MediaManager::class);

        if ($manager->exists(ltrim($this->currentPath.'/'.$this->newDirectoryName, '/'))) {
            $this->addError('newDirectoryName', __('tardis::media.name_taken', ['name' => $this->newDirectoryName]));

            return;
        }

        $manager->createDirectory($this->currentPath, $this->newDirectoryName);

        $this->newDirectoryName = null;
        $this->showNewDirModal = false;
        $this->loadFiles();
    }

    public function confirmRename(string $path): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_RENAME);

        $this->renamePath = $path;
        $this->renameNewName = basename($path);
        $this->showRenameModal = true;
    }

    public function renameFile(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_RENAME);

        $this->validate([
            'renameNewName' => ['required', 'string', 'max:255', 'not_regex:/\.\./', 'not_regex:/[\/\\\\]/'],
        ]);

        $manager = app(MediaManager::class);
        if (! $this->isDirectory((string) $this->renamePath) && ! $manager->isAllowedFileName($this->renameNewName)) {
            $this->addError('renameNewName', __('tardis::media.extension_not_allowed', [
                'extensions' => implode(', ', $manager->allowedExtensions()),
            ]));

            return;
        }

        $renamed = (string) $this->renamePath;
        $parent = dirname($renamed);
        $target = ($parent === '.' ? '' : $parent.'/').$this->renameNewName;

        // Moving a file onto another one replaces it without a trace.
        if ($target !== $renamed && $manager->exists($target)) {
            $this->addError('renameNewName', __('tardis::media.name_taken', ['name' => $this->renameNewName]));

            return;
        }

        $manager->rename($renamed, $this->renameNewName);

        if (($this->infoFile['relative_path'] ?? null) === $renamed) {
            $this->showFileInfo($target);
        }

        $this->renamePath = null;
        $this->showRenameModal = false;
        $this->loadFiles();
    }

    public function confirmDelete(string $path): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_DELETE);

        $this->deletePath = $path;
        $this->deleteIsDirectory = $this->isDirectory($path);
        $this->fileUsage = $this->deleteIsDirectory ? [] : $this->usageOf($path);
        $this->deleteIsBulk = false;
        $this->showDeleteModal = true;
    }

    public function deleteFile(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_DELETE);

        $manager = app(MediaManager::class);

        if ($this->deleteIsBulk) {
            // A bulk delete is irreversible, so the modal has to be confirmed before anything is removed.
            foreach ($this->selectedFiles as $path) {
                $this->deleteTarget($manager, $path);
            }

            $this->selectedFiles = [];
        } elseif ($this->deletePath) {
            $this->deleteTarget($manager, $this->deletePath);
        }

        if ($this->infoFile !== null && ! $manager->exists((string) $this->infoFile['relative_path'])) {
            $this->closeFileInfo();
        }

        $this->deletePath = null;
        $this->deleteIsDirectory = false;
        $this->deleteIsBulk = false;
        $this->showDeleteModal = false;
        $this->loadFiles();
    }

    public function toggleSelect(string $path): void
    {
        if (in_array($path, $this->selectedFiles)) {
            $this->selectedFiles = array_values(array_diff($this->selectedFiles, [$path]));
        } else {
            $this->selectedFiles[] = $path;
        }
    }

    public function selectAll(): void
    {
        $this->selectedFiles = array_map(fn ($file) => $file['relative_path'], $this->files);
    }

    public function deselectAll(): void
    {
        $this->selectedFiles = [];
    }

    public function bulkDelete(): void
    {
        app(BreadAuthorization::class)->authorizeAbility(Abilities::MEDIA_DELETE);

        if (empty($this->selectedFiles)) {
            return;
        }

        // Deleting the whole selection in one click used to wipe it with no confirmation and no undo,
        // so this only arms the confirmation modal; deleteFile() does the actual work.
        $this->deletePath = null;
        $this->deleteIsDirectory = false;
        $this->deleteIsBulk = true;
        $this->showDeleteModal = true;
    }

    /**
     * Send the selection as one ZIP. The archive gets a unique temporary name
     * (two people downloading at once must not overwrite each other's file),
     * is read and removed before the response goes out, and its server path
     * never reaches the browser.
     */
    public function downloadSelected(): ?StreamedResponse
    {
        if (empty($this->selectedFiles)) {
            return null;
        }

        $manager = app(MediaManager::class);

        try {
            $zipPath = $manager->downloadZip($this->selectedFiles, 'media-export-'.Str::random(16).'.zip');
        } catch (RuntimeException $e) {
            // Keep the selection so the user can adjust it instead of losing the work.
            session()->flash('error', $e->getMessage());

            return null;
        }

        $contents = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        $this->selectedFiles = [];

        return response()->streamDownload(function () use ($contents) {
            echo $contents;
        }, 'media-export.zip', ['Content-Type' => 'application/zip']);
    }

    public function getBreadcrumbs(): array
    {
        return MediaBreadcrumbs::forPath($this->currentPath);
    }

    protected function isDirectory(string $relativePath): bool
    {
        foreach ($this->files as $file) {
            if (($file['relative_path'] ?? null) === $relativePath) {
                return ($file['type'] ?? null) === 'directory';
            }
        }

        return false;
    }

    /** @return list<array{source: string, label: string, url: ?string}> */
    protected function usageOf(string $relativePath): array
    {
        return app(MediaUsage::class)->find(trim(app(MediaSettings::class)->path(), '/').'/'.ltrim($relativePath, '/'));
    }

    protected function deleteTarget(MediaManager $manager, string $relativePath): void
    {
        if ($this->isDirectory($relativePath)) {
            $manager->deleteDirectory($relativePath);

            return;
        }

        $manager->deleteFile($relativePath);
    }
};
