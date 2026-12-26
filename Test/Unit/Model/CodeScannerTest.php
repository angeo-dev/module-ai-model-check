<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model;

use Angeo\AiModelCheck\Model\CodeScanner;
use Angeo\AiModelCheck\Model\ModelList;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

class CodeScannerTest extends TestCase
{
    /**
     * @param array<int, string> $enabled
     * @return array<int, array<string, mixed>>
     */
    private function scan(array $enabled): array
    {
        $files = dirname(__DIR__) . '/_files/AcmeTexts';
        $modules = $this->createStub(ModuleListInterface::class);
        $modules->method('getNames')->willReturn($enabled);
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturn(
            ['Acme_Texts' => $files, 'Magento_Texts' => $files, 'Acme_Gone' => $files . '/does-not-exist']
        );
        $dir = $this->createStub(Dir::class);
        $dir->method('getDir')->willReturn(dirname(__DIR__, 3));

        return (new CodeScanner($modules, $registrar, new File(), new ModelList($dir, new File(), new Json())))->scan();
    }

    public function testFindsNamesInCodeAndInLists(): void
    {
        $found = array_map(
            static fn (array $row): string => implode(' ', [
                $row['scope'],
                $row['path'],
                $row['name'],
                $row['option'] ? 'in a list' : 'in code',
            ]),
            $this->scan(['Acme_Texts'])
        );

        self::assertSame(
            [
                'Acme_Texts Model/Client.php:5 gpt-image-1 in code',
                'Acme_Texts Model/Client.php:6 openai/gpt-4o-mini in code',
                'Acme_Texts Model/Client.php:8 gemini-2.0-flash in code',
                'Acme_Texts Model/Config/Source/Models.php:4 gpt-3.5-turbo in a list',
                'Acme_Texts etc/adminhtml/system.xml:4 GPT-4.1 in a list',
                'Acme_Texts etc/adminhtml/system.xml:4 gpt-4.1 in a list',
            ],
            $found,
            'not in comments, not in tests, and not in etc/config.xml, which is part of the settings'
        );
    }

    public function testSkipsMagentoAndModulesThatAreOff(): void
    {
        self::assertSame([], $this->scan(['Magento_Texts']));
        self::assertSame([], $this->scan([]));
    }

    public function testAMissingFolderIsNoError(): void
    {
        self::assertSame([], $this->scan(['Acme_Gone', 'Acme_Unknown']));
    }
}
