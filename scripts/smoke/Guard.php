<?php

declare(strict_types=1);

namespace Gist\Api\Smoke;

use Gist\Api\Client;
use Throwable;

final class Guard
{
    public const BASE_URL = 'https://api.getgist.com';
    public const WORKSPACE_ID = '4uowcpnl';

    /**
     * Read the credential from an explicit environment map only.
     *
     * @param array<string, mixed> $env
     */
    public static function apiKey(array $env): ?string
    {
        $value = $env['GIST_API_KEY'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return $value;
    }

    /**
     * Verify the credential's workspace before any smoke lifecycle runs.
     *
     * @return string|null null on the exact expected workspace, otherwise a safe reason
     */
    public static function verifyWorkspace(Client $client): ?string
    {
        try {
            $info = $client->tokenInfo();
        } catch (Throwable) {
            return 'token_info failed';
        }

        if (!is_array($info) || !array_key_exists('workspace_id', $info)) {
            return 'workspace identity mismatch';
        }
        $workspaceId = $info['workspace_id'];
        if (!is_string($workspaceId) || $workspaceId !== self::WORKSPACE_ID) {
            return 'workspace identity mismatch';
        }

        return null;
    }
}
