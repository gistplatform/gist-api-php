<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

use CurlHandle;

final class CurlHttpClient implements HttpClient
{
    private const TLS_ERROR_CODES = [
        35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 82, 83, 90, 91,
    ];

    public function send(#[\SensitiveParameter] HttpRequest $request): HttpResponse
    {
        $body = '';
        $responseHeaders = [];
        $lastActivity = null;
        $readStarted = false;
        $uploadedBytes = 0.0;
        $failure = null;
        $handle = curl_init();
        if (!$handle instanceof CurlHandle) {
            throw new TransportFailure('request', 'transport', new \RuntimeException('Unable to initialize cURL'));
        }
        $url = $request->url;
        if ($url === '') {
            throw new TransportFailure('request', 'transport', new \RuntimeException('Request URL is empty'));
        }
        $startedAt = microtime(true);
        $lastActivity = $startedAt;
        $responseHeaders = [];

        $curlHeaders = [];
        $hasExpect = false;
        foreach ($request->headers as $name => $value) {
            if (strtolower($name) === 'expect') {
                $hasExpect = true;
            }
            $curlHeaders[] = $name . ': ' . $value;
        }
        if (!$hasExpect) {
            $curlHeaders[] = 'Expect:';
        }

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => self::milliseconds($request->openTimeout),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_HEADERFUNCTION => static function (mixed $curl, string $line) use (
                &$responseHeaders,
                &$lastActivity,
            ): int {
                $lastActivity = microtime(true);
                if (preg_match('/^HTTP\//', $line) === 1) {
                    $responseHeaders = [];
                } elseif (($separator = strpos($line, ':')) !== false) {
                    $name = strtolower(trim(substr($line, 0, $separator)));
                    $value = trim(substr($line, $separator + 1));
                    if ($name !== '') {
                        if (array_key_exists($name, $responseHeaders)) {
                            $existing = $responseHeaders[$name];
                            $responseHeaders[$name] = $existing !== ''
                                ? $existing . ', ' . $value
                                : $value;
                        } else {
                            $responseHeaders[$name] = $value;
                        }
                    }
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function (mixed $curl, string $chunk) use (
                &$body,
                &$lastActivity,
            ): int {
                $body .= $chunk;
                $lastActivity = microtime(true);

                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PATH_AS_IS')) {
            $options[CURLOPT_PATH_AS_IS] = true;
        }
        curl_setopt_array($handle, $options);

        $method = $request->method;
        if ($method === 'GET') {
            curl_setopt($handle, CURLOPT_HTTPGET, true);
        } elseif ($method === 'POST') {
            if ($request->body !== null && $request->body !== '') {
                curl_setopt($handle, CURLOPT_POST, true);
                curl_setopt($handle, CURLOPT_POSTFIELDS, $request->body);
            } else {
                // CURLOPT_POST without a body makes cURL send form Content-Type and chunked framing.
                curl_setopt($handle, CURLOPT_CUSTOMREQUEST, 'POST');
            }
        } elseif ($method === 'PATCH' || $method === 'DELETE') {
            curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
            if ($request->body !== null && $request->body !== '') {
                curl_setopt($handle, CURLOPT_POSTFIELDS, $request->body);
            }
        } else {
            throw new TransportFailure(
                'request',
                'transport',
                new \RuntimeException('Unsupported HTTP method: ' . $method),
            );
        }

        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $handle);

        try {
            do {
                $status = curl_multi_exec($multi, $active);
                if ($status !== CURLM_OK) {
                    $failure = new TransportFailure(
                        'request',
                        'transport',
                        new \RuntimeException('cURL multi error: ' . curl_multi_strerror($status)),
                    );
                    break;
                }

                $now = microtime(true);
                $connectTime = (float) curl_getinfo($handle, CURLINFO_CONNECT_TIME_T);
                $preTransferTime = (float) curl_getinfo($handle, CURLINFO_PRETRANSFER_TIME_T);
                if (!$readStarted && ($preTransferTime > 0.0 || curl_getinfo($handle, CURLINFO_REQUEST_SIZE) > 0)) {
                    $readStarted = true;
                    $lastActivity = $now;
                }

                if ($active === 0) {
                    break;
                }
                if ($readStarted) {
                    $uploaded = (float) curl_getinfo($handle, CURLINFO_SIZE_UPLOAD_T);
                    if ($uploaded > $uploadedBytes) {
                        $uploadedBytes = $uploaded;
                        $lastActivity = $now;
                    }
                    $elapsedRead = $now - $lastActivity;
                    if ($elapsedRead >= $request->readTimeout) {
                        $failure = new TransportFailure(
                            'request',
                            'read_timeout',
                            new \RuntimeException(sprintf(
                                'Operation timed out after %d milliseconds with %d bytes received',
                                self::milliseconds($request->readTimeout),
                                strlen($body),
                            )),
                        );
                        break;
                    }
                    $remaining = max(0.0, $request->readTimeout - $elapsedRead);
                } else {
                    $elapsedConnect = $now - $startedAt;
                    if ($elapsedConnect >= $request->openTimeout) {
                        $failure = new TransportFailure(
                            'connect',
                            'connect_timeout',
                            new \RuntimeException(sprintf(
                                'Connection timed out after %d milliseconds',
                                self::milliseconds($request->openTimeout),
                            )),
                        );
                        break;
                    }
                    $remaining = max(0.0, $request->openTimeout - $elapsedConnect);
                }

                if ($remaining > 0.0) {
                    $selected = curl_multi_select($multi, min(0.02, $remaining));
                    if ($selected === -1) {
                        usleep(1000);
                    }
                }
            } while (true);

            if ($failure === null) {
                $curlCode = null;
                while (($message = curl_multi_info_read($multi)) !== false) {
                    $result = $message['result'] ?? null;
                    if (($message['handle'] ?? null) === $handle && is_int($result)) {
                        $curlCode = $result;
                        break;
                    }
                }
                if ($curlCode === null) {
                    $curlCode = curl_errno($handle);
                }
                if ($curlCode !== CURLE_OK) {
                    $errorMessage = curl_error($handle);
                    if ($errorMessage === '') {
                        $errorMessage = 'cURL error ' . $curlCode;
                    }
                    $infoConnect = (float) curl_getinfo($handle, CURLINFO_CONNECT_TIME_T);
                    $infoPreTransfer = (float) curl_getinfo($handle, CURLINFO_PRETRANSFER_TIME_T);
                    $failure = self::classifyCurlError($curlCode, $errorMessage, $infoConnect, $infoPreTransfer, (int) curl_getinfo($handle, CURLINFO_REQUEST_SIZE));
                }
            }

            if ($failure !== null) {
                throw $failure;
            }

            $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

            return new HttpResponse($statusCode, $responseHeaders, $body);
        } finally {
            curl_multi_remove_handle($multi, $handle);
            unset($handle);
            curl_multi_close($multi);
        }
    }

    private static function milliseconds(float $seconds): int
    {
        $milliseconds = $seconds * 1000.0;
        if (!is_finite($milliseconds) || $milliseconds >= (float) PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        return max(1, (int) ceil($milliseconds));
    }

    private static function classifyCurlError(
        int $code,
        string $message,
        float $connectTime,
        float $preTransferTime,
        int $requestSize,
    ): TransportFailure {
        $lowerMessage = strtolower($message);
        $cause = new \RuntimeException($message);
        $inRequestPhase = $requestSize > 0 || $connectTime > 0.0 || $preTransferTime > 0.0;
        $isHostUnreachable = str_contains($lowerMessage, 'unreachable')
            || str_contains($lowerMessage, 'no route to host')
            || str_contains($lowerMessage, 'host is unreachable');

        if (in_array($code, self::TLS_ERROR_CODES, true)) {
            return TransportFailure::tls($cause, 'connect');
        }
        if (in_array($code, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_CONNECT], true)) {
            return $isHostUnreachable
                ? TransportFailure::hostUnreachable($cause, 'connect')
                : TransportFailure::connect($cause);
        }
        if ($code === CURLE_OPERATION_TIMEDOUT) {
            if ($inRequestPhase) {
                return TransportFailure::readTimeout($cause);
            }

            return TransportFailure::connectTimeout($cause);
        }

        $looksTls = str_contains($lowerMessage, 'ssl')
            || str_contains($lowerMessage, 'tls')
            || str_contains($lowerMessage, 'certificate');
        if ($looksTls) {
            return TransportFailure::tls($cause, $inRequestPhase ? 'request' : 'connect');
        }
        if ($isHostUnreachable) {
            return TransportFailure::hostUnreachable($cause, $inRequestPhase ? 'request' : 'connect');
        }

        // An unclassified failure cannot prove a write was never sent.
        return TransportFailure::request($cause);
    }
}
