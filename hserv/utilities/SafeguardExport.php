<?php
/**
 * Filesystem operations specific to interactive safeguard exports.
 *
 * @project Heurist academic knowledge management system
 * @copyright (C) 2024 onwards Heurist Network
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
 */
namespace hserv\utilities;

class SafeguardExport
{
    /**
     * Acquire a nonblocking, process-lifetime lock on the shared filestore.
     *
     * Return the open handle, false if another operation holds the lock, or
     * throw if locking is unavailable. The caller must retain the handle until
     * the request ends. PHP closes it even on exit/fatal error. Never unlink
     * the lock file: another worker could otherwise lock a different inode.
     */
    public static function acquireLock(string $path, bool $shared = false)
    {
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open safeguard lock file '.$path);
        }
        $wouldBlock = 0;
        if (!flock($handle, ($shared ? LOCK_SH : LOCK_EX) | LOCK_NB, $wouldBlock)) {
            fclose($handle);
            if ($wouldBlock) {
                return false;
            }
            throw new \RuntimeException('Cannot acquire safeguard lock on '.$path);
        }
        return $handle;
    }

    /** Create a directory and verify writability; folderCreate alone is insufficient. */
    public static function ensureDirectory(string $path): void
    {
        if ((!is_dir($path) && !@mkdir($path, 0775, true)) || !is_dir($path)
            || !is_writable($path) || !is_executable($path)) {
            throw new \RuntimeException('Cannot create or write safeguard directory '.$path);
        }
    }

    /** Delete only the requested staging tree, without following symbolic links. */
    public static function removeTree(string $path, callable $progress): void
    {
        if (is_link($path) || is_file($path)) {
            if (!@unlink($path)) {
                throw new \RuntimeException('Cannot remove previous safeguard file '.$path);
            }
            $progress();
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $entry) {
            self::removeTree($entry->getPathname(), $progress);
        }
        if (!@rmdir($path)) {
            throw new \RuntimeException('Cannot remove previous safeguard directory '.$path);
        }
        $progress();
    }

    /**
     * Copy only explicitly selected top-level directories, even if the list is
     * empty. The general folderRecurseCopy helper interprets [] as "copy all".
     */
    public static function copySelected(string $source, string $destination, array $folders,
        bool $copyRootFiles, callable $progress): void
    {
        foreach (array_unique($folders) as $folder) {
            $folder = rtrim($folder, '/');
            self::copyTree($folder, $destination.'/'.basename($folder), $progress);
        }
        if ($copyRootFiles) {
            foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($entry->isFile()) {
                    self::copyFile($entry->getPathname(), $destination.'/'.$entry->getFilename(), $progress);
                }
            }
        }
    }

    /** Copy a directory, checking every copy and guarding against symlink cycles. */
    public static function copyTree(string $source, string $destination, callable $progress, array $ancestors = []): void
    {
        $real = realpath($source);
        if ($real === false || !is_dir($source) || isset($ancestors[$real])) {
            throw new \RuntimeException('Cannot copy safeguard directory '.$source.' (missing or circular link)');
        }
        $ancestors[$real] = true;
        self::ensureDirectory($destination);
        foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $target = $destination.'/'.$entry->getFilename();
            if ($entry->isDir()) {
                self::copyTree($entry->getPathname(), $target, $progress, $ancestors);
            } elseif ($entry->isFile()) {
                self::copyFile($entry->getPathname(), $target, $progress);
            } else {
                throw new \RuntimeException('Cannot copy safeguard entry '.$entry->getPathname());
            }
        }
        $progress();
    }

    private static function copyFile(string $source, string $destination, callable $progress): void
    {
        if (!@copy($source, $destination)) {
            throw new \RuntimeException('Cannot copy safeguard file '.$source);
        }
        $progress();
    }

    /** Capture one definitions renderer and verify that the complete output was written. */
    public static function saveStructure(string $filename, callable $render, string $endMarker): void
    {
        ob_start();
        try {
            $render();
            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!is_string($content) || !str_contains($content, $endMarker)) {
            throw new \RuntimeException('Incomplete database definitions: '.basename($filename));
        }
        if (@file_put_contents($filename, $content) !== strlen($content)) {
            throw new \RuntimeException('Cannot write database definitions file '.$filename);
        }
    }

    /** Periodic FastCGI output while walking directories, without one line per file. */
    public static function progressReporter(string $message, callable $output): callable
    {
        $last = microtime(true);
        $count = 0;
        return static function () use ($message, $output, &$last, &$count): void {
            ++$count;
            $now = microtime(true);
            if ($now - $last >= 5) {
                $output($message.' ('.$count.' entries processed)<br>');
                $last = $now;
            }
        };
    }
}
