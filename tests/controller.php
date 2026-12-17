<?php
// Exercise the real module controller with a small native-controller and DB fixture.
// This is not a substitute for testing the actual BookStack controller/container.
namespace BookStack\Api {
    class ApiToken {
        public static array $tokens = [];
        public function __construct(public int $id, public int $user_id, public string $token_id, public string $name) {}
        public static function query() { return new class {
            private array $filters = [];
            public function where($column, $op, $id) { $this->filters[$column] = $id; return $this; }
            public function firstOrFail() {
                foreach (ApiToken::$tokens as $token) {
                    foreach ($this->filters as $field => $value) if ($token->$field !== $value) continue 2;
                    return $token;
                }
                throw new \RuntimeException('Not found', 404);
            }
        }; }
    }
    class UserApiTokenController {
        public static bool $unexpectedRedirect = false;
        public static int $actor = 1;
        public static bool $manageUsers = false;
        public static bool $apiAccess = true;
        private function authorize($userId, $creating) {
            if (!self::$actor || ($creating && !self::$apiAccess)
                || (!self::$manageUsers && (!self::$apiAccess || self::$actor !== (int)$userId))) {
                throw new \RuntimeException('Forbidden', 403);
            }
        }
        public function store(\Illuminate\Http\Request $request, string $userId) {
            $this->authorize($userId, true);
            $id = count(ApiToken::$tokens) + 1;
            ApiToken::$tokens[$id] = new ApiToken($id, (int)$userId, 'native-id-' . $id, 'New token');
            return new \Illuminate\Http\RedirectResponse(self::$unexpectedRedirect ? '/unexpected' : "https://example.test/stack/api-tokens/$userId/$id/");
        }
        public function update(\Illuminate\Http\Request $request, string $userId, string $tokenId) {
            $this->authorize($userId, false);
            $token = ApiToken::query()->where('user_id', '=', (int)$userId)->where('id', '=', (int)$tokenId)->firstOrFail();
            $token->name = 'Updated';
            return new \Illuminate\Http\RedirectResponse("https://example.test/stack/api-tokens/$userId/$tokenId/");
        }
    }
}
namespace BookStack\Settings {
    class Setting {
        public static array $values = [];
        public static function query() { return new class {
            private string $key;
            public function where($column, $op, $key) { $this->key = $key; return $this; }
            public function first() { return isset(Setting::$values[$this->key]) ? (object)['value' => Setting::$values[$this->key]] : null; }
        }; }
    }
    class SettingService {
        public static bool $fail = false;
        public function put($key, $value) {
            if (self::$fail) throw new \RuntimeException('Settings write failed');
            Setting::$values[$key] = $value;
            return true;
        }
    }
}
namespace Illuminate\Http {
    class Request {
        public object $request;
        public function __construct(array $body = [], public array $query = []) {
            $this->request = new class($body) {
                public function __construct(private array $body) {}
                public function has($key) { return array_key_exists($key, $this->body); }
                public function all() { return $this->body; }
            };
        }
    }
    class RedirectResponse {
        public function __construct(private string $target) {}
        public function getTargetUrl() { return $this->target; }
    }
}
namespace Illuminate\Validation {
    class ValidationException extends \RuntimeException {
        public static function withMessages($messages) { return new self(reset($messages), 422); }
    }
}
namespace Illuminate\Support\Facades {
    class DB {
        public static function transaction($callback) {
            $tokens = unserialize(serialize(\BookStack\Api\ApiToken::$tokens));
            $settings = \BookStack\Settings\Setting::$values;
            try { return $callback(); }
            catch (\Throwable $e) {
                \BookStack\Api\ApiToken::$tokens = $tokens;
                \BookStack\Settings\Setting::$values = $settings;
                throw $e;
            }
        }
    }
}
namespace {
    use ApiReadOnly\Messages;
    use ApiReadOnly\TokenController;
    use ApiReadOnly\TokenRestrictions;
    use BookStack\Api\ApiToken;
    use BookStack\Api\UserApiTokenController as Native;
    use BookStack\Settings\SettingService;
    use Illuminate\Http\Request;
    function app($class = null) { return $class ? new $class() : new class { public function getLocale() { return 'ru'; } }; }
    require __DIR__ . '/../src/Messages.php';
    require __DIR__ . '/../src/TokenRestrictions.php';
    require __DIR__ . '/../src/TokenController.php';
    $count = 0;
    function check($condition, $message) {
        global $count;
        if (!$condition) throw new \RuntimeException('FAIL: ' . $message);
        $count++;
    }
    function rejected($fn, $code, $message) {
        try { $fn(); } catch (\RuntimeException $e) { check($e->getCode() === $code, $message); return; }
        throw new \RuntimeException('FAIL: ' . $message . ' not rejected');
    }
    $c = new TokenController();
    $c->store(new Request(['api_readonly' => '1']), '1');
    $c->store(new Request(), '1');
    check(TokenRestrictions::isReadOnly(ApiToken::$tokens[1]), 'create restricted immediately');
    check(!TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'default unrestricted');
    $c->update(new Request(['api_readonly' => '1']), '1', '2');
    check(TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'owner can enable restriction');
    $c->update(new Request(['api_readonly' => '0']), '1', '1');
    check(!TokenRestrictions::isReadOnly(ApiToken::$tokens[1]), 'owner can disable restriction');
    check(TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'independent token');
    $c->update(new Request([], ['api_readonly' => '0']), '1', '2');
    check(TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'absent field or query only preserves state');
    Native::$actor = 99;
    rejected(fn() => $c->update(new Request(['api_readonly'=>'0']), '1', '2'), 403, 'unrelated user denied by parent');
    rejected(fn() => $c->store(new Request(['api_readonly'=>'1']), '1'), 403, 'unrelated user cannot create');
    check(TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'denial preserves state');
    Native::$manageUsers = true;
    $c->update(new Request(['api_readonly'=>'0']), '1', '2');
    check(!TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'native manager can disable');
    rejected(fn() => $c->update(new Request(['api_readonly'=>'1']), '99', '2'), 404, 'mismatched token owner');
    Native::$actor = 0;
    rejected(fn() => $c->update(new Request(['api_readonly'=>'1']), '1', '2'), 403, 'guest denied');
    Native::$actor = 1; Native::$manageUsers = false;
    foreach (['true', 'false', '2', '', [], null] as $bad) {
        rejected(fn() => $c->update(new Request(['api_readonly'=>$bad]), '1', '2'), 422, 'invalid form value');
    }
    SettingService::$fail = true;
    rejected(fn() => $c->store(new Request(['api_readonly'=>'1']), '1'), 0, 'create fails on settings write failure');
    check(count(ApiToken::$tokens) === 2, 'creation rolled back');
    ApiToken::$tokens[2]->name = 'Before';
    rejected(fn() => $c->update(new Request(['api_readonly'=>'1']), '1', '2'), 0, 'update fails on settings write failure');
    check(ApiToken::$tokens[2]->name === 'Before', 'native update rolled back');
    check(!TokenRestrictions::isReadOnly(ApiToken::$tokens[2]), 'failed update leaves prior restriction');
    SettingService::$fail = false;
    Native::$unexpectedRedirect = true;
    rejected(fn() => $c->store(new Request(['api_readonly'=>'1']), '1'), 0, 'unexpected native redirect');
    check(count(ApiToken::$tokens) === 2, 'unexpected redirect rolls back');
    Native::$unexpectedRedirect = false;
    check(Messages::get()['label'] === 'Только чтение', 'active Russian locale');
    check(Messages::get('ru_RU')['label'] === 'Только чтение', 'regional Russian locale');
    check(Messages::get('en')['label'] === 'Read-only', 'English locale');
    check(Messages::get('de')['label'] === 'Read-only', 'fallback locale');
    echo "OK: $count controller and localization checks\n";
}
