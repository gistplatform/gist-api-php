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

$readHeaders = static function ($connection): array {
    stream_set_timeout($connection, 2);
    $data = '';
    while (($line = fgets($connection)) !== false) {
        $data .= $line;
        if ($line === "\r\n" || $line === "\n") {
            break;
        }
    }
    $length = 0;
    if (preg_match('/Content-Length:\s*(\d+)/i', $data, $matches) === 1) {
        $length = (int) $matches[1];
    }

    return [$data, $length];
};

$readRequest = static function ($connection) use ($readHeaders): string {
    [$headers, $length] = $readHeaders($connection);
    $body = '';
    while (strlen($body) < $length) {
        $chunk = fread($connection, min(4096, $length - strlen($body)));
        if ($chunk === '' || $chunk === false) {
            break;
        }
        $body .= $chunk;
    }

    return $headers . $body;
};

$pathFromHeaders = static function (string $raw): string {
    $requestLine = strtok($raw, "\r\n");
    if (is_string($requestLine) && preg_match('/^[A-Z]+\s+(\S+)/', $requestLine, $matches) === 1) {
        return $matches[1];
    }

    return '/';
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

    if ($mode === 'stall_upload') {
        [$headers] = $readHeaders($connection);
        if ($headers !== '') {
            $requests[] = $headers;
            $paths[] = $pathFromHeaders($headers);
            $writeState();
        }
        sleep(5);
        fclose($connection);
        continue;
    }

    if ($mode === 'slow_upload') {
        [$headers, $length] = $readHeaders($connection);
        stream_set_chunk_size($connection, 262144);
        $body = '';
        while (strlen($body) < $length) {
            $chunk = fread($connection, min(262144, $length - strlen($body)));
            if ($chunk === '' || $chunk === false) {
                break;
            }
            $body .= $chunk;
            usleep(10_000);
        }
        $raw = $headers . $body;
        $requests[] = $headers;
        $paths[] = $pathFromHeaders($raw);
        $writeState();
    } else {
        $raw = $readRequest($connection);
        $requests[] = $raw;
        $paths[] = $pathFromHeaders($raw);
        $writeState();
    }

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
