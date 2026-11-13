<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__ . '/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Probe the test database before the suite runs
|--------------------------------------------------------------------------
|
| Booting the whole suite to find out the database is down buries the cause in
| vendor/laravel stack traces. Connect once up front instead, then either carry
| on, or - on a machine with no database server running - fall back to SQLite
| so `./vendor/bin/phpunit` still works out of the box.
|
| CI does not fall back: a green run on a different driver than the job
| provisions would hide exactly the failure CI is there to catch.
|
| This runs after PHPUnit has applied phpunit.xml's <env> entries, so it
| checks the same connection the tests will use.
|
*/

$serverDrivers = ['mysql', 'mariadb', 'pgsql', 'sqlsrv'];

$app = require __DIR__ . '/../bootstrap/app.php';

$app->make(Kernel::class)->bootstrap();

// Booting installs Laravel's error/exception handlers, which would sit on top
// of PHPUnit's and make every test report as risky. The probe only reads the
// connection settings, so give the handler stack back to PHPUnit.
restore_error_handler();
restore_exception_handler();

$connection = $app['config']->get('database.default');

$config = $app['config']->get("database.connections.{$connection}", []);

$driver = $config['driver'] ?? $connection;

$label = match ($driver) {
    'mysql' => 'MySQL',
    'mariadb' => 'MariaDB',
    'sqlsrv' => 'SQL Server',
    default => ucfirst($driver),
};

$target = match (true) {
    $driver === 'sqlite' => sprintf('SQLite database "%s"', $config['database'] ?? 'unknown'),
    in_array($driver, $serverDrivers, true) => sprintf(
        '%s database "%s" on %s:%s as user "%s"',
        $label,
        $config['database'] ?? 'unknown',
        $config['host'] ?? 'unknown',
        $config['port'] ?? 'unknown',
        $config['username'] ?? 'unknown',
    ),
    default => sprintf('database connection "%s"', $connection),
};

try {
    $app['db']->connection()->getPdo();
} catch (Throwable $e) {
    // SQLite needs no server, so only a server-backed connection can fall back,
    // and only outside CI, where the driver is part of what the job verifies.
    if (! in_array($driver, $serverDrivers, true) || getenv('CI')) {
        $lines = [
            '',
            'The test suite cannot start: the ' . $target . ' is not reachable.',
            '',
            $e->getMessage(),
            '',
            'Start that database and rerun, or run the suite on SQLite, which needs no server:',
            '',
            '  DB_CONNECTION=sqlite DB_DATABASE=:memory: ./vendor/bin/phpunit',
        ];

        if ($driver === 'mysql') {
            $lines[] = '';
            $lines[] = 'The local development database comes from: docker compose up -d mysql';
        }

        fwrite(STDERR, implode(PHP_EOL, $lines) . PHP_EOL . PHP_EOL);

        exit(1);
    }

    // Each test boots its own application, so the fallback is handed over
    // through the environment rather than this probe app's config.
    putenv('DB_CONNECTION=sqlite');
    putenv('DB_DATABASE=:memory:');

    $_ENV['DB_CONNECTION'] = $_SERVER['DB_CONNECTION'] = 'sqlite';
    $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = ':memory:';

    $fallback = [
        '',
        'The ' . $target . ' is not reachable, so the suite is running on SQLite (:memory:).',
        'These results do not exercise ' . $label . '.',
        '',
        $e->getMessage(),
        '',
        'Start the database to test the way CI does: docker compose up -d mysql',
        '',
    ];

    fwrite(STDERR, implode(PHP_EOL, $fallback) . PHP_EOL);
}

// Drop the probe connection; every test boots its own application instance.
$app['db']->purge($connection);
