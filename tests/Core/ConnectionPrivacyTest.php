<?php

declare(strict_types=1);

namespace Gist\Api\Tests\Core;

use Gist\Api\Client;
use Gist\Api\ConnectionError;
use PHPUnit\Framework\TestCase;

final class ConnectionPrivacyTest extends TestCase
{
    public function testExportedNetworkErrorDoesNotContainAuthorization(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $client = new Client('offline-credential-probe', 'http://' . $address, maxRetries: 0);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $client->contacts->find(1);
            self::fail('Expected a refused connection');
        } catch (ConnectionError $error) {
            self::assertNotNull($error->getPrevious());
            foreach ([var_export($error, true), print_r($error, true), $error->getTraceAsString()] as $output) {
                self::assertStringNotContainsString('offline-credential-probe', $output);
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
