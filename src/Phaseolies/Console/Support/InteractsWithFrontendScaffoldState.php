<?php

namespace Phaseolies\Console\Support;

use Symfony\Component\Process\Process;

trait InteractsWithFrontendScaffoldState
{
    /**
     * Build a new frontend scaffold state payload.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    protected function newFrontendScaffoldState(array $metadata = []): array
    {
        return [
            'version' => 1,
            'installed_at' => date('c'),
            'metadata' => $metadata,
            'files' => [],
            'directories' => [],
        ];
    }

    /**
     * Continue the recorded frontend scaffold state, or start a new one.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    protected function resumeFrontendScaffoldState(array $metadata = []): array
    {
        $state = $this->loadFrontendScaffoldState();

        if ($state === null) {
            return $this->newFrontendScaffoldState($metadata);
        }

        $state['metadata'] = $metadata;

        return $state;
    }

    /**
     * Get the manifest path used to track frontend scaffolding changes.
     *
     * @return string
     */
    protected function frontendScaffoldStatePath(): string
    {
        return storage_path('framework/frontend-scaffold.json');
    }

    /**
     * Get the backup directory used to restore overwritten files.
     *
     * @return string
     */
    protected function frontendScaffoldBackupPath(): string
    {
        return storage_path('framework/frontend-backups');
    }

    /**
     * Load the current frontend scaffold state manifest.
     *
     * @return array<string, mixed>|null
     */
    protected function loadFrontendScaffoldState(): ?array
    {
        $path = $this->frontendScaffoldStatePath();

        if (!is_file($path)) {
            return null;
        }

        $state = json_decode((string) file_get_contents($path), true);

        return is_array($state) ? $state : null;
    }

    /**
     * Persist the frontend scaffold state manifest.
     *
     * @param array<string, mixed> $state
     * @return void
     */
    protected function saveFrontendScaffoldState(array $state): void
    {
        $path = $this->frontendScaffoldStatePath();
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    }

