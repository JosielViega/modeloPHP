<?php

declare(strict_types=1);

namespace TemplateTools;

use FilesystemIterator;
use InvalidArgumentException;
use RuntimeException;
use SplFileInfo;

final class DeployCoverageGuard
{
    private const CATEGORIES = [
        'production',
        'development',
        'server-managed',
        'persistent-data',
        'generated',
        'protected',
    ];

    /** @var array<string, list<array{path: string, directory: bool}>> */
    private array $rules = [];

    /** @var array<string, string> */
    private array $overrides = [];

    /** @var list<string> */
    private array $inventoryViolations = [];

    public function __construct(
        private readonly string $root,
        private readonly array $manifest,
    ) {
    }

    /**
     * @return array{
     *     productionFiles: int,
     *     productionPaths: list<string>,
     *     lintPaths: list<string>,
     *     unclassified: list<string>,
     *     conflicts: array<string, list<string>>,
     *     violations: list<string>
     * }
     */
    public function audit(): array
    {
        $this->prepareManifest();
        $this->inventoryViolations = [];

        $productionPaths = [];
        $lintPaths = [];
        $unclassified = [];
        $conflicts = $this->ruleConflicts();
        $violations = $this->manifestSourceViolations();

        foreach ($this->inventory() as $path) {
            $categories = $this->categoriesFor($path);
            $allowlisted = $this->matchesCategory($path, 'production');

            if ($categories === []) {
                $unclassified[] = $path;
                continue;
            }

            if (count($categories) > 1) {
                $conflicts[$path] = $categories;
            }

            if (($this->overrides[$path] ?? null) === 'production' && !$allowlisted) {
                $violations[] = 'Production override is outside the include allowlist: ' . $path;
            }

            if ($allowlisted) {
                $securityIssue = $this->securityIssue($path);
                if ($securityIssue !== null) {
                    $violations[] = $securityIssue;
                }
            }

            if (in_array('production', $categories, true)) {
                $productionPaths[] = $path;
            }
            if (array_intersect($categories, ['production', 'development']) !== []) {
                $lintPaths[] = $path;
            }
        }

        array_push($violations, ...$this->inventoryViolations);
        array_push($violations, ...$this->requiredProductionViolations());

        sort($unclassified, SORT_STRING);
        sort($productionPaths, SORT_STRING);
        sort($lintPaths, SORT_STRING);
        ksort($conflicts, SORT_STRING);
        $violations = array_values(array_unique($violations));
        sort($violations, SORT_STRING);

        return [
            'productionFiles' => count($productionPaths),
            'productionPaths' => $productionPaths,
            'lintPaths' => $lintPaths,
            'unclassified' => $unclassified,
            'conflicts' => $conflicts,
            'violations' => $violations,
        ];
    }

    /** @param array{unclassified: list<string>, conflicts: array<string, list<string>>, violations: list<string>} $result */
    public static function passed(array $result): bool
    {
        return $result['unclassified'] === []
            && $result['conflicts'] === []
            && $result['violations'] === [];
    }

