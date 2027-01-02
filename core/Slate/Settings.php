<?php
declare(strict_types=1);

namespace Slate;

/**
 * Declarative settings registry.
 * Top tabs -> left side sections -> fields. Rendered and saved generically by the admin.
 * Sections with a "render" key use a custom partial (admin/views/settings/<render>.php).
 */
final class Settings
{
    private static ?array $tabs = null;
    private static ?array $defaults = null;
    /** Number of module settings sections the caches were built with (modules may load after the first call). */
    private static int $builtFor = -1;

    public static function tabs(): array
    {
        $n = count(Modules::settingsSections());
        if (self::$tabs !== null && self::$builtFor === $n) {
            return self::$tabs;
        }
        self::$builtFor = $n;
        self::$defaults = null;
        $tabs = [
            'general' => ['label' => 'General', 'icon' => 'sliders', 'description' => 'Site name, homepage, links, language and registration.', 'sections' => [
                'identity' => ['label' => 'Site identity', 'fields' => [
                    ['key' => 'site_title', 'type' => 'text', 'label' => 'Site title', 'default' => 'My Slate Site'],
                    ['key' => 'tagline', 'type' => 'text', 'label' => 'Tagline', 'default' => 'Just another Slate website'],
                    ['key' => 'site_logo', 'type' => 'media', 'label' => 'Logo', 'default' => null],
                    ['key' => 'logo_height', 'type' => 'number', 'label' => 'Logo height in the header (px)', 'default' => 48, 'min' => 16, 'max' => 240,
                        'help' => 'The width follows the image. Imported (Site Mirror) headers show the logo in place of the old site name.'],
                    ['key' => 'logo_height_footer', 'type' => 'number', 'label' => 'Logo height in the footer (px)', 'default' => 64, 'min' => 16, 'max' => 320],
                    ['key' => 'site_icon', 'type' => 'media', 'label' => 'Site icon (favicon)', 'help' => 'Square image, at least 512×512px.', 'default' => null],
                    ['key' => 'admin_email', 'type' => 'email', 'label' => 'Administration email', 'default' => ''],
                ]],
                'address' => ['label' => 'Website address', 'render' => 'site-address', 'render_first' => true, 'fields' => []],
                'links' => ['label' => 'Search & replace links', 'intro' => 'Change one address to another in content, custom fields, SEO data and menus, for example after moving a section or leaving an old domain. Check first: nothing changes until you replace, and a backup is made before.',
                    'render' => 'url-replace', 'render_first' => true, 'fields' => []],
                'reading' => ['label' => 'Homepage & reading', 'fields' => [
                    ['key' => 'front_page', 'type' => 'select', 'label' => 'Homepage displays', 'default' => 'posts',
                        'options' => ['posts' => 'Latest posts', 'page' => 'A static page']],
                    ['key' => 'front_page_id', 'type' => 'select', 'label' => 'Homepage', 'default' => 0, 'options' => 'pages', 'show_if' => 'front_page=page'],
                    ['key' => 'posts_page_id', 'type' => 'select', 'label' => 'Posts page', 'default' => 0, 'options' => 'pages', 'show_if' => 'front_page=page'],
                    ['key' => 'posts_per_page', 'type' => 'number', 'label' => 'Items per page', 'default' => 10, 'min' => 1, 'max' => 100],
                    ['key' => 'content_heading_ids', 'type' => 'toggle', 'label' => 'Link to sections', 'default' => true,
                        'help' => 'Headings in content get an id from their text, so each section has its own link and {{{toc}}} can list them.'],
                    ['key' => 'pagination_window', 'type' => 'number', 'label' => 'Page numbers shown', 'default' => 5, 'min' => 3, 'max' => 15,
                        'help' => 'Listings show this many page numbers at a time. Reaching the last one shows the next group, and … links to the pages before or after.'],
                    ['key' => 'privacy_page_id', 'type' => 'select', 'label' => 'Privacy policy page', 'default' => 0, 'options' => 'pages',
                        'help' => 'Cookie banners, forms and templates link to it ({{site.privacy_url}}). Chosen by page, so links follow if its address changes.'],
                ]],
                'search' => ['label' => 'Search', 'intro' => 'How site search and the {{#list}} search box understand what visitors type.', 'fields' => [
                    ['key' => 'search_synonyms', 'type' => 'textarea', 'label' => 'Words that mean the same', 'default' => '', 'rows' => 6,
                        'placeholder' => "doctor, physician, gp\ncar, vehicle, automobile", 'help' => 'One group per line, separated by commas. Searching for any word of a group also finds the others.'],
                    ['key' => 'search_misspellings', 'type' => 'textarea', 'label' => 'Common misspellings', 'default' => '', 'rows' => 6,
                        'placeholder' => "recieve = receive\nbussiness = business", 'help' => 'One per line: the misspelling, "=", the right word. Searches use the right word.'],
                    ['key' => 'search_suggest', 'type' => 'toggle', 'label' => 'Suggest a correction', 'default' => true,
                        'help' => 'When nothing matches, look for a close word in your titles and terms ("plumer" › "plumber") and show those results.'],
                ]],
                'permalinks' => ['label' => 'Permalinks', 'fields' => [
                    ['key' => 'permalink_post', 'type' => 'select', 'label' => 'Post URL structure', 'default' => '/%slug%/', 'options' => [
                        '/%slug%/' => 'Post name, /sample-post/',
                        '/blog/%slug%/' => 'Blog prefix, /blog/sample-post/',
                        '/%year%/%monthnum%/%slug%/' => 'Month and name, /2026/11/sample-post/',
                        '/%year%/%monthnum%/%day%/%slug%/' => 'Day and name, /2026/11/03/sample-post/',
                        '/%category%/%slug%/' => 'Category and name, /news/sample-post/',
                        '/archives/%id%/' => 'Numeric, /archives/123/',
                        'custom' => 'Custom structure',
                    ]],
                    ['key' => 'permalink_custom', 'type' => 'text', 'label' => 'Custom structure', 'default' => '/%slug%/',
                        'help' => 'Tags: %year% %monthnum% %day% %slug% %id% %category%', 'show_if' => 'permalink_post=custom'],
                    ['key' => 'permalink_trailing_slash', 'type' => 'toggle', 'label' => 'Trailing slash', 'help' => 'URLs end with "/". The other form 301-redirects to this one.', 'default' => true],
                    ['key' => 'keep_links', 'type' => 'toggle', 'label' => 'Update links when an address changes', 'default' => true,
                        'help' => 'When a published page, post or term gets a new address, links to it across the site are updated and the old address redirects (301).'],
                    ['type' => 'info', 'label' => 'Custom post types & taxonomies', 'help' => 'Each post type and taxonomy has its own URL base, editable under Content Model.'],
                ]],
                'locale' => ['label' => 'Date, time & language', 'fields' => [
                    ['key' => 'timezone', 'type' => 'select', 'label' => 'Timezone', 'default' => 'UTC', 'options' => 'timezones'],
                    ['key' => 'date_format', 'type' => 'text', 'label' => 'Date format', 'default' => 'M j, Y', 'help' => 'PHP date() format.'],
                    ['key' => 'time_format', 'type' => 'text', 'label' => 'Time format', 'default' => 'g:i a'],
                    ['key' => 'language', 'type' => 'text', 'label' => 'Site language (HTML lang)', 'default' => 'en'],
                ]],
                'users' => ['label' => 'Users & registration', 'fields' => [
                    ['key' => 'registration_enabled', 'type' => 'toggle', 'label' => 'Anyone can register', 'default' => false],
                    ['key' => 'default_role', 'type' => 'select', 'label' => 'New user default role', 'default' => 'subscriber', 'options' => 'roles'],
                ]],
            ]],

            'content' => ['label' => 'Content & media', 'icon' => 'image', 'description' => 'Revisions, image optimisation and uploads.', 'sections' => [
                'writing' => ['label' => 'Writing & revisions', 'fields' => [
                    ['key' => 'revisions_keep', 'type' => 'number', 'label' => 'Revisions kept per item', 'default' => 25, 'min' => 0, 'max' => 500,
                        'help' => 'Every save in the editor keeps the previous version so it can be compared and restored. 0 turns revisions off.'],
                ]],
                'optimization' => ['label' => 'Image optimization', 'fields' => [
                    ['key' => 'media_optimize', 'type' => 'toggle', 'label' => 'Automatically compress uploaded images', 'default' => true],
                    ['key' => 'media_webp', 'type' => 'toggle', 'label' => 'Convert images to WebP', 'default' => true],
                    ['key' => 'media_quality', 'type' => 'number', 'label' => 'Quality (%)', 'default' => 87, 'min' => 40, 'max' => 100],
                    ['key' => 'media_max_edge', 'type' => 'number', 'label' => 'Maximum size of the longest edge (px)', 'default' => 1600, 'min' => 320, 'max' => 8000],
                    ['key' => 'media_keep_transparency', 'type' => 'toggle', 'label' => 'Keep transparency (PNG/GIF/WebP)', 'default' => true],
                    ['key' => 'media_sizes', 'type' => 'text', 'label' => 'Picture sizes (px, longest side)', 'default' => '400, 800, 1200',
                        'help' => 'Smaller copies made of each picture, used in srcset so phones load a small file. The first is the thumbnail. Older pictures are brought up to date in the background.'],
                    ['key' => 'media_avif', 'type' => 'toggle', 'label' => 'Also make AVIF copies', 'default' => false,
                        'help' => 'Smaller files for browsers that read AVIF; the others get WebP. Needs PHP with AVIF support.'],
                ]],
                'uploads' => ['label' => 'Uploads', 'fields' => [
                    ['key' => 'media_max_upload_mb', 'type' => 'number', 'label' => 'Maximum upload size (MB)', 'default' => 20, 'min' => 1, 'max' => 2048],
                    ['key' => 'media_allowed', 'type' => 'text', 'label' => 'Allowed file extensions', 'default' => 'jpg,jpeg,png,gif,webp,avif,pdf,mp4,webm,mp3,wav,doc,docx,xls,xlsx,ppt,pptx,csv,txt,zip'],
                    ['key' => 'media_rename_seo', 'type' => 'toggle', 'label' => 'Rename files to SEO-friendly slugs', 'default' => true, 'help' => '"My Photo (1).JPG" becomes my-photo-1.webp'],
                    ['key' => 'media_lazy', 'type' => 'toggle', 'label' => 'Lazy-load images on the frontend', 'default' => true],
                ]],
            ]],

            'appearance' => ['label' => 'Appearance', 'icon' => 'palette', 'description' => 'Colours, fonts, variables and classes of your website, its menus and theme.', 'sections' => [
                'styles' => ['label' => 'Styles', 'render' => 'design-system'],
                'menus' => ['label' => 'Menus', 'render' => 'menus'],
                'fonts' => ['label' => 'Fonts', 'intro' => 'Self-hosted fonts: upload WOFF2 files, group them as a family, and use it for headings, body text or accents. Served from this website with font-display: swap; the main file is preloaded.',
                    'render' => 'fonts', 'render_first' => true, 'fields' => []],
                'css' => ['label' => 'Custom CSS', 'intro' => 'CSS for this website only, printed after every other style so it can adjust imported or theme styles. No HTML or scripts: use Integrations › Custom code for those.', 'fields' => [
                    ['key' => 'custom_css', 'type' => 'code', 'label' => 'CSS', 'default' => '', 'rows' => 14, 'placeholder' => '.site-header { border-bottom: 1px solid #eee; }'],
                ]],
                'theme' => ['label' => 'Theme', 'fields' => [
                    ['key' => 'theme', 'type' => 'select', 'label' => 'Active theme', 'default' => 'default', 'options' => 'themes'],
                    ['key' => 'admin_bar_frontend', 'type' => 'toggle', 'label' => 'Show admin bar on the website when logged in', 'default' => true],
                ]],
            ]],

            'seo' => ['label' => 'SEO', 'icon' => 'search', 'description' => 'Titles, indexing, sitemap, schema, social and redirects.', 'sections' => [
                'titles' => ['label' => 'Titles & meta', 'fields' => [
                    ['key' => 'seo_separator', 'type' => 'select', 'label' => 'Title separator', 'default' => '–',
                        'options' => ['–' => '–', '-' => '-', '|' => '|', '•' => '•', '·' => '·', '»' => '»', '/' => '/']],
                    ['key' => 'seo_title_template', 'type' => 'text', 'label' => 'Default title template', 'default' => '%title% %sep% %site%',
                        'help' => 'Variables: %title% %site% %sep% %tagline% %page% %category% %year%'],
                    ['key' => 'seo_home_title', 'type' => 'text', 'label' => 'Homepage meta title', 'default' => '%site% %sep% %tagline%', 'counter' => 60],
                    ['key' => 'seo_home_description', 'type' => 'textarea', 'label' => 'Homepage meta description', 'default' => '', 'counter' => 160],
                    ['key' => 'seo_auto_description', 'type' => 'toggle', 'label' => 'Auto-generate missing descriptions', 'help' => 'Falls back to the excerpt / first paragraph.', 'default' => true],
                ]],
                'indexing' => ['label' => 'Indexing', 'render' => 'seo-robots', 'render_first' => true, 'fields' => [
                    ['key' => 'seo_noindex_site', 'type' => 'toggle', 'label' => 'Noindex the entire website', 'danger' => true,
                        'help' => 'Adds noindex, nofollow to every page and disallows everything in robots.txt. Use for staging sites.', 'default' => false],
                    ['key' => 'seo_noindex_search', 'type' => 'toggle', 'label' => 'Noindex search results', 'default' => true],
                    ['key' => 'seo_noindex_paged', 'type' => 'toggle', 'label' => 'Noindex paginated archives (page 2+)', 'default' => false],
                    ['key' => 'seo_noindex_authors', 'type' => 'toggle', 'label' => 'Noindex author archives', 'default' => true],
                    ['key' => 'seo_max_snippet', 'type' => 'toggle', 'label' => 'Add max-snippet:-1, max-image-preview:large', 'default' => true],
                    ['key' => 'seo_canonical', 'type' => 'toggle', 'label' => 'Output canonical URLs', 'default' => true],
                ]],
                'instant' => ['label' => 'Instant indexing', 'render' => 'seo-indexing',
                    'intro' => 'Tell search engines right away when content is published, updated or deleted, instead of waiting for the next crawl. Nothing is sent while the website is set to noindex, or for items that are noindexed, not public or not published.',
                    'fields' => [
                    ['key' => 'seo_indexnow_enabled', 'type' => 'toggle', 'label' => 'IndexNow (Bing, Yandex, Seznam, Naver and others)', 'default' => false,
                        'help' => 'Free and open. A key file is created and served for you automatically; no account needed.'],
                    ['key' => 'seo_google_indexing', 'type' => 'toggle', 'label' => 'Google Indexing API', 'default' => false,
                        'help' => 'Needs a Google Cloud service account (below). Google officially supports this API only for pages with JobPosting or BroadcastEvent (livestream) structured data; for other pages it is a hint that Google may ignore.'],
                    ['key' => 'seo_indexing_auto', 'type' => 'toggle', 'label' => 'Submit automatically on publish, update and delete', 'default' => true,
                        'help' => 'Off: only when you click Request indexing in the editor or submit addresses below.'],
                    ['key' => 'seo_google_quota', 'type' => 'number', 'label' => 'Google daily limit (URLs per 24 hours)', 'default' => 200, 'min' => 1, 'max' => 100000,
                        'help' => 'Google\'s default quota is 200 per day. Anything above the limit waits in the queue for the next day.', 'show_if' => 'seo_google_indexing=1'],
                    ['key' => 'seo_gsc_property', 'type' => 'text', 'label' => 'Search Console property', 'default' => '', 'show_if' => 'seo_google_indexing=1',
                        'placeholder' => 'sc-domain:example.com or https://example.com/',
                        'help' => 'Only for submitting your sitemap to Search Console. Empty: this website\'s address.'],
                ]],
                'types' => ['label' => 'Content types', 'render' => 'seo-types'],
                'sitemap' => ['label' => 'Sitemap', 'fields' => [
                    ['key' => 'seo_sitemap_enabled', 'type' => 'toggle', 'label' => 'Enable XML sitemap', 'default' => true, 'help' => 'Available at /sitemap.xml'],
                    ['key' => 'seo_sitemap_images', 'type' => 'toggle', 'label' => 'Include featured images', 'default' => true],
                    ['key' => 'seo_sitemap_per_page', 'type' => 'number', 'label' => 'URLs per sitemap file', 'default' => 1000, 'min' => 100, 'max' => 50000],
                    ['type' => 'info', 'label' => 'What is included', 'help' => 'Choose which post types and taxonomies appear in the sitemap under SEO › Content types. Noindexed content is excluded automatically.'],
                ]],
                'robots' => ['label' => 'robots.txt', 'fields' => [
                    ['key' => 'seo_robots_txt', 'type' => 'code', 'label' => 'robots.txt content', 'rows' => 12,
                        'default' => "User-agent: *\nDisallow: /admin/\nDisallow: /?s=\n\nSitemap: {sitemap}",
                        'help' => '{sitemap} is replaced with your sitemap URL. Served virtually at /robots.txt'],
                ]],
                'schema' => ['label' => 'Schema', 'fields' => [
                    ['key' => 'seo_schema_enabled', 'type' => 'toggle', 'label' => 'Output JSON-LD schema', 'default' => true],
                    ['key' => 'seo_schema_entity', 'type' => 'select', 'label' => 'Website represents', 'default' => 'Organization',
                        'options' => ['Organization' => 'Organization', 'LocalBusiness' => 'Local business', 'Person' => 'Person']],
                    ['key' => 'seo_schema_name', 'type' => 'text', 'label' => 'Organization / person name', 'default' => ''],
                    ['key' => 'seo_schema_logo', 'type' => 'media', 'label' => 'Logo / photo', 'default' => null],
                    ['key' => 'seo_schema_phone', 'type' => 'text', 'label' => 'Phone', 'default' => ''],
                    ['key' => 'seo_schema_address', 'type' => 'textarea', 'label' => 'Address', 'default' => '', 'rows' => 2],
                    ['key' => 'seo_schema_same_as', 'type' => 'textarea', 'label' => 'Social profiles (sameAs)', 'default' => '', 'help' => 'One URL per line.'],
                    ['key' => 'seo_schema_breadcrumbs', 'type' => 'toggle', 'label' => 'Breadcrumb schema', 'default' => true],
                    ['key' => 'seo_schema_sitelinks_search', 'type' => 'toggle', 'label' => 'Sitelinks search box', 'default' => true],
                    ['key' => 'seo_breadcrumb_parents', 'type' => 'toggle', 'label' => 'Show parent terms in breadcrumbs', 'default' => false,
                        'help' => 'For hierarchical taxonomies, e.g. Home, India, Delhi instead of Home, Delhi. Changes the visible breadcrumbs too.'],
                    ['key' => 'seo_article_author', 'type' => 'select', 'label' => 'Author in article schema', 'default' => 'person',
                        'options' => ['person' => 'The post author (their display name)', 'organization' => 'The organization above (for team or editorial content)'],
                        'help' => 'Articles and blog posts name this author in their structured data.'],
                    ['key' => 'seo_schema_faq', 'type' => 'toggle', 'label' => 'FAQ schema from content', 'default' => false,
                        'help' => 'Adds FAQPage markup when an item has at least two question headings (ending in ?) each followed by its answer, as written by Generate FAQ section. Google shows FAQ results mainly for well-known health and government sites.'],
                    ['type' => 'info', 'label' => 'Per content type', 'help' => 'Choose the schema type and map its properties to your fields under SEO › Schema by type.'],
                ]],
                'schema-types' => ['label' => 'Schema by type', 'render' => 'seo-schema', 'fields' => [
                    ['type' => 'info', 'label' => 'How it works', 'help' => 'Each content type gets a schema.org type. Map its properties to built-in values, custom fields or taxonomies; empty values are left out, links become absolute and dates use the ISO 8601 format. Single items can override the type in their SEO panel (Advanced).'],
                ]],
                'social' => ['label' => 'Social', 'fields' => [
                    ['key' => 'seo_og_enabled', 'type' => 'toggle', 'label' => 'Open Graph & Twitter meta tags', 'default' => true],
                    ['key' => 'seo_og_default_image', 'type' => 'media', 'label' => 'Default share image', 'help' => '1200×630px recommended. Each content type can have its own under SEO › Schema by type.', 'default' => null],
                    ['key' => 'seo_twitter_card', 'type' => 'select', 'label' => 'Twitter/X card type', 'default' => 'summary_large_image',
                        'options' => ['summary_large_image' => 'Summary with large image', 'summary' => 'Summary']],
                    ['key' => 'seo_twitter_site', 'type' => 'text', 'label' => 'Twitter/X username', 'placeholder' => '@yourbrand', 'default' => ''],
                    ['key' => 'seo_facebook_app_id', 'type' => 'text', 'label' => 'Facebook App ID', 'default' => ''],
                ]],
                'redirects' => ['label' => 'Redirects', 'render' => 'redirects'],
                'links' => ['label' => 'Broken links', 'render' => 'link-check', 'render_first' => true,
                    'intro' => 'Links stored in URL fields (a website, a booking page, a profile) of published items are checked a few at a time each hour, each about once a week. A link shows here when it is gone (404, 410) or fails twice in a row.',
                    'fields' => [['key' => 'link_check_enabled', 'type' => 'toggle', 'label' => 'Check links in URL fields', 'default' => true]]],
            ]],

            'email' => ['label' => 'Email', 'icon' => 'mail', 'description' => 'Who emails come from and how they are delivered.', 'sections' => [
                'delivery' => ['label' => 'Sender & delivery', 'render' => 'email', 'fields' => [
                    ['key' => 'mail_from_name', 'type' => 'text', 'label' => 'From name', 'default' => '', 'help' => 'Defaults to the site title.'],
                    ['key' => 'mail_from_email', 'type' => 'email', 'label' => 'From address', 'default' => '',
                        'help' => 'An address on your own domain (e.g. no-reply@yourdomain.com), so mail is not marked as spam. Defaults to no-reply@ your site domain.'],
                    ['key' => 'mail_transport', 'type' => 'select', 'label' => 'Send with', 'default' => 'auto',
                        'options' => ['auto' => 'Automatic, SMTP when filled in below, otherwise this server', 'php' => 'This server only (PHP mail)', 'smtp' => 'SMTP only'],
                        'help' => 'Works out of the box with your host\'s mail. Add an SMTP mailbox for the best delivery (fewer spam-folder landings).'],
                    ['key' => 'smtp_host', 'type' => 'text', 'label' => 'SMTP host', 'default' => '', 'placeholder' => 'smtp.hostinger.com', 'show_if' => 'mail_transport!=php'],
                    ['key' => 'smtp_port', 'type' => 'number', 'label' => 'Port', 'default' => 465, 'min' => 1, 'max' => 65535, 'show_if' => 'mail_transport!=php'],
                    ['key' => 'smtp_encryption', 'type' => 'select', 'label' => 'Encryption', 'default' => 'ssl', 'show_if' => 'mail_transport!=php',
                        'options' => ['ssl' => 'SSL/TLS (port 465)', 'tls' => 'STARTTLS (port 587)', 'none' => 'None (not recommended)']],
                    ['key' => 'smtp_user', 'type' => 'text', 'label' => 'Username', 'default' => '', 'show_if' => 'mail_transport!=php'],
                    ['key' => 'smtp_pass', 'type' => 'secret', 'label' => 'Password', 'default' => '', 'help' => 'Stored encrypted.', 'show_if' => 'mail_transport!=php'],
                ]],
            ]],

            'integrations' => ['label' => 'Integrations', 'icon' => 'plug', 'description' => 'Analytics, verification, custom code, webhooks and the REST API.', 'sections' => [
                'analytics' => ['label' => 'Analytics & tracking', 'fields' => [
                    ['key' => 'gtm_id', 'type' => 'text', 'label' => 'Google Tag Manager container ID', 'placeholder' => 'GTM-XXXXXXX', 'default' => '', 'pattern' => '^GTM-[A-Z0-9]+$', 'extract' => 'GTM-[A-Z0-9]+',
                        'help' => 'The ID or the whole snippet from Tag Manager: both the <head> script and the <body> noscript are added to every page.'],
                    ['key' => 'ga4_id', 'type' => 'text', 'label' => 'Google Analytics 4 measurement ID', 'placeholder' => 'G-XXXXXXXXXX', 'default' => '', 'pattern' => '^G-[A-Z0-9]+$', 'extract' => 'G-[A-Z0-9]+',
                        'help' => 'Leave empty if GA4 is already loaded through Tag Manager.'],
                    ['key' => 'meta_pixel_id', 'type' => 'text', 'label' => 'Meta (Facebook) Pixel ID', 'default' => '', 'pattern' => '^\d+$'],
                    ['key' => 'clarity_id', 'type' => 'text', 'label' => 'Microsoft Clarity project ID', 'default' => '', 'pattern' => '^[a-z0-9]+$'],
                    ['key' => 'linkedin_partner_id', 'type' => 'text', 'label' => 'LinkedIn Insight partner ID', 'default' => '', 'pattern' => '^\d+$'],
                    ['key' => 'adsense_client', 'type' => 'text', 'label' => 'Google AdSense publisher ID', 'placeholder' => 'ca-pub-XXXXXXXX', 'default' => ''],
                    ['key' => 'tracking_skip_logged_in', 'type' => 'toggle', 'label' => 'Do not load tracking for signed-in team members', 'default' => true,
                        'help' => 'While on, the tracking codes are left out of the pages you view signed in (View source shows a note instead). Check them in a private window.'],
                ]],
                'verification' => ['label' => 'Site verification', 'fields' => [
                    ['type' => 'info', 'label' => 'How it works', 'help' => 'Paste only the content="…" value of the meta tag each service gives you.'],
                    ['key' => 'gsc_verification', 'type' => 'text', 'label' => 'Google Search Console', 'placeholder' => 'content value of the meta tag', 'default' => ''],
                    ['key' => 'bing_verification', 'type' => 'text', 'label' => 'Bing Webmaster Tools', 'default' => ''],
                    ['key' => 'yandex_verification', 'type' => 'text', 'label' => 'Yandex Webmaster', 'default' => ''],
                    ['key' => 'pinterest_verification', 'type' => 'text', 'label' => 'Pinterest', 'default' => ''],
                ]],
                'code' => ['label' => 'Custom code', 'fields' => [
                    ['key' => 'code_head', 'type' => 'code', 'label' => 'Header code', 'help' => 'Printed inside <head>.', 'default' => '', 'rows' => 8],
                    ['key' => 'code_body', 'type' => 'code', 'label' => 'Body code', 'help' => 'Printed right after <body> (e.g. GTM noscript).', 'default' => '', 'rows' => 6],
                    ['key' => 'code_footer', 'type' => 'code', 'label' => 'Footer code', 'help' => 'Printed before </body>.', 'default' => '', 'rows' => 8],
                ]],
                'webhooks' => ['label' => 'Webhooks', 'render' => 'webhooks', 'fields' => [
                    ['key' => 'webhooks_allow_private', 'type' => 'toggle', 'label' => 'Allow webhooks to private network addresses', 'default' => false,
                        'help' => 'Off protects against requests to your own server or internal network (SSRF). Only turn on for self-hosted receivers on a private network.'],
                ]],
                'api' => ['label' => 'REST API', 'render' => 'api', 'fields' => [
                    ['key' => 'api_enabled', 'type' => 'toggle', 'label' => 'Enable the REST API (/api/v1)', 'default' => false,
                        'help' => 'For headless front-ends, mobile apps and integrations. Writing always needs an API key (Profile › API keys).'],
                    ['key' => 'api_public_read', 'type' => 'toggle', 'label' => 'Allow reading published content without a key', 'default' => true, 'show_if' => 'api_enabled=1'],
                    ['key' => 'api_cors', 'type' => 'text', 'label' => 'Allowed origins (CORS)', 'default' => '', 'placeholder' => 'https://app.example.com',
                        'help' => 'Websites allowed to call the API from a browser, separated by spaces. * allows any. Empty: none.', 'show_if' => 'api_enabled=1'],
                ]],
            ]],

            'performance' => ['label' => 'Performance', 'icon' => 'zap', 'description' => 'Page cache and HTML output.', 'sections' => [
                'cache' => ['label' => 'Page cache', 'render' => 'cache', 'fields' => [
                    ['key' => 'cache_pages', 'type' => 'toggle', 'label' => 'Full-page cache for visitors', 'help' => 'Optional. Pages are still built dynamically; the cache keeps the result for visitors (zero database queries) and refreshes automatically when content changes. Turn off for fully live sites.', 'default' => true],
                    ['key' => 'cache_ttl', 'type' => 'number', 'label' => 'Cache lifetime (minutes)', 'default' => 720, 'min' => 1, 'max' => 43200],
                    ['key' => 'cache_purge', 'type' => 'select', 'label' => 'When content changes, refresh', 'default' => 'all', 'show_if' => 'cache_pages=1',
                        'options' => ['all' => 'Every page (always up to date)', 'smart' => 'Only the changed item + listing pages (fastest for large sites)'],
                        'help' => 'Both are instant, even with thousands of pages. "Smart" keeps other item pages cached; pages that show related items may show the old title/photo until their cache lifetime ends.'],
                    ['key' => 'cache_warm', 'type' => 'toggle', 'label' => 'Re-warm important pages in the background after changes', 'default' => true, 'show_if' => 'cache_pages=1'],
                    ['key' => 'cache_exclude', 'type' => 'textarea', 'label' => 'Never cache these paths', 'rows' => 3, 'default' => '', 'show_if' => 'cache_pages=1',
                        'help' => 'One per line, * as wildcard, e.g. /cart*, /account/*, /checkout. For pages that must always be personal or live.'],
                    ['key' => 'cache_bypass_cookies', 'type' => 'text', 'label' => 'Skip the cache when these cookies are set', 'default' => '', 'show_if' => 'cache_pages=1',
                        'placeholder' => 'cart_id, member_*', 'help' => 'Comma-separated, * as wildcard. Signed-in team members always bypass the cache.'],
                    ['key' => 'cache_browser_assets', 'type' => 'toggle', 'label' => 'Long browser cache for theme assets & uploads', 'default' => true, 'help' => 'Handled by the bundled .htaccess / nginx config.'],
                ]],
                'output' => ['label' => 'HTML output', 'render' => 'asset-join', 'fields' => [
                    ['key' => 'html_minify', 'type' => 'toggle', 'label' => 'Minify HTML', 'default' => true],
                    ['key' => 'perf_join_assets', 'type' => 'toggle', 'label' => 'Join style and script files', 'default' => false,
                        'help' => 'Pages load fewer files, which helps most on phones: the site\'s own stylesheets and scripts that follow each other are sent as one file each (in the same order; files from other sites stay as they are, and nothing is left out). Signed-in team members still get the original files, so check your pages in a private window after turning this on.'],
                    ['key' => 'perf_preconnect', 'type' => 'textarea', 'label' => 'Preconnect to origins', 'help' => 'One origin per line, e.g. https://fonts.gstatic.com', 'default' => '', 'rows' => 3],
                ]],
            ]],

            'security' => ['label' => 'Security', 'icon' => 'shield', 'description' => 'Sign-in protection, dashboard address and headers.', 'sections' => [
                'check' => ['label' => 'Overview', 'render' => 'security-check'],
                'login' => ['label' => 'Sign-in & sessions', 'fields' => [
                    ['key' => 'security_max_attempts', 'type' => 'number', 'label' => 'Failed attempts before lockout', 'default' => 5, 'min' => 3, 'max' => 50],
                    ['key' => 'security_lockout_minutes', 'type' => 'number', 'label' => 'Lockout duration (minutes)', 'default' => 15, 'min' => 1, 'max' => 1440],
                    ['key' => 'security_session_hours', 'type' => 'number', 'label' => 'Session idle timeout (hours)', 'default' => 12, 'min' => 1, 'max' => 720],
                    ['key' => 'security_min_password', 'type' => 'number', 'label' => 'Minimum password length', 'default' => 10, 'min' => 8, 'max' => 64],
                    ['key' => 'security_require_2fa', 'type' => 'toggle', 'label' => 'Require two-factor auth for administrators', 'default' => false],
                    ['key' => 'security_login_alerts', 'type' => 'toggle', 'label' => 'Email administrators when they sign in from a new address', 'default' => true],
                ]],
                'access' => ['label' => 'Dashboard access', 'render' => 'admin-access', 'render_first' => true, 'fields' => [
                    ['key' => 'security_admin_slug', 'type' => 'text', 'label' => 'Admin URL slug', 'default' => 'admin', 'pattern' => '^[a-z0-9-]{3,40}$',
                        'help' => 'Change to hide the login page from bots, e.g. "studio" gives /studio/login. Bookmark it!'],
                ]],
                'headers' => ['label' => 'HTTP security headers', 'fields' => [
                    ['key' => 'security_headers', 'type' => 'toggle', 'label' => 'Send security headers', 'help' => 'X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, Cross-Origin-Opener-Policy and the Content-Security-Policy below.', 'default' => true],
                    ['key' => 'security_csp', 'type' => 'textarea', 'label' => 'Content-Security-Policy', 'rows' => 3, 'default' => \Slate\PageCache::DEFAULT_CSP,
                        'help' => 'Sent on public pages. The default stops clickjacking and <base>/plugin injection without blocking scripts. Tighten it (e.g. script-src) only after testing every page; leave empty to send none.'],
                    ['key' => 'security_hsts', 'type' => 'toggle', 'label' => 'HSTS (Strict-Transport-Security)', 'help' => 'Only enable when the whole site works over HTTPS.', 'default' => false],
                    ['key' => 'security_trust_proxy', 'type' => 'toggle', 'label' => 'Behind a proxy / CDN (trust X-Forwarded-For)', 'default' => false],
                ]],
            ]],

            'logs' => ['label' => 'Logs', 'icon' => 'activity', 'description' => 'What everyone did on the site, and every error the site or a visitor\'s browser ran into.', 'sections' => [
                'activity' => ['label' => 'Activity logs'],
                'errors' => ['label' => 'Error logs'],
                'settings' => ['label' => 'Log settings', 'fields' => [
                    ['type' => 'heading', 'label' => 'How long logs are kept', 'help' => 'Older entries are deleted automatically once a day.'],
                    ['key' => 'activity_keep_days', 'type' => 'select', 'label' => 'Keep activity logs for', 'default' => '180', 'options' => ['7' => '7 days', '14' => '14 days', '30' => '30 days', '60' => '60 days', '90' => '90 days', '180' => '6 months', '365' => '1 year', '730' => '2 years', '1825' => '5 years', '0' => 'Forever']],
                    ['key' => 'error_keep_days', 'type' => 'select', 'label' => 'Keep error logs for', 'default' => '90', 'options' => ['7' => '7 days', '14' => '14 days', '30' => '30 days', '60' => '60 days', '90' => '90 days', '180' => '6 months', '365' => '1 year', '730' => '2 years', '1825' => '5 years', '0' => 'Forever'],
                        'help' => 'Counted from the last time an error happened, so errors that keep coming back are never deleted.'],
                    ['type' => 'heading', 'label' => 'What is recorded'],
                    ['key' => 'error_log_enabled', 'type' => 'toggle', 'label' => 'Record errors', 'default' => true,
                        'help' => 'Fatal errors, exceptions, warnings and code conflicts on the server, and failures of scheduled tasks, modules, the API and AI apps.'],
                    ['key' => 'error_log_js', 'type' => 'toggle', 'label' => 'Record browser (JavaScript) errors', 'default' => true, 'show_if' => 'error_log_enabled=1',
                        'help' => 'Errors in the browsers of visitors and team members, on the website and in the dashboard. Browser extensions and other sites\' scripts are left out.'],
                    ['key' => 'error_log_notices', 'type' => 'toggle', 'label' => 'Also record PHP notices and deprecation messages', 'default' => false, 'show_if' => 'error_log_enabled=1',
                        'help' => 'Useful while a developer is fixing things; usually too noisy to keep on.'],
                ]],
            ]],

            'ai' => ['label' => 'AI', 'icon' => 'sparkles', 'description' => 'Connect Claude, ChatGPT or any AI app to build the site, set up Goraiya (the built-in assistant) and your brand voice.', 'sections' => [
                'connect' => ['label' => 'Connect AI apps', 'render' => 'ai-connect', 'render_first' => true, 'fields' => [
                    ['key' => 'mcp_modules', 'type' => 'select', 'label' => 'Modules written by AI', 'default' => 'review',
                        'options' => ['review' => 'Review first (recommended)', 'install' => 'AI may install them', 'off' => 'Not allowed'],
                        'help' => 'Review first: AI saves modules as drafts, you check the code and click Install. AI may install them: it can also install, update and switch modules on or off. Modules add features and run code on your server. Only administrators\' connections can use them. Updates are backed up first and undone automatically if they fail.'],
                    ['key' => 'mcp_oauth', 'type' => 'toggle', 'label' => 'Let apps connect by signing in here', 'default' => true,
                        'help' => 'Claude, ChatGPT and other apps only need the address: you sign in and approve. Switch off to allow keys only.'],
                ]],
                'provider' => ['label' => 'Goraiya assistant', 'render' => 'ai-provider', 'fields' => [
                    ['key' => 'ai_enabled', 'type' => 'toggle', 'label' => 'Enable AI assistant', 'default' => false],
                    ['key' => 'ai_provider', 'type' => 'select', 'label' => 'Provider preset', 'default' => 'anthropic', 'options' => 'ai_providers'],
                    ['key' => 'ai_api_key', 'type' => 'secret', 'label' => 'API key', 'default' => '', 'help' => 'Stored encrypted.'],
                    ['key' => 'ai_model', 'type' => 'text', 'label' => 'Model', 'default' => '', 'help' => 'Leave empty to use the preset default.'],
                    ['key' => 'ai_base_url', 'type' => 'text', 'label' => 'Base URL', 'default' => '', 'help' => 'Only for "Custom (OpenAI-compatible)" or self-hosted gateways.'],
                    ['key' => 'ai_temperature', 'type' => 'number', 'label' => 'Temperature', 'default' => 0.7, 'min' => 0, 'max' => 2, 'step' => 0.1],
                    ['key' => 'ai_max_tokens', 'type' => 'number', 'label' => 'Max output tokens', 'default' => 2000, 'min' => 100, 'max' => 64000],
                ]],
                'voice' => ['label' => 'Brand voice', 'fields' => [
                    ['key' => 'ai_no_em_dash', 'type' => 'toggle', 'label' => 'Never use em dashes', 'default' => true,
                        'help' => 'Written text uses commas, colons or full stops instead of long dashes, which often read as machine-written.'],
                    ['key' => 'ai_system_prompt', 'type' => 'textarea', 'label' => 'Instructions for every request', 'rows' => 6,
                        'default' => 'You are a helpful content assistant for a website. Write clear, accurate, human-sounding copy. Avoid filler and clichés.',
                        'help' => 'Describe tone, audience, spelling (US/UK), words to avoid, etc.'],
                ]],
            ]],

            'system' => ['label' => 'System', 'icon' => 'cpu', 'description' => 'Updates, backups, restore & migration, scheduled tasks and maintenance.', 'sections' => [
                'updates' => ['label' => 'Updates', 'render' => 'updates', 'fields' => [
                    ['key' => 'update_repo', 'type' => 'text', 'label' => 'GitHub repository', 'default' => 'narendersinghh/slate', 'pattern' => '^[\w.-]+/[\w.-]+$'],
                    ['key' => 'update_channel', 'type' => 'select', 'label' => 'Update channel', 'default' => 'stable',
                        'options' => ['stable' => 'Release: published versions (recommended)', 'beta' => 'Beta: every new commit'],
                        'help' => 'Release offers published GitHub releases. Beta offers each new commit on the branch below as soon as it is pushed. Either way nothing installs until you click Update.'],
                    ['key' => 'update_branch', 'type' => 'text', 'label' => 'Beta branch', 'default' => 'main', 'pattern' => '^[\\w./-]{1,100}$', 'show_if' => 'update_channel=beta'],
                    ['key' => 'update_token', 'type' => 'secret', 'label' => 'GitHub token (private repos only)', 'default' => ''],
                    ['key' => 'update_auto_check', 'type' => 'toggle', 'label' => 'Look for updates automatically (every 6 hours) and show a notice', 'default' => true],
                ]],
                'backups' => ['label' => 'Backups & migration', 'render' => 'backups', 'render_first' => true, 'fields' => [
                    ['key' => 'backups_schedule', 'type' => 'select', 'label' => 'Automatic backups', 'default' => 'off',
                        'options' => ['off' => 'Off', 'daily' => 'Daily', 'weekly' => 'Weekly']],
                    ['key' => 'backups_include_files', 'type' => 'toggle', 'label' => 'Include files in automatic backups', 'default' => false,
                        'help' => 'Uploads, modules, themes and config.php. Can be large; the database alone is enough to restore content.', 'show_if' => 'backups_schedule!=off'],
                    ['key' => 'backups_keep', 'type' => 'number', 'label' => 'Backups to keep (of each kind; restores and migration packages included)', 'default' => 7, 'min' => 1, 'max' => 100],
                ]],
                'cron' => ['label' => 'Scheduled tasks', 'render' => 'cron', 'fields' => [
                    ['key' => 'cron_visitor_trigger', 'type' => 'toggle', 'label' => 'Run scheduled tasks automatically', 'default' => true,
                        'help' => 'Tasks run in the background right after visits, nothing to set up, and visitors never wait. A server cron is optional; it only helps on sites with very few visitors.'],
                ]],
                'maintenance' => ['label' => 'Maintenance mode', 'fields' => [
                    ['key' => 'maintenance_mode', 'type' => 'toggle', 'label' => 'Enable maintenance mode', 'help' => 'Visitors get a 503 page; logged-in team members see the site.', 'default' => false],
                    ['key' => 'maintenance_message', 'type' => 'textarea', 'label' => 'Message', 'default' => 'We are making some improvements. Please check back soon.'],
                ]],
                'info' => ['label' => 'System info', 'render' => 'sysinfo'],
            ]],
        ];
        $tabs = Hooks::filter('settings_tabs', $tabs);
        // Settings declared by modules (Modules::settings()) get their own category.
        $mods = [];
        foreach (Modules::settingsSections() as $slug => $m) {
            $mods[$slug] = ['label' => $m['label'], 'fields' => $m['fields'], 'intro' => $m['intro'], 'callback' => $m['callback'], 'cap' => $m['cap']];
        }
        if ($mods) {
            uasort($mods, static fn($a, $b) => strcasecmp($a['label'], $b['label']));
            $tabs['modules'] = ['label' => 'Modules', 'icon' => 'puzzle', 'description' => 'Settings of installed modules.', 'sections' => $mods];
        }
        return self::$tabs = $tabs;
    }

