<?php
/**
 * Copyright (c) 2026 Ievgenii Gryshkun (angeo.dev)
 * MIT License — see LICENSE for full terms.
 */

declare(strict_types=1);

namespace Angeo\AiModelCheck\Model;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Dir;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * The model names that stop, from data/ai-models.json. The file ships with the
 * module and is read from disk: nothing is downloaded.
 */
class ModelList
{
    private const MODULE = 'Angeo_AiModelCheck';
    private const FILE = 'data/ai-models.json';

    /** @var array{updated: string, sources: string[][], models: string[][]}|null */
    private ?array $data = null;

    /**
     * @param Dir $moduleDir
     * @param File $file
     * @param Json $json
     */
    public function __construct(
        private readonly Dir $moduleDir,
        private readonly File $file,
        private readonly Json $json
    ) {
    }

    /**
     * The entry for a model name, or null when the list has no end date for it.
     *
     * @param string $name As written in a setting or in code
     * @return array<string, string>|null Keys: id, provider, ends, replacement
     */
    public function find(string $name): ?array
    {
        return $this->data()['models'][$this->normalize($name)] ?? null;
    }

    /**
     * The day on which the list was checked last, Y-m-d.
     *
     * @return string
     */
    public function updated(): string
    {
        return $this->data()['updated'];
    }

    /**
     * Name and address of the page that the dates of a provider come from.
     *
     * @param string $provider
     * @return array<string, string> Keys: name, url
     */
    public function source(string $provider): array
    {
        return $this->data()['sources'][$provider] ?? ['name' => $provider, 'url' => ''];
    }

    /**
     * Takes away what is not part of the model name.
     *
     * "openai/gpt-4o", "openai:gpt-4o" and "models/gemini-2.0-flash" are ways to write a provider in
     * front. "ft:gpt-4o-mini-2024-07-18:shop::id" is a fine-tuned model: it stops with its base model.
     *
     * @param string $name
     * @return string
     */
    private function normalize(string $name): string
    {
        $name = strtolower(trim($name));
        if (str_starts_with($name, 'ft:')) {
            return explode(':', $name)[1];
        }

        return (string) preg_replace('#^([a-z][a-z0-9_-]*[/:])+#', '', $name);
    }

    /**
     * Reads the file once per request.
     *
     * @return array{updated: string, sources: string[][], models: string[][]}
     * @throws FileSystemException
     */
    private function data(): array
    {
        if ($this->data === null) {
            $path = $this->moduleDir->getDir(self::MODULE) . '/' . self::FILE;
            $raw = (array) $this->json->unserialize($this->file->fileGetContents($path));
            $models = [];
            foreach ($raw['models'] ?? [] as $model) {
                $models[$model['id']] = $model;
            }
            $this->data = [
                'updated' => (string) ($raw['updated'] ?? ''),
                'sources' => (array) ($raw['sources'] ?? []),
                'models' => $models,
            ];
        }

        return $this->data;
    }
}
