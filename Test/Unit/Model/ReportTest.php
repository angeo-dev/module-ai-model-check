<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model;

use Angeo\AiModelCheck\Model\CodeScanner;
use Angeo\AiModelCheck\Model\Config;
use Angeo\AiModelCheck\Model\ConfigScanner;
use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\ModelList;
use Angeo\AiModelCheck\Model\Report;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase
{
    /** @var array<string, string> */
    private array $stored = [];

    /** @var int */
    private int $scans = 0;

    /**
     * @param string $today
     * @param array<int, array{0: string, 1: string, 2?: bool}> $settings name, path, switched off
     * @param string $ignored
     */
    private function report(string $today, array $settings, string $ignored = ''): Report
    {
        $configScanner = $this->createStub(ConfigScanner::class);
        $configScanner->method('scan')->willReturnCallback(function () use ($settings): array {
            $this->scans++;
            return array_map(static fn (array $row): array => [
                'name' => $row[0], 'path' => $row[1], 'scope' => 'default', 'switchedOff' => $row[2] ?? false,
            ], $settings);
        });
        $codeScanner = $this->createStub(CodeScanner::class);
        $codeScanner->method('scan')->willReturn([
            ['name' => 'gpt-3.5-turbo', 'path' => 'Model/Models.php:4', 'scope' => 'Acme_Texts', 'option' => true],
            ['name' => 'gpt-4o', 'path' => 'Model/Client.php:9', 'scope' => 'Acme_Texts', 'option' => false],
        ]);
        $dir = $this->createStub(Dir::class);
        $dir->method('getDir')->willReturn(dirname(__DIR__, 3));
        $config = $this->createStub(Config::class);
        $config->method('warnDays')->willReturn(60);
        $config->method('isIgnored')->willReturnCallback(static fn (string $path): bool => $path === $ignored);
        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtDate')->willReturn($today);
        $cache = $this->createStub(ConfigCache::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->stored[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id): bool {
            $this->stored[$id] = $data;
            return true;
        });
        $cache->method('remove')->willReturnCallback(function (string $id): bool {
            unset($this->stored[$id]);
            return true;
        });

        return new Report(
            $configScanner,
            $codeScanner,
            new ModelList($dir, new File(), new Json()),
            $config,
            $dateTime,
            $cache,
            new Json()
        );
    }

    public function testStatusFollowsTheDay(): void
    {
        $days = [
            '2026-11-14' => [61, Finding::LATER],
            '2026-11-15' => [60, Finding::SOON],
            '2027-01-13' => [1, Finding::SOON],
            '2027-01-14' => [0, Finding::STOPPED],
            '2027-01-15' => [-1, Finding::STOPPED],
        ];
        foreach ($days as $today => [$left, $status]) {
            $finding = $this->report($today, [['gpt-4o', 'a/b/model']])->settings()[0];
            self::assertSame($left, $finding->daysLeft, $today);
            self::assertSame($status, $finding->status, $today);
        }
        self::assertSame('OpenAI', $finding->provider);
        self::assertSame('gpt-6-luna', $finding->replacement);
    }

    public function testTheNumberOfDaysCanBeGiven(): void
    {
        $report = $this->report('2026-12-24', [['gpt-4o', 'a/b/model']]);

        self::assertSame(Finding::LATER, $report->settings(20)[0]->status);
        self::assertSame(Finding::SOON, $report->settings(21)[0]->status);
    }

    public function testTheEarliestEndComesFirst(): void
    {
        $report = $this->report('2026-12-24', [['gpt-4o', 'x/y/z'], ['gpt-4o', 'a/b/c'], ['gpt-3.5-turbo', 'q/r/s']]);

        self::assertSame(
            ['q/r/s', 'a/b/c', 'x/y/z'],
            array_map(static fn (Finding $finding): string => $finding->place, $report->settings())
        );
    }

    public function testCodeAndListsHaveTheirOwnType(): void
    {
        self::assertSame(
            [Finding::TYPE_OPTION, Finding::TYPE_CODE],
            array_map(static fn (Finding $finding): string => $finding->type, $this->report('2026-12-24', [])->code())
        );
    }

    public function testWarningsLeaveOutWhatDoesNotMatter(): void
    {
        $report = $this->report(
            '2026-12-24',
            [
                ['gpt-4o', 'used/a/model'],
                ['gpt-4o', 'off/a/model', true],
                ['gpt-4o', 'ignored/a/model'],
                ['gemini-3.1-flash-lite', 'later/a/model'],
            ],
            'ignored/a/model'
        );

        self::assertSame(
            ['used/a/model'],
            array_map(static fn (Finding $finding): string => $finding->place, $report->warnings())
        );
    }

    public function testTheCacheHoldsUntilASettingOrTheDayChanges(): void
    {
        $settings = [['gpt-4o', 'a/b/model', true]];
        $first = $this->report('2026-12-24', $settings)->cachedSettings();
        $second = $this->report('2026-12-24', $settings)->cachedSettings();

        self::assertSame(1, $this->scans, 'the second call reads the cache');
        self::assertEquals($first, $second);

        $this->report('2026-12-24', $settings)->clear();
        $this->report('2026-12-24', $settings)->cachedSettings();
        self::assertSame(2, $this->scans, 'a setting changed');

        self::assertSame(20, $this->report('2026-12-25', $settings)->cachedSettings()[0]->daysLeft);
        self::assertSame(3, $this->scans, 'a new day, a new count');
    }

    public function testSaysWhenTheListIsOld(): void
    {
        $list = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/data/ai-models.json'), true);
        $updated = new \DateTimeImmutable($list['updated']);

        self::assertFalse($this->report($updated->modify('+90 days')->format('Y-m-d'), [])->isListOld());
        self::assertTrue($this->report($updated->modify('+91 days')->format('Y-m-d'), [])->isListOld());
    }
}