    /** Capability for a settings group (anyone with manage_settings may change every group). */
    public static function cap(string $tab): string
    {
        return match ($tab) {
            'appearance' => 'manage_menus',
            'system' => 'manage_updates',
            default => 'manage_settings',
        };
    }

    /** Groups with their own place in the sidebar (tab => base address) instead of living under Settings. */
    public const STANDALONE = ['seo' => 'seo', 'appearance' => 'design', 'ai' => 'ai', 'logs' => 'logs', 'modules' => 'm'];

    /** Address of a settings section, wherever it lives (Settings, or its own page such as SEO). */
    public static function url(string $tab, ?string $section = null): string
    {
        $section ??= (string)array_key_first(self::tabs()[$tab]['sections'] ?? ['' => 0]);
        if ($tab === 'modules') {
            return admin_url('m/' . $section . '/settings'); // module settings live with the module's own pages
        }
        return isset(self::STANDALONE[$tab]) ? admin_url(self::STANDALONE[$tab] . '/' . $section) : admin_url("settings/$tab/$section");
    }

    /** The groups shown under Settings (without those that have their own page). */
    public static function settingsTabs(): array
    {
        return array_diff_key(self::tabs(), self::STANDALONE);
    }

    /** Old settings addresses (before 0.13) that moved. */
    public const MOVED = [
        'general/writing' => 'content/writing', 'general/email' => 'email/delivery', 'media/optimization' => 'content/optimization',
        'media/uploads' => 'content/uploads', 'integrations/google' => 'integrations/analytics', 'integrations/other' => 'integrations/verification',
        'media' => 'content/optimization', 'email' => 'email/delivery', 'appearance/design' => 'appearance/styles',
        'integrations/mcp' => 'ai/connect', 'security/activity' => 'logs/activity',
    ];

