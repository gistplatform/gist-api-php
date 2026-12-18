<?php

declare(strict_types=1);

namespace Gist\Api\Internal;

final class TransportFailure extends \RuntimeException
{
    public readonly string $phase;

    public readonly string $kind;

    public readonly \Throwable $cause;

    public function __construct(string $phase, string $kind, \Throwable $cause)
    {
        parent::__construct($cause->getMessage(), 0, $cause);
        $this->phase = $phase;
        $this->kind = $kind;
        $this->cause = $cause;
    }

    public static function connect(\Throwable $cause, string $kind = 'connect'): self
    {
        return new self('connect', $kind, $cause);
    }

    public static function connectTimeout(\Throwable $cause): self
    {
        return new self('connect', 'connect_timeout', $cause);
    }

    public static function request(\Throwable $cause, string $kind = 'transport'): self
    {
        return new self('request', $kind, $cause);
    }

    public static function readTimeout(\Throwable $cause): self
    {
        return new self('request', 'read_timeout', $cause);
    }

    public static function tls(\Throwable $cause, string $phase = 'connect'): self
    {
        return new self($phase, 'tls', $cause);
    }

    public static function hostUnreachable(\Throwable $cause, string $phase = 'connect'): self
    {
        return new self($phase, 'host_unreachable', $cause);
    }
}
