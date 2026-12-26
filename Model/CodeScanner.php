<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleListInterface;

/**
 * Looks for model names in the PHP and XML files of the enabled modules that are not
 * part of Magento. This finds models that no setting can change.
 */
class CodeScanner
{
    /** Folders that do not run in the store. */
    private const SKIP = '#/(Test|Tests|test|tests|vendor|node_modules|docs|\.git)/#';

    /** A name between quotes, or between XML tags. */
    private const NAME = '~["\'>]([A-Za-z0-9][A-Za-z0-9._:/-]{1,80})(?=["\'<])~';

    /** A name in the address of the API: ".../v1beta/models/gemini-2.0-flash:generateContent". */
    private const NAME_IN_URL = '~/models/([A-Za-z0-9][A-Za-z0-9._-]{1,80})(?=[:/"\'?])~';

    /** Comments in PHP and XML, and help texts in the admin form. */
    private const COMMENT = '~^\s*(\*|//|/\*|\#|<!--)|<(comment|tooltip|code)\b~';

    /**
     * @param ModuleListInterface $moduleList
     * @param ComponentRegistrarInterface $componentRegistrar
     * @param File $file
     * @param ModelList $modelList
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly File $file,
        private readonly ModelList $modelList
    ) {
    }

    /**
     * Every place in code that names a model with an end date.
     *
     * @return array<int, array{name: string, path: string, scope: string, option: bool}>
     */
    public function scan(): array
    {
        $paths = $this->componentRegistrar->getPaths(ComponentRegistrar::MODULE);
        $found = [];
        foreach ($this->moduleList->getNames() as $module) {
            if (isset($paths[$module]) && !str_starts_with($module, 'Magento_') && $module !== 'Angeo_AiModelCheck') {
                $found[] = $this->scanModule($module, $paths[$module]);
            }
        }

        return array_merge([], ...$found);
    }

    /**
     * Reads one module.
     *
     * @param string $module
     * @param string $dir
     * @return array<int, array{name: string, path: string, scope: string, option: bool}>
     */
    private function scanModule(string $module, string $dir): array
    {
        $found = [];
        foreach ($this->files($dir) as $path) {
            $short = substr($path, strlen($dir) + 1);
            // The defaults in etc/config.xml are part of the settings, and ConfigScanner reads those.
            if ($short === 'etc/config.xml' || preg_match(self::SKIP, '/' . $short) === 1) {
                continue;
            }
            foreach (explode("\n", $this->file->fileGetContents($path)) as $number => $line) {
                if (preg_match(self::COMMENT, $line) === 1) {
                    continue;
                }
                preg_match_all(self::NAME, $line, $names);
                preg_match_all(self::NAME_IN_URL, $line, $inUrl);
                foreach (array_unique([...$names[1], ...$inUrl[1]]) as $name) {
                    if ($this->modelList->find($name) !== null) {
                        $found[] = [
                            'name' => $name,
                            'path' => $short . ':' . ($number + 1),
                            'scope' => $module,
                            'option' => str_contains($short, '/Source/') || str_ends_with($short, '/system.xml'),
                        ];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * PHP and XML files of a module.
     *
     * @param string $dir
     * @return array<int, string>
     */
    private function files(string $dir): array
    {
        try {
            $files = $this->file->readDirectoryRecursively($dir);
        } catch (FileSystemException) {
            return [];
        }
        $files = array_filter(
            $files,
            static fn (string $path): bool => preg_match('/\.(php|phtml|xml)$/', $path) === 1
        );
        sort($files);

        return $files;
    }
}
