<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage;

use GuzzleHttp\Server\Server;

/**
 * Starts and stops the Guzzle test server for one test class at a time.
 *
 * The server listens on a fixed port, and test classes run in separate processes when the suite runs in
 * parallel. A lock file makes a class wait until the class that started the server has stopped it.
 */
final class TestServer
{
    /** @var resource|null */
    private static $lock = null;

    public static function start(): void
    {
        $lock = fopen(sys_get_temp_dir().'/azure-oss-guzzle-test-server.lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Could not lock the Guzzle test server.');
        }

        self::$lock = $lock;

        Server::start();
    }

    public static function stop(): void
    {
        try {
            Server::stop();
        } finally {
            if (self::$lock !== null) {
                flock(self::$lock, LOCK_UN);
                fclose(self::$lock);
                self::$lock = null;
            }
        }
    }
}
