<?php
// Standalone Laravel 5.5 integration test. Never loads a FreeScout database.
namespace {
    require $argv[1];
    spl_autoload_register(function ($class) {
        if (strpos($class, 'Modules\\Mcp\\') === 0) {
            require dirname(__DIR__).'/'.str_replace('\\', '/', $class).'.php';
        }
    });
}
namespace App\Http\Controllers {
    class Controller extends \Illuminate\Routing\Controller {}
}
namespace App {
    class User extends \Illuminate\Database\Eloquent\Model {
        const STATUS_ACTIVE = 1;
        public function isAdmin() { return true; }
        public function mailboxesIdsCanView() { return [1, 2]; }
    }
    class Mailbox extends \Illuminate\Database\Eloquent\Model { protected $table = 'mailboxes'; }
    class Conversation {
        const STATUS_ACTIVE = 1, STATUS_PENDING = 2, STATUS_CLOSED = 3, STATUS_SPAM = 4;
    }
    class Thread {
        const TYPE_CUSTOMER = 1, TYPE_MESSAGE = 2, TYPE_NOTE = 3, TYPE_LINEITEM = 4;
    }
}
namespace {
    use Illuminate\Http\Request;
    use Illuminate\Database\Capsule\Manager;
    use Illuminate\Support\Facades\Schema;
    use Modules\Mcp\Http\Controllers\OAuthController;
    use Modules\Mcp\Http\Controllers\McpController;
    use Modules\Mcp\Http\Middleware\McpAuthenticate;
    use Modules\Mcp\Services\McpToolRegistry;
    use Modules\Mcp\Entities\McpToken;

