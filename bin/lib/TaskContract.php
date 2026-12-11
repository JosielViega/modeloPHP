<?php

declare(strict_types=1);

namespace TemplateTools;

use JsonException;
use RuntimeException;

final class TaskContract
{
    private const FIELDS = [
        'schema_version', 'task_id', 'branch', 'base_commit', 'allowed_paths',
        'required_changes', 'required_files', 'required_production_files', 'checks',
    ];
    private const CHECKS = ['documentation', 'deploy_audit', 'deploy_verify'];

    /**
     * @param list<string> $allowedPaths
     * @param list<string> $requiredChanges
     * @param list<string> $requiredFiles
     * @param list<string> $requiredProductionFiles
     * @param array{documentation: bool, deploy_audit: bool, deploy_verify: bool} $checks
     */
    private function __construct(
        public readonly int $schemaVersion,
        public readonly string $taskId,
        public readonly string $branch,
        public readonly string $baseCommit,
        public readonly array $allowedPaths,
        public readonly array $requiredChanges,
        public readonly array $requiredFiles,
        public readonly array $requiredProductionFiles,
        public readonly array $checks,
    ) {
    }

    public static function load(string $root, string $relativePath): self
    {
        $path = self::safeRegularFile($root, self::path($relativePath, false, 'task contract path'));
        if ($path === null) {
            throw new RuntimeException('Task contract file is missing: ' . $relativePath);
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Task contract file could not be read.');
        }
        try {
            $json = json_decode($contents, false, 64, JSON_THROW_ON_ERROR);
            $data = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Task contract is invalid JSON.', 0, $exception);
        }
        if (!$json instanceof \stdClass || !is_array($data)) {
            throw new RuntimeException('Task contract must be a JSON object.');
        }
        if (property_exists($json, 'checks') && !$json->checks instanceof \stdClass) {
            throw new RuntimeException('checks must be a JSON object.');
        }
        foreach (['allowed_paths', 'required_changes', 'required_files', 'required_production_files'] as $field) {
            if (property_exists($json, $field) && !is_array($json->{$field})) {
                throw new RuntimeException($field . ' must be a JSON array.');
            }
        }

        return self::fromArray($data);
    }

    public static function fromArray(array $data): self
    {
        $unknown = array_diff(array_keys($data), self::FIELDS);
        if ($unknown !== []) {
            throw new RuntimeException('Unknown task contract field: ' . (string) reset($unknown));
        }
        foreach (['schema_version', 'task_id', 'branch', 'base_commit', 'allowed_paths'] as $required) {
            if (!array_key_exists($required, $data)) {
                throw new RuntimeException('Missing task contract field: ' . $required);
            }
        }
        if ($data['schema_version'] !== 1) {
            throw new RuntimeException('Unsupported task contract schema version.');
        }
        if (!is_string($data['task_id']) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $data['task_id']) !== 1) {
            throw new RuntimeException('Task ID is invalid.');
        }
        if (!is_string($data['branch']) || !self::validBranch($data['branch'])) {
            throw new RuntimeException('Task branch is invalid.');
        }
        if (!is_string($data['base_commit']) || preg_match('/^[a-f0-9]{40}$/', $data['base_commit']) !== 1) {
            throw new RuntimeException('Task base commit must be a full lowercase SHA.');
        }

        $allowed = self::pathList($data['allowed_paths'], true, 'allowed_paths');
        if ($allowed === []) {
            throw new RuntimeException('allowed_paths must not be empty.');
        }
        $requiredChanges = self::optionalPathList($data, 'required_changes');
        $requiredFiles = self::optionalPathList($data, 'required_files');
        $requiredProduction = self::optionalPathList($data, 'required_production_files');