    /** @param array{productionFiles: int, productionPaths?: list<string>, unclassified: list<string>, conflicts: array<string, list<string>>, violations: list<string>} $result */
    public static function format(array $result): string
    {
        if (self::passed($result)) {
            return implode(PHP_EOL, [
                'Deploy coverage: PASS',
                '',
                'Production files: ' . $result['productionFiles'],
                'Unclassified files: 0',
                'Conflicts: 0',
            ]) . PHP_EOL;
        }

        $lines = ['DEPLOY AUDIT FAILED'];
        if ($result['unclassified'] !== []) {
            $lines[] = '';
            $lines[] = 'Unclassified:';
            foreach ($result['unclassified'] as $path) {
                $lines[] = '- ' . $path;
            }
        }

        if ($result['conflicts'] !== []) {
            $lines[] = '';
            $lines[] = 'Conflicts:';
            foreach ($result['conflicts'] as $path => $categories) {
                $lines[] = '- ' . $path . ': ' . implode(', ', $categories);
            }
        }

        if ($result['violations'] !== []) {
            $lines[] = '';
            $lines[] = 'Violations:';
            foreach ($result['violations'] as $violation) {
                $lines[] = '- ' . $violation;
            }
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function prepareManifest(): void
    {
        if (!isset($this->manifest['include']) || !is_array($this->manifest['include'])) {
            throw new InvalidArgumentException('Manifest key "include" must be an array.');
        }
        if (!isset($this->manifest['classifications']) || !is_array($this->manifest['classifications'])) {
            throw new InvalidArgumentException('Manifest key "classifications" must be an array.');
        }
        if (array_key_exists('ignore', $this->manifest)) {
            throw new InvalidArgumentException('Manifest key "ignore" is ambiguous; use explicit classifications.');
        }

        $this->rules = ['production' => $this->normalizeRules($this->manifest['include'], 'include')];
        foreach (array_slice(self::CATEGORIES, 1) as $category) {
            $entries = $this->manifest['classifications'][$category] ?? null;
            if (!is_array($entries)) {
                throw new InvalidArgumentException('Manifest classification "' . $category . '" must be an array.');
            }
            $this->rules[$category] = $this->normalizeRules($entries, 'classifications.' . $category);
        }

        $unknown = array_diff(array_keys($this->manifest['classifications']), array_slice(self::CATEGORIES, 1));
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown manifest classification: ' . (string) reset($unknown));
        }

        $this->overrides = [];
        $overrides = $this->manifest['classification_overrides'] ?? [];
        if (!is_array($overrides)) {
            throw new InvalidArgumentException('Manifest key "classification_overrides" must be an array.');
        }
        foreach ($overrides as $path => $category) {
            if (!is_string($path) || !is_string($category) || !in_array($category, self::CATEGORIES, true)) {
                throw new InvalidArgumentException('Classification overrides must map a relative file path to a known category.');
            }
            [$normalized, $directory] = $this->normalizeRule($path, 'classification_overrides');
            if ($directory) {
                throw new InvalidArgumentException('Classification overrides must target a specific file: ' . $path);
            }
            $this->overrides[$normalized] = $category;
        }

        $required = $this->manifest['required_production'] ?? null;
        if (!is_array($required)) {
            throw new InvalidArgumentException('Manifest key "required_production" must be an array.');
        }
        $this->normalizeRules($required, 'required_production');

        foreach (['protected_names', 'protected_extensions', 'protected_directories', 'sensitive_name_patterns'] as $key) {
            if (!isset($this->manifest[$key]) || !is_array($this->manifest[$key])) {
                throw new InvalidArgumentException('Manifest key "' . $key . '" must be an array.');
            }
        }
    }

    /** @return list<array{path: string, directory: bool}> */
    private function normalizeRules(array $rules, string $source): array
    {
        $normalized = [];
        foreach ($rules as $rule) {
            if (!is_string($rule)) {
                throw new InvalidArgumentException('Manifest rule in ' . $source . ' must be a string.');
            }
            [$path, $directory] = $this->normalizeRule($rule, $source);
            $key = $path . ($directory ? '/' : '');
            $normalized[$key] = ['path' => $path, 'directory' => $directory];
        }

        return array_values($normalized);
    }

    /** @return array{string, bool} */
    private function normalizeRule(string $rule, string $source): array
    {
        if ($rule === '' || str_contains($rule, "\0")) {
            throw new InvalidArgumentException('Empty or invalid path rule in ' . $source . '.');
        }

        $normalized = str_replace('\\', '/', $rule);
        $directory = str_ends_with($normalized, '/');
        $normalized = rtrim($normalized, '/');

        if ($normalized === ''
            || str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:/', $normalized) === 1
            || str_starts_with($normalized, '//')
            || str_contains($normalized, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $normalized) === 1
            || preg_match('/[*?\[\]]/', $normalized) === 1
        ) {
            throw new InvalidArgumentException('Path rule must be relative and literal in ' . $source . ': ' . $rule);
        }

        $segments = explode('/', $normalized);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Path traversal or empty segment in ' . $source . ': ' . $rule);
            }
        }

