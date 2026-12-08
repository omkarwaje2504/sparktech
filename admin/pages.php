<?php
require __DIR__ . '/_init.php';
$user = require_login();

/**
 * Rows of the "Pages & top menu" table, in menu order: the links in the top menu
 * (nav.before → Services dropdown → nav.after), then every page that is not in it.
 * key => [kind (page|services|link), name, href, label, in_menu, doc]
 */
function menu_rows(array $nav): array
{
    $pages = [
        'home' => ['Home', '/', 'home'], 'about' => ['About', '/about/', 'about'],
        'technologies' => ['Technologies', '/technologies/', 'technologies'],
        'capabilities' => ['Capabilities', '/capabilities/', 'capabilities'],
        'gallery' => ['Gallery', '/gallery/', 'gallery'], 'contact' => ['Contact', '/contact/', 'contact'],
    ];
    foreach (array_keys(Content::customPages(true)) as $slug) {
        // Full heading: "Terms of" + highlighted "Service".
        $hero = Content::data('page:' . $slug, true)['hero'] ?? [];
        $title = trim((string)($hero['title'] ?? '') . ' ' . (string)($hero['highlight'] ?? '')) ?: $slug;
        $pages['page-' . $slug] = [$title, '/' . $slug . '/', 'page:' . $slug];
    }
    $byPath = [];
    foreach ($pages as $key => $p) {
        $byPath[$p[1]] = $key;
    }
    $rows = [];
    $add = function (array $items, string $side) use (&$rows, $pages, $byPath) {
        foreach (array_values($items) as $i => $item) {
            $href = (string)($item['href'] ?? '');
            $label = (string)($item['label'] ?? '');
            $key = $byPath[nav_path($href)] ?? null;
            if ($key !== null && !isset($rows[$key])) {
                $rows[$key] = ['page', $pages[$key][0], $pages[$key][1], $label, true, $pages[$key][2]];
            } else {
                $rows['link-' . $side . $i] = ['link', $label, $href, $label, true, null];
            }
        }
    };
    $add(is_array($nav['before'] ?? null) ? $nav['before'] : [], 'b');
    $rows['services'] = ['services', 'Services', '/services/', (string)($nav['services_label'] ?? 'All Services'),
        !empty($nav['show_services']), 'services'];
    $add(is_array($nav['after'] ?? null) ? $nav['after'] : [], 'a');
    foreach ($pages as $key => $p) {
        if (!isset($rows[$key])) {
            $rows[$key] = ['page', $p[0], $p[1], $p[0], false, $p[2]];
        }
    }
    return $rows;
}

