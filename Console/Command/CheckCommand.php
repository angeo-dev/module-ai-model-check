<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Console\Command;

use Angeo\AiModelCheck\Model\Finding;
use Angeo\AiModelCheck\Model\ModelList;
use Angeo\AiModelCheck\Model\Report;
use Magento\Framework\Console\Cli;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento ai-models:check [--code] [--days=60] [--format=table|json] [--fail-on=stopped|soon]
 *
 * --fail-on makes the command exit with 1, so it can run in CI or in a monitoring job.
 */
class CheckCommand extends Command
{
    /** Wrong options. Magento 2.4.5 has a Symfony Console without Command::INVALID. */
    private const RETURN_INVALID = 2;

    /**
     * @param Report $report
     * @param ModelList $modelList
     */
    public function __construct(
        private readonly Report $report,
        private readonly ModelList $modelList
    ) {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function configure(): void
    {
        $this->setName('ai-models:check')
            ->setDescription('Show which AI models the store uses and when each one stops.')
            ->addOption('code', 'c', InputOption::VALUE_NONE, 'Also look in the code of third-party modules')
            ->addOption('days', 'd', InputOption::VALUE_REQUIRED, '"soon" starts this many days before the end')
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'table or json', 'table')
            ->addOption('fail-on', null, InputOption::VALUE_REQUIRED, 'Exit with 1: stopped or soon');
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = $input->getOption('days');
        $format = (string) $input->getOption('format');
        $failOn = (string) $input->getOption('fail-on');
        if (($days !== null && (!ctype_digit((string) $days) || (int) $days < 1))
            || !in_array($format, ['table', 'json'], true)
            || !in_array($failOn, ['', Finding::STOPPED, Finding::SOON], true)
        ) {
            $output->writeln('<error>Use --days=<number>, --format=table|json, --fail-on=stopped|soon.</error>');
            return self::RETURN_INVALID;
        }

        $warnDays = $days === null ? null : (int) $days;
        $settings = $this->report->settings($warnDays);
        $code = $input->getOption('code') ? $this->report->code($warnDays) : [];

        if ($format === 'json') {
            $output->writeln(
                (string) json_encode(
                    ['listUpdated' => $this->modelList->updated(), 'settings' => $settings, 'code' => $code],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
                ),
                OutputInterface::OUTPUT_RAW
            );
        } else {
            $this->printSettings($output, $settings);
            if ($input->getOption('code')) {
                $this->printCode($output, $code);
            }
            $this->printHints($output, array_merge($settings, $code));
        }

        return $this->isFailed(array_merge($settings, $code), $failOn) ? Cli::RETURN_FAILURE : Cli::RETURN_SUCCESS;
    }

    /**
     * The table of settings.
     *
     * @param OutputInterface $output
     * @param Finding[] $findings
     * @return void
     */
    private function printSettings(OutputInterface $output, array $findings): void
    {
        $output->writeln('');
        $output->writeln('<info>In the settings</info>');
        if ($findings === []) {
            $output->writeln('No AI model with an end date.');
            return;
        }
        $table = new Table($output);
        $table->setHeaders(['Model', 'Stops', 'Days left', 'Use now', 'Setting', 'Scope']);
        foreach ($findings as $finding) {
            $table->addRow([
                $finding->model,
                $finding->ends,
                $this->days($finding),
                $finding->replacement,
                $finding->place . ($finding->switchedOff ? ' (switched off)' : ''),
                $finding->scope,
            ]);
        }
        $table->render();
    }

    /**
     * Two tables: names written in code, and names offered in lists.
     *
     * @param OutputInterface $output
     * @param Finding[] $findings
     * @return void
     */
    private function printCode(OutputInterface $output, array $findings): void
    {
        $rows = [];
        $files = [];
        foreach ($findings as $finding) {
            if ($finding->type === Finding::TYPE_CODE) {
                $rows[] = [
                    $finding->model,
                    $finding->ends,
                    $this->days($finding),
                    $finding->replacement,
                    $finding->scope,
                    $finding->place,
                ];
                continue;
            }
            $file = $finding->scope . ', ' . explode(':', $finding->place)[0];
            $files[$file][strtolower($finding->model)] ??= $finding->model;
        }

        $output->writeln('');
        $output->writeln('<info>In the code of modules, where no setting changes it</info>');
        if ($rows === []) {
            $output->writeln('No AI model with an end date.');
        } else {
            (new Table($output))
                ->setHeaders(['Model', 'Stops', 'Days left', 'Use now', 'Module', 'File'])
                ->setRows($rows)
                ->render();
        }

        if ($files !== []) {
            $output->writeln('');
            $output->writeln('<info>Still offered in a list, no problem until somebody selects it</info>');
            foreach ($files as $file => $models) {
                $output->writeln($file . ': ' . implode(', ', $models));
            }
        }
    }

    /**
     * What to do next.
     *
     * @param OutputInterface $output
     * @param Finding[] $findings
     * @return void
     */
    private function printHints(OutputInterface $output, array $findings): void
    {
        $output->writeln('');
        if ($findings !== []) {
            $output->writeln('Send one test request after each change. Newer models refuse some older parameters,');
            $output->writeln('for example temperature and max_tokens, so a new name alone is sometimes not enough.');
        }
        $output->writeln(sprintf('End dates checked on %s.', $this->modelList->updated()));
        if ($this->report->isListOld()) {
            $output->writeln(
                '<comment>That is more than 90 days ago. Run: composer update angeo/module-ai-model-check</comment>'
            );
        }
    }

    /**
     * "stopped", or the number of days.
     *
     * @param Finding $finding
     * @return string
     */
    private function days(Finding $finding): string
    {
        return $finding->status === Finding::STOPPED ? 'stopped' : (string) $finding->daysLeft;
    }

    /**
     * Is there a finding of the level that --fail-on names? Lists and switched off features do not count.
     *
     * @param Finding[] $findings
     * @param string $failOn
     * @return bool
     */
    private function isFailed(array $findings, string $failOn): bool
    {
        $levels = match ($failOn) {
            Finding::STOPPED => [Finding::STOPPED],
            Finding::SOON => [Finding::STOPPED, Finding::SOON],
            default => [],
        };
        foreach ($findings as $finding) {
            if ($finding->type !== Finding::TYPE_OPTION
                && !$finding->switchedOff
                && in_array($finding->status, $levels, true)
            ) {
                return true;
            }
        }

        return false;
    }
}
