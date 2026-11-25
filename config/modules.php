<?php

use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Providers\ConsoleServiceProvider;

return [
    'namespace' => 'Modules',
    'stubs' => [
        'enabled' => true,
        'path' => base_path('stubs/modules'),
        'files' => [
            'routes/api' => 'routes/api.php',
            'composer' => 'composer.json',
        ],
        'replacements' => [
            'routes/api' => ['STUDLY_NAME'],
            'json' => ['LOWER_NAME', 'STUDLY_NAME', 'MODULE_NAMESPACE', 'PROVIDER_NAMESPACE'],
            'composer' => ['LOWER_NAME', 'STUDLY_NAME', 'VENDOR', 'MODULE_NAMESPACE', 'APP_FOLDER_NAME'],
        ],
        'gitkeep' => false,
    ],
    'paths' => [
        'modules' => base_path('Modules'),
        'assets' => public_path('modules'),
        'migration' => base_path('database/migrations'),
        'app_folder' => 'app/',
        'generator' => [
            'actions' => ['path' => 'app/Application/Actions', 'generate' => false],
            'class' => ['path' => 'app/Application', 'generate' => false],
            'command' => ['path' => 'app/Console', 'generate' => false],
            'event' => ['path' => 'app/Domain/Events', 'generate' => false],
            'enums' => ['path' => 'app/Domain/Enums', 'generate' => false],
            'exceptions' => ['path' => 'app/Domain/Exceptions', 'generate' => false],
            'interfaces' => ['path' => 'app/Domain/Contracts', 'generate' => false],
            'jobs' => ['path' => 'app/Jobs', 'generate' => false],
            'listener' => ['path' => 'app/Listeners', 'generate' => false],
            'model' => ['path' => 'app/Infrastructure/Persistence/Models', 'generate' => false],
            'policies' => ['path' => 'app/Policies', 'generate' => false],
            'provider' => ['path' => 'app/Providers', 'generate' => true],
            'event-provider' => ['path' => 'app/Providers', 'generate' => false],
            'route-provider' => ['path' => 'app/Providers', 'generate' => true],
            'repository' => ['path' => 'app/Infrastructure/Persistence/Repositories', 'generate' => false],
            'resource' => ['path' => 'app/Http/Resources', 'generate' => false],
            'rules' => ['path' => 'app/Domain/Rules', 'generate' => false],
            'services' => ['path' => 'app/Application/Services', 'generate' => false],
            'controller' => ['path' => 'app/Http/Controllers/Api/V1', 'generate' => false],
            'filter' => ['path' => 'app/Http/Middleware', 'generate' => false],
            'request' => ['path' => 'app/Http/Requests', 'generate' => false],
            'config' => ['path' => 'config', 'generate' => false],
            'factory' => ['path' => 'database/factories', 'generate' => false],
            'migration' => ['path' => 'database/migrations', 'generate' => false],
            'seeder' => ['path' => 'database/seeders', 'generate' => false],
            'lang' => ['path' => 'lang', 'generate' => false],
            'assets' => ['path' => 'resources/assets', 'generate' => false],
            'views' => ['path' => 'resources/views', 'generate' => false],
            'routes' => ['path' => 'routes', 'generate' => true],
            'test-feature' => ['path' => 'tests/Feature', 'generate' => false],
            'test-unit' => ['path' => 'tests/Unit', 'generate' => false],
        ],
    ],
    'auto-discover' => [
        'migrations' => true,
        'translations' => false,
    ],
    'commands' => ConsoleServiceProvider::defaultCommands()->toArray(),
    'scan' => [
        'enabled' => false,
        'paths' => [],
    ],
    'composer' => [
        'vendor' => 'inside',
        'author' => ['name' => '', 'email' => ''],
        'composer-output' => false,
    ],
    'activators' => [
        'file' => [
            'class' => FileActivator::class,
            'statuses-file' => base_path('modules_statuses.json'),
        ],
    ],
    'activator' => 'file',
];