/** Remove every top-menu link to $path (used when a page is deleted). */
function menu_without(array $nav, string $path): array
{
    $keep = function ($items) use ($path) {
        return array_values(array_filter(is_array($items) ? $items : [], function ($it) use ($path) {
            return nav_path((string)($it['href'] ?? '')) !== $path;
        }));
    };
    return ['nav.before' => $keep($nav['before'] ?? []), 'nav.after' => $keep($nav['after'] ?? [])];
}

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_menu') {
        $nav = Content::data('site', true)['nav'] ?? [];
        $rows = menu_rows($nav);
        $show = is_array($_POST['show'] ?? null) ? $_POST['show'] : [];
        $labels = is_array($_POST['label'] ?? null) ? $_POST['label'] : [];
        $before = $after = [];
        $pastServices = false;
        $servicesOn = !empty($nav['show_services']);
        $servicesLabel = (string)($nav['services_label'] ?? 'All Services');
        $seen = [];
        foreach ((array)($_POST['order'] ?? []) as $key) {
            $key = (string)$key;
            if (!isset($rows[$key]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$kind, $name, $href] = $rows[$key];
            $label = trim(clean_text((string)($labels[$key] ?? ''), 60)) ?: $name;
            if ($kind === 'services') {
                $pastServices = true;
                $servicesOn = !empty($show[$key]);
                $servicesLabel = $label;
                continue;
            }
            if (empty($show[$key])) {
                continue;
            }
            $link = ['label' => $label, 'href' => $href];
            if ($pastServices) {
                $after[] = $link;
            } else {
                $before[] = $link;
            }
        }
        if (!$seen) {
            flash('Nothing to save.', 'error');
        } else {
            Content::applyLive('site', ['nav.before' => $before, 'nav.after' => $after,
                'nav.show_services' => $servicesOn, 'nav.services_label' => $servicesLabel], (int)$user['id'], 'Menu changed in Pages');
            flash('Menu saved — the website shows the new order now. (The previous menu is kept in History.)');
        }
    } elseif ($action === 'create_page') {
        $title = trim(clean_text($_POST['title'] ?? '', 120));
        $slug = slugify((string)($_POST['slug'] ?? '') ?: $title);
        if ($title === '' || $slug === '') {
            flash('Enter a page title.', 'error');
        } elseif (in_array($slug, Content::RESERVED, true) || Content::pageExists($slug, true)) {
            flash('The address /' . $slug . '/ is already used. Choose another one.', 'error');
        } else {
            $data = Content::blankPage($title);
            Content::saveDraft('page:' . $slug, $data, (int)$user['id']);
            if (!empty($_POST['add_to_menu'])) {
                // Hidden from visitors until the page is published (see nav_link_pending()).
                $after = Content::data('site', true)['nav']['after'] ?? [];
                $after = is_array($after) ? array_values($after) : [];
                $after[] = ['label' => $title, 'href' => '/' . $slug . '/'];
                Content::applyLive('site', ['nav.after' => $after], (int)$user['id'], 'Added “' . $title . '” to the menu');
            }
            flash('Page created as a draft' . (!empty($_POST['add_to_menu']) ? ' and added to the end of the menu (it appears there once published)' : '')
                . '. Add your content, then press Publish to make it live.');
            redirect('/admin/edit.php?on=1&_csrf=' . csrf_token() . '&return=' . rawurlencode('/' . $slug . '/'));
        }
    } elseif ($action === 'delete_page') {
        $slug = (string)($_POST['slug'] ?? '');
        if (Content::pageExists($slug, true)) {
            $name = 'page:' . $slug;
            $row = DB::row('SELECT * FROM {content_docs} WHERE doc = ?', [$name]);
            if ($row && $row['published'] !== null) {
                DB::insert('revisions', ['doc' => $name, 'data' => $row['published'], 'note' => 'Before delete', 'user_id' => (int)$user['id'], 'created_at' => now()]);
            }
            $tomb = json_encode(['_deleted' => true]);
            if ($row) {
                DB::update('content_docs', ['draft' => $tomb, 'published' => $tomb, 'updated_at' => now(), 'updated_by' => (int)$user['id']], 'doc = ?', [$name]);
            } else {
                DB::insert('content_docs', ['doc' => $name, 'draft' => $tomb, 'published' => $tomb, 'updated_at' => now(), 'updated_by' => (int)$user['id']]);
            }
            $nav = Content::data('site', true)['nav'] ?? [];
            $clean = menu_without($nav, '/' . $slug . '/');
            if ($clean['nav.before'] !== array_values($nav['before'] ?? []) || $clean['nav.after'] !== array_values($nav['after'] ?? [])) {
                Content::applyLive('site', $clean, (int)$user['id'], 'Removed /' . $slug . '/ from the menu');
            }
            flash('Page deleted. (It can be restored from History.)');
        }
    } elseif ($action === 'add_service') {
        $title = trim(clean_text($_POST['title'] ?? '', 120));
        $slug = slugify((string)($_POST['slug'] ?? '') ?: $title);
        $data = Content::draftForEdit('services');
        $exists = false;
        foreach ($data['items'] as $it) {
            if (($it['slug'] ?? '') === $slug) $exists = true;
        }
        if ($title === '' || $slug === '') {
            flash('Enter a service name.', 'error');
        } elseif ($exists) {
            flash('A service with the address /services/' . $slug . '/ already exists.', 'error');
        } else {
            $template = $data['items'][0] ?? [];
            $data['items'][] = array_merge($template, [
                'slug' => $slug, 'visible' => true, 'show_card' => true, 'in_menu' => true,
                'menu_title' => $title, 'form_name' => 'Other', 'card_title' => $title,
                'card_desc' => 'Short description shown on the service card.',
                'title' => $title, 'subtitle' => 'Subtitle', 'description' => 'Describe this service here.',
                'process' => [], 'features' => ['First feature'], 'applications' => ['First application'],
                'sections' => [['heading' => 'Overview', 'paragraphs' => ['Write about this service here.']]],
                'seo' => ['title' => '', 'description' => ''],
            ]);
            Content::saveDraft('services', $data, (int)$user['id']);
            flash('Service added as a draft. Edit its text and images, then press Publish.');
            redirect('/admin/edit.php?on=1&_csrf=' . csrf_token() . '&return=' . rawurlencode('/services/' . $slug . '/'));
        }
    }
    redirect('/admin/pages.php');
}

