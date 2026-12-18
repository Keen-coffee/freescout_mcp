<?php

namespace Modules\Mcp\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Mailbox;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Mcp\Entities\McpToken;

/**
 * Single-resource authorization server. Only the two hosted clients' exact
 * callbacks are eligible for registration. No client-supplied URLs are fetched.
 */
class OAuthController extends Controller
{
    const CALLBACKS = [
        'https://chatgpt.com/connector_platform_oauth_redirect' => 'ChatGPT',
        'https://claude.ai/api/mcp/auth_callback' => 'Claude',
    ];
    const METHODS = ['none', 'client_secret_basic', 'client_secret_post'];

    private function clientName($uri)
    {
        $custom = config('mcp.chatgpt_callback');
        if ($custom && preg_match('#^https://chatgpt\.com/connector/oauth/[A-Za-z0-9_-]+$#D', $custom)) {
            return $uri === $custom ? 'ChatGPT' : ($uri === 'https://claude.ai/api/mcp/auth_callback' ? 'Claude' : null);
        }
        return self::CALLBACKS[$uri] ?? null;
    }

    public static function issuer()
    {
        $url = rtrim(config('app.url'), '/');
        abort_unless(strpos($url, 'https://') === 0, 503, 'OAuth requires an HTTPS APP_URL.');
        return $url;
    }

    private function json($body, $status = 200)
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    public function resource()
    {
        return $this->json([
            'resource' => self::issuer().'/mcp',
            'authorization_servers' => [self::issuer()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['mcp', 'offline_access'],
        ]);
    }

    public function metadata()
    {
        $base = self::issuer().'/mcp/oauth/';
        return $this->json([
            'issuer' => self::issuer(),
            'authorization_endpoint' => $base.'authorize',
            'token_endpoint' => $base.'token',
            'registration_endpoint' => $base.'register',
            'revocation_endpoint' => $base.'revoke',
            'authorization_response_iss_parameter_supported' => true,
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => self::METHODS,
            'scopes_supported' => ['mcp', 'offline_access'],
        ]);
    }

    public function register(Request $request)
    {
        self::issuer();
        $uris = $request->json('redirect_uris');
        if (!is_array($uris) || count($uris) !== 1 || !is_string($uris[0] ?? null)
            || !$this->clientName($uris[0])) {
            return $this->json(['error' => 'invalid_redirect_uri'], 400);
        }
        $method = $request->json('token_endpoint_auth_method', 'client_secret_basic');
        if (!in_array($method, self::METHODS, true)) {
            return $this->json(['error' => 'invalid_client_metadata'], 400);
        }
        $id = bin2hex(random_bytes(24));
        $data = ['client_id' => $id, 'redirect_uris' => $uris,
            'token_endpoint_auth_method' => $method, 'response_types' => ['code'],
            'grant_types' => ['authorization_code', 'refresh_token']];
        $hash = null;
        if ($method !== 'none') {
            $data['client_secret'] = bin2hex(random_bytes(32));
            $data['client_secret_expires_at'] = 0;
            $hash = hash('sha256', $data['client_secret']);
        }
        DB::table('mcp_clients')->insert(['id' => $id, 'redirect_uri' => $uris[0],
            'method' => $method, 'secret_hash' => $hash]);
        return $this->json($data, 201);
    }

    private function eligible($user)
    {
        return $user && (int) $user->status === User::STATUS_ACTIVE
            && ($user->isAdmin() || config('mcp.allow_staff_oauth'));
    }

    public function authorizeClient(Request $request)
    {
        $user = $request->user();
        abort_unless($this->eligible($user), 403);
        $id = $request->query('client_id');
        abort_unless(is_string($id), 400);
        $client = DB::table('mcp_clients')->where('id', $id)->first();
        abort_unless($client && $this->clientName($client->redirect_uri)
            && $client->redirect_uri === $request->query('redirect_uri'), 400);
        $challenge = $request->query('code_challenge');
        $state = $request->query('state', '');
        $scope = $request->query('scope', 'mcp');
        $resource = self::issuer().'/mcp';
        abort_unless($request->query('response_type') === 'code'
            && $request->query('resource', $resource) === $resource
            && $request->query('code_challenge_method') === 'S256'
            && is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge)
            && is_string($state) && strlen($state) <= 4096
            && is_string($scope) && !array_diff(explode(' ', $scope), ['mcp', 'offline_access']), 400);
        $nonce = bin2hex(random_bytes(24));
        $request->session()->put('mcp_consent', [
            'nonce' => $nonce, 'user' => $user->id, 'expires' => time() + 600,
            'client' => $client->id, 'uri' => $client->redirect_uri, 'state' => $state,
            'challenge' => $challenge, 'resource' => $resource,
        ]);
        return $this->consentPage($user, $nonce, $client->redirect_uri);
    }

