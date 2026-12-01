<?php
declare(strict_types=1);

namespace Slate;

/**
 * OAuth 2.1 sign-in for the MCP server, so AI apps (Claude.ai, ChatGPT, Claude Desktop, Cursor, …) connect with only the
 * server address. Implements what the MCP authorization spec asks for:
 *  - protected resource metadata (RFC 9728) at /.well-known/oauth-protected-resource[/api/mcp]
 *  - authorization server metadata (RFC 8414) at /.well-known/oauth-authorization-server
 *  - dynamic client registration (RFC 7591) at /oauth/register
 *  - authorization code + PKCE (S256 only) at /oauth/authorize (a person signs in and approves) and /oauth/token
 * The access token is an ordinary Slate API key of the approving user ("AI: <app name>"), with the scope they chose, so
 * it is listed and revocable under Profile › API keys and works exactly like a pasted key.
 */
final class OAuth
{
    private const CODE_TTL = 600;
    private const MAX_CLIENTS = 300;

    public static function enabled(): bool
    {
        return Mcp::enabled() && (bool)Options::get('mcp_oauth', true);
    }

    public static function resourceMetadataUrl(): string
    {
        return site_url('.well-known/oauth-protected-resource');
    }

    /** Front controller hook: true when the path was an OAuth endpoint (the response has been sent). */
    public static function route(string $path): void
    {
        $map = ['/.well-known/oauth-protected-resource' => 'resource', '/.well-known/oauth-protected-resource/api/mcp' => 'resource',
            '/.well-known/oauth-authorization-server' => 'server', '/.well-known/oauth-authorization-server/api/mcp' => 'server',
            '/.well-known/openid-configuration' => 'server', '/oauth/register' => 'register', '/oauth/authorize' => 'authorize', '/oauth/token' => 'token'];
        if (!isset($map[$path])) {
            return;
        }
        PageCache::skip();
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');
        if (!self::enabled()) {
            self::json(404, ['error' => 'not_found', 'error_description' => 'AI sign-in is not enabled on this site.']);
        }
        $m = $map[$path];
        if ($m !== 'authorize') {
            // Metadata, registration and token requests carry no cookies: any origin may call them.
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, MCP-Protocol-Version');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
                http_response_code(204);
                exit;
            }
        }
        match ($m) {
            'resource' => self::json(200, ['resource' => Mcp::endpoint(), 'authorization_servers' => [self::issuer()],
                'scopes_supported' => ['mcp:read', 'mcp:write'], 'bearer_methods_supported' => ['header'], 'resource_name' => (string)Options::get('site_title', 'Slate')]),
            'server' => self::json(200, self::serverMetadata()),
            'register' => self::register(),
            'authorize' => self::authorize(),
            'token' => self::token(),
        };
    }

    private static function issuer(): string
    {
        return rtrim(site_url(), '/');
    }

    private static function serverMetadata(): array
    {
        return ['issuer' => self::issuer(), 'authorization_endpoint' => rtrim(AdminAccess::baseUrl(), '/') . '/oauth/authorize',
            'token_endpoint' => site_url('oauth/token'), 'registration_endpoint' => site_url('oauth/register'),
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code'], 'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'], 'scopes_supported' => ['mcp:read', 'mcp:write'],
            'service_documentation' => 'https://github.com/narendersinghh/slate/blob/main/docs/mcp.md'];
    }

    // ------------------------------------------------------------------ registration

    private static function register(): never
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            self::json(405, ['error' => 'invalid_request', 'error_description' => 'Use POST.']);
        }
        self::throttle('register', 30);
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        if (!is_array($in)) {
            self::json(400, ['error' => 'invalid_client_metadata', 'error_description' => 'Send JSON client metadata.']);
        }
        $uris = array_values(array_filter((array)($in['redirect_uris'] ?? []), 'is_string'));
        if (!$uris || count($uris) > 10) {
            self::json(400, ['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris is required.']);
        }
        foreach ($uris as $u) {
            if (!self::validRedirect($u)) {
                self::json(400, ['error' => 'invalid_redirect_uri', 'error_description' => "Not allowed: $u (https, or http on localhost)."]);
            }
        }
        $method = in_array($in['token_endpoint_auth_method'] ?? 'none', ['none', 'client_secret_post', 'client_secret_basic'], true) ? ($in['token_endpoint_auth_method'] ?? 'none') : 'none';
        $id = 'slc_' . bin2hex(random_bytes(12));
        $secret = $method === 'none' ? null : bin2hex(random_bytes(24));
        $name = mb_substr(trim(strip_tags((string)($in['client_name'] ?? ''))), 0, 60) ?: (string)parse_url($uris[0], PHP_URL_HOST);
        $clients = self::clients();
        $clients[$id] = ['name' => $name, 'redirect_uris' => $uris, 'secret' => $secret ? hash('sha256', $secret) : null, 'created' => time(), 'used' => 0];
        if (count($clients) > self::MAX_CLIENTS) {
            // Drop the oldest clients that never completed a sign-in.
            uasort($clients, static fn($a, $b) => [$a['used'] > 0, $a['created']] <=> [$b['used'] > 0, $b['created']]);
            $clients = array_slice($clients, count($clients) - self::MAX_CLIENTS, null, true);
        }
        Options::set('oauth_clients', $clients, false);
        self::json(201, array_filter(['client_id' => $id, 'client_secret' => $secret, 'client_id_issued_at' => time(), 'client_secret_expires_at' => $secret ? 0 : null,
            'client_name' => $name, 'redirect_uris' => $uris, 'grant_types' => ['authorization_code'], 'response_types' => ['code'],
            'token_endpoint_auth_method' => $method], static fn($v) => $v !== null));
    }

    private static function validRedirect(string $u): bool
    {
        $p = parse_url($u);
        if (!$p || empty($p['scheme']) || isset($p['fragment'])) {
            return false;
        }
        $host = strtolower((string)($p['host'] ?? ''));
        return $p['scheme'] === 'https' && $host !== ''
            || $p['scheme'] === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            || (bool)preg_match('/^[a-z][a-z0-9+.-]*\.[a-z0-9+.-]+$/', (string)$p['scheme']); // private-use schemes of native apps (com.example.app:/cb)
    }

    private static function clients(): array
    {
        Options::lazy('oauth_clients', 'oauth_codes');
        return (array)Options::get('oauth_clients', []);
    }

    // ------------------------------------------------------------------ authorize (a person approves)

    private static function authorize(): never
    {
        Session::start();
        $q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $clients = self::clients();
        $client = $clients[(string)($q['client_id'] ?? '')] ?? null;
        $redirect = (string)($q['redirect_uri'] ?? '');
        if (!$client) {
            self::page('Unknown app', '<p class="muted">This sign-in link is not valid (unknown app). Start connecting again from your AI app.</p>');
        }
        if ($redirect === '' && count($client['redirect_uris']) === 1) {
            $redirect = $client['redirect_uris'][0];
        }
        if (!in_array($redirect, $client['redirect_uris'], true)) {
            self::page('Wrong return address', '<p class="muted">The app asked to return to an address it did not register. Nothing was shared.</p>');
        }
        $back = static function (array $params) use ($redirect): never {
            redirect($redirect . (str_contains($redirect, '?') ? '&' : '?') . http_build_query($params + ['iss' => self::issuer()]));
        };
        $state = (string)($q['state'] ?? '');
        if (($q['response_type'] ?? '') !== 'code') {
            $back(['error' => 'unsupported_response_type', 'state' => $state]);
        }
        $challenge = (string)($q['code_challenge'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge) || ($q['code_challenge_method'] ?? '') !== 'S256') {
            $back(['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.', 'state' => $state]);
        }
        if (!Auth::can('access_admin')) {
            redirect(admin_url('login') . '?redirect=' . rawurlencode((string)($_SERVER['REQUEST_URI'] ?? '/')));
        }
        $user = (array)Auth::user();
        $canWrite = Auth::can('edit_posts');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::check();
            if (($q['decision'] ?? '') !== 'allow') {
                log_activity('oauth_denied', $client['name']);
                $back(['error' => 'access_denied', 'state' => $state]);
            }
            $scope = ($q['access'] ?? '') === 'write' && $canWrite ? 'write' : 'read';
            $code = bin2hex(random_bytes(32));
            $codes = array_filter((array)Options::get('oauth_codes', []), static fn($c) => ($c['expires'] ?? 0) > time());
            $codes[hash('sha256', $code)] = ['client' => (string)$q['client_id'], 'user' => (int)$user['id'], 'scope' => $scope, 'redirect' => $redirect,
                'challenge' => $challenge, 'expires' => time() + self::CODE_TTL];
            Options::set('oauth_codes', $codes, false);
            log_activity('oauth_approved', $client['name'] . " ($scope)");
            $back(['code' => $code, 'state' => $state]);
        }
        $asked = str_contains((string)($q['scope'] ?? ''), 'write') || !isset($q['scope']) ? 'write' : 'read';
        $hidden = '';
        foreach (['client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'response_type', 'scope', 'resource'] as $k) {
            if (isset($q[$k]) && is_string($q[$k])) {
                $hidden .= '<input type="hidden" name="' . $k . '" value="' . e($q[$k]) . '">';
            }
        }
        $host = (string)parse_url($redirect, PHP_URL_HOST) ?: $redirect;
        $site = (string)Options::get('site_title', 'this site');
        $body = '<p class="muted"><strong>' . e($client['name']) . '</strong> wants to connect to <strong>' . e($site) . '</strong> as <strong>'
            . e($user['display_name'] ?? $user['username'] ?? '') . '</strong> (' . e($user['role'] ?? '') . '), using the site\'s MCP server.</p>'
            . '<form method="post" class="stack">' . Csrf::field() . $hidden
            . '<fieldset class="stack-sm"><legend>Access</legend>'
            . ($canWrite ? '<label class="choice"><input type="radio" name="access" value="write"' . ($asked === 'write' ? ' checked' : '') . '> <span><strong>Read &amp; build</strong><br><small class="muted">Create drafts, design pages, edit the content model, menus, SEO and settings your role allows. New content stays a draft unless you ask to publish.</small></span></label>' : '')
            . '<label class="choice"><input type="radio" name="access" value="read"' . ($asked === 'read' || !$canWrite ? ' checked' : '') . '> <span><strong>Read only</strong><br><small class="muted">Look at content, settings and the design; change nothing.</small></span></label>'
            . '</fieldset><p class="muted small">After approving you return to <code>' . e($host) . '</code>. The app gets its own key, listed under Profile › API keys, where you can revoke it any time.</p>'
            . '<button class="btn btn-primary btn-lg btn-block" name="decision" value="allow">Allow access</button>'
            . '<button class="btn btn-block" name="decision" value="deny">Cancel</button></form>';
        self::page('Connect ' . $client['name'], $body);
    }

    private static function page(string $title, string $body): never
    {
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");
        $pageTitle = $title;
        $quote = 'Your site, built <em>together</em> with AI.';
        require SLATE_ADMIN . '/views/partials/auth-head.php';
        echo '<div class="auth-card"><div class="auth-brand">' . Icons::logo(48) . '<span class="eyebrow">AI connection</span><h1>' . e($title) . '</h1></div>' . $body . '</div></main></body></html>';
        exit;
    }

    // ------------------------------------------------------------------ token

    private static function token(): never
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            self::json(405, ['error' => 'invalid_request']);
        }
        self::throttle('token', 60);
        $in = $_POST ?: (array)json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        $clientId = (string)($in['client_id'] ?? '');
        $secret = (string)($in['client_secret'] ?? '');
        if (preg_match('/^Basic\s+(\S+)$/i', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''), $m)) {
            [$bi, $bs] = array_map('urldecode', explode(':', (string)base64_decode($m[1]), 2) + [1 => '']);
            $clientId = $clientId ?: $bi;
            $secret = $secret ?: $bs;
        }
        if (($in['grant_type'] ?? '') !== 'authorization_code') {
            self::json(400, ['error' => 'unsupported_grant_type']);
        }
        $clients = self::clients();
        $client = $clients[$clientId] ?? null;
        if (!$client || ($client['secret'] && !hash_equals($client['secret'], hash('sha256', $secret)))) {
            self::json(401, ['error' => 'invalid_client']);
        }
        $codes = (array)Options::get('oauth_codes', []);
        $h = hash('sha256', (string)($in['code'] ?? ''));
        $c = $codes[$h] ?? null;
        unset($codes[$h]); // single use, whatever happens next
        Options::set('oauth_codes', array_filter($codes, static fn($x) => ($x['expires'] ?? 0) > time()), false);
        $verifier = (string)($in['code_verifier'] ?? '');
        $ok = $c && $c['expires'] > time() && $c['client'] === $clientId && $c['redirect'] === (string)($in['redirect_uri'] ?? $c['redirect'])
            && preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
            && hash_equals($c['challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        if (!$ok) {
            self::json(400, ['error' => 'invalid_grant', 'error_description' => 'The code is invalid, expired or already used.']);
        }
        $user = DB::row('SELECT * FROM {{users}} WHERE id = :id AND status = :s', ['id' => $c['user'], 's' => 'active']);
        if (!$user) {
            self::json(400, ['error' => 'invalid_grant']);
        }
        $token = Api::createKey((int)$user['id'], 'AI: ' . $client['name'], $c['scope']);
        $clients[$clientId]['used'] = time();
        Options::set('oauth_clients', $clients, false);
        self::json(200, ['access_token' => $token, 'token_type' => 'Bearer', 'scope' => 'mcp:' . $c['scope']]);
    }

    // ------------------------------------------------------------------ helpers

    /** Requests per minute per IP for the public endpoints (file based). */
    private static function throttle(string $what, int $limit): void
    {
        $dir = SLATE_CACHE . '/mcp';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $f = $dir . '/oauth-' . $what . '-' . substr(hash('sha256', Auth::ip()), 0, 16);
        $now = time();
        [$start, $n] = array_map('intval', explode(' ', (string)@file_get_contents($f) ?: '0 0') + [0, 0]);
        if ($now - $start >= 60) {
            [$start, $n] = [$now, 0];
        }
        @file_put_contents($f, $start . ' ' . (++$n), LOCK_EX);
        if ($n > $limit) {
            header('Retry-After: 60');
            self::json(429, ['error' => 'slow_down']);
        }
    }

    private static function json(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