        $checksData = array_key_exists('checks', $data) ? $data['checks'] : [];
        if (!is_array($checksData) || ($checksData !== [] && array_is_list($checksData))) {
            throw new RuntimeException('checks must be a JSON object.');
        }
        $unknownChecks = array_diff(array_keys($checksData), self::CHECKS);
        if ($unknownChecks !== []) {
            throw new RuntimeException('Unknown task check: ' . (string) reset($unknownChecks));
        }
        $checks = ['documentation' => false, 'deploy_audit' => false, 'deploy_verify' => false];
        foreach ($checksData as $name => $enabled) {
            if (!is_bool($enabled)) {
                throw new RuntimeException('Task checks must be booleans: ' . $name);
            }
            $checks[$name] = $enabled;
        }

        foreach (array_merge($requiredChanges, $requiredFiles, $requiredProduction) as $path) {
            if (!self::matchesAny($path, $allowed)) {
                throw new RuntimeException('Required path is not authorized by allowed_paths: ' . $path);
            }
        }
        if ($requiredProduction !== [] && !$checks['deploy_audit']) {
            throw new RuntimeException('required_production_files requires checks.deploy_audit=true.');
        }

        return new self(1, $data['task_id'], $data['branch'], $data['base_commit'], $allowed, $requiredChanges, $requiredFiles, $requiredProduction, $checks);
    }

    public function allows(string $path): bool
    {
        return self::matchesAny(self::path($path, false, 'changed path'), $this->allowedPaths);
    }

    /** @return list<string> */
    private static function optionalPathList(array $data, string $field): array
    {
        return self::pathList(array_key_exists($field, $data) ? $data[$field] : [], false, $field);
    }

    /** @return list<string> */
    private static function pathList(mixed $value, bool $allowDirectory, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException($field . ' must be a JSON array.');
        }
        $paths = [];
        foreach ($value as $entry) {
            if (!is_string($entry)) {
                throw new RuntimeException($field . ' entries must be strings.');
            }
            $path = self::path($entry, $allowDirectory, $field);
            if (isset($paths[$path])) {
                throw new RuntimeException($field . ' contains a duplicate path: ' . $path);
            }
            $paths[$path] = true;
        }

        return array_keys($paths);
    }

    private static function path(string $path, bool $allowDirectory, string $field): string
    {
        $directory = str_ends_with($path, '/');
        if ($path === '' || str_contains($path, '\\') || str_contains($path, ':') || str_starts_with($path, '/') || preg_match('/[\x00-\x1F\x7F*?\[\]]/', $path) === 1) {
            throw new RuntimeException('Unsafe path in ' . $field . ': ' . $path);
        }
        if ($directory && !$allowDirectory) {
            throw new RuntimeException('Directory rule is not allowed in ' . $field . ': ' . $path);
        }
        $normalized = rtrim($path, '/');
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Non-canonical path in ' . $field . ': ' . $path);
            }
        }

        return $normalized . ($directory ? '/' : '');
    }

    /** @param list<string> $rules */
    private static function matchesAny(string $path, array $rules): bool
    {
        foreach ($rules as $rule) {
            if (str_ends_with($rule, '/')) {
                if (str_starts_with($path, $rule)) {
                    return true;
                }
            } elseif ($path === $rule) {
                return true;
            }
        }

        return false;
    }

    private static function validBranch(string $branch): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $branch) === 1
            && !str_contains($branch, '..')
            && !str_contains($branch, '//')
            && !str_ends_with($branch, '/');
    }

    private static function safeRegularFile(string $root, string $relative): ?string
    {
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false || !is_dir($canonicalRoot) || is_link($root)) {
            throw new RuntimeException('Project root is not a safe directory.');
        }
        $current = $canonicalRoot;
        $segments = explode('/', $relative);
        foreach ($segments as $index => $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RuntimeException('Task contract path contains a symbolic link.');
            }
            if (!file_exists($current)) {
                return null;
            }
            $resolved = realpath($current);
            if ($resolved === false || !self::withinRoot($resolved, $canonicalRoot)) {
                throw new RuntimeException('Task contract path escapes the project root.');
            }
            if ($index < count($segments) - 1 && !is_dir($current)) {
                throw new RuntimeException('Task contract path ancestor is not a directory.');
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('Task contract path is not a regular file.');
        }

        return $current;
    }

    private static function withinRoot(string $path, string $root): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root . '/');
    }
}
