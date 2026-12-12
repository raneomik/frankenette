<?php

declare(strict_types=1);

namespace App\Core\Messenger;

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * "doctrine://" transports on the app's SQLite file, without Doctrine's ConnectionRegistry (DoctrineBundle's,
 * which contributte/messenger expects for its own doctrine factory): a DBAL connection of its own on that file
 * @implements TransportFactoryInterface<DoctrineTransport>
 */
final readonly class SqliteTransportFactory implements TransportFactoryInterface
{
    public function __construct(
        private string $path,
        private int $busyTimeoutMs = 5000,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function createTransport(
        #[\SensitiveParameter]
        string $dsn,
        array $options,
        SerializerInterface $serializer
    ): TransportInterface {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'path' => $this->path,
        ]);
        // same reason as SqliteConfigurator: the web workers and the consumer write to that file at once
        $connection->executeStatement('PRAGMA busy_timeout = ' . $this->busyTimeoutMs);

        return new DoctrineTransport(new Connection(Connection::buildConfiguration($dsn, $options), $connection), $serializer);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function supports(#[\SensitiveParameter] string $dsn, array $options): bool
    {
        return str_starts_with($dsn, 'doctrine://');
    }
}
