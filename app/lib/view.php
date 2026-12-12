<?php
/**
 * View rendering: page template → layout.
 */

/** Header logo height settings (Admin → Settings): key => [standard px, min, max]. */
const LOGO_HEIGHTS = [
    'logo_h_desktop' => [77, 40, 140],
    'logo_h_mobile' => [61, 32, 80],
];

/**
 * Inline style for the header logo: the saved heights as CSS variables used by the
 * .st-logo-* rules in assets/css/site.css ('' when both use the standard size).
 */
function logo_height_style(): string
{
    $css = '';
    foreach (['logo_h_desktop' => '--logo-d', 'logo_h_mobile' => '--logo-m'] as $k => $var) {
        [, $min, $max] = LOGO_HEIGHTS[$k];
        $v = (string)Settings::get($k, '');
        if (is_numeric($v)) {
            $css .= $var . ':' . max($min, min($max, (int)$v)) . 'px;';
        }
    }
    return rtrim($css, ';');
}

/** Menu link text size settings (Admin → Settings): key => [standard px, min, max]. */
const NAV_TEXT_SIZES = [
    'nav_text_desktop' => [14, 11, 22],
    'nav_text_mobile' => [16, 12, 22],
];

/**
 * Inline style for the header: the saved menu text sizes as CSS variables used by
 * the --nav-d / --nav-m rules in assets/css/site.css ('' when both use the standard size).
 */
function nav_text_style(): string
{
    $css = '';
    foreach (['nav_text_desktop' => '--nav-d', 'nav_text_mobile' => '--nav-m'] as $k => $var) {
        [, $min, $max] = NAV_TEXT_SIZES[$k];
        $v = (string)Settings::get($k, '');
        if (is_numeric($v)) {
            $css .= $var . ':' . max($min, min($max, (int)$v)) . 'px;';
        }
    }
    return rtrim($css, ';');
}

/** Menu address made comparable: "/about" → "/about/". Other sites, tel:, mailto: and #anchors stay as they are. */
function nav_path(string $href): string
{
    $href = trim($href);
    if ($href === '' || $href[0] === '#' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $href)) {
        return $href;
    }
    $path = '/' . trim((string)parse_url($href, PHP_URL_PATH), '/');
    return $path === '/' ? '/' : $path . '/';
}

/** True for a menu link to an added page that is not published (or was deleted). */
function nav_link_pending(string $href): bool
{
    if (!preg_match('~^/([a-z0-9-]+)/$~', nav_path($href), $m) || in_array($m[1], Content::RESERVED, true)) {
        return false;
    }
    return Content::row('page:' . $m[1]) !== null && !Content::pageExists($m[1], false);
}

/** Current request path relative to the base path, e.g. "/about/". */
function current_path(): string
{
    return $GLOBALS['ST_PATH'] ?? '/';
}

function is_active_path(string $href): bool
{
    $path = current_path();
    $href = '/' . trim(parse_url($href, PHP_URL_PATH) ?: '/', '/');
    $href = $href === '/' ? '/' : $href . '/';
    if ($href === '/') {
        return $path === '/';
    }
    return str_starts_with($path, $href);
}

/**
 * Render a page view inside the site layout.
 *  $meta: title (string), description, image, doc (content doc for page settings), status (HTTP code)
 */
function render_page(string $view, array $vars = [], array $meta = []): void
{
    $site = Content::doc('site');
    extract($vars, EXTR_SKIP);
    ob_start();
    require ST_APP . '/views/pages/' . $view . '.php';
    $content = (string)ob_get_clean();

    if (!empty($meta['status'])) {
        http_response_code((int)$meta['status']);
    }
    if (is_admin()) {
        header('Cache-Control: no-store, private');
    }
    require ST_APP . '/views/layout.php';
}

/** JSON handed to the live editor (assets/js/editor.js). */
function cms_editor_payload(array $meta): string
{
    $docs = [];
    foreach (Content::usedDocs() as $name) {
        $docs[$name] = Content::data($name, true);
    }
    $pages = [['/', 'Home'], ['/about/', 'About'], ['/services/', 'Services']];
    foreach (services_list(true) as $s) {
        $pages[] = ['/services/' . $s->str('slug') . '/', '— ' . ($s->str('menu_title') ?: $s->str('title'))];
    }
    $pages[] = ['/technologies/', 'Technologies'];
    $pages[] = ['/capabilities/', 'Capabilities'];
    $pages[] = ['/gallery/', 'Gallery'];
    $pages[] = ['/contact/', 'Contact'];
    foreach (Content::customPages(true) as $slug => $title) {
        $pages[] = ['/' . $slug . '/', $title];
    }
    $payload = [
        'api' => url('/admin/api.php'),
        'admin' => url('/admin/'),
        'base' => base_path(),
        'csrf' => csrf_token(),
        'page' => [
            'doc' => $meta['doc'] ?? null,
            'seo' => $meta['seo'] ?? 'seo',
            'path' => current_path(),
        ],
        'docs' => $docs,
        'pending' => count(Content::pending()),
        'popups' => array_values(array_filter(array_map(function (Doc $p) {
            return ['id' => slugify($p->str('id')), 'title' => $p->str('title')];
        }, Content::doc('site')->each('popups')), function ($p) {
            return $p['id'] !== '';
        })),
        'blockTypes' => Content::blockTypes(),
        'icons' => array_combine(glyph_names(), array_map(function ($n) {
            return glyph($n, '', 1.6);
        }, glyph_names())),
        'pages' => $pages,
        'user' => (current_user()['name'] ?? '') ?: (current_user()['username'] ?? ''),
        'uploadMax' => ini_get('upload_max_filesize'),
    ];
    return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

/** Build the <title> from a page title + site suffix. */
function page_title(string $title): string
{
    $site = Content::doc('site');
    $full = $site->str('seo.title');
    if ($title === '' || $title === $full) {
        return $full;
    }
    if (str_contains($title, '|')) {
        return $title;
    }
    return $title . $site->str('seo.title_suffix');
}
