<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Console\Command;

use Angeo\AiModelCheck\Console\Command\CheckCommand;
use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\ModelList;
use Angeo\AiModelCheck\Model\Report;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class CheckCommandTest extends TestCase
{
    /**
     * @param Finding[] $settings
     * @param Finding[] $code
     */
    private function tester(array $settings, array $code = []): CommandTester
    {
        $report = $this->createStub(Report::class);
        $report->method('settings')->willReturn($settings);
        $report->method('code')->willReturn($code);
        $modelList = $this->createStub(ModelList::class);
        $modelList->method('updated')->willReturn('2026-12-24');

        return new CommandTester(new CheckCommand($report, $modelList));
    }

    private function finding(string $status, string $type = Finding::TYPE_SETTING, bool $off = false): Finding
    {
        $place = 'Model/Source/A.php:3';

        return new Finding('gpt-4o', 'OpenAI', '2027-01-14', 21, $status, 'gpt-6-luna', $type, $place, 'default', $off);
    }

    public function testFailOnMakesItUsableInCi(): void
    {
        $cases = [
            [0, Finding::STOPPED, ''],
            [1, Finding::STOPPED, 'stopped'],
            [1, Finding::STOPPED, 'soon'],
            [0, Finding::SOON, 'stopped'],
            [1, Finding::SOON, 'soon'],
            [0, Finding::LATER, 'soon'],
        ];
        foreach ($cases as [$exit, $status, $failOn]) {
            $options = $failOn === '' ? [] : ['--fail-on' => $failOn];
            $tester = $this->tester([$this->finding($status)]);
            self::assertSame($exit, $tester->execute($options), $status . ' ' . $failOn);
        }
    }

    public function testAListOrAFeatureThatIsOffDoesNotFail(): void
    {
        $options = ['--fail-on' => 'soon', '--code' => true];

        $switchedOff = $this->finding(Finding::STOPPED, Finding::TYPE_SETTING, true);
        $offered = $this->finding(Finding::STOPPED, Finding::TYPE_OPTION);
        $inCode = $this->finding(Finding::STOPPED, Finding::TYPE_CODE);

        self::assertSame(0, $this->tester([$switchedOff])->execute($options));
        self::assertSame(0, $this->tester([], [$offered])->execute($options));
        self::assertSame(1, $this->tester([], [$inCode])->execute($options));
    }

    public function testPrintsWhereAndWhatToUse(): void
    {
        $offered = $this->finding(Finding::STOPPED, Finding::TYPE_OPTION);
        $tester = $this->tester([$this->finding(Finding::SOON)], [$offered]);
        $tester->execute(['--code' => true]);

        self::assertMatchesRegularExpression(
            '/gpt-4o +\| 2027-01-14 \| 21 +\| gpt-6-luna \| Model/',
            $tester->getDisplay()
        );
        self::assertStringContainsString('default, Model/Source/A.php: gpt-4o', $tester->getDisplay());
        self::assertStringContainsString('End dates checked on 2026-12-24.', $tester->getDisplay());
    }

    public function testJsonIsValid(): void
    {
        $tester = $this->tester([$this->finding(Finding::SOON)]);
        $tester->execute(['--format' => 'json']);
        $data = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('gpt-6-luna', $data['settings'][0]['replacement']);
        self::assertSame([], $data['code']);
    }

    public function testRefusesWrongOptions(): void
    {
        $wrong = [['--days' => 'abc'], ['--days' => '0'], ['--format' => 'xml'], ['--fail-on' => 'later']];
        foreach ($wrong as $options) {
            self::assertSame(2, $this->tester([])->execute($options), (string) json_encode($options));
        }
    }
}
