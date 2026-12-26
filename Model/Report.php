<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Puts the end date and the replacement next to every model that the scanners find.
 */
class Report
{
    private const CACHE_ID = 'ai_model_check_';
    private const CACHE_LIFETIME = 3600;

    /** After this many days the list itself is too old to trust. */
    private const LIST_MAX_AGE = 90;

    /**
     * @param ConfigScanner $configScanner
     * @param CodeScanner $codeScanner
     * @param ModelList $modelList
     * @param Config $config
     * @param DateTime $dateTime
     * @param ConfigCache $cache
     * @param Json $json
     */
    public function __construct(
        private readonly ConfigScanner $configScanner,
        private readonly CodeScanner $codeScanner,
        private readonly ModelList $modelList,
        private readonly Config $config,
        private readonly DateTime $dateTime,
        private readonly ConfigCache $cache,
        private readonly Json $json
    ) {
    }

    /**
     * Models in the settings, the earliest end date first.
     *
     * @param int|null $warnDays Up to this many days before the end the status is "soon"
     * @return Finding[]
     */
    public function settings(?int $warnDays = null): array
    {
        $findings = [];
        foreach ($this->configScanner->scan() as $row) {
            $findings[] = $this->finding(
                $row['name'],
                $row['path'],
                $row['scope'],
                Finding::TYPE_SETTING,
                $warnDays,
                $row['switchedOff']
            );
        }

        return $this->sort($findings);
    }

    /**
     * Models in the code of modules, the earliest end date first.
     *
     * @param int|null $warnDays
     * @return Finding[]
     */
    public function code(?int $warnDays = null): array
    {
        $findings = [];
        foreach ($this->codeScanner->scan() as $row) {
            $type = $row['option'] ? Finding::TYPE_OPTION : Finding::TYPE_CODE;
            $findings[] = $this->finding($row['name'], $row['path'], $row['scope'], $type, $warnDays);
        }

        return $this->sort($findings);
    }

    /**
     * The same as settings(), kept in the configuration cache for an hour.
     *
     * The message is built on every admin page, and a store with many store views has many settings to read.
     *
     * @return Finding[]
     */
    public function cachedSettings(): array
    {
        $cached = $this->cache->load($this->cacheId());
        if (is_string($cached) && $cached !== '') {
            $rows = (array) $this->json->unserialize($cached);

            return array_map(static fn (array $row): Finding => new Finding(...$row), $rows);
        }

        $findings = $this->settings();
        $rows = array_map(static fn (Finding $finding): array => $finding->toArray(), $findings);
        $this->cache->save((string) $this->json->serialize($rows), $this->cacheId(), [], self::CACHE_LIFETIME);

        return $findings;
    }

    /**
     * Forgets the stored findings, because a setting changed.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->cache->remove($this->cacheId());
    }

    /**
     * The findings that the admin should see: in use, not on the ignore list, stopped or close to it.
     *
     * @return Finding[]
     */
    public function warnings(): array
    {
        return array_values(array_filter(
            $this->cachedSettings(),
            fn (Finding $finding): bool => $finding->status !== Finding::LATER
                && !$finding->switchedOff
                && !$this->config->isIgnored($finding->place)
        ));
    }

    /**
     * Is the list of end dates too old?
     *
     * @return bool
     */
    public function isListOld(): bool
    {
        return -$this->daysUntil($this->modelList->updated()) > self::LIST_MAX_AGE;
    }

    /**
     * Adds date, status and replacement to what a scanner found.
     *
     * @param string $name
     * @param string $place
     * @param string $scope
     * @param string $type
     * @param int|null $warnDays
     * @param bool $switchedOff
     * @return Finding
     */
    private function finding(
        string $name,
        string $place,
        string $scope,
        string $type,
        ?int $warnDays,
        bool $switchedOff = false
    ): Finding {
        $model = (array) $this->modelList->find($name);
        $days = $this->daysUntil($model['ends']);

        return new Finding(
            $name,
            $this->modelList->source($model['provider'])['name'],
            $model['ends'],
            $days,
            match (true) {
                $days <= 0 => Finding::STOPPED,
                $days <= ($warnDays ?? $this->config->warnDays()) => Finding::SOON,
                default => Finding::LATER,
            },
            $model['replacement'],
            $type,
            $place,
            $scope,
            $switchedOff
        );
    }

    /**
     * A new day and a new list make a new entry.
     *
     * @return string
     */
    private function cacheId(): string
    {
        return self::CACHE_ID . $this->today() . '_' . $this->modelList->updated();
    }

    /**
     * Earliest end date first, then by place.
     *
     * @param Finding[] $findings
     * @return Finding[]
     */
    private function sort(array $findings): array
    {
        usort(
            $findings,
            static fn (Finding $a, Finding $b): int =>
                [$a->ends, $a->scope, $a->place] <=> [$b->ends, $b->scope, $b->place]
        );

        return $findings;
    }

    /**
     * Days from today to a date. Negative when the date is in the past.
     *
     * @param string $date Y-m-d
     * @return int
     */
    private function daysUntil(string $date): int
    {
        $utc = new \DateTimeZone('UTC');
        $days = (new \DateTimeImmutable($this->today(), $utc))->diff(new \DateTimeImmutable($date, $utc));

        return (int) $days->format('%r%a');
    }

    /**
     * Today, UTC.
     *
     * @return string Y-m-d
     */
    private function today(): string
    {
        return (string) $this->dateTime->gmtDate('Y-m-d');
    }
}
