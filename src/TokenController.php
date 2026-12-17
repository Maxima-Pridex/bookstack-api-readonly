<?php

namespace ApiReadOnly;

use BookStack\Api\ApiToken;
use BookStack\Api\UserApiTokenController;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Extend only native token mutations; all authorization stays in the parent. */
final class TokenController extends UserApiTokenController
{
    private const FIELD = 'api_readonly';

    public function store(Request $request, string $userId)
    {
        return DB::transaction(function () use ($request, $userId) {
            $enabled = $this->submittedRestriction($request);
            $response = parent::store($request, $userId);
            if ($enabled === true) {
                // The native controller returns the URL of the exact newly created token.
                // Never guess the token by name, creation time, or last inserted ID.
                $path = $response instanceof RedirectResponse
                    ? parse_url($response->getTargetUrl(), PHP_URL_PATH) : null;
                if (!is_string($path) || !preg_match('~/api-tokens/([0-9]+)/([0-9]+)/?$~D', $path, $ids)
                    || (int) $ids[1] !== (int) $userId) {
                    throw new RuntimeException('BookStack API Read-only: Unexpected token creation response.');
                }
                $token = $this->findToken($userId, $ids[2]);
                TokenRestrictions::setReadOnly($token, true);
            }
            // Commit token creation and its restriction together, before returning the secret.
            return $response;
        });
    }

    public function update(Request $request, string $userId, string $tokenId)
    {
        return DB::transaction(function () use ($request, $userId, $tokenId) {
            $enabled = $this->submittedRestriction($request);
            // Native permissions, validation, token ownership and audit logging.
            $response = parent::update($request, $userId, $tokenId);
            if ($enabled !== null) {
                $token = $this->findToken($userId, $tokenId);
                TokenRestrictions::setReadOnly($token, $enabled);
            }
            return $response;
        });
    }

    private function findToken(string $userId, string $tokenId): ApiToken
    {
        return ApiToken::query()->where('user_id', '=', (int) $userId)
            ->where('id', '=', (int) $tokenId)->firstOrFail();
    }

    private function submittedRestriction(Request $request): ?bool
    {
        // Only accept the native form body, never query-string values.
        // A missing field preserves a token's restriction during a native update.
        if (!$request->request->has(self::FIELD)) {
            return null;
        }
        $data = $request->request->all();
        $value = $data[self::FIELD];
        if (!in_array($value, ['0', '1', 0, 1], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                self::FIELD => Messages::get()['invalid'],
            ]);
        }
        return (string) $value === '1';
    }
}
