<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model\System\Message;

use Angeo\AiModelCheck\Model\Config;
use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\Report;
use Angeo\AiModelCheck\Model\System\Message\StoppingModels;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\Renderer\Placeholder;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

class StoppingModelsTest extends TestCase
{
    protected function setUp(): void
    {
        Phrase::setRenderer(new Placeholder());
    }

    /**
     * @param Finding[] $warnings
     * @param bool $show
     * @param bool $allowed
     */
    private function message(array $warnings, bool $show = true, bool $allowed = true): StoppingModels
    {
        $report = $this->createStub(Report::class);
        $report->method('warnings')->willReturn($warnings);
        $config = $this->createStub(Config::class);
        $config->method('showMessage')->willReturn($show);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://shop.test/admin');
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(
            static fn (\DateTimeInterface $date): string => $date->format('F j, Y')
        );
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn (string $text): string => htmlspecialchars($text));
        $escaper->method('escapeUrl')->willReturnArgument(0);

        return new StoppingModels($report, $config, $authorization, $url, $timezone, $escaper);
    }

    private function finding(string $model, string $ends, int $daysLeft): Finding
    {
        $status = $daysLeft <= 0 ? Finding::STOPPED : Finding::SOON;
        $type = Finding::TYPE_SETTING;

        return new Finding($model, 'OpenAI', $ends, $daysLeft, $status, 'gpt-6-luna', $type, 'a/b/c', 'default');
    }

    public function testNamesTheModelsByDate(): void
    {
        $text = $this->message([
            $this->finding('gpt-3.5-turbo', '2026-10-23', -62),
            $this->finding('gpt-4o', '2027-01-14', 21),
            $this->finding('gpt-4o', '2027-01-14', 21),
            $this->finding('gpt-4.1-mini', '2027-01-14', 21),
        ])->getText();

        self::assertStringContainsString('AI models that stopped on October 23, 2026: gpt-3.5-turbo.', $text);
        self::assertStringContainsString(
            'AI models that stop on January 14, 2027, in 21 days: gpt-4o, gpt-4.1-mini.',
            $text
        );
        self::assertStringContainsString('<a href="https://shop.test/admin">', $text);
    }

    public function testTheLastDay(): void
    {
        self::assertStringContainsString(
            'AI models that stop today: gpt-4o.',
            $this->message([$this->finding('gpt-4o', '2027-01-14', 0)])->getText()
        );
    }

    public function testShowsNothingWithoutAReason(): void
    {
        $warning = [$this->finding('gpt-4o', '2027-01-14', 21)];

        self::assertTrue($this->message($warning)->isDisplayed());
        self::assertFalse($this->message([])->isDisplayed());
        self::assertFalse($this->message($warning, false)->isDisplayed(), 'switched off in the settings');
        self::assertFalse($this->message($warning, true, false)->isDisplayed(), 'the admin user may not open the page');
    }

    public function testAStoppedModelIsCritical(): void
    {
        self::assertSame(
            MessageInterface::SEVERITY_CRITICAL,
            $this->message([$this->finding('gpt-4', '2026-10-23', -62)])->getSeverity()
        );
        self::assertSame(
            MessageInterface::SEVERITY_MAJOR,
            $this->message([$this->finding('gpt-4o', '2027-01-14', 21)])->getSeverity()
        );
    }

    public function testANewModelMakesANewMessage(): void
    {
        $one = $this->message([$this->finding('gpt-4o', '2027-01-14', 21)])->getIdentity();
        $two = $this->message([$this->finding('gpt-4.1', '2027-01-14', 21)])->getIdentity();
        $stopped = $this->message([$this->finding('gpt-4o', '2027-01-14', -1)])->getIdentity();

        self::assertNotSame($one, $two);
        self::assertNotSame($one, $stopped, 'a message that somebody closed comes back when the model stops');
    }
}
