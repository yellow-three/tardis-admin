<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types;

use Tardis\Formfields\Formfield;
use Tardis\Formfields\Types\Concerns\StoresUploadedFile;

class FileField extends Formfield
{
    use StoresUploadedFile;

    protected array $configurable = ['mimes', 'max_size' => 'maxSize', 'disk', 'directory'];

    public array $mimes = [];

    public int $maxSize = 0;

    public string $disk = 'public';

    public string $directory = 'uploads';

    public function mimes(array $mimes): self
    {
        $this->mimes = $mimes;

        return $this;
    }

    public function maxSize(int $kb): self
    {
        $this->maxSize = $kb;

        return $this;
    }

    public function disk(string $disk): self
    {
        $this->disk = $disk;

        return $this;
    }

    public function directory(string $directory): self
    {
        $this->directory = $directory;

        return $this;
    }

    public static function supportsTranslation(): bool
    {
        return false;
    }

    public function type(): string
    {
        return 'file';
    }

    public function render(): string
    {
        return 'tardis::formfields.file';
    }

    protected function extraViewData(): array
    {
        return [
            'mimes' => $this->mimes,
            'maxSize' => $this->maxSize,
        ];
    }
}
