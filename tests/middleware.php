<?php
// Standalone regression fixtures. No production data, no BookStack installation.
namespace BookStack\Api {
    class ApiToken {
        public static array $tokens = [];
        public function __construct(public string $token_id) {}
        public static function query() { return new class {
            private string $id;
            public function where($column, $op, $id) { $this->id = $id; return $this; }
            public function first() {
                // Simulate case-insensitive database collation.
                foreach (ApiToken::$tokens as $token) {
                    if (strcasecmp($this->id, $token->token_id) === 0) return $token;
                }
                return null;
            }
        }; }
    }
}
namespace BookStack\Settings {
    class Setting {
        public static array $values = [];
        public static bool $fail = false;
        public static function query() { return new class {
            private string $key;
            public function where($column, $op, $key) { $this->key = $key; return $this; }
            public function first() {
                if (Setting::$fail) throw new \RuntimeException('Database unavailable');
                return array_key_exists($this->key, Setting::$values) ? (object)['value' => Setting::$values[$this->key]] : null;
            }
        }; }
    }
    class SettingService {
        public function put($key, $value) { Setting::$values[$key] = $value; return true; }
    }
}
namespace BookStack\Users\Models {
    class User {
        public function __construct(private bool $guest, private bool $admin) {}
        public function isGuest() { return $this->guest; }
        public function hasSystemRole($role) { return $role === 'admin' && $this->admin; }
    }
}
namespace BookStack\Exceptions {
    class ApiAuthException extends \Exception {}
}
namespace Illuminate\Http {
    class Request {
        public object $headers;
        public function __construct(private string $real, private string $effective, string $header) {
            $this->headers = new class($header) {
                public function __construct(private string $header) {}
                public function get($key, $default) { return $this->header; }
            };
        }
        public function getRealMethod() { return $this->real; }
        public function getMethod() { return $this->effective; }
    }
}
namespace {
    use ApiReadOnly\ReadOnlyMiddleware;
    use ApiReadOnly\TokenRestrictions;
    use BookStack\Api\ApiToken;
    use BookStack\Exceptions\ApiAuthException;
    use BookStack\Settings\Setting;
    use BookStack\Settings\SettingService;
    use BookStack\Users\Models\User;
    use Illuminate\Http\Request;
    function app($class) { return new $class(); }
    require __DIR__ . '/../src/TokenRestrictions.php';
    require __DIR__ . '/../src/ReadOnlyMiddleware.php';
    $count = 0;
    function check($condition, $message) {
        global $count;
        if (!$condition) throw new \RuntimeException('FAIL: ' . $message);
        $count++;
    }
    $a = new ApiToken('TokenA123');
    $b = new ApiToken('TokenB123');
    ApiToken::$tokens = [$a, $b];
    TokenRestrictions::setReadOnly($a, true);
    check(TokenRestrictions::isReadOnly($a), 'stored restriction');
    check(!TokenRestrictions::isReadOnly($b), 'other token is unrestricted');
    $middleware = new ReadOnlyMiddleware();
    function request($real, $effective, $header, $expected) {
        global $middleware;
        $calls = 0;
        try {
            $middleware->handle(new Request($real, $effective, $header), function () use (&$calls) { $calls++; });
            $status = 200;
        } catch (ApiAuthException $e) { $status = $e->getCode(); if ($status === 403 && str_contains($e->getMessage(), 'read-only')) check($e->getMessage() === 'BookStack API Read-only: This API token is read-only.', 'module error identifies module'); }
        check($status === $expected && $calls === ($expected === 200 ? 1 : 0), "$real/$effective status $status expected $expected");
    }
    foreach (['GET', 'HEAD'] as $method) request($method, $method, 'Token TokenA123:secret', 200);
    foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE'] as $method) request($method, $method, 'Token TokenA123:secret', 403);
    request('POST', 'GET', 'Token TokenA123:secret', 403);
    request('POST', 'DELETE', 'Token TokenA123:secret', 403);
    request('GET', 'DELETE', 'Token TokenA123:secret', 403);
    request('PUT', 'PUT', 'Token tokena123:secret', 403);
    request('PUT', 'PUT', '  Token TokenA123:secret  ', 403);
    request('PUT', 'PUT', 'Token Token TokenA123:secret', 403);
    request('PUT', 'PUT', 'Token TokenB123:secret', 200);
    request('DELETE', 'DELETE', 'Token unknown:secret', 403);
    request('DELETE', 'DELETE', '', 403);
    Setting::$values[TokenRestrictions::key($a)] = 'bad';
    try { request('PUT', 'PUT', 'Token TokenA123:secret', 200); throw new \LogicException('unexpected success'); }
    catch (\RuntimeException $e) { check($e->getMessage() === 'Invalid API read-only restriction setting.', 'bad setting fails closed'); }
    TokenRestrictions::setReadOnly($a, true);
    Setting::$fail = true;
    try { request('PUT', 'PUT', 'Token TokenA123:secret', 200); throw new \LogicException('unexpected success'); }
    catch (\RuntimeException $e) { check($e->getMessage() === 'Database unavailable', 'DB failure blocks writes'); }
    Setting::$fail = false;
    TokenRestrictions::setReadOnly($a, false);
    request('DELETE', 'DELETE', 'Token TokenA123:secret', 200);
    echo "OK: $count standalone checks\n";
}