    private function consentPage($user, $nonce, $uri, $missingMailbox = false)
    {
        $name = $this->clientName($uri);
        $mailboxes = Mailbox::whereIn('id', $user->mailboxesIdsCanView())->get();
        return response()->view('mcp::consent', compact('nonce', 'name', 'mailboxes', 'user', 'missingMailbox'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'DENY');
    }

    public function consent(Request $request)
    {
        $grant = $request->session()->get('mcp_consent');
        $user = $request->user();
        abort_unless($this->eligible($user), 403);
        if (!$grant || $grant['expires'] <= time() || $grant['user'] !== $user->id
            || $grant['nonce'] !== $request->input('nonce')
            || $grant['resource'] !== self::issuer().'/mcp' || !$this->clientName($grant['uri'])) {
            return response('This connection request expired or was already submitted. Close this window and start a new connection from your assistant.', 400);
        }
        $params = ['state' => $grant['state'], 'iss' => self::issuer()];
        if ($request->input('decision') === 'allow') {
            $ids = $request->input('mailbox_ids');
            $scopes = $request->input('scopes', []);
            if (!$ids) {
                return $this->consentPage($user, $grant['nonce'], $grant['uri'], true);
            }
            abort_unless(is_array($ids) && $ids && is_array($scopes)
                && !array_diff($ids, $user->mailboxesIdsCanView())
                && !array_diff($scopes, array_keys(McpToken::PERMISSIONS)), 400);
            $params['code'] = bin2hex(random_bytes(32));
            McpToken::create([
                'name' => $this->clientName($grant['uri']).' (OAuth)', 'user_id' => $user->id,
                'client_id' => $grant['client'], 'resource' => $grant['resource'],
                'scopes' => array_values(array_unique(array_merge(['tickets:read'], $scopes))),
                'mailbox_ids' => array_map('intval', $ids),
                'challenge' => $grant['challenge'], 'expires_at' => now()->addMinutes(3),
                'token_hash' => hash('sha256', $params['code']),
            ]);
        } else {
            $params['error'] = 'access_denied';
        }
        $request->session()->forget('mcp_consent');
        // FreeScout's form-action 'self' can block cross-origin redirects after
        // POST. Finish the POST locally and navigate from a fresh document.
        $callback = $grant['uri'].'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $name = $this->clientName($grant['uri']);
        return response()->view('mcp::handoff', compact('callback', 'name'))
            ->header('Content-Security-Policy', "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'")
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function client(Request $request)
    {
        self::issuer();
        $basic = $request->getUser();
        $id = $basic ?: $request->request->get('client_id');
        if (!is_string($id) || !preg_match('/^[a-f0-9]{48}$/D', $id)) {
            return null;
        }
        $client = DB::table('mcp_clients')->where('id', $id)->first();
        if (!$client || ($basic && $request->request->get('client_id', $id) !== $id)) {
            return null;
        }
        if ($client->method === 'none') {
            return $basic ? null : $client;
        }
        $secret = $basic ? $request->getPassword() : $request->request->get('client_secret');
        return ($basic ? 'client_secret_basic' : 'client_secret_post') === $client->method
            && is_string($secret) && hash_equals($client->secret_hash, hash('sha256', $secret))
            ? $client : null;
    }

    public function token(Request $request)
    {
        $client = $this->client($request);
        if (!$client) {
            return $this->json(['error' => 'invalid_client'], 401);
        }
        $form = $request->request;
        $refresh = $form->get('grant_type') === 'refresh_token';
        if (!$refresh && $form->get('grant_type') !== 'authorization_code') {
            return $this->json(['error' => 'unsupported_grant_type'], 400);
        }
        $value = $form->get($refresh ? 'refresh_token' : 'code');
        $resource = self::issuer().'/mcp';
        if (!is_string($value) || $form->get('resource', $resource) !== $resource) {
            return $this->json(['error' => 'invalid_request'], 400);
        }
        return DB::transaction(function () use ($client, $refresh, $value, $form, $resource) {
            $token = McpToken::where('client_id', $client->id)
                ->where($refresh ? 'refresh_hash' : 'token_hash', hash('sha256', $value))
                ->lockForUpdate()->first();
            if (!$token || $token->resource !== $resource || !$this->eligible($token->user)) {
                return $this->json(['error' => 'invalid_grant'], 400);
            }
            if ($refresh) {
                if (!$token->refresh_until || $token->refresh_until->isPast()) {
                    return $this->json(['error' => 'invalid_grant'], 400);
                }
            } else {
                $verifier = $form->get('code_verifier');
                if (!$token->challenge || $token->expires_at->isPast()
                    || $client->redirect_uri !== $form->get('redirect_uri')
                    || !is_string($verifier) || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier)
                    || !hash_equals($token->challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
                    return $this->json(['error' => 'invalid_grant'], 400);
                }
                $token->challenge = null;
                $token->refresh_until = now()->addDays(90);
            }
            $access = bin2hex(random_bytes(32));
            $next = bin2hex(random_bytes(32));
            $token->token_hash = hash('sha256', $access);
            $token->refresh_hash = hash('sha256', $next);
            $token->expires_at = now()->addHour();
            $token->save();
            return $this->json(['access_token' => $access, 'token_type' => 'Bearer',
                'expires_in' => 3600, 'refresh_token' => $next, 'scope' => 'mcp offline_access']);
        });
    }

    public function revoke(Request $request)
    {
        $client = $this->client($request);
        if (!$client) {
            return $this->json(['error' => 'invalid_client'], 401);
        }
        $value = $request->request->get('token');
        if (is_string($value)) {
            $hash = hash('sha256', $value);
            McpToken::where('client_id', $client->id)->where(function ($query) use ($hash) {
                $query->where('token_hash', $hash)->orWhere('refresh_hash', $hash);
            })->delete();
        }
        return response('', 200);
    }
}