    function check($condition, $label) {
        if (!$condition) {
            throw new RuntimeException($label);
        }
        echo "PASS: $label\n";
    }
    $app = new Illuminate\Foundation\Application(dirname(__DIR__));
    $app->instance('config', new Illuminate\Config\Repository(['app' => ['url' => 'https://example.org']]));
    Illuminate\Support\Facades\Facade::setFacadeApplication($app);
    $db = new Manager($app);
    $db->setAsGlobal();
    $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $db->bootEloquent();
    $app->instance('db', $db->getDatabaseManager());
    $app->instance('db.schema', $db->schema());
    $app->instance(Illuminate\Contracts\Routing\ResponseFactory::class, new class {
        public function json(...$args) { return new Illuminate\Http\JsonResponse(...$args); }
        public function make(...$args) { return new Illuminate\Http\Response(...$args); }
        public function view($view, $data) {
            if ($view === 'mcp::handoff') {
                $compiler = new Illuminate\View\Compilers\BladeCompiler(new Illuminate\Filesystem\Filesystem, sys_get_temp_dir());
                $engine = new Illuminate\View\Engines\CompilerEngine($compiler);
                return $this->make($engine->get(dirname(__DIR__).'/Modules/Mcp/Resources/views/handoff.blade.php', $data));
            }
            return $this->json($data);
        }
    });
    $app->instance('auth', new class {
        public function setUser($user) {}
    });
    $app->instance(Illuminate\Cache\RateLimiter::class,
        new Illuminate\Cache\RateLimiter(new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore)));
    Schema::create('users', function ($t) { $t->increments('id'); $t->integer('status'); });
    Schema::create('mailboxes', function ($t) { $t->increments('id'); });
    $db->table('users')->insert(['status' => 1]);
    foreach (glob(dirname(__DIR__).'/Modules/Mcp/Database/Migrations/*.php') as $migration) {
        require $migration;
    }
    (new CreateMcpTokensTable)->up();
    $db->table('mcp_tokens')->insert(['user_id' => 1, 'name' => 'legacy', 'token_hash' => hash('sha256', 'old')]);
    (new AddMcpCloudAccess)->up();
    check(count(McpToolRegistry::definitions(McpToken::first())) === 13, 'legacy migration');
    $oauth = new OAuthController;
    check($oauth->metadata()->getData()->issuer === 'https://example.org'
        && $oauth->resource()->getData()->resource === 'https://example.org/mcp', 'OAuth metadata');
    $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
    $register = function ($uri) use ($oauth) {
        return $oauth->register(Request::create('/', 'POST', [], [], [], [], json_encode([
            'redirect_uris' => [$uri], 'token_endpoint_auth_method' => 'none',
        ])));
    };
    check($register($redirect.'.bad')->status() === 400, 'redirect allowlist');
    check($register('https://claude.ai/api/mcp/auth_callback')->status() === 201, 'Claude registration');
    $confidential = $oauth->register(Request::create('/', 'POST', [], [], [], [], json_encode([
        'redirect_uris' => [$redirect], 'token_endpoint_auth_method' => 'client_secret_basic',
    ])))->getData();
    $basic = ['PHP_AUTH_USER' => $confidential->client_id, 'PHP_AUTH_PW' => $confidential->client_secret];
    check($oauth->token(Request::create('/', 'POST', [], [], [], $basic))->getData()->error === 'unsupported_grant_type',
        'Basic client authentication');
    $basic['PHP_AUTH_PW'] = 'wrong';
    check($oauth->token(Request::create('/', 'POST', [], [], [], $basic))->status() === 401, 'invalid client secret');
    $id = $register($redirect)->getData()->client_id;
    $verifier = str_repeat('a', 64);
    $session = new Illuminate\Session\Store('test', new SessionHandler());
    $user = App\User::first();
    $web = function ($method, $params) use ($session, $user) {
        $r = Request::create('/', $method, $params);
        $r->setLaravelSession($session);
        $r->setUserResolver(function () use ($user) { return $user; });
        return $r;
    };
    $params = ['client_id' => $id, 'redirect_uri' => $redirect, 'response_type' => 'code',
        'state' => 'test', 'code_challenge_method' => 'S256',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
    $nonce = $oauth->authorizeClient($web('GET', $params))->getData()->nonce;
    $allow = ['nonce' => $nonce, 'decision' => 'allow'];
    check($oauth->consent($web('POST', $allow))->getData()->missingMailbox, 'retry missing mailbox');
    $allow['mailbox_ids'] = [1];
    $res = $oauth->consent($web('POST', $allow));
    $doc = new DOMDocument;
    $doc->loadHTML($res->getContent());
    $url = $doc->getElementsByTagName('a')->item(0)->getAttribute('href');
    check($res->status() === 200 && !$res->headers->has('Location')
        && strpos($url, $redirect.'?') === 0
        && strpos($res->getContent(), 'content="0; url='.e($url).'"') !== false, 'local handoff and matching fallback');
    check($oauth->consent($web('POST', $allow))->status() === 400, 'no repeat approval');
    parse_str(parse_url($url, PHP_URL_QUERY), $callback);
    check($callback['state'] === 'test' && $callback['iss'] === 'https://example.org', 'consent and issuer');
    function rpc($token, $method = 'tools/list', $params = []) {
        $r = Request::create('/mcp', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token],
            json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]));
        return (new McpAuthenticate)->handle($r, function ($r) {
            return (new McpController)->handle($r);
        });
    }
    check(rpc($callback['code'])->status() === 401, 'code cannot authenticate as bearer');
    $exchange = function ($data) use ($oauth, $id) {
        return $oauth->token(Request::create('/', 'POST', ['client_id' => $id] + $data));
    };
    $grant = ['grant_type' => 'authorization_code', 'code' => $callback['code'],
        'redirect_uri' => $redirect, 'code_verifier' => $verifier];
    check($exchange(['code_verifier' => str_repeat('b', 64)] + $grant)->status() === 400, 'PKCE mismatch');
    check($exchange(['resource' => 'https://other.org'] + $grant)->status() === 400, 'resource binding');
    $tokens = $exchange($grant)->getData();
    check($exchange($grant)->status() === 400, 'single use code');
    $access = $tokens->access_token;
    $init = rpc($access, 'initialize', ['protocolVersion' => '2025-06-18'])->getData();
    check($init->result->protocolVersion === '2025-06-18', 'protocol negotiation');
    $tools = rpc($access)->getData()->result->tools;
    check(count($tools) === 4 && $tools[0]->annotations->readOnlyHint, 'read-only discovery');
    $token = McpToken::where('client_id', $id)->first();
    check($token->mailboxIds($user) === [1], 'mailbox intersection');
    $send = new ReflectionMethod(McpToolRegistry::class, 'reserveSend');
    $send->setAccessible(true);
    $args = [$user, 'reply_to_conversation', ['conversation_id' => 1, 'body' => 'test']];
    check($send->invokeArgs(null, $args) && !$send->invokeArgs(null, $args), 'duplicate send reservation');
    check(McpToolRegistry::call('list_conversations', ['mailbox_id' => 2], $user, $token)['isError'], 'mailbox denied');
    try {
        McpToolRegistry::call('reply_to_conversation', [], $user, $token);
        throw new RuntimeException('unauthorized write');
    } catch (InvalidArgumentException $e) {
        check(strpos($e->getMessage(), 'unauthorized') !== false, 'direct write denied');
    }
    $refresh = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens->refresh_token];
    $next = $exchange($refresh)->getData();
    check($exchange($refresh)->status() === 400 && rpc($access)->status() === 401, 'rotation invalidates old pair');
    check(rpc($next->access_token)->status() === 200, 'rotated access');
    $oauth->revoke(Request::create('/', 'POST', ['client_id' => $id, 'token' => $next->refresh_token]));
    check(rpc($next->access_token)->status() === 401, 'revocation');
    $manual = McpToken::create(['name' => 'manual', 'user_id' => 1, 'scopes' => ['tickets:read'],
        'mailbox_ids' => [1], 'token_hash' => hash('sha256', 'expired'), 'expires_at' => now()->subDay()]);
    check(rpc('expired')->status() === 401, 'manual expiration');
    check(rpc('old')->status() === 200, 'legacy bearer');
    $compiler = new Illuminate\View\Compilers\BladeCompiler(new Illuminate\Filesystem\Filesystem, sys_get_temp_dir());
    foreach (glob(dirname(__DIR__).'/Modules/Mcp/Resources/views/{,settings/}*.blade.php', GLOB_BRACE) as $path) {
        token_get_all($compiler->compileString(file_get_contents($path)), TOKEN_PARSE);
        echo 'PASS: Blade syntax '.basename($path)."\n";
    }
}
