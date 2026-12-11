<?php

declare(strict_types=1);

return [
    // Production application source is copied only from this allowlist.
    'include' => [
        'app/',
        'bootstrap/',
        'config/',
        'database/migrations/',
        'public/assets/',
        'public/index.php',
        'resources/',
        'routes/',
        'composer.json',
        'composer.lock',
    ],

    // Every audited source file must match exactly one category.
    // Directory rules end with "/" and match only complete path segments.
    'classifications' => [
        'development' => [
            '.editorconfig',
            '.env.example',
            '.gitattributes',
            '.github/',
            '.gitignore',
            'AGENTS.md',
            'bin/build-hostgator-mirror.php',
            'bin/check-changed.php',
            'bin/deploy-audit.php',
            'bin/docs-check.php',
            'bin/invalidate-hostgator-package.php',
            'bin/project-status.php',
            'bin/task-check.php',
            'bin/verify-hostgator-mirror.php',
            'bin/lib/DeployCoverageGuard.php',
            'bin/lib/ChangedFiles.php',
            'bin/lib/DocumentationGuard.php',
            'bin/lib/HostgatorMirrorBuilder.php',
            'bin/lib/HostgatorMirrorVerifier.php',
            'bin/lib/HostgatorPackagePaths.php',
            'bin/lib/Port.php',
            'bin/lib/PhpLinter.php',
            'bin/lib/PortRegistry.php',
            'bin/lib/ProjectSetup.php',
            'bin/lib/ProjectStatus.php',
            'bin/lib/Subprocess.php',
            'bin/lib/TaskChecker.php',
            'bin/lib/TaskContract.php',
            'bin/lint.php',
            'bin/migrate.php',
            'bin/port-release.php',
            'bin/port-status.php',
            'bin/serve.php',
            'bin/server-router.php',
            'bin/setup.php',
            'CHANGELOG.md',
            'database/seeds/',
            'deploy/hostgator/config/',
            'deploy/hostgator/README.md',
            'deploy/hostgator/server-config-examples/',
            'docs/',
            'LICENSE',
            'phpunit.xml',
            'README.md',
            'tests/',
        ],
        'server-managed' => [
            'public/.htaccess',
        ],
        'persistent-data' => [
            'public/uploads/',
            'storage/cache/',
            'storage/logs/',
        ],
        'generated' => [
            '.git',
            '.git/',
            '.phpunit.cache/',
            'composer-installer.sig',
            'composer-setup.php',
            'composer.phar',
            'deploy/hostgator/build-info.json',
            'deploy/hostgator/mirror/',
            'node_modules/',
            'vendor/',
        ],
        'protected' => [
            '.env',
        ],
    ],

    // Exact-file exceptions can classify development instructions inside a broader area.
    // Security protections below are still enforced independently.
    'classification_overrides' => [],

    // Required paths must exist, be production-only, and be present after the build.
    'required_production' => [
        'app/',
        'bootstrap/app.php',
        'config/app.php',
        'config/database.php',
        'public/index.php',
        'resources/views/',
        'routes/web.php',
        'composer.json',
        'composer.lock',
    ],

    // A build fails if one of these names or extensions reaches production.
    'protected_names' => [
        '.env',
        '.env.example',
        '.htaccess',
        '.user.ini',
        'php.ini',
        'error_log',
    ],
    'protected_extensions' => [
        'log',
        'pem',
        'key',
        'crt',
        'p12',
        'pfx',
    ],
    'protected_directories' => [
        '.git',
        '.github',
        '.phpunit.cache',
        '.well-known',
        'backups',
        'cache',
        'cgi-bin',
        'logs',
        'ssl',
        'tests',
        'tmp',
        'uploads',
    ],
    'sensitive_name_patterns' => [
        '/secret/i',
        '/credential/i',
        '/private[-_]?key/i',
    ],
];