$pending = Content::pending();
$status = function (string $doc) use ($pending) {
    return in_array($doc, $pending, true) ? '<span class="adm-pill adm-pill-amber">Draft changes</span>' : '<span class="adm-pill adm-pill-green">Live</span>';
};
$rows = menu_rows(Content::data('site', true)['nav'] ?? []);
$customLive = function (string $doc) {
    return !str_starts_with($doc, 'page:') || Content::pageExists(substr($doc, 5), false);
};

admin_header('Pages', 'pages');
?>
<div class="adm-card">
  <div class="adm-card-row">
    <div>
      <h3>Pages &amp; top menu</h3>
      <p class="adm-muted adm-small">Drag <b>⠿</b> to change the order of the website's top menu (or focus it and use the ↑ ↓ keys). Untick a page to leave it out of the menu — the page itself stays online.</p>
    </div>
    <a class="adm-btn adm-btn-primary" href="#add-page">+ Add page</a>
  </div>

  <div class="adm-menu-preview" aria-hidden="true"><span class="adm-muted adm-small">Menu preview</span><div data-menu-preview></div></div>

  <form method="post" data-menu-form>
    <?= csrf_field() ?><input type="hidden" name="action" value="save_menu">
    <div class="adm-table-wrap">
    <table class="adm-table adm-menu-table">
      <thead><tr><th class="adm-drag-col"><span class="adm-sr">Move</span></th><th>Page</th><th>Menu label</th><th>In menu</th><th>Status</th><th></th></tr></thead>
      <tbody data-sortable>
        <?php $pos = 0; foreach ($rows as $key => [$kind, $name, $href, $label, $inMenu, $doc]): $pos++;
            $isCustom = $doc !== null && str_starts_with($doc, 'page:');
            $live = $doc === null || $customLive($doc); ?>
        <tr data-item class="<?= $inMenu ? '' : 'is-off' ?>">
          <td class="adm-drag-col">
            <button type="button" class="adm-drag" data-drag-handle aria-label="Move <?= e($name) ?> (use the arrow keys)" title="Drag to move">⠿</button>
            <input type="hidden" name="order[]" value="<?= e($key) ?>">
          </td>
          <td>
            <b><?= e($name) ?></b><?= $kind === 'services' ? ' <small class="adm-muted">(drop-down with every service)</small>' : '' ?><br>
            <code class="adm-small"><?= e($href) ?></code><?= $kind === 'link' ? ' <small class="adm-muted">other link</small>' : '' ?>
          </td>
          <td><input class="adm-menu-label" name="label[<?= e($key) ?>]" value="<?= e($label) ?>" maxlength="60" aria-label="Menu label for <?= e($name) ?>" data-menu-label></td>
          <td><label class="adm-switch"><input type="checkbox" name="show[<?= e($key) ?>]" value="1"<?= $inMenu ? ' checked' : '' ?> data-menu-show><span>Show</span></label></td>
          <td>
            <?php if ($doc === null): ?><span class="adm-muted">—</span>
            <?php elseif (!$live): ?><span class="adm-pill adm-pill-amber">Not published yet</span><?= $inMenu ? '<br><small class="adm-muted">appears in the menu once published</small>' : '' ?>
            <?php else: ?><?= $status($doc) ?><?php endif; ?>
          </td>
          <td class="adm-right adm-nowrap">
            <?php if ($kind !== 'link'): ?>
            <a class="adm-btn adm-btn-sm" href="<?= e(live_edit_url($href)) ?>">✎ Edit live</a>
            <?php if ($live): ?><a class="adm-btn adm-btn-sm adm-btn-ghost" href="<?= e(url($href)) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
            <?php endif; ?>
            <?php if ($isCustom): ?>
            <button class="adm-btn adm-btn-sm adm-btn-danger" form="delete-<?= e($key) ?>" data-confirm="Delete the page “<?= e($name) ?>”? It is also removed from the menu.">Delete</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tbody>
        <tr>
          <td></td>
          <td colspan="3"><b>Header, footer &amp; contact details</b><br><small class="adm-muted">Shared by every page</small></td>
          <td><?= $status('site') ?></td>
          <td class="adm-right"><a class="adm-btn adm-btn-sm" href="<?= e(live_edit_url('/')) ?>">✎ Edit live</a></td>
        </tr>
      </tbody>
    </table>
    </div>
    <div class="adm-actions adm-menu-actions">
      <button class="adm-btn adm-btn-primary" type="submit">Save menu</button>
      <span class="adm-small adm-menu-dirty" data-menu-dirty hidden>Unsaved changes</span>
      <span class="adm-sr" aria-live="polite" data-sort-status></span>
    </div>
  </form>
  <?php foreach ($rows as $key => $r): if ($r[5] === null || !str_starts_with($r[5], 'page:')) continue; ?>
  <form method="post" id="delete-<?= e($key) ?>" hidden><?= csrf_field() ?><input type="hidden" name="action" value="delete_page"><input type="hidden" name="slug" value="<?= e(substr($r[5], 5)) ?>"></form>
  <?php endforeach; ?>

  <form method="post" class="adm-form adm-inline-form" id="add-page">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_page">
    <label>New page title <input name="title" required placeholder="e.g. Careers"></label>
    <label>Address <span class="adm-prefix">/<input name="slug" placeholder="careers"></span></label>
    <label class="adm-check"><input type="checkbox" name="add_to_menu" value="1" checked> Add to the top menu</label>
    <button class="adm-btn adm-btn-primary" type="submit">Add page</button>
  </form>
  <p class="adm-muted adm-small">A new page starts as a draft: write it, press <b>Publish</b>, and it appears at the end of the menu — then drag it where you want it.</p>
