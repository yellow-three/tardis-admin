<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Tardis\Support\Directory;

beforeEach(function () {
    $this->base = sys_get_temp_dir().'/tardis-directory-'.uniqid(getmypid().'-');
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->base);
});

test('it creates a nested directory and accepts one that exists', function () {
    Directory::ensure($this->base.'/a/b');
    Directory::ensure($this->base.'/a/b');

    expect(is_dir($this->base.'/a/b'))->toBeTrue();
});

test('it fails when the directory cannot be created', function () {
    mkdir($this->base);
    touch($this->base.'/file');

    expect(fn () => Directory::ensure($this->base.'/file/child'))->toThrow(RuntimeException::class);
});

test('processes that create the same directory at once all succeed', function () {
    $code = 'require $argv[1]; set_error_handler(function ($n, $m) { if (error_reporting() & $n) { fwrite(STDERR, $m); exit(1); } return true; });'
        .'while (microtime(true) < (float) $argv[3]) {} for ($i = 0; $i < 300; $i++) { Tardis\Support\Directory::ensure($argv[2]."/".$i."/x"); }';
    $start = (string) (microtime(true) + 0.5);

    $processes = array_map(function () use ($code, $start) {
        $process = new Process([PHP_BINARY, '-r', $code, dirname(__DIR__, 2).'/src/Support/Directory.php', $this->base, $start]);
        $process->start();

        return $process;
    }, range(1, 6));

    foreach ($processes as $process) {
        expect($process->wait())->toBe(0, $process->getErrorOutput());
    }
});
