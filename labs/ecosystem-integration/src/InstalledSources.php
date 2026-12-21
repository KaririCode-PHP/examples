<?php

declare(strict_types=1);

namespace EcosystemLab;

use Composer\InstalledVersions;

/** The types the installed kariricode/* packages declare, read from their src/ without loading them. */
final readonly class InstalledSources
{
    /**
     * @param string $kinds the kinds of type to list, as a regular expression
     *
     * @return array<string, list<string>> fully qualified name => files that declare it
     */
    public static function types(string $kinds = 'class|interface|enum|trait'): array
    {
        $types = [];

        foreach (self::packages() as $package) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(InstalledVersions::getInstallPath($package) . '/src', \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS));

            foreach ($files as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    foreach (self::declared((string) file_get_contents($file->getPathname()), $kinds) as $type) {
                        $types[$type][] = $package . ':' . $file->getFilename();
                    }
                }
            }
        }

        return $types;
    }

    /** @return list<string> */
    public static function packages(): array
    {
        return array_values(array_unique(array_filter(
            InstalledVersions::getInstalledPackages(),
            static fn(string $package): bool => str_starts_with($package, 'kariricode/') && is_dir(InstalledVersions::getInstallPath($package) . '/src'),
        )));
    }

    /** @return list<string> */
    private static function declared(string $code, string $kinds): array
    {
        $namespace = preg_match('/^namespace\s+([\w\\\\]+)\s*;/m', $code, $found) === 1 ? $found[1] . '\\' : '';
        preg_match_all('/^(?:(?:final|abstract|readonly)\s+)*(?:' . $kinds . ')\s+(\w+)/m', $code, $names);

        return array_map(static fn(string $name): string => $namespace . $name, $names[1]);
    }
}
