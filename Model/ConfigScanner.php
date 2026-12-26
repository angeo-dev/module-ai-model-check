<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Looks for model names in the merged settings: the defaults of every enabled
 * module, app/etc and what was saved in the admin, for every website and store view.
 *
 * It returns only values that are in the model list. Other values, keys and
 * passwords included, never leave this class.
 */
class ConfigScanner
{
    /** Longer values are prompts and texts, not lists of model names. */
    private const MAX_LENGTH = 300;

    /** Names of the switch that turns a group of settings on. */
    private const SWITCHES = ['enabled', 'enable', 'is_enabled', 'active', 'is_active'];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ModelList $modelList
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ModelList $modelList
    ) {
    }

    /**
     * Every setting that names a model with an end date.
     *
     * A website or store view is listed only where its value differs from the level above.
     *
     * @return array<int, array{name: string, path: string, scope: string, switchedOff: bool}>
     */
    public function scan(): array
    {
        $default = $this->read(ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
        $found = [$this->collect($default, [], 'default')];

        $websites = [];
        foreach ($this->storeManager->getWebsites() as $website) {
            $values = $this->read(ScopeInterface::SCOPE_WEBSITES, (string) $website->getCode());
            $websites[(int) $website->getId()] = $values;
            $found[] = $this->collect($values, $default, 'websites/' . $website->getCode());
        }
        foreach ($this->storeManager->getStores() as $store) {
            $values = $this->read(ScopeInterface::SCOPE_STORES, (string) $store->getCode());
            $parent = $websites[(int) $store->getWebsiteId()] ?? $default;
            $found[] = $this->collect($values, $parent, 'stores/' . $store->getCode());
        }

        return array_merge(...$found);
    }

    /**
     * All settings of one scope as path => value.
     *
     * @param string $scopeType
     * @param string|null $scopeCode
     * @return array<string, string>
     */
    private function read(string $scopeType, ?string $scopeCode = null): array
    {
        // An empty path returns the whole tree.
        $tree = $this->scopeConfig->getValue('', $scopeType, $scopeCode);

        return is_array($tree) ? $this->flatten($tree) : [];
    }

    /**
     * Turns the tree into a flat list.
     *
     * @param mixed[] $tree
     * @param string $prefix
     * @return array<string, string>
     */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];
        foreach ($tree as $key => $value) {
            if (is_array($value)) {
                $flat += $this->flatten($value, $prefix . $key . '/');
            } elseif (is_scalar($value)) {
                $flat[$prefix . $key] = (string) $value;
            }
        }

        return $flat;
    }

    /**
     * The model names in one scope that the level above does not have.
     *
     * @param string[] $values By path
     * @param string[] $parent By path
     * @param string $scope
     * @return array<int, array{name: string, path: string, scope: string, switchedOff: bool}>
     */
    private function collect(array $values, array $parent, string $scope): array
    {
        $found = [];
        foreach ($values as $path => $value) {
            if ($value === '' || strlen($value) > self::MAX_LENGTH || ($parent[$path] ?? null) === $value) {
                continue;
            }
            foreach (array_unique(preg_split('/\s*[,;|\r\n]+\s*/', trim($value)) ?: []) as $name) {
                if ($this->modelList->find($name) !== null) {
                    $found[] = [
                        'name' => $name,
                        'path' => $path,
                        'scope' => $scope,
                        'switchedOff' => $this->isSwitchedOff($values, $path),
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * Does a switch say No? It can stand next to the setting, in a group around it, or in a group "general".
     *
     * @param string[] $values By path
     * @param string $path
     * @return bool
     */
    private function isSwitchedOff(array $values, string $path): bool
    {
        $parts = explode('/', $path);
        $groups = [];
        for ($length = count($parts) - 1; $length > 0; $length--) {
            $group = implode('/', array_slice($parts, 0, $length));
            array_push($groups, $group, $group . '/general');
        }
        foreach ($groups as $group) {
            foreach (self::SWITCHES as $switch) {
                if (($values[$group . '/' . $switch] ?? null) === '0') {
                    return true;
                }
            }
        }

        return false;
    }
}
