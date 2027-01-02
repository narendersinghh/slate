<?php
declare(strict_types=1);

namespace Slate;

/** Request kernel. */
final class App
{
    public static function run(): void
    {
        // 0. Other addresses (old domain, www/non-www, http) go to the website address when that is switched on.
        SiteAddress::canonicalRedirect();
        // Repeated slashes ("//us/", "/blog//post/") are one address: a permanent redirect, not a copy of another page.
        $raw = (string)strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
        if (str_contains($raw, '//') && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
            header('Location: ' . preg_replace('#/{2,}#', '/', $raw) . ($qs !== '' ? '?' . $qs : ''), true, 301);
            exit;
        }
        // 1. Static page cache: no DB connection at all for cached anonymous hits.
        PageCache::serve();

        $path = self::path();

        // 2. Not installed yet → installer.
        if (!defined('SLATE_CONFIG')) {
            require SLATE_ADMIN . '/install.php';
            return;
        }

        // 3. Boot.
        try {
            DB::connect(SLATE_CONFIG['db']);
        } catch (\Throwable $e) {
            error_log('Slate DB: ' . $e->getMessage());
            PageCache::serveStale(); // the last good copy of the page, when there is one
            // Otherwise a short "try again" page. 503 + Retry-After tells search engines it is temporary (nothing is
            // indexed or dropped); noindex and no-store keep the page itself out of indexes and caches.
            http_response_code(503);
            header('Retry-After: 30');
            header('Cache-Control: no-store');
            header('Content-Type: text/html; charset=utf-8');
            $msg = SLATE_DEBUG ? 'Database error: ' . e($e->getMessage()) : 'The site is temporarily unavailable. Please try again in a moment.';
            exit('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<meta name="robots" content="noindex"><title>Temporarily unavailable</title></head>'
                . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 20px;line-height:1.5">'
                . '<h1 style="font-size:1.4rem">Back in a moment</h1><p>' . $msg . '</p></body></html>');
        }
        Options::load();
        Schema::migrate();
        if (function_exists('date_default_timezone_set')) {
            date_default_timezone_set('UTC');
        }
        self::headers();
        Cron::maybeRunAfterRequest();
        Webhooks::boot();
        Indexing::boot();
        Components::boot();
        Popups::boot();

        Modules::boot();
        Theme::boot();
        Hooks::action('init');

        // 4. Route.
        if (str_starts_with($path, AdminAccess::PROBE_PATH)) {
            AdminAccess::answerProbe(substr($path, strlen(AdminAccess::PROBE_PATH)));
            Frontend::notFound();
            return;
        }
        AdminAccess::serveBridgeStatic($path);
        if (str_starts_with($path, '/.well-known/oauth-') || str_starts_with($path, '/.well-known/openid-') || str_starts_with($path, '/oauth/')) {
            OAuth::route($path); // AI apps signing in to the MCP server
        }
        if (str_starts_with($path, Backup::TRANSFER_PATH)) {
            Backup::serveTransfer(substr($path, strlen(Backup::TRANSFER_PATH))); // migration package, server to server
        }
        if ($path === Cron::webPath()) {
            Cron::handleWeb();
        }
        if ($path === ErrorLog::PATH) {
            ErrorLog::receive(); // JavaScript errors from browsers (Logs › Error logs)
        }
        $admin = admin_slug();
        if ($path === "/$admin" || str_starts_with($path, "/$admin/")) {
            // Wrong host or address for the dashboard: indistinguishable from any missing page.
            if (!AdminAccess::dashboardAllowed()) {
                Frontend::notFound();
                return;
            }
            // Old /admin URL 404s when a custom admin slug is set (hides the login).
            require SLATE_ADMIN . '/routes.php';
            admin_dispatch(substr($path, strlen($admin) + 1) ?: '/');
            return;
        }
        // On the private admin host the public site is only shown to signed-in team members.
        if (AdminAccess::onAdminHost()) {
            header('X-Robots-Tag: noindex, nofollow');
            if (!Auth::can('access_admin')) {
                redirect(admin_url('login') . '?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
            }
        }
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            Frontend::notFound();
            return;
        }
        if (str_starts_with($path, '/api/mcp/upload/')) {
            McpUpload::handle(substr($path, 16)); // one-time upload links from create_media_upload
        }
        if ($path === '/api/mcp') {
            Mcp::handle(); // AI agents (Model Context Protocol); independent of the REST API switch
        }
        if ($path === '/api/v1' || str_starts_with($path, '/api/v1/')) {
            if (Api::enabled() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
                Api::handle(substr($path, 7));
                return;
            }
        }
        Frontend::handle($path);
    }

    /** Request path relative to the install directory. */
    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);
        $base = base_path();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        $uri = '/' . trim($uri, '/');
        if (str_contains($uri, "\0") || str_contains($uri, '..')) {
            $uri = '/';
        }
        return $uri;
    }

    private static function headers(): void
    {
        header_remove('X-Powered-By');
        PageCache::securityHeaders(PageCache::headerLines());
        if (Options::get('seo_noindex_site')) {
            header('X-Robots-Tag: noindex, nofollow');
        }
    }
}