</div>

<div class="adm-card">
  <div class="adm-card-row">
    <h3>Service pages</h3>
  </div>
  <table class="adm-table">
    <thead><tr><th>Service</th><th>Address</th><th>Shown</th><th></th></tr></thead>
    <?php foreach (services_list(true) as $s): $path = '/services/' . $s->str('slug') . '/'; ?>
    <tr>
      <td><b><?= $s->e('title') ?></b></td>
      <td><code><?= e($path) ?></code></td>
      <td>
        <?= $s->bool('visible', true) ? '<span class="adm-pill adm-pill-green">Published</span>' : '<span class="adm-pill">Hidden</span>' ?>
        <?= $s->bool('show_card', true) ? '<span class="adm-pill">Card</span>' : '' ?>
        <?= $s->bool('in_menu', true) ? '<span class="adm-pill">Menu</span>' : '' ?>
      </td>
      <td class="adm-right"><a class="adm-btn adm-btn-sm" href="<?= e(live_edit_url($path)) ?>">✎ Edit live</a> <a class="adm-btn adm-btn-sm adm-btn-ghost" href="<?= e(url($path)) ?>" target="_blank">View</a></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <p class="adm-muted adm-small">Re-order, duplicate or delete services on the live <a href="<?= e(live_edit_url('/services/')) ?>">Services page</a> (hover a card → use the arrows / copy / trash buttons). Hide a service with “Service settings” on its page.</p>
  <form method="post" class="adm-form adm-inline-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_service">
    <label>New service name <input name="title" required placeholder="e.g. Biodiesel Plant"></label>
    <label>Address <span class="adm-prefix">/services/<input name="slug" placeholder="biodiesel-plant"></span></label>
    <button class="adm-btn adm-btn-primary" type="submit">Add service</button>
  </form>
</div>
<?php admin_footer();