        return [implode('/', $segments), $directory];
    }

    /** @return list<string> */
    private function inventory(): array
    {
        $canonicalRoot = realpath($this->root);
        if ($canonicalRoot === false || !is_dir($canonicalRoot) || is_link($this->root)) {
            throw new RuntimeException('Deployment audit root must be a real directory.');
        }
        $canonicalRoot = $this->filesystemPath($canonicalRoot);

        $files = [];
        $seen = [];
        $seenDirectories = [$this->comparisonPath($canonicalRoot) => true];
        $this->scanDirectory($canonicalRoot, $canonicalRoot, '', $files, $seen, $seenDirectories);
        sort($files, SORT_STRING);

        return $files;
    }

    /** @param list<string> $files @param array<string, true> $seen @param array<string, true> $seenDirectories */
    private function scanDirectory(
        string $root,
        string $directory,
        string $prefix,
        array &$files,
        array &$seen,
        array &$seenDirectories,
    ): void
    {
        $iterator = new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS);
        foreach ($iterator as $item) {
            $name = $item->getFilename();
            if ($this->ambiguousFilesystemName($name)) {
                $this->inventoryViolations[] = 'Ambiguous filesystem name is not allowed in audited sources.';
                continue;
            }
            $relative = $prefix === '' ? $name : $prefix . '/' . $name;

            if ($item->isLink()) {
                $this->inventoryViolations[] = 'Symbolic link is not allowed in audited sources: ' . $relative;
                continue;
            }

            if ($item->isDir()) {
                if ($this->skipDirectory($relative)) {
                    continue;
                }
                $expected = $this->filesystemPath($directory . '/' . $name);
                $canonical = $item->getRealPath();
                $key = $canonical === false ? '' : $this->comparisonPath($canonical);
                if ($canonical === false
                    || !$this->sameFilesystemPath($canonical, $expected)
                    || !$this->withinFilesystemRoot($canonical, $root)
                    || isset($seenDirectories[$key])
                ) {
                    $this->inventoryViolations[] = 'Redirected directory is not allowed in audited sources: ' . $relative;
                    continue;
                }
                $seenDirectories[$key] = true;
                $this->scanDirectory($root, $expected, $relative, $files, $seen, $seenDirectories);
                continue;
            }

            if ($item->isFile()) {
                if (isset($seen[$relative])) {
                    $this->inventoryViolations[] = 'Duplicate canonical inventory path: ' . $relative;
                    continue;
                }
                $seen[$relative] = true;
                $files[] = $relative;
                continue;
            }

            $this->inventoryViolations[] = 'Special filesystem entry is not allowed in audited sources: ' . $relative;
        }
    }

    private function withinFilesystemRoot(string $path, string $root): bool
    {
        $path = $this->comparisonPath($path);
        $root = rtrim($this->comparisonPath($root), '/');

        return $path === $root || str_starts_with($path, $root . '/');
    }

    private function sameFilesystemPath(string $left, string $right): bool
    {
        return $this->comparisonPath($left) === $this->comparisonPath($right);
    }

    private function comparisonPath(string $path): string
    {
        $path = $this->filesystemPath($path);

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    private function filesystemPath(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    private function ambiguousFilesystemName(string $name): bool
    {
        return $name === ''
            || str_contains($name, '/')
            || str_contains($name, '\\')
            || str_contains($name, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $name) === 1;
    }

    private function skipDirectory(string $path): bool
    {
        $categories = $this->categoriesFor($path . '/__deploy_inventory__');

        return count($categories) === 1
            && in_array($categories[0], ['generated', 'persistent-data'], true);
    }

    /** @return array<string, list<string>> */
    private function ruleConflicts(): array
    {
        $conflicts = [];
        $categories = array_keys($this->rules);

        for ($leftIndex = 0; $leftIndex < count($categories); $leftIndex++) {
            for ($rightIndex = $leftIndex + 1; $rightIndex < count($categories); $rightIndex++) {
                $leftCategory = $categories[$leftIndex];
                $rightCategory = $categories[$rightIndex];
                foreach ($this->rules[$leftCategory] as $leftRule) {
                    foreach ($this->rules[$rightCategory] as $rightRule) {
                        if (!$this->rulesOverlap($leftRule, $rightRule)) {
                            continue;
                        }

                        $specific = strlen($leftRule['path']) >= strlen($rightRule['path'])
                            ? $leftRule
                            : $rightRule;
                        $key = $specific['path'] . ($specific['directory'] ? '/' : '');
                        $conflicts[$key] = [$leftCategory, $rightCategory];
                    }
                }
            }
        }

        return $conflicts;
    }

    /** @return list<string> */
    private function manifestSourceViolations(): array
    {
        $violations = [];
        foreach ($this->rules['production'] as $rule) {
            $source = rtrim($this->root, '/\\') . '/' . $rule['path'];
            $label = $rule['path'] . ($rule['directory'] ? '/' : '');

            if (!file_exists($source) && !is_link($source)) {
                $violations[] = 'Manifest include does not exist: ' . $label;
                continue;
            }
            if (is_link($source)) {
                $violations[] = 'Symbolic link is not allowed in production rules: ' . $label;
                continue;
            }
            if ($rule['directory'] && !is_dir($source)) {
                $violations[] = 'Production directory rule does not reference a directory: ' . $label;
            }
            if (!$rule['directory'] && is_dir($source)) {
                $violations[] = 'Production file rule references a directory: ' . $label;
            }
        }

        foreach ($this->overrides as $path => $category) {
            if ($category === 'production' && !$this->matchesCategory($path, 'production')) {
                $violations[] = 'Production override is outside the include allowlist: ' . $path;
            }
        }

        return $violations;
    }

    /** @return list<string> */
    private function categoriesFor(string $path): array
    {
        $path = str_replace('\\', '/', $path);
        if (isset($this->overrides[$path])) {
            return [$this->overrides[$path]];
        }

        $categories = [];
        foreach ($this->rules as $category => $rules) {
            foreach ($rules as $rule) {
                if ($this->matches($path, $rule)) {
                    $categories[] = $category;
                    break;
                }
            }
        }

        return $categories;
    }

    private function matchesCategory(string $path, string $category): bool
    {
        foreach ($this->rules[$category] as $rule) {
            if ($this->matches($path, $rule)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{path: string, directory: bool} $left
     * @param array{path: string, directory: bool} $right
     */
    private function rulesOverlap(array $left, array $right): bool
    {
        if ($left['path'] === $right['path']) {
            return true;
        }
        if ($left['directory'] && str_starts_with($right['path'], $left['path'] . '/')) {
            return true;
        }

        return $right['directory'] && str_starts_with($left['path'], $right['path'] . '/');
    }

    /** @param array{path: string, directory: bool} $rule */
    private function matches(string $path, array $rule): bool
    {
        if (!$rule['directory']) {
            return $path === $rule['path'];
        }

        return str_starts_with($path, $rule['path'] . '/');
    }

    /** @return list<string> */
    private function requiredProductionViolations(): array
    {
        $violations = [];
        foreach ($this->manifest['required_production'] as $entry) {
            [$path, $directory] = $this->normalizeRule((string) $entry, 'required_production');
            $source = rtrim($this->root, '/\\') . '/' . $path;

            if (($directory && !is_dir($source)) || (!$directory && !file_exists($source))) {
                $violations[] = 'Required production path does not exist: ' . $path . ($directory ? '/' : '');
                continue;
            }

            $probe = $directory ? $path . '/__required__' : $path;
            $categories = $this->categoriesFor($probe);
            if ($categories !== ['production']) {
                $label = $categories === [] ? 'unclassified' : implode(', ', $categories);
                $violations[] = 'Required production path is not exclusively production: ' . $path . ' (' . $label . ')';
            }

            $securityIssue = $this->securityIssue($path);
            if ($securityIssue !== null) {
                $violations[] = 'Required production path violates security: ' . $path;
            }
        }

        return $violations;
    }

    private function securityIssue(string $path): ?string
    {
        $normalized = str_replace('\\', '/', $path);
        $segments = explode('/', strtolower($normalized));
        $basename = (string) end($segments);
        $extension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        $protectedNames = array_map('strtolower', $this->manifest['protected_names']);
        $protectedExtensions = array_map('strtolower', $this->manifest['protected_extensions']);
        $protectedDirectories = array_map('strtolower', $this->manifest['protected_directories']);

        if (str_starts_with($basename, '.env') || in_array($basename, $protectedNames, true)) {
            return 'Protected server file classified as production: ' . $normalized;
        }
        if ($extension !== '' && in_array($extension, $protectedExtensions, true)) {
            return 'Protected file extension classified as production: ' . $normalized;
        }
        foreach ($segments as $segment) {
            if (in_array($segment, $protectedDirectories, true)) {
                return 'Protected directory item classified as production: ' . $normalized;
            }
        }
        foreach ($this->manifest['sensitive_name_patterns'] as $pattern) {
            if (@preg_match((string) $pattern, $basename) === false) {
                throw new InvalidArgumentException('Invalid sensitive filename pattern: ' . (string) $pattern);
            }
            if (preg_match((string) $pattern, $basename) === 1) {
                return 'Sensitive-looking filename classified as production: ' . $normalized;
            }
        }

        return null;
    }
}
