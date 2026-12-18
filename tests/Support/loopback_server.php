<?php

declare(strict_types=1);

$mode = $argv[1] ?? 'ok';
$stateFile = $argv[2] ?? sys_get_temp_dir() . '/loopback-state.json';
$counter = 0;
$requests = [];
$paths = [];

$writeState = static function () use (&$counter, &$requests, &$paths, $stateFile): void {
    $payload = json_encode([
        'accepts' => $counter,
        'requests' => $requests,
        'paths' => $paths,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (is_string($payload)) {
        file_put_contents($stateFile, $payload);
    }
};

$readRequest = static function ($connection): string {
    stream_set_timeout($connection, 2);
    $data = '';
    while (!str_contains($data, "\r\n\r\n")) {
        $chunk = fread($connection, 4096);
        if ($chunk === '' || $chunk === false) {
            break;
        }
        $data .= $chunk;
    }
    if (preg_match('/Content-Length:\s*(\d+)/i', $data, $matches) === 1) {
        $length = (int) $matches[1];
        $separator = strpos($data, "\r\n\r\n");
        $bodyOffset = $separator === false ? strlen($data) : $separator + 4;
        $have = strlen($data) - $bodyOffset;
        while ($have < $length) {
            $chunk = fread($connection, $length - $have);
            if ($chunk === '' || $chunk === false) {
                break;
            }
            $data .= $chunk;
            $have += strlen($chunk);
        }
    }

    return $data;
};

if ($mode === 'tls') {
    $certificate = $argv[3] ?? '';
    $privateKey = $argv[4] ?? '';
    $context = stream_context_create([
        'ssl' => [
            'local_cert' => $certificate,
            'local_pk' => $privateKey,
            'verify_peer' => false,
            'allow_self_signed' => true,
        ],
    ]);
    $server = @stream_socket_server(
        'tls://127.0.0.1:0',
        $errno,
        $errstr,
        STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
        $context,
    );
} else {
    $server = @stream_socket_server(
        'tcp://127.0.0.1:0',
        $errno,
        $errstr,
        STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    );
}

if ($server === false) {
    fwrite(STDERR, "Unable to listen: $errstr ($errno)\n");
    exit(1);
}

$name = stream_socket_get_name($server, false);
if (!is_string($name)) {
    fwrite(STDERR, "Unable to read listener name\n");
    exit(1);
}
$port = (int) substr($name, strrpos($name, ':') + 1);
echo $port . "\n";
fflush(STDOUT);

while (true) {
    $connection = @stream_socket_accept($server, 30);
    if ($connection === false) {
        break;
    }
    $counter++;
    $writeState();

    if ($mode === 'close') {
        fclose($connection);
        continue;
    }

    if ($mode === 'tls') {
        // The client rejects the self-signed certificate during the handshake.
        @fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\n{}");
        @fclose($connection);
        continue;
    }

    $raw = $readRequest($connection);
    $requestLine = strtok($raw, "\r\n");
    $path = '/';
    if (is_string($requestLine) && preg_match('/^[A-Z]+\s+(\S+)/', $requestLine, $matches) === 1) {
        $path = $matches[1];
    }
    $requests[] = $raw;
    $paths[] = $path;
    $writeState();

    if ($mode === 'stall') {
        sleep(5);
        fclose($connection);
        continue;
    }

    if ($mode === 'redirect') {
        $response = "HTTP/1.1 302 Found\r\n"
            . "Location: /followed\r\n"
            . "Content-Length: 0\r\n"
            . "Connection: close\r\n\r\n";
        fwrite($connection, $response);
        fclose($connection);
        continue;
    }

    $body = '{"workspace_id":"abc","token_type":"Bearer","expires_in":0}';
    $response = "HTTP/1.1 200 OK\r\n"
        . "Content-Type: application/json\r\n"
        . "X-Trace: abc\r\n"
        . 'Content-Length: ' . strlen($body) . "\r\n"
        . "Connection: close\r\n\r\n"
        . $body;
    fwrite($connection, $response);
    fclose($connection);
}
