<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

/**
 * One place in the store that names a model with an end date.
 */
class Finding implements \JsonSerializable
{
    public const STOPPED = 'stopped';
    public const SOON = 'soon';
    public const LATER = 'later';

    /** Found in the settings of the store. */
    public const TYPE_SETTING = 'setting';
    /** Written in the code of a module, so no setting can change it. */
    public const TYPE_CODE = 'code';
    /** Offered in a drop-down list. It does nothing until somebody selects it. */
    public const TYPE_OPTION = 'option';

    /**
     * @param string $model The name as it is written there
     * @param string $provider For example OpenAI
     * @param string $ends Last day, Y-m-d
     * @param int $daysLeft 0 on the last day, negative after it
     * @param string $status One of the constants above
     * @param string $replacement Model to use now
     * @param string $type One of the TYPE_ constants
     * @param string $place Path of the setting, or file and line
     * @param string $scope default, websites/<code>, stores/<code>, or the module name for code
     * @param bool $switchedOff The settings next to it say that the feature is off
     */
    public function __construct(
        public readonly string $model,
        public readonly string $provider,
        public readonly string $ends,
        public readonly int $daysLeft,
        public readonly string $status,
        public readonly string $replacement,
        public readonly string $type,
        public readonly string $place,
        public readonly string $scope,
        public readonly bool $switchedOff = false
    ) {
    }

    /**
     * The finding as an array, for JSON and for the cache.
     *
     * @return array<string, bool|int|string>
     */
    public function toArray(): array
    {
        return [
            'model' => $this->model,
            'provider' => $this->provider,
            'ends' => $this->ends,
            'daysLeft' => $this->daysLeft,
            'status' => $this->status,
            'replacement' => $this->replacement,
            'type' => $this->type,
            'place' => $this->place,
            'scope' => $this->scope,
            'switchedOff' => $this->switchedOff,
        ];
    }

    /**
     * @inheritDoc
     *
     * @return array<string, bool|int|string>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
