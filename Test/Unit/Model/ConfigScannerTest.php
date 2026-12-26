<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model;

use Angeo\AiModelCheck\Model\ConfigScanner;
use Angeo\AiModelCheck\Model\ModelList;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class ConfigScannerTest extends TestCase
{
    /**
     * @param array<string, mixed> $default
     * @param array<string, mixed>|null $website
     * @param array<string, mixed>|null $store
     * @return array<int, string> "scope path name", with " off" for a feature that is switched off
     */
    private function scan(array $default, ?array $website = null, ?array $store = null): array
    {
        $trees = [
            'default' => $default,
            'websites' => $website ?? $default,
            'stores' => $store ?? $website ?? $default,
        ];
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path, string $scope) => $trees[$scope]);

        $websiteModel = $this->createStub(WebsiteInterface::class);
        $websiteModel->method('getId')->willReturn(1);
        $websiteModel->method('getCode')->willReturn('base');
        $storeModel = $this->createStub(StoreInterface::class);
        $storeModel->method('getWebsiteId')->willReturn(1);
        $storeModel->method('getCode')->willReturn('nl');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->willReturn([$websiteModel]);
        $storeManager->method('getStores')->willReturn([$storeModel]);

        $modelList = $this->createStub(ModelList::class);
        $modelList->method('find')->willReturnCallback(
            static fn (string $name): ?array => in_array($name, ['gpt-4o', 'gpt-4.1'], true) ? ['id' => $name] : null
        );

        return array_map(
            static fn (array $row): string => $row['scope'] . ' ' . $row['path'] . ' ' . $row['name']
                . ($row['switchedOff'] ? ' off' : ''),
            (new ConfigScanner($scopeConfig, $storeManager, $modelList))->scan()
        );
    }

    public function testFindsAModelInTheDefaults(): void
    {
        $tree = ['texts' => [
            'openai' => ['model' => 'gpt-4o', 'api_key' => '0:3:secret'],
            'general' => ['enabled' => '1'],
        ]];

        self::assertSame(['default texts/openai/model gpt-4o'], $this->scan($tree));
    }

    public function testListsAWebsiteAndAStoreOnlyWhereTheValueDiffers(): void
    {
        self::assertSame(
            ['default a/b/model gpt-4o', 'websites/base a/b/model gpt-4.1'],
            $this->scan(['a' => ['b' => ['model' => 'gpt-4o']]], ['a' => ['b' => ['model' => 'gpt-4.1']]])
        );
        self::assertSame(
            ['stores/nl a/b/model gpt-4o'],
            $this->scan(['a' => ['b' => ['model' => 'gpt-6-luna']]], null, ['a' => ['b' => ['model' => 'gpt-4o']]])
        );
    }

    public function testReadsListsButNotTexts(): void
    {
        self::assertSame(
            ['default a/b/models gpt-4o', 'default a/b/models gpt-4.1'],
            $this->scan(['a' => ['b' => ['models' => "gpt-4o, gpt-6-luna\ngpt-4.1", 'prompt' => 'Write like gpt-4o']]])
        );
        self::assertSame([], $this->scan(['a' => ['b' => ['text' => str_repeat('gpt-4o,', 60)]]]), 'too long');
    }

    public function testSaysWhenTheFeatureIsSwitchedOff(): void
    {
        self::assertSame(
            ['default a/b/model gpt-4o off'],
            $this->scan(['a' => ['b' => ['model' => 'gpt-4o', 'enabled' => '0'], 'general' => ['enabled' => '1']]]),
            'the switch next to the model'
        );
        self::assertSame(
            ['default a/b/model gpt-4o off'],
            $this->scan(['a' => ['b' => ['model' => 'gpt-4o'], 'general' => ['active' => '0']]]),
            'the main switch of the module'
        );
        self::assertSame(
            ['default a/b/c/model gpt-4o off'],
            $this->scan(['a' => ['b' => ['c' => ['model' => 'gpt-4o'], 'enabled' => '0']]]),
            'the switch of the group around it'
        );
        $translation = [
            'general' => ['enable' => '0'],
            'ai_engine' => ['openai_model' => 'gpt-4o'],
        ];
        self::assertSame(
            ['default ai_integration/automatic_translation/ai_engine/openai_model gpt-4o off'],
            $this->scan(['ai_integration' => ['automatic_translation' => $translation]]),
            'as in the translation module of Mage-OS'
        );
        self::assertSame(
            ['default a/b/model gpt-4o'],
            $this->scan(['a' => ['b' => ['model' => 'gpt-4o'], 'other' => ['enabled' => '0']]]),
            'the switch of another group'
        );
    }

    public function testAnEmptyStoreIsFine(): void
    {
        self::assertSame([], $this->scan([]));
    }
}
