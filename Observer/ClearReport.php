<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Observer;

use Angeo\AiModelCheck\Model\Report;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * A setting was saved or deleted: the next admin page looks again.
 */
class ClearReport implements ObserverInterface
{
    /**
     * @param Report $report
     */
    public function __construct(
        private readonly Report $report
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer): void
    {
        $this->report->clear();
    }
}
