<?php
/**
 * Logs: Activity logs (who did what, filter by user, role, action and period), Error logs (server and browser errors,
 * mark resolved, download as a text file for a developer) and Log settings (how long logs are kept, what is recorded).
 */
use Slate\Auth;
use Slate\DB;
use Slate\ErrorLog;
use Slate\ListTable;
use Slate\Options;
use Slate\Roles;
use Slate\Router;
use Slate\Session;
use Slate\Settings;

if (!function_exists('admin_logs_view')) {
    function admin_logs_view(string $section, array $vars = []): void
    {
        admin_view('logs', $vars + ['section' => $section, 'title' => Settings::tabs()['logs']['sections'][$section]['label'] ?? 'Logs']);
    }

    /** Readable action names: "settings_saved" → "Settings saved", AI-app actions marked as such. */
    function admin_activity_label(string $action): array
    {
        $via = '';
        if (str_starts_with($action, 'mcp_')) {
            $via = 'AI app';
            $action = substr($action, 4);
        }
        $label = [
            'login' => 'Signed in', 'logout' => 'Signed out', 'login_failed' => 'Sign-in failed', 'passkey_login' => 'Signed in with a passkey',
            '2fa_enabled' => 'Two-factor turned on', '2fa_disabled' => 'Two-factor turned off', 'content_bulk' => 'Bulk action on content',
            'oauth_approved' => 'AI app connected', 'oauth_denied' => 'AI app refused',
        ][$action] ?? ucfirst(str_replace('_', ' ', $action));
        return [$label, $via];
    }

    function admin_activity_table(): ListTable
    {
        $users = [];
        foreach (DB::all('SELECT id, display_name, username FROM {{users}} ORDER BY display_name') as $u) {
            $users[(string)$u['id']] = $u['display_name'] ?: $u['username'];
        }
        $actions = [];
        foreach (DB::col('SELECT DISTINCT action FROM {{activity_log}} ORDER BY action') as $a) {
            [$l, $via] = admin_activity_label((string)$a);
            $actions[$a] = $l . ($via ? " ($via)" : '');
        }
        asort($actions, SORT_NATURAL | SORT_FLAG_CASE);
        $roles = array_map(static fn($r) => $r['label'], Roles::all());
        return new ListTable('logs.activity', [
            'time' => ['label' => 'Time', 'sort' => 'time', 'width' => '150px', 'render' => static fn($a) => '<span class="log-time" title="' . e(local_date($a['created_at'], 'D, M j Y, H:i:s')) . '"><strong>'
                . e(time_ago($a['created_at'])) . '</strong><small class="muted">' . e(local_date($a['created_at'], 'M j, H:i')) . '</small></span>',
                'export' => static fn($a) => local_date($a['created_at'], 'Y-m-d H:i:s')],
            'user' => ['label' => 'User', 'primary' => true, 'sort' => 'user', 'render' => static fn($a) => $a['user_id']
                ? '<strong>' . e($a['display_name'] ?: ($a['username'] ?: 'Deleted user #' . $a['user_id'])) . '</strong>'
                : '<span class="muted">' . ($a['action'] === 'login_failed' ? 'Not signed in' : 'System') . '</span>',
                'export' => static fn($a) => $a['user_id'] ? ($a['display_name'] ?: ($a['username'] ?: 'Deleted user #' . $a['user_id'])) : ($a['action'] === 'login_failed' ? 'Not signed in' : 'System')],
            'role' => ['label' => 'Role', 'render' => static fn($a) => $a['role_now'] ? '<span class="pill pill-soft">' . e(Roles::label($a['role_now'])) . '</span>' : '<span class="muted">-</span>',
                'export' => static fn($a) => $a['role_now'] ? Roles::label($a['role_now']) : ''],
            'action' => ['label' => 'Action', 'sort' => 'action', 'render' => static function ($a): string {
                [$l, $via] = admin_activity_label((string)$a['action']);
                return '<span class="pill' . ($a['action'] === 'login_failed' ? ' pill-warn' : '') . '">' . e($l) . '</span>' . ($via ? ' <span class="pill pill-info">' . e($via) . '</span>' : '');
            }, 'export' => static fn($a) => implode(' ', array_filter(admin_activity_label((string)$a['action'])))],
            'object' => ['label' => 'Details', 'render' => static fn($a) => '<span class="log-detail">' . e($a['object']) . '</span>'],
            'ip' => ['label' => 'IP address', 'class' => 'hide-sm', 'render' => static fn($a) => '<code>' . e($a['ip']) . '</code>', 'export' => static fn($a) => $a['ip']],
        ], [
            'base' => Settings::url('logs', 'activity'),
            'search' => 'Search actions, details, IP…',
            'filters' => [
                'user' => ['label' => 'User', 'all' => 'All users', 'options' => ['0' => 'System / not signed in'] + $users],
                'role' => ['label' => 'Role', 'all' => 'All roles', 'options' => $roles],
                'action' => ['label' => 'Action', 'all' => 'All actions', 'options' => $actions],
                'period' => ['label' => 'Period', 'all' => 'Any time', 'options' => ['1' => 'Last 24 hours', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days']],
            ],
            'bulk' => ['download' => 'Download as TXT'],
            'bulk_action' => admin_url('logs/activity/bulk'),
            'all_matching' => true,
            'sort' => 'time', 'dir' => 'desc', 'per_page' => 50, 'export' => true,
            'empty' => ['icon' => 'activity', 'title' => 'No activity yet', 'text' => 'Sign-ins, saved content, settings and other changes will show up here.'],
        ]);
    }

    /** @return array{0: array, 1: int} rows and total for the table state ($limit 0 = every matching row). */
    function admin_activity_query(ListTable $t, int $limit = -1, array $ids = []): array
    {
        $s = $t->state();
        $where = [];
        $p = [];
        if ($ids) {
            [$in, $p] = DB::in($ids);
            $where[] = "a.id IN ($in)";
        } else {
            if ($s['q'] !== '') {
                $where[] = '(a.action LIKE :q1 OR a.object LIKE :q2 OR a.ip LIKE :q3 OR u.display_name LIKE :q4)';
                $p += ['q1' => "%{$s['q']}%", 'q2' => "%{$s['q']}%", 'q3' => "%{$s['q']}%", 'q4' => "%{$s['q']}%"];
            }
            $f = $s['filters'];
            if (isset($f['user'])) {
                $where[] = $f['user'] === '0' ? 'a.user_id IS NULL' : 'a.user_id = :uid';
                $p += $f['user'] === '0' ? [] : ['uid' => (int)$f['user']];
            }
            if (isset($f['role'])) {
                $where[] = "COALESCE(NULLIF(a.role, ''), u.role, '') = :role";
                $p['role'] = $f['role'];
            }
            if (isset($f['action'])) {
                $where[] = 'a.action = :action';
                $p['action'] = $f['action'];
            }
            if (isset($f['period']) && (int)$f['period'] > 0) {
                $where[] = 'a.created_at >= :since';
                $p['since'] = gmdate('Y-m-d H:i:s', time() - (int)$f['period'] * 86400);
            }
        }
        $from = 'FROM {{activity_log}} a LEFT JOIN {{users}} u ON u.id = a.user_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $order = ['user' => 'u.display_name', 'action' => 'a.action'][$s['sort']] ?? 'a.id';
        $dir = $s['dir'] === 'asc' ? 'ASC' : 'DESC';
        $lim = $limit === -1 ? ' LIMIT ' . (int)$s['per'] . ' OFFSET ' . (int)$s['offset'] : ($limit > 0 ? ' LIMIT ' . $limit : '');
        $rows = DB::all("SELECT a.*, u.display_name, u.username, COALESCE(NULLIF(a.role, ''), u.role, '') role_now $from ORDER BY $order $dir, a.id $dir$lim", $p);
        $total = $limit === -1 ? (int)DB::val("SELECT COUNT(*) $from", $p) : count($rows);
        return [$rows, $total];
    }

    function admin_activity_text(array $rows): string
    {
        $tz = (string)Options::get('timezone', 'UTC');
        $out = ['ACTIVITY LOG, ' . site_name() . ' (' . site_url() . ')', 'Generated ' . local_date(now(), 'Y-m-d H:i') . " ($tz) · " . count($rows) . ' entr' . (count($rows) === 1 ? 'y' : 'ies'), ''];
        foreach ($rows as $a) {
            [$l, $via] = admin_activity_label((string)$a['action']);
            $user = $a['user_id'] ? ($a['display_name'] ?: ($a['username'] ?: 'Deleted user #' . $a['user_id'])) . ($a['role_now'] ? ' (' . Roles::label($a['role_now']) . ')' : '')
                : ($a['action'] === 'login_failed' ? 'Not signed in' : 'System');
            $out[] = implode(' | ', array_filter([local_date($a['created_at'], 'Y-m-d H:i:s'), $user, $l . ($via ? " ($via)" : ''), $a['object'], $a['ip'] ? 'IP ' . $a['ip'] : ''], static fn($v) => $v !== ''));
        }
        return implode("\n", $out) . "\n";
    }

    function admin_errors_table(): ListTable
    {
        $c = ErrorLog::counts();
        $typePill = static fn(string $t) => '<span class="pill ' . (match ($t) {
            'fatal', 'exception', 'conflict' => 'pill-danger', 'warning' => 'pill-warn', 'js', 'promise' => 'pill-info', default => 'pill-soft',
        }) . '">' . e(ErrorLog::TYPES[$t] ?? $t) . '</span>';
        $components = [];
        foreach (DB::col("SELECT DISTINCT component FROM {{error_log}} ORDER BY component") as $comp) {
            $components[$comp === '' ? '-' : $comp] = $comp === '' ? 'Page or other code' : ErrorLog::componentLabel((string)$comp);
        }
        $bulkUrl = admin_url('logs/errors/bulk');
        return new ListTable('logs.errors', [
            'error' => ['label' => 'Error', 'primary' => true, 'render' => static fn($r) => '<a class="log-msg" href="' . e(admin_url('logs/errors/' . $r['id'])) . '">' . e(str_limit((string)$r['message'], 220)) . '</a>'
                . ($r['file'] !== '' ? '<small class="muted log-file"><code>' . e($r['file'] . ($r['line_no'] ? ':' . $r['line_no'] : '')) . '</code></small>' : ''),
                'export' => static fn($r) => $r['message'] . ($r['file'] !== '' ? ' @ ' . $r['file'] . ':' . $r['line_no'] : '')],
            'type' => ['label' => 'Type', 'sort' => 'type', 'render' => static fn($r) => $typePill((string)$r['type']), 'export' => static fn($r) => ErrorLog::TYPES[$r['type']] ?? $r['type']],
            'where' => ['label' => 'Where', 'render' => static fn($r) => '<span class="log-where">' . e(ErrorLog::componentLabel((string)$r['component'], (string)$r['source'])) . '<small class="muted">'
                . e((ErrorLog::SOURCES[$r['source']] ?? $r['source']) . ' · ' . (ErrorLog::AREAS[$r['area']] ?? $r['area'])) . '</small></span>',
                'export' => static fn($r) => ErrorLog::componentLabel((string)$r['component'], (string)$r['source']) . ' / ' . (ErrorLog::SOURCES[$r['source']] ?? '') . ' / ' . (ErrorLog::AREAS[$r['area']] ?? '')],
            'hits' => ['label' => 'Times', 'sort' => 'hits', 'align' => 'right', 'sort_dir' => 'desc', 'render' => static fn($r) => number_format((int)$r['hits'])],
            'last' => ['label' => 'Last seen', 'sort' => 'last', 'width' => '140px', 'render' => static fn($r) => '<span class="log-time" title="' . e(local_date($r['last_seen'], 'D, M j Y, H:i:s')) . '"><strong>'
                . e(time_ago($r['last_seen'])) . '</strong><small class="muted">' . e(local_date($r['last_seen'], 'M j, H:i')) . '</small></span>', 'export' => static fn($r) => local_date($r['last_seen'], 'Y-m-d H:i:s')],
            'first' => ['label' => 'First seen', 'sort' => 'first', 'default' => false, 'render' => static fn($r) => '<span title="' . e(local_date($r['first_seen'], 'D, M j Y, H:i:s')) . '">' . e(time_ago($r['first_seen'])) . '</span>',
                'export' => static fn($r) => local_date($r['first_seen'], 'Y-m-d H:i:s')],
            'url' => ['label' => 'Last page', 'default' => false, 'render' => static fn($r) => '<small class="log-detail">' . e($r['url']) . '</small>', 'export' => static fn($r) => $r['url']],
            'user' => ['label' => 'Last user', 'default' => false, 'render' => static fn($r) => $r['user_id'] ? e($r['display_name'] ?: 'User #' . $r['user_id']) : '<span class="muted">Visitor</span>',
                'export' => static fn($r) => $r['user_id'] ? ($r['display_name'] ?: 'User #' . $r['user_id']) : 'Visitor'],
            'status' => ['label' => 'Status', 'render' => static fn($r) => $r['status'] === 'open' ? '<span class="pill pill-danger">Open</span>'
                : '<span class="pill pill-success" title="' . e('Resolved ' . local_date((string)$r['resolved_at'], 'M j, H:i') . (!empty($r['resolved_name']) ? ' by ' . $r['resolved_name'] : '')) . '">Resolved</span>',
                'export' => static fn($r) => $r['status'] === 'open' ? 'Open' : 'Resolved'],
        ], [
            'base' => Settings::url('logs', 'errors'),
            'search' => 'Search messages, files, pages…',
            'views' => ['open' => ['Open', $c['open']], 'resolved' => ['Resolved', $c['resolved']], 'all' => ['All', $c['open'] + $c['resolved']]],
            'filters' => [
                'type' => ['label' => 'Type', 'all' => 'All types', 'options' => ErrorLog::TYPES],
                'source' => ['label' => 'Source', 'all' => 'Server and browser', 'options' => ErrorLog::SOURCES],
                'area' => ['label' => 'Area', 'all' => 'All areas', 'options' => ErrorLog::AREAS],
                'component' => ['label' => 'Code', 'all' => 'All code', 'options' => $components],
            ],
            'bulk' => ['resolve' => 'Mark as resolved', 'reopen' => 'Mark as open', 'download' => 'Download as TXT',
                'delete' => ['label' => 'Delete', 'danger' => true, 'confirm' => 'Delete the selected errors from the log?']],
            'bulk_action' => $bulkUrl,
            'all_matching' => true,
            'row_actions' => static fn($r) => '<a href="' . e(admin_url('logs/errors/' . $r['id'])) . '">Details</a>'
                . '<button type="submit" class="link" formaction="' . e($bulkUrl . '?one=' . $r['id']) . '" name="action" value="' . ($r['status'] === 'open' ? 'resolve">Mark resolved' : 'reopen">Reopen') . '</button>'
                . '<a href="' . e(admin_url('logs/errors/' . $r['id'] . '/download')) . '">Download TXT</a>',
            'sort' => 'last', 'dir' => 'desc', 'per_page' => 50, 'export' => true,
            'empty' => ['icon' => 'check-circle', 'title' => 'No errors', 'text' => 'Nothing went wrong that needs attention. New errors on the server or in browsers show up here.'],
        ]);
    }

    function admin_errors_query(ListTable $t, int $limit = -1, array $ids = []): array
    {
        $s = $t->state();
        $where = [];
        $p = [];
        if ($ids) {
            [$in, $p] = DB::in($ids);
            $where[] = "e.id IN ($in)";
        } else {
            if (in_array($s['view'], ['open', 'resolved'], true)) {
                $where[] = 'e.status = :status';
                $p['status'] = $s['view'];
            }
            if ($s['q'] !== '') {
                $where[] = '(e.message LIKE :q1 OR e.file LIKE :q2 OR e.url LIKE :q3)';
                $p += ['q1' => "%{$s['q']}%", 'q2' => "%{$s['q']}%", 'q3' => "%{$s['q']}%"];
            }
            foreach (['type', 'source', 'area', 'component'] as $k) {
                if (isset($s['filters'][$k])) {
                    $where[] = "e.$k = :f_$k";
                    $p["f_$k"] = $k === 'component' && $s['filters'][$k] === '-' ? '' : $s['filters'][$k];
                }
            }
        }
        $from = 'FROM {{error_log}} e LEFT JOIN {{users}} u ON u.id = e.user_id LEFT JOIN {{users}} r ON r.id = e.resolved_by' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $order = ['type' => 'e.type', 'hits' => 'e.hits', 'first' => 'e.first_seen'][$s['sort']] ?? 'e.last_seen';
        $dir = $s['dir'] === 'asc' ? 'ASC' : 'DESC';
        $lim = $limit === -1 ? ' LIMIT ' . (int)$s['per'] . ' OFFSET ' . (int)$s['offset'] : ($limit > 0 ? ' LIMIT ' . $limit : '');
        $rows = DB::all("SELECT e.*, u.display_name, u.username, r.display_name resolved_name $from ORDER BY $order $dir, e.id $dir$lim", $p);
        $total = $limit === -1 ? (int)DB::val("SELECT COUNT(*) $from", $p) : count($rows);
        return [$rows, $total];
    }

    /** Selected ids of a bulk form, or every matching row when "Select all … matching" was ticked (filters of the list it came from). */
    function admin_logs_bulk_rows(callable $table, callable $query): array
    {
        if (input('one') !== null) {
            return $query($table(), 0, [(int)input('one')])[0];
        }
        if (input('all_matching')) {
            parse_str((string)input('query', ''), $q);
            $_GET = array_diff_key((array)$q, ['p' => 1]);
            return $query($table(), 20000)[0];
        }
        $ids = array_values(array_filter(array_map('intval', (array)input('ids', []))));
        return $ids ? $query($table(), 0, $ids)[0] : [];
    }

    function admin_send_text(string $filename, string $text): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $text;
        exit;
    }
}

return static function (Router $r): void {
    $guard = static fn() => admin_require_settings('logs');

    $r->get('/logs', static function () use ($guard) {
        $guard();
        redirect(Settings::url('logs', 'activity'));
    });

    // ---------- Activity logs ----------
    $r->get('/logs/activity', static function () use ($guard) {
        $guard();
        $table = admin_activity_table();
        if ($table->exporting()) {
            $table->exportCsv(admin_activity_query($table, 20000)[0], 'activity-log-' . gmdate('Y-m-d') . '.csv');
        }
        [$rows, $total] = admin_activity_query($table);
        admin_logs_view('activity', compact('table', 'rows', 'total'));
    });
    $r->post('/logs/activity/bulk', static function () use ($guard) {
        $guard();
        $rows = admin_logs_bulk_rows('admin_activity_table', 'admin_activity_query');
        if (!$rows) {
            Session::flash('error', 'Select at least one entry first.');
            back();
        }
        log_activity('activity_log_downloaded', count($rows) . ' entries');
        admin_send_text('activity-log-' . gmdate('Y-m-d-His') . '.txt', admin_activity_text($rows));
    });

    // ---------- Error logs ----------
    $r->get('/logs/errors', static function () use ($guard) {
        $guard();
        $table = admin_errors_table();
        if ($table->exporting()) {
            $table->exportCsv(admin_errors_query($table, 20000)[0], 'error-log-' . gmdate('Y-m-d') . '.csv');
        }
        if (($_GET['download'] ?? '') === 'txt') {
            $rows = admin_errors_query($table, 20000)[0];
            log_activity('error_log_downloaded', count($rows) . ' errors');
            admin_send_text('error-report-' . gmdate('Y-m-d-His') . '.txt', ErrorLog::text($rows));
        }
        [$rows, $total] = admin_errors_query($table);
        admin_logs_view('errors', compact('table', 'rows', 'total'));
    });
    $r->post('/logs/errors/bulk', static function () use ($guard) {
        $guard();
        $action = (string)input('action');
        $rows = admin_logs_bulk_rows('admin_errors_table', 'admin_errors_query');
        if (!$rows) {
            Session::flash('error', 'Select at least one error first.');
            back();
        }
        $ids = array_map('intval', array_column($rows, 'id'));
        if ($action === 'download') {
            log_activity('error_log_downloaded', count($rows) . ' errors');
            admin_send_text('error-report-' . gmdate('Y-m-d-His') . '.txt', ErrorLog::text($rows));
        }
        $n = match ($action) {
            'resolve' => ErrorLog::setStatus($ids, true),
            'reopen' => ErrorLog::setStatus($ids, false),
            'delete' => ErrorLog::delete($ids),
            default => -1,
        };
        if ($n < 0) {
            Session::flash('error', 'Unknown action.');
            back();
        }
        log_activity('errors_' . ['resolve' => 'resolved', 'reopen' => 'reopened', 'delete' => 'deleted'][$action], "$n errors");
        $what = ['resolve' => 'marked as resolved', 'reopen' => 'marked as open', 'delete' => 'deleted'][$action];
        Session::flash('success', number_format($n) . ' error' . ($n === 1 ? '' : 's') . " $what.");
        if ($action === 'delete' && input('one') !== null) {
            redirect(Settings::url('logs', 'errors')); // deleted from its own page
        }
        back();
    });
    $r->get('/logs/errors/{id:\d+}', static function (string $id) use ($guard) {
        $guard();
        $error = ErrorLog::find((int)$id) ?? admin_404();
        admin_logs_view('errors', ['error' => $error, 'title' => 'Error #' . $error['id']]);
    });
    $r->get('/logs/errors/{id:\d+}/download', static function (string $id) use ($guard) {
        $guard();
        $error = ErrorLog::find((int)$id) ?? admin_404();
        admin_send_text('error-' . $error['id'] . '.txt', ErrorLog::text([$error]));
    });

    // ---------- Log settings ----------
    $r->get('/logs/settings', static function () use ($guard) {
        $guard();
        admin_view('settings', ['tab' => 'logs', 'section' => 'settings', 'def' => Settings::section('logs', 'settings'), 'title' => 'Log settings']);
    });
    $r->post('/logs/settings', static fn() => admin_settings_save('logs', 'settings'));
};
