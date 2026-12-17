<?php

namespace ApiReadOnly;

use BookStack\Api\ApiToken;
use BookStack\Settings\Setting;
use BookStack\Settings\SettingService;
use RuntimeException;

final class TokenRestrictions
{
    // Use the canonical identifier from the database, not untrusted header text,
    // the display name, or the reusable numeric primary key.
    public static function key(ApiToken $token): string
    {
        return 'api-readonly:token:' . hash('sha256', $token->token_id);
    }

    public static function isReadOnly(ApiToken $token): bool
    {
        // Read the persistent store directly; avoid stale per-request/user settings caches.
        // Missing records are unrestricted by design. Database errors must propagate.
        $value = Setting::query()->where('setting_key', '=', self::key($token))->first();
        if ($value === null) {
            return false;
        }
        $stored = (string) $value->value;
        if ($stored !== '0' && $stored !== '1') {
            throw new RuntimeException('Invalid API read-only restriction setting.');
        }
        return $stored === '1';
    }

    public static function setReadOnly(ApiToken $token, bool $enabled): void
    {
        if (!app(SettingService::class)->put(self::key($token), $enabled ? '1' : '0')
            || self::isReadOnly($token) !== $enabled) {
            throw new RuntimeException('BookStack API Read-only: Failed to persist token restriction.');
        }
    }
}
