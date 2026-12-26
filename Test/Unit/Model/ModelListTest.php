<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model;

use Angeo\AiModelCheck\Model\ModelList;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

class ModelListTest extends TestCase
{
    private function modelList(): ModelList
    {
        $dir = $this->createStub(Dir::class);
        $dir->method('getDir')->willReturn(dirname(__DIR__, 3));

        return new ModelList($dir, new File(), new Json());
    }

    public function testKnowsTheModelsThatStopOn14January2027(): void
    {
        $list = $this->modelList();
        foreach (['gpt-4o', 'gpt-4o-mini', 'gpt-4.1', 'gpt-4.1-mini'] as $name) {
            self::assertSame('2027-01-14', $list->find($name)['ends'] ?? null, $name);
        }
    }

    public function testFindsANameHoweverItIsWritten(): void
    {
        $list = $this->modelList();
        $names = [
            ' GPT-4o ' => 'gpt-4o',
            'openai/gpt-4o' => 'gpt-4o',
            'openrouter/openai/gpt-4o' => 'gpt-4o',
            'openai:gpt-4o' => 'gpt-4o',
            'models/gemini-2.0-flash' => 'gemini-2.0-flash',
            'ft:gpt-4o-mini-2024-07-18:my-shop::abc123' => 'gpt-4o-mini-2024-07-18',
        ];
        foreach ($names as $written => $id) {
            self::assertSame($id, $list->find($written)['id'] ?? null, $written);
        }
    }

    public function testSaysNothingAboutOtherValues(): void
    {
        $list = $this->modelList();
        // Bedrock and Azure have their own end dates, so their names must not match.
        $names = ['us.anthropic.claude-sonnet-4-5-20250929-v1:0', 'my-gpt-4o'];
        foreach ([...$names, 'gpt-99', 'gpt-4o-mini-2099', 'sk-123', '', '1', 'ft:'] as $name) {
            self::assertNull($list->find($name), $name);
        }
    }

    /**
     * A wrong line in the data file would show up in every store, so check the file itself.
     */
    public function testTheDataFileIsComplete(): void
    {
        $raw = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/ai-models.json'), true);
        $ids = array_column($raw['models'], 'id');

        self::assertGreaterThan(150, count($ids));
        self::assertSame($ids, array_unique($ids), 'no name twice');
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $raw['updated']);
        foreach ($raw['models'] as $model) {
            self::assertSame($model['ends'], date('Y-m-d', (int) strtotime($model['ends'])), $model['id']);
            self::assertArrayHasKey($model['provider'], $raw['sources'], $model['id']);
            self::assertSame(strtolower($model['id']), $model['id'], 'lower case, or find() misses it');
            self::assertNotContains($model['replacement'], $ids, $model['id'] . ': the replacement stops too');
        }
    }
}