    /**
     * Flat index of every setting (for the search box): [label, help, tab label, section label, url].
     * @return array<int, array{0:string,1:string,2:string,3:string,4:string}>
     */
    public static function index(): array
    {
        $out = [];
        foreach (self::tabs() as $tk => $t) {
            foreach ($t['sections'] as $sk => $sec) {
                $out[] = [$sec['label'], $t['description'] ?? '', $t['label'], '', self::url($tk, $sk)];
                foreach ($sec['fields'] ?? [] as $f) {
                    if (!empty($f['label']) && ($f['type'] ?? '') !== 'info') {
                        $out[] = [$f['label'], (string)($f['help'] ?? ''), $t['label'], $sec['label'], self::url($tk, $sk)];
                    }
                }
            }
        }
        return $out;
    }

    public static function defaults(): array
    {
        if (self::$defaults !== null && self::$builtFor === count(Modules::settingsSections())) {
            return self::$defaults;
        }
        $d = [];
        foreach (self::tabs() as $tab) {
            foreach ($tab['sections'] as $section) {
                foreach ($section['fields'] ?? [] as $f) {
                    if (isset($f['key'])) {
                        $d[$f['key']] = $f['default'] ?? null;
                    }
                }
            }
        }
        return self::$defaults = $d + [
            'menus' => [],
            'redirects' => [],
            'seo_types' => [],
            'seo_taxonomies' => [],
            'active_modules' => [],
        ];
    }

