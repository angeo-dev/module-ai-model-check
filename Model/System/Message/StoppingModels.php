<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model\System\Message;

use Angeo\AiModelCheck\Model\Config;
use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\Report;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;

/**
 * The message at the top of the admin: "AI models that stop on January 14, 2027, in 21 days: gpt-4o".
 */
class StoppingModels implements MessageInterface
{
    /** @var Finding[]|null */
    private ?array $warnings = null;

    /**
     * @param Report $report
     * @param Config $config
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $url
     * @param TimezoneInterface $timezone
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly Report $report,
        private readonly Config $config,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly TimezoneInterface $timezone,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getIdentity()
    {
        $models = [];
        foreach ($this->warnings() as $finding) {
            $models[$finding->model . $finding->status] = true;
        }

        return hash('sha256', 'ai_models_stopping' . implode(',', array_keys($models)));
    }

    /**
     * @inheritDoc
     */
    public function isDisplayed()
    {
        return $this->warnings() !== [];
    }

    /**
     * @inheritDoc
     */
    public function getText()
    {
        $texts = [];
        foreach ($this->byDate() as $ends => $findings) {
            $names = [];
            $daysLeft = 0;
            foreach ($findings as $finding) {
                $names[strtolower($finding->model)] ??= $finding->model;
                $daysLeft = $finding->daysLeft;
            }
            $names = $this->escaper->escapeHtml(implode(', ', $names));
            $texts[] = (string) match (true) {
                $daysLeft === 0 => __('AI models that stop today: %1.', $names),
                $daysLeft < 0 => __('AI models that stopped on %1: %2.', $this->date($ends), $names),
                default => __('AI models that stop on %1, in %2 days: %3.', $this->date($ends), $daysLeft, $names),
            };
        }
        $link = $this->url->getUrl(
            'adminhtml/system_config/edit',
            ['section' => Config::SECTION, '_fragment' => Config::SECTION . '_' . Config::GROUP . '-link']
        );

        return implode(' ', $texts) . ' ' . __(
            '<a href="%1">See which settings name them, and what to use now</a>.',
            $this->escaper->escapeUrl($link)
        );
    }

    /**
     * @inheritDoc
     */
    public function getSeverity()
    {
        foreach ($this->warnings() as $finding) {
            if ($finding->status === Finding::STOPPED) {
                return self::SEVERITY_CRITICAL;
            }
        }

        return self::SEVERITY_MAJOR;
    }

    /**
     * The warnings, grouped by end date.
     *
     * @return Finding[][]
     */
    private function byDate(): array
    {
        $dates = [];
        foreach ($this->warnings() as $finding) {
            $dates[$finding->ends][] = $finding;
        }

        return $dates;
    }

    /**
     * What to warn about, for admin users who may open the settings page.
     *
     * @return Finding[]
     */
    private function warnings(): array
    {
        return $this->warnings ??= $this->config->showMessage()
            && $this->authorization->isAllowed('Magento_Backend::ai_integration') ? $this->report->warnings() : [];
    }

    /**
     * A date in the language of the admin user.
     *
     * @param string $date Y-m-d
     * @return string
     */
    private function date(string $date): string
    {
        return $this->timezone->formatDateTime(
            new \DateTime($date . ' 12:00:00', new \DateTimeZone('UTC')),
            \IntlDateFormatter::LONG,
            \IntlDateFormatter::NONE,
            null,
            'UTC'
        );
    }
}
