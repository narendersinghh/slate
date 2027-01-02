<?php
declare(strict_types=1);

namespace Slate;

/**
 * Database schema + migrations. Content model definitions (post types, taxonomies,
 * field groups) live in autoloaded options, so a typical page view needs very few queries.
 * Custom field values are stored as JSON on the post/term row itself: no meta-table joins.
 */
final class Schema
{
    public static function tables(): array
    {
        $sqlite = DB::$driver === 'sqlite';
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $int = $sqlite ? 'INTEGER' : 'INT UNSIGNED';
        $text = $sqlite ? 'TEXT' : 'LONGTEXT';
        $tail = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        return [
            "CREATE TABLE IF NOT EXISTS {{options}} (
                name VARCHAR(191) NOT NULL PRIMARY KEY,
                value $text,
                autoload TINYINT NOT NULL DEFAULT 1
            )$tail",
            "CREATE TABLE IF NOT EXISTS {{users}} (
                id $pk,
                username VARCHAR(60) NOT NULL UNIQUE,
                email VARCHAR(191) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                display_name VARCHAR(191) NOT NULL DEFAULT '',
                role VARCHAR(40) NOT NULL DEFAULT 'subscriber',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                totp_secret VARCHAR(255) NULL,
                meta $text NULL,
                last_login DATETIME NULL,
                created_at DATETIME NOT NULL
            )$tail",
            "CREATE TABLE IF NOT EXISTS {{posts}} (
                id $pk,
                type VARCHAR(40) NOT NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                slug VARCHAR(191) NOT NULL,
                content $text NULL,
                excerpt TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'draft',
                author_id $int NULL,
                parent_id $int NULL,
                featured_media_id $int NULL,
                template VARCHAR(100) NULL,
                menu_order INT NOT NULL DEFAULT 0,
                fields $text NULL,
                seo TEXT NULL,
                published_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (type, slug)
            )$tail",
            "CREATE INDEX idx_posts_list ON {{posts}} (type, status, published_at)",
            "CREATE INDEX idx_posts_parent ON {{posts}} (parent_id)",
            "CREATE TABLE IF NOT EXISTS {{terms}} (
                id $pk,
                taxonomy VARCHAR(40) NOT NULL,
                name VARCHAR(191) NOT NULL,
                slug VARCHAR(191) NOT NULL,
                description TEXT NULL,
                parent_id $int NULL,
                count INT NOT NULL DEFAULT 0,
                fields TEXT NULL,
                seo TEXT NULL,
                UNIQUE (taxonomy, slug)
            )$tail",
            "CREATE TABLE IF NOT EXISTS {{term_relationships}} (
                post_id $int NOT NULL,
                term_id $int NOT NULL,
                PRIMARY KEY (post_id, term_id)
            )$tail",
            "CREATE INDEX idx_tr_term ON {{term_relationships}} (term_id)",
            "CREATE TABLE IF NOT EXISTS {{media}} (
                id $pk,
                path VARCHAR(255) NOT NULL,
                thumb_path VARCHAR(255) NULL,
                original_name VARCHAR(255) NOT NULL DEFAULT '',
                mime VARCHAR(100) NOT NULL,
                size $int NOT NULL DEFAULT 0,
                original_size $int NOT NULL DEFAULT 0,
                width INT NULL,
                height INT NULL,
                alt VARCHAR(255) NOT NULL DEFAULT '',
                title VARCHAR(255) NOT NULL DEFAULT '',
                caption TEXT NULL,
                sizes TEXT NULL,
                rights TEXT NULL,
                uploaded_by $int NULL,
                created_at DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_media_created ON {{media}} (created_at)",
            "CREATE TABLE IF NOT EXISTS {{login_attempts}} (
                id $pk,
                ip VARCHAR(45) NOT NULL,
                username VARCHAR(191) NOT NULL DEFAULT '',
                attempted_at DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_login_ip ON {{login_attempts}} (ip, attempted_at)",
            "CREATE TABLE IF NOT EXISTS {{activity_log}} (
                id $pk,
                user_id $int NULL,
                role VARCHAR(40) NOT NULL DEFAULT '',
                action VARCHAR(60) NOT NULL,
                object VARCHAR(191) NOT NULL DEFAULT '',
                ip VARCHAR(45) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL
            )$tail",
            // v2: content revisions and API keys
            "CREATE TABLE IF NOT EXISTS {{revisions}} (
                id $pk,
                post_id $int NOT NULL,
                user_id $int NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                content $text NULL,
                excerpt TEXT NULL,
                fields $text NULL,
                seo TEXT NULL,
                created_at DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_revisions_post ON {{revisions}} (post_id, id)",
            "CREATE TABLE IF NOT EXISTS {{api_keys}} (
                id $pk,
                user_id $int NOT NULL,
                name VARCHAR(100) NOT NULL DEFAULT '',
                prefix VARCHAR(16) NOT NULL UNIQUE,
                token_hash CHAR(64) NOT NULL,
                scope VARCHAR(20) NOT NULL DEFAULT 'read',
                last_used DATETIME NULL,
                created_at DATETIME NOT NULL
            )$tail",
            // v3: passkeys and webhook deliveries
            "CREATE TABLE IF NOT EXISTS {{passkeys}} (
                id $pk,
                user_id $int NOT NULL,
                credential_id VARCHAR(255) NOT NULL UNIQUE,
                public_key TEXT NOT NULL,
                sign_count $int NOT NULL DEFAULT 0,
                name VARCHAR(100) NOT NULL DEFAULT '',
                transports VARCHAR(100) NOT NULL DEFAULT '',
                last_used DATETIME NULL,
                created_at DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_passkeys_user ON {{passkeys}} (user_id)",
            "CREATE TABLE IF NOT EXISTS {{webhook_deliveries}} (
                id $pk,
                hook_id VARCHAR(32) NOT NULL,
                event VARCHAR(60) NOT NULL,
                payload $text NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                attempts INT NOT NULL DEFAULT 0,
                next_at DATETIME NOT NULL,
                response_code INT NULL,
                response TEXT NULL,
                created_at DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_webhook_due ON {{webhook_deliveries}} (status, next_at)",
            // v4: search engine indexing queue and log (Indexing)
            "CREATE TABLE IF NOT EXISTS {{seo_indexing}} (
                id $pk,
                engine VARCHAR(20) NOT NULL,
                action VARCHAR(20) NOT NULL DEFAULT 'URL_UPDATED',
                url VARCHAR(2048) NOT NULL,
                post_id $int NULL,
                source VARCHAR(20) NOT NULL DEFAULT 'auto',
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                attempts INT NOT NULL DEFAULT 0,
                next_at DATETIME NOT NULL,
                response_code INT NULL,
                response TEXT NULL,
                created_at DATETIME NOT NULL,
                sent_at DATETIME NULL
            )$tail",
            "CREATE INDEX idx_seo_indexing_due ON {{seo_indexing}} (status, next_at)",
            "CREATE INDEX idx_seo_indexing_sent ON {{seo_indexing}} (engine, sent_at)",
            // v5: Logs › Error logs (ErrorLog), and faster activity log filters
            "CREATE TABLE IF NOT EXISTS {{error_log}} (
                id $pk,
                type VARCHAR(20) NOT NULL,
                source VARCHAR(10) NOT NULL DEFAULT 'php',
                area VARCHAR(20) NOT NULL DEFAULT 'frontend',
                component VARCHAR(100) NOT NULL DEFAULT '',
                message TEXT NOT NULL,
                file VARCHAR(255) NOT NULL DEFAULT '',
                line_no INT NOT NULL DEFAULT 0,
                trace $text NULL,
                url VARCHAR(1000) NOT NULL DEFAULT '',
                method VARCHAR(10) NOT NULL DEFAULT '',
                user_id $int NULL,
                ip VARCHAR(45) NOT NULL DEFAULT '',
                user_agent VARCHAR(255) NOT NULL DEFAULT '',
                hash CHAR(40) NOT NULL,
                hits INT NOT NULL DEFAULT 1,
                status VARCHAR(10) NOT NULL DEFAULT 'open',
                resolved_by $int NULL,
                resolved_at DATETIME NULL,
                first_seen DATETIME NOT NULL,
                last_seen DATETIME NOT NULL
            )$tail",
            "CREATE INDEX idx_error_log_hash ON {{error_log}} (hash, status)",
            "CREATE INDEX idx_error_log_list ON {{error_log}} (status, last_seen)",
            "CREATE INDEX idx_activity_time ON {{activity_log}} (created_at)",
            "CREATE INDEX idx_activity_user ON {{activity_log}} (user_id, created_at)",
        ];
    }

    public static function install(): void
    {
        foreach (self::tables() as $sql) {
            try {
                DB::exec($sql);
            } catch (\PDOException $e) {
                // Index already exists (CREATE INDEX lacks IF NOT EXISTS on MySQL).
                if (!str_contains($sql, 'CREATE INDEX')) {
                    throw $e;
                }
            }
        }
    }

    /** Run pending migrations. Each key is the DB version it upgrades to. */
    public static function migrate(): void
    {
        $current = (int)Options::get('db_version', 0);
        if ($current >= SLATE_DB_VERSION) {
            return;
        }
        $migrations = [
            1 => static function (): void {
                self::install();
            },
            2 => static function (): void {
                self::install(); // adds revisions + api_keys (CREATE … IF NOT EXISTS)
            },
            3 => static function (): void {
                self::install(); // adds passkeys + webhook_deliveries
            },
            4 => static function (): void {
                self::install(); // adds seo_indexing
            },
            5 => static function (): void {
                try {
                    DB::exec("ALTER TABLE {{activity_log}} ADD COLUMN role VARCHAR(40) NOT NULL DEFAULT ''");
                } catch (\PDOException) {
                    // Column already there.
                }
                // Earlier entries: the role their user has now.
                DB::exec("UPDATE {{activity_log}} SET role = COALESCE((SELECT u.role FROM {{users}} u WHERE u.id = {{activity_log}}.user_id), '') WHERE role = ''");
                self::install(); // adds error_log and the activity indexes
            },
            6 => static function (): void {
                // Media: the smaller copies made of each picture (400, 800, 1200 …) and a private copyright record.
                foreach (['sizes', 'rights'] as $col) {
                    try {
                        DB::exec("ALTER TABLE {{media}} ADD COLUMN $col TEXT NULL");
                    } catch (\PDOException) {
                        // Column already there.
                    }
                }
            },
            7 => static function (): void {
                SiteIcon::write(); // favicon.ico in the site folder for a site icon saved before this existed
            },
        ];
        foreach ($migrations as $version => $fn) {
            if ($version > $current) {
                $fn();
                Options::set('db_version', $version);
            }
        }
    }
}