    public static function default(string $key): mixed
    {
        return self::defaults()[$key] ?? null;
    }

    public static function section(string $tab, string $section): ?array
    {
        return self::tabs()[$tab]['sections'][$section] ?? null;
    }

    /** Resolve dynamic option sources for select fields. */
    public static function options(string|array $source): array
    {
        if (is_array($source)) {
            return $source;
        }
        return match ($source) {
            'pages' => [0 => 'Select…'] + array_column(
                DB::all("SELECT id, title FROM {{posts}} WHERE type = 'page' AND status = 'publish' ORDER BY title"),
                'title',
                'id'
            ),
            'timezones' => array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()),
            'roles' => array_map(static fn($r) => $r['label'], Roles::all()),
            'themes' => Theme::available(),
            'post_types' => array_map(static fn($t) => $t['plural'], ContentModel::types()),
            'ai_providers' => array_map(static fn($p) => $p['label'], Ai::PRESETS),
            default => [],
        };
    }

    /** Validate & save posted values for a section. Returns list of errors. */
    public static function save(string $tab, string $section, array $input): array
    {
        $def = self::section($tab, $section);
        if (!$def) {
            return ['Unknown settings section.'];
        }
        $errors = [];
        foreach ($def['fields'] ?? [] as $f) {
            if (!isset($f['key'])) {
                continue;
            }
            $key = $f['key'];
            $raw = $input[$key] ?? null;
            $value = match ($f['type']) {
                'toggle' => !empty($raw),
                'number' => isset($f['step']) ? (float)$raw : (int)$raw,
                'media' => $raw ? (int)$raw : null,
                'secret' => null,
                'email' => trim((string)$raw),
                'checkboxes' => array_values(array_intersect(array_map('strval', (array)$raw), array_map('strval', array_keys(self::options($f['options']))))),
                default => is_string($raw) ? str_replace("\r\n", "\n", $raw) : '',
            };
            if ($f['type'] === 'secret') {
                // Keep current secret unless a new one is entered or "clear" is ticked.
                if (!empty($input[$key . '__clear'])) {
                    Options::set($key, '');
                } elseif (is_string($raw) && $raw !== '') {
                    Options::set($key, Crypto::encrypt(trim($raw)));
                }
                continue;
            }
            if ($f['type'] === 'number') {
                if (isset($f['min']) && $value < $f['min']) {
                    $value = $f['min'];
                }
                if (isset($f['max']) && $value > $f['max']) {
                    $value = $f['max'];
                }
            }
            if ($f['type'] === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = $f['label'] . ' is not a valid email address.';
                continue;
            }
            if (is_string($value) && !in_array($f['type'], ['code', 'textarea'], true)) {
                $value = trim($value);
            }
            // IDs pasted inside the service's snippet, or in lower case: keep just the ID (e.g. GTM-XXXX from the GTM code).
            if (!empty($f['extract']) && is_string($value) && $value !== '' && !preg_match('#' . $f['pattern'] . '#', $value)
                && preg_match('#(?<![A-Z0-9-])' . $f['extract'] . '(?![A-Z0-9])#i', $value, $m)) {
                $value = strtoupper($m[0]);
            }
            if (!empty($f['pattern']) && is_string($value) && $value !== '' && !preg_match('#' . $f['pattern'] . '#', $value)) {
                $errors[] = $f['label'] . ' has an invalid format.';
                continue;
            }
            if ($f['type'] === 'select' && !in_array($f['options'], ['pages'], true)) {
                $opts = self::options($f['options']);
                if (!in_array((string)$value, array_map('strval', array_keys($opts)), true)) {
                    $value = $f['default'];
                }
            }
            if ($f['type'] === 'select' && $f['options'] === 'pages') {
                $value = (int)$value;
            }
            if ($key === 'site_title' && is_string($value) && ($prev = trim((string)Options::get('site_title', ''))) !== '' && $prev !== trim($value)) {
                $renamed = [$prev, $value];
            }
            Options::set($key, $value);
        }
        if (isset($renamed)) {
            SiteAddress::renameSite(...$renamed); // stored SEO titles, descriptions and schema follow the new name
        }
        if (array_key_exists('site_icon', $input)) {
            SiteIcon::write(); // a real /favicon.ico in the site folder (servers that never pass .ico requests on)
        }
        Hooks::action('settings_saved', $tab, $section);
        PageCache::clear();
        return $errors;
    }
}
