<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Block\Adminhtml\System\Config;

use Angeo\AiModelCheck\Model\Config;
use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\ModelList;
use Angeo\AiModelCheck\Model\Report;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * The table on Stores > Configuration > Services > AI Integration > AI Model Check.
 */
class Models extends Field
{
    /** @var string */
    protected $_template = 'Angeo_AiModelCheck::system/config/models.phtml';

    /**
     * @param Context $context
     * @param Report $report
     * @param ModelList $modelList
     * @param Config $config
     * @param mixed[] $data
     */
    public function __construct(
        Context $context,
        private readonly Report $report,
        private readonly ModelList $modelList,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * One wide row in place of label and field.
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element)
    {
        return '<tr><td colspan="4">' . $this->toHtml() . '</td></tr>';
    }

    /**
     * Everything that names a model with an end date.
     *
     * @return Finding[]
     */
    public function getFindings(): array
    {
        return $this->report->cachedSettings();
    }

    /**
     * The date of the list, in the language of the admin user.
     *
     * @return string
     */
    public function getListDate(): string
    {
        return $this->day($this->modelList->updated());
    }

    /**
     * Is it time to update the module?
     *
     * @return bool
     */
    public function isListOld(): bool
    {
        return $this->report->isListOld();
    }

    /**
     * What the "Status" column says.
     *
     * @param Finding $finding
     * @return string
     */
    public function getStatus(Finding $finding): string
    {
        return (string) match (true) {
            $finding->switchedOff => __('Feature is off'),
            $this->config->isIgnored($finding->place) => __('Ignored'),
            $finding->daysLeft === 0 => __('Stops today'),
            $finding->status === Finding::STOPPED => __('Stopped'),
            default => __('%1 days left', $finding->daysLeft),
        };
    }

    /**
     * The CSS class of the "Status" column.
     *
     * @param Finding $finding
     * @return string
     */
    public function getStatusClass(Finding $finding): string
    {
        if ($finding->switchedOff || $this->config->isIgnored($finding->place)) {
            return '';
        }

        return match ($finding->status) {
            Finding::STOPPED => 'grid-severity-critical',
            Finding::SOON => 'grid-severity-minor',
            default => 'grid-severity-notice',
        };
    }

    /**
     * The settings page of the module that uses the model.
     *
     * @param Finding $finding
     * @return string
     */
    public function getSettingUrl(Finding $finding): string
    {
        $params = ['section' => explode('/', $finding->place)[0]];
        [$scope, $code] = explode('/', $finding->scope) + [1 => ''];
        if ($scope === 'websites' || $scope === 'stores') {
            $params[rtrim($scope, 's')] = $scope === 'websites'
                ? $this->_storeManager->getWebsite($code)->getId()
                : $this->_storeManager->getStore($code)->getId();
        }

        return $this->getUrl('adminhtml/system_config/edit', $params);
    }

    /**
     * A day in the language of the admin user.
     *
     * @param string $date Y-m-d
     * @return string
     */
    public function day(string $date): string
    {
        return $this->_localeDate->formatDateTime(
            new \DateTime($date . ' 12:00:00', new \DateTimeZone('UTC')),
            \IntlDateFormatter::LONG,
            \IntlDateFormatter::NONE,
            null,
            'UTC'
        );
    }
}
