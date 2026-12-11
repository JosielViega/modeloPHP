<?php

declare(strict_types=1);

namespace TemplateTools;

use RuntimeException;

final class DocumentationGuard
{
    private const DEFAULT_REQUIRED = [
        'AGENTS.md',
        'README.md',
        'CHANGELOG.md',
        'docs/project/PROJECT.md',
        'docs/project/REQUIREMENTS.md',
        'docs/project/ROADMAP.md',
        'docs/project/PROJECT_STATE.md',
        'docs/project/CODEBASE_MAP.md',
        'docs/project/DECISIONS.md',
        'docs/project/KNOWN_ISSUES.md',
        'docs/workflow/DEVELOPMENT_WORKFLOW.md',
        'docs/workflow/CONTEXT_POLICY.md',
        'docs/workflow/TESTING_POLICY.md',
        'docs/workflow/TASK_TEMPLATE.md',
        'docs/workflow/EXECUTION_REPORT_TEMPLATE.md',
        'docs/workflow/DEFINITION_OF_DONE.md',
        'docs/workflow/DOCUMENTATION_POLICY.md',
        'docs/ARCHITECTURE.md',
        'docs/SECURITY.md',
        'docs/LOCAL_DEVELOPMENT.md',
        'docs/PLANO_DE_ESTUDO_E_REVISAO.md',
        'deploy/hostgator/README.md',
    ];

    private const REQUIRED_STATE_FIELDS = ['current_stage', 'status', 'base_branch', 'manual_validation'];
    private const OPTIONAL_STATE_FIELDS = ['work_branch', 'last_reviewed_implementation_sha'];
    private const STATUSES = [
        'PLANNED', 'READY_FOR_EXECUTION', 'IN_PROGRESS', 'IMPLEMENTED',
        'AUTOMATED_TESTS_PASSED', 'PUBLISHED', 'HOST_REVIEW', 'MANUAL_VALIDATION',
        'APPROVED', 'BLOCKED', 'CORRECTION_REQUIRED', 'MANUAL_TEST_FAILED',
    ];
    private const MANUAL_VALIDATION = ['PENDING', 'NOT_APPLICABLE', 'APPROVED_BY_USER', 'FAILED'];

    /** @param list<string>|null $requiredDocuments */
    public function __construct(
        private readonly string $root,
        private readonly ?array $requiredDocuments = null,
        private readonly string $statePath = 'docs/project/PROJECT_STATE.md',
    ) {
    }

    /** @return list<string> */
    public static function requiredDocuments(): array
    {
        return self::DEFAULT_REQUIRED;
    }

    /**
     * @return array{
     *   requiredDocuments: int,
     *   missing: list<string>,
     *   empty: list<string>,
     *   invalidDocuments: list<string>,
     *   invalidStateFields: list<string>,
     *   state: array<string, string>,
     *   passed: bool
     * }
     */
    public function check(): array
    {
        $required = $this->requiredDocuments ?? self::DEFAULT_REQUIRED;
        $missing = [];
        $empty = [];
        $invalidDocuments = [];
        $contents = [];

        foreach ($required as $path) {
            if (!is_string($path)) {
                throw new RuntimeException('Required document paths must be strings.');
            }
            try {
                $absolute = $this->safeRegularFile($path);
            } catch (RuntimeException $exception) {
                $invalidDocuments[] = $path . ': ' . $exception->getMessage();
                continue;
            }
            if ($absolute === null) {
                $missing[] = $path;
                continue;
            }
            $content = file_get_contents($absolute);
            if ($content === false) {
                $invalidDocuments[] = $path . ': unreadable document';
                continue;
            }
            if (trim($content) === '') {
                $empty[] = $path;
            }
            $contents[$path] = $content;
        }

        $state = [];
        $stateErrors = [];
        if (isset($contents[$this->statePath]) && trim($contents[$this->statePath]) !== '') {
            [$state, $stateErrors] = $this->parseState($contents[$this->statePath]);
        } elseif (!in_array($this->statePath, $required, true)) {
            try {
                $stateFile = $this->safeRegularFile($this->statePath);
                if ($stateFile === null) {
                    $stateErrors[] = 'state_document: missing';
                } else {
                    $content = file_get_contents($stateFile);
                    if ($content === false || trim($content) === '') {
                        $stateErrors[] = 'state_document: empty or unreadable';
                    } else {
                        [$state, $stateErrors] = $this->parseState($content);
                    }
                }
            } catch (RuntimeException $exception) {
                $stateErrors[] = 'state_document: ' . $exception->getMessage();
            }
        }

        sort($missing, SORT_STRING);
        sort($empty, SORT_STRING);
        sort($invalidDocuments, SORT_STRING);
        sort($stateErrors, SORT_STRING);

        return [
            'requiredDocuments' => count($required),
            'missing' => $missing,
            'empty' => $empty,
            'invalidDocuments' => $invalidDocuments,
            'invalidStateFields' => $stateErrors,
            'state' => $state,
            'passed' => $missing === [] && $empty === [] && $invalidDocuments === [] && $stateErrors === [],
        ];
    }

