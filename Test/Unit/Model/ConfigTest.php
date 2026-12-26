<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Test\Unit\Model;

use Angeo\AiModelCheck\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(?string $value): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($value);

        return new Config($scopeConfig);
    }

    public function testWarnDaysHasLimits(): void
    {
        self::assertSame(30, $this->config('30')->warnDays());
        self::assertSame(365, $this->config('9999')->warnDays());
        self::assertSame(60, $this->config('')->warnDays());
        self::assertSame(60, $this->config('-5')->warnDays());
    }

    public function testIgnoredPathsCoverWhatIsBelowThem(): void
    {
        $config = $this->config("texts/openai\n/video/general/model , a/b/c");

        self::assertTrue($config->isIgnored('texts/openai/model'));
        self::assertTrue($config->isIgnored('video/general/model'));
        self::assertTrue($config->isIgnored('a/b/c'));
        self::assertFalse($config->isIgnored('texts/openai_old/model'));
        self::assertFalse($config->isIgnored('video/general/other'));
        self::assertFalse($this->config(null)->isIgnored('texts/openai/model'));
    }
}
