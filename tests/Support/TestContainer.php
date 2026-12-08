<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Bootstrap;
use Nette\Bootstrap\Configurator;
use Nette\Database\Connection;
use Nette\DI\Container;
use Nette\Http\IRequest;

final class TestContainer
{
    private static ?string $database = null;

    /**
     * the app container (class compiled once) with the given HTTP request, replaced before anything uses them
     */
    public static function create(string $dbFile, IRequest $httpRequest): Container
    {
        $configurator = new Configurator();
        new Bootstrap($configurator)->prepare();
        $tempDir = \dirname(__DIR__, 2) . '/var/temp/tests'; // per project: a shared /tmp dir mixes the compiled caches of sibling apps
        @mkdir($tempDir . '/sessions', recursive: true);
        $configurator
            ->setTempDirectory($tempDir)
            ->addConfig(__DIR__ . '/../../config/test.neon')
            ->addStaticParameters([
                'wwwDir' => \dirname(__DIR__, 2),
            ])
            ->addDynamicParameters([
                'testDsn' => "sqlite:{$dbFile}",
                'mercureJwtSecret' => str_repeat('test', 8), // the home page signs a subscriber cookie
            ]);

        $container = $configurator->createContainer(initialize: false);
        $container->removeService('http.request');
        $container->addService('http.request', $httpRequest);
        $container->initialize();

        return $container;
    }

    /**
     * SQLite file of this test process, recreated and migrated on first use: a file, not :memory:, so that every container (A, B) sees it
     */
    public static function database(): string
    {
        if (null === self::$database) {
            self::$database = sys_get_temp_dir() . '/frankenette-' . getmypid() . '.db';
            @unlink(self::$database);
            TestDatabase::migrate(new Connection('sqlite:' . self::$database));
        }

        return self::$database;
    }
}
