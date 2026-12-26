<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Settings under ai_integration/model_check/* (global scope).
 */
class Config
{
    public const SECTION = 'ai_integration';
    public const GROUP = 'model_check';

    private const PATH_SHOW_MESSAGE = 'ai_integration/model_check/show_message';
    private const PATH_WARN_DAYS = 'ai_integration/model_check/warn_days';
    private const PATH_IGNORE_PATHS = 'ai_integration/model_check/ignore_paths';
    private const DEFAULT_WARN_DAYS = 60;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Show the message at the top of the admin?
     *
     * @return bool
     */
    public function showMessage(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_SHOW_MESSAGE);
    }

    /**
     * How many days before the end the warning starts.
     *
     * @return int
     */
    public function warnDays(): int
    {
        $days = (int) $this->scopeConfig->getValue(self::PATH_WARN_DAYS);

        return $days > 0 ? min($days, 365) : self::DEFAULT_WARN_DAYS;
    }

    /**
     * Did the merchant say that this setting does not matter?
     *
     * @param string $path
     * @return bool
     */
    public function isIgnored(string $path): bool
    {
        $lines = preg_split('/[\s,;]+/', (string) $this->scopeConfig->getValue(self::PATH_IGNORE_PATHS)) ?: [];
        foreach ($lines as $line) {
            $line = trim($line, '/');
            if ($line !== '' && ($path === $line || str_starts_with($path, $line . '/'))) {
                return true;
            }
        }

        return false;
    }
}