    public static function format(array $result): string
    {
        $lines = ['Documentation check: ' . ($result['passed'] ? 'PASS' : 'FAILED'), ''];
        $lines[] = 'Required documents: ' . $result['requiredDocuments'];
        $lines[] = 'Missing: ' . count($result['missing']);
        $lines[] = 'Empty: ' . count($result['empty']);
        $lines[] = 'Invalid documents: ' . count($result['invalidDocuments']);
        $lines[] = 'Invalid state fields: ' . count($result['invalidStateFields']);

        foreach ([
            'Missing documents' => $result['missing'],
            'Empty documents' => $result['empty'],
            'Invalid documents' => $result['invalidDocuments'],
            'Invalid state fields' => $result['invalidStateFields'],
        ] as $heading => $items) {
            if ($items === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = $heading . ':';
            foreach ($items as $item) {
                $lines[] = '- ' . $item;
            }
        }

        $lines[] = '';
        $lines[] = 'Structural validation only; semantic coherence requires Host review.';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /** @return array{array<string, string>, list<string>} */
    private function parseState(string $content): array
    {
        $start = '<!-- project-state:start -->';
        $end = '<!-- project-state:end -->';
        if (substr_count($content, $start) !== 1 || substr_count($content, $end) !== 1) {
            return [[], ['state_block: expected exactly one complete marker pair']];
        }
        if (preg_match('/<!-- project-state:start -->\R(.*?)\R<!-- project-state:end -->/s', $content, $match) !== 1) {
            return [[], ['state_block: missing project-state markers']];
        }

        $state = [];
        $errors = [];
        $allowed = array_merge(self::REQUIRED_STATE_FIELDS, self::OPTIONAL_STATE_FIELDS);
        foreach (preg_split('/\R/', trim($match[1])) ?: [] as $line) {
            if (preg_match('/^([a-z][a-z0-9_]*)=(.*)$/', trim($line), $field) !== 1) {
                $errors[] = 'state_block: invalid line';
                continue;
            }
            [$unused, $key, $value] = $field;
            $value = trim($value);
            if (!in_array($key, $allowed, true)) {
                $errors[] = $key . ': unknown field';
                continue;
            }
            if (isset($state[$key])) {
                $errors[] = $key . ': duplicate field';
                continue;
            }
            $state[$key] = $value;
        }

        foreach (self::REQUIRED_STATE_FIELDS as $key) {
            if (($state[$key] ?? '') === '') {
                $errors[] = $key . ': missing';
            }
        }
        if (isset($state['current_stage']) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $state['current_stage']) !== 1) {
            $errors[] = 'current_stage: invalid value';
        }
        if (isset($state['status']) && !in_array($state['status'], self::STATUSES, true)) {
            $errors[] = 'status: unsupported value';
        }
        foreach (['base_branch', 'work_branch'] as $key) {
            if (isset($state[$key]) && $state[$key] !== 'N/A' && !$this->validBranch($state[$key])) {
                $errors[] = $key . ': invalid branch';
            }
        }
        if (isset($state['last_reviewed_implementation_sha'])
            && $state['last_reviewed_implementation_sha'] !== 'N/A'
            && preg_match('/^[a-f0-9]{40}$/', $state['last_reviewed_implementation_sha']) !== 1
        ) {
            $errors[] = 'last_reviewed_implementation_sha: invalid SHA';
        }
        if (isset($state['manual_validation']) && !in_array($state['manual_validation'], self::MANUAL_VALIDATION, true)) {
            $errors[] = 'manual_validation: unsupported value';
        }

        return [$state, array_values(array_unique($errors))];
    }

    private function validBranch(string $branch): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $branch) === 1
            && !str_contains($branch, '..')
            && !str_contains($branch, '//')
            && !str_ends_with($branch, '/');
    }

    private function safeRegularFile(string $relative): ?string
    {
        if ($relative === '' || str_contains($relative, '\\') || str_contains($relative, ':') || str_starts_with($relative, '/') || preg_match('/[\x00-\x1F\x7F]/', $relative) === 1) {
            throw new RuntimeException('unsafe path');
        }
        $segments = explode('/', $relative);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('non-canonical path');
            }
        }

        $root = realpath($this->root);
        if ($root === false || !is_dir($root) || is_link($this->root)) {
            throw new RuntimeException('project root is not a safe directory');
        }
        $current = $root;
        foreach ($segments as $index => $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RuntimeException('symbolic links are not allowed');
            }
            if (!file_exists($current)) {
                return null;
            }
            $resolved = realpath($current);
            if ($resolved === false || !$this->withinRoot($resolved, $root)) {
                throw new RuntimeException('path escapes the project root');
            }
            if ($index < count($segments) - 1 && !is_dir($current)) {
                throw new RuntimeException('path ancestor is not a directory');
            }
        }
        if (!is_file($current)) {
            throw new RuntimeException('path is not a regular file');
        }

        return $current;
    }

    private function withinRoot(string $path, string $root): bool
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