    /**
     * Remove the persisted frontend scaffold state manifest.
     *
     * @return void
     */
    protected function forgetFrontendScaffoldState(): void
    {
        $path = $this->frontendScaffoldStatePath();

        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Record a file mutation so it can be restored later.
     *
     * @param array<string, mixed> $state
     * @param string $path
     * @return void
     */
    protected function rememberFrontendFileMutation(array &$state, string $path): void
    {
        if (isset($state['files'][$path])) {
            return;
        }

        $entry = [
            'existed_before' => is_file($path),
            'backup' => null,
        ];

        if ($entry['existed_before']) {
            $entry['backup'] = $this->backupFrontendFile($path);
        }

        $state['files'][$path] = $entry;
    }

    /**
     * Record the checksum of a tracked file as the installer left it.
     *
     * @param array<string, mixed> $state
     * @param string $path
     * @return void
     */
    protected function rememberFrontendFileChecksum(array &$state, string $path): void
    {
        if (isset($state['files'][$path]) && is_file($path)) {
            $state['files'][$path]['checksum'] = sha1_file($path);
        }
    }

    /**
     * Record the lines a patch changed so uninstall can undo just that change.
     *
     * @param array<string, mixed> $state
     * @param string $path
     * @param string $original
     * @param string $patched
     * @return void
     */
    protected function rememberFrontendFilePatch(array &$state, string $path, string $original, string $patched): void
    {
        $prefix = strspn($original ^ $patched, "\0");
        $suffix = min(
            strspn(strrev($original) ^ strrev($patched), "\0"),
            min(strlen($original), strlen($patched)) - $prefix
        );

        $start = strrpos(substr($original, 0, $prefix), "\n");
        $start = $start === false ? 0 : $start + 1;
        $suffix = $this->extendToLineEnd($original, $suffix);
        $suffix = min($suffix, $this->extendToLineEnd($patched, $suffix));

        $state['files'][$path]['patches'][] = $this->frontendPatchHunk(
            substr($original, $start, strlen($original) - $start - $suffix),
            substr($patched, $start, strlen($patched) - $start - $suffix)
        );
    }

    /**
     * Narrow a patch that appends lines after a separating comma to just the appended lines.
     *
     * @param string $original
     * @param string $patched
     * @return array{original: string, patched: string}
     */
    protected function frontendPatchHunk(string $original, string $patched): array
    {
        $before = explode("\n", $original);
        $after = explode("\n", $patched);

        if ($original === '' || count($after) <= count($before)) {
            return ['original' => $original, 'patched' => $patched];
        }

        foreach ($before as $index => $line) {
            if ($after[$index] !== $line && !$this->addsOneComma($line, $after[$index])) {
                return ['original' => $original, 'patched' => $patched];
            }
        }

        return [
            'original' => '',
            'patched' => "\n" . implode("\n", array_slice($after, count($before))),
        ];
    }

    /**
     * Determine whether a line differs from another only by one inserted comma.
     *
     * @param string $line
     * @param string $changed
     * @return bool
     */
    protected function addsOneComma(string $line, string $changed): bool
    {
        if (strlen($changed) !== strlen($line) + 1) {
            return false;
        }

        $offset = strspn($line ^ $changed, "\0");

        return $changed[$offset] === ',' && substr($changed, 0, $offset) . substr($changed, $offset + 1) === $line;
    }

    /**
     * Shrink a common suffix so it starts at the end of a line.
     *
     * @param string $contents
     * @param int $suffix
     * @return int
     */
    protected function extendToLineEnd(string $contents, int $suffix): int
    {
        $end = strpos($contents, "\n", strlen($contents) - $suffix);

        return $end === false ? 0 : strlen($contents) - $end;
    }

    /**
     * Record a directory lifecycle so uninstall can optionally clean it up.
     *
     * @param array<string, mixed> $state
     * @param string $path
     * @param bool $onlyIfEmpty
     * @return void
     */
    protected function rememberFrontendDirectoryLifecycle(array &$state, string $path, bool $onlyIfEmpty = false): void
    {
        if (isset($state['directories'][$path])) {
            return;
        }

        $state['directories'][$path] = [
            'existed_before' => is_dir($path),
            'only_if_empty' => $onlyIfEmpty,
        ];
    }

    /**
     * Backup a file before it is overwritten.
     *
     * @param string $path
     * @return string
     */
    protected function backupFrontendFile(string $path): string
    {
        $backupDirectory = $this->frontendScaffoldBackupPath();

        if (!is_dir($backupDirectory)) {
            mkdir($backupDirectory, 0777, true);
        }

        $backupPath = $backupDirectory . DIRECTORY_SEPARATOR . sha1($path) . '.bak';
        copy($path, $backupPath);

        return $backupPath;
    }

    /**
     * Restore all tracked files and directories to their previous state.
     *
     * @param array<string, mixed> $state
     * @param bool $removeNodeModules
     * @return array<string, string>
     */
    protected function restoreFrontendScaffoldState(array $state, bool $removeNodeModules = false): array
    {
        $kept = [];

        foreach (array_reverse(array_keys($state['files'] ?? [])) as $path) {
            $entry = $state['files'][$path];

            if (!empty($entry['backup']) && is_file($entry['backup'])) {
                if (!$this->restoreFrontendFile($path, $entry)) {
                    $kept[$path] = $entry['backup'];
                }

                continue;
            }

            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach (array_reverse(array_keys($state['directories'] ?? [])) as $path) {
            $entry = $state['directories'][$path];

            if (($entry['existed_before'] ?? true) === true || !is_dir($path)) {
                continue;
            }

            if ($path === base_path('node_modules') && !$removeNodeModules) {
                continue;
            }

            if ($entry['only_if_empty'] ?? false) {
                if ($this->isDirectoryEmpty($path)) {
                    rmdir($path);
                }

                continue;
            }

            $this->deleteDirectoryRecursively($path);
        }

        $this->cleanupFrontendDirectories();

        return $kept;
    }

    /**
     * Put back a backed up file without losing edits made after install.
     *
     * @param string $path
     * @param array<string, mixed> $entry
     * @return bool
     */
    protected function restoreFrontendFile(string $path, array $entry): bool
    {
        if (!is_file($path) || !isset($entry['checksum']) || sha1_file($path) === $entry['checksum']) {
            $directory = dirname($path);
            if (!is_dir($directory)) {
                mkdir($directory, 0777, true);
            }

            return copy($entry['backup'], $path);
        }

        $patches = $entry['patches'] ?? [];
        $contents = (string) file_get_contents($path);

        if ($patches === []) {
            return false;
        }

        foreach (array_reverse($patches) as $patch) {
            if ($patch['patched'] === '' || substr_count($contents, $patch['patched']) !== 1) {
                return false;
            }

            $contents = str_replace($patch['patched'], $patch['original'], $contents);
        }

        if (str_ends_with($path, '.php') && !$this->parsesAsPhp($contents)) {
            return false;
        }

        return file_put_contents($path, $contents) !== false;
    }

    /**
     * Determine whether the given source is valid PHP.
     *
     * @param string $contents
     * @return bool
     */
    protected function parsesAsPhp(string $contents): bool
    {
        try {
            token_get_all($contents, TOKEN_PARSE);
        } catch (\ParseError) {
            return false;
        }

        return true;
    }

    /**
     * Run Composer in the application, streaming its output.
     *
     * Inside a Composer script, such as create-project, COMPOSER_BINARY points
     * at the running Composer, which may not be on the PATH.
     *
     * @param array<int, string> $arguments
     * @return bool
     */
    protected function runComposer(array $arguments): bool
    {
        $binary = getenv('COMPOSER_BINARY');
        $composer = is_string($binary) && $binary !== '' ? [PHP_BINARY, $binary] : ['composer'];

        $process = new Process([...$composer, ...$arguments, '--no-interaction'], base_path());
        $process->setTimeout(600);
        $process->run(function ($type, $buffer) {
            echo $buffer;
        });

        return $process->isSuccessful();
    }

    /**
     * Remove empty client/build directories left after uninstall.
     *
     * @return void
     */
    protected function cleanupFrontendDirectories(): void
    {
        foreach ([
            client_path('js'),
            client_path('css'),
            client_path(),
            base_path('client/js'),
            base_path('client/css'),
            base_path('client'),
            public_path('build'),
        ] as $directory) {
            if (is_dir($directory) && $this->isDirectoryEmpty($directory)) {
                rmdir($directory);
            }
        }
    }

    /**
     * Determine whether a directory has no files left inside it.
     *
     * @param string $directory
     * @return bool
     */
    protected function isDirectoryEmpty(string $directory): bool
    {
        $items = scandir($directory);

        return $items !== false && count($items) === 2;
    }

    /**
     * Delete a directory tree recursively.
     *
     * @param string $directory
     * @return void
     */
    protected function deleteDirectoryRecursively(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path)) {
                $this->deleteDirectoryRecursively($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
