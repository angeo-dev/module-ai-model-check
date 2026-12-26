<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Integration;

use Angeo\AiModelCheck\Model\Report;
use Angeo\AiModelCheck\Model\System\Message\StoppingModels;
use Magento\Config\Model\Config\Factory;
use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\Notification\MessageList;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;

/**
 * The parts that only a real store can show: merged settings, scopes, events and the cache.
 *
 * The name of the store is an ordinary text setting. A model name in it is found like any other.
 * The two models stopped in 2026, so the test gives the same result on every day.
 * No database isolation: inside its transaction Magento never reaches the "commit after" events.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation disabled
 * @magentoCache config enabled
 */
class WarningTest extends TestCase
{
    private const PATH = 'general/store_information/name';

    protected function tearDown(): void
    {
        $this->save(['inherit' => 1], 'default');
        $this->save(['inherit' => 1]);
    }

    /**
     * Saves the way the admin does: a value, or the box that says "use the value of the level above".
     *
     * @param array<string, int|string> $field
     */
    private function save(array $field, ?string $store = null): void
    {
        $config = Bootstrap::getObjectManager()->create(Factory::class)->create();
        $config->setSection('general')->setGroups(['store_information' => ['fields' => ['name' => $field]]]);
        if ($store !== null) {
            $config->setStore($store);
        }
        $config->save();
    }

    /**
     * @return array<int, string> "scope model" for the setting of this test
     */
    private function warnings(): array
    {
        $found = [];
        foreach (Bootstrap::getObjectManager()->create(Report::class)->warnings() as $finding) {
            if ($finding->place === self::PATH) {
                $found[] = $finding->scope . ' ' . $finding->model;
            }
        }

        return $found;
    }

    public function testTheWarningFollowsTheSettings(): void
    {
        self::assertSame([], $this->warnings());

        $this->save(['value' => 'dall-e-3']);
        self::assertSame(['default dall-e-3'], $this->warnings(), 'saved: the stored result is gone');

        $this->save(['value' => 'gpt-3.5-turbo'], 'default');
        self::assertSame(
            ['default dall-e-3', 'stores/default gpt-3.5-turbo'],
            $this->warnings(),
            'a store view with its own value'
        );

        $this->save(['inherit' => 1], 'default');
        self::assertSame(['default dall-e-3'], $this->warnings(), 'the store view follows again');

        $this->save(['value' => 'Acme Shop']);
        self::assertSame([], $this->warnings(), 'no model any more');
    }

    public function testMagentoKnowsTheMessageAndTheCommand(): void
    {
        $objectManager = Bootstrap::getObjectManager();

        $messages = array_filter(
            $objectManager->get(MessageList::class)->asArray(),
            static fn (object $message): bool => $message instanceof StoppingModels
        );
        self::assertCount(1, $messages);

        $names = array_map(
            static fn (Command $command): ?string => $command->getName(),
            $objectManager->get(CommandListInterface::class)->getCommands()
        );
        self::assertContains('ai-models:check', $names);
    }
}
