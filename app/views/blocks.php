<?php
/**
 * Sections ("blocks") an admin adds with "+ Add a section". Every page has a
 * blocks slot; custom pages are built from blocks entirely.
 * Templates for new sections: app/defaults/blocks.php
 */

const ST_BLOCK_BG = [
    'white' => ['bg-white', 'light'],
    'gray' => ['bg-gray-50', 'light'],
    'dark' => ['bg-gray-950 text-white', 'dark'],
    'brand' => ['bg-linear-to-r from-[#6EC0EF]/20 to-[#B0D10E]/20', 'light'],
];

function block_bg_options(): array
{
    return [['white', 'White'], ['gray', 'Light grey'], ['dark', 'Dark'], ['brand', 'Blue → green tint']];
}

/** What a media-gallery item shows: kind image | video | youtube, with resolved URLs. */
function gallery_media(Doc $it): array
{
    $img = $it->image('image');
    $src = trim((string)$img['src']);
    $yt = youtube_id($it->str('youtube'));
    if ($yt !== '') {
        // A photo on a YouTube item is its cover; otherwise YouTube's own thumbnail.
        $cover = $src !== '' && !is_video_src($src) ? url($src) : 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg';
        return ['kind' => 'youtube', 'yt' => $yt, 'src' => '', 'thumb' => $cover, 'alt' => (string)$img['alt']];
    }
    if ($src !== '' && is_video_src($src)) {
        return ['kind' => 'video', 'yt' => '', 'src' => url($src), 'thumb' => '', 'alt' => (string)$img['alt']];
    }
    return ['kind' => 'image', 'yt' => '', 'src' => $src === '' ? '' : url($src), 'thumb' => $src === '' ? '' : url($src), 'alt' => (string)$img['alt']];
}

/**
 * The media of one gallery item. $open: a click opens the large viewer (initMediaGalleries
 * in assets/js/site.js). Otherwise photos are plain, videos have their own controls and a
 * YouTube cover turns into the player in place.
 */
function gallery_media_html(array $m, string $title, bool $open): string
{
    if ($m['kind'] === 'image' && $m['src'] === '') {
        return '<span class="st-media-empty">No photo or video yet — click ✎ to choose one</span>';
    }
    $play = '<span class="st-media-play' . ($m['kind'] === 'youtube' ? ' is-yt' : '') . '" aria-hidden="true"><span>'
        . '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.14v13.72a1 1 0 001.52.85l10.9-6.86a1 1 0 000-1.7L9.52 4.29A1 1 0 008 5.14z"/></svg></span></span>';
    $thumb = $m['kind'] === 'video'
        ? '<video src="' . e($m['src']) . '#t=0.1" muted playsinline preload="metadata" aria-hidden="true"></video>'
        : '<img src="' . e($m['thumb']) . '" alt="' . e($m['alt'] !== '' ? $m['alt'] : $title) . '" loading="lazy" decoding="async">';
    $name = $m['kind'] === 'image' ? 'View larger photo' : 'Play video';
    $label = $title !== '' ? $name . ': ' . $title : $name;
    if ($open) {
        return '<button type="button" class="st-media-open" data-media-open data-kind="' . $m['kind'] . '" data-src="' . e($m['src']) . '"'
            . ' data-yt="' . e($m['yt']) . '" data-title="' . e($title) . '" aria-label="' . e($label) . '">'
            . $thumb . ($m['kind'] !== 'image' ? $play : '') . '</button>';
    }
    if ($m['kind'] === 'video') {
        return '<video src="' . e($m['src']) . '#t=0.1" controls playsinline preload="metadata"' . ($title !== '' ? ' aria-label="' . e($title) . '"' : '') . '></video>';
    }
    if ($m['kind'] === 'youtube') {
        return '<button type="button" class="st-media-open is-inline" data-media-inline data-yt="' . e($m['yt']) . '" data-title="' . e($title) . '" aria-label="' . e($label) . '">'
            . $thumb . $play . '</button>';
    }
    return $thumb;
}

function block_cols_class(string $cols): string
{
    switch ($cols) {
        case '2':
            return 'grid-cols-1 sm:grid-cols-2';
        case '4':
            return 'grid-cols-2 md:grid-cols-3 lg:grid-cols-4';
        default:
            return 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3';
    }
}

/** All sections in $path (+ the "Add a section" bar in edit mode). */
function render_blocks(Doc $d, string $path = 'blocks'): string
{
    $html = '';
    foreach ($d->each($path) as $i => $b) {
        if (!edit_mode() && !$b->bool('visible', true)) {
            continue;
        }
        $html .= render_block($d, $path, $i, $b);
    }
    $out = '<div' . $d->lst($path, 'section') . '>' . $html . '</div>';
    if (edit_mode()) {
        $out .= '<div class="cms-add-block"><button type="button" data-cms-add-block="'
            . e($d->name . '|' . $d->p($path)) . '">+ Add a section here</button></div>';
    }
    return $out;
}

function render_block(Doc $d, string $path, int $i, Doc $b): string
{
    $type = $b->str('type', 'text');
    [$bgClass, $tone] = ST_BLOCK_BG[$b->str('bg', 'white')] ?? ST_BLOCK_BG['white'];
    $uid = preg_replace('/[^a-z0-9]/i', '', $b->str('uid')) ?: 'b' . $i;
    $anchor = slugify($b->str('anchor'));

    $common = [
        'visible' => ['bool', 'Show this section'],
        'anchor' => ['text', 'Anchor name (link to it with #name)'],
    ];
    $settings = $common + ['bg' => ['select', 'Background', block_bg_options(), 'white']];
    $labels = ['text' => 'Text section', 'image_text' => 'Image + text section', 'gallery' => 'Media gallery section',
        'cards' => 'Cards section', 'cta' => 'Call-to-action section', 'html' => 'Custom HTML section'];
    switch ($type) {
        case 'text':
            $settings['align'] = ['select', 'Alignment', [['center', 'Centered'], ['left', 'Left']], 'center'];
            break;
        case 'image_text':
            $settings['image'] = ['image', 'Image'];
            $settings['image_side'] = ['select', 'Image position', [['left', 'Image on the left'], ['right', 'Image on the right']], 'left'];
            break;
        case 'gallery':
            $settings['columns'] = ['select', 'Columns', [['2', '2 per row'], ['3', '3 per row'], ['4', '4 per row']], '3'];
            $settings['shape'] = ['select', 'Item shape', [['landscape', 'Landscape (4:3)'], ['wide', 'Wide (16:9) — best for videos'],
                ['square', 'Square'], ['portrait', 'Portrait (3:4)']], 'landscape'];
            $settings['click'] = ['select', 'When a visitor clicks an item', [['open', 'Open it large (photos full screen, videos in a player)'],
                ['none', 'Don\'t open — videos and YouTube play right in the grid']], 'open'];
            break;
        case 'cards':
            $settings['columns'] = ['select', 'Columns', [['2', '2 per row'], ['3', '3 per row'], ['4', '4 per row']], '3'];
            break;
        case 'html':
            $settings = ['html' => ['html', 'HTML'], 'css' => ['css', 'CSS (only affects this section)']]
                + $settings + ['contained' => ['bool', 'Keep inside the page width (with padding)']];
            break;
        case 'cta':
            $settings = $common;
            break;
    }
    $attrs = $d->item($i, "$path.$i.visible") . $b->edit($settings, $labels[$type] ?? 'Section')
        . ' data-blk="' . e($uid) . '"' . ($anchor !== '' ? ' id="' . e($anchor) . '"' : '');

    ob_start();
    switch ($type) {
        case 'image_text':
            $right = $b->str('image_side') === 'right'; ?>
<section class="relative overflow-hidden py-10 <?= $bgClass ?>"<?= $attrs ?>>
  <div class="container mx-auto px-4 sm:px-6 lg:px-8">
    <div class="grid items-center gap-8 lg:grid-cols-2 lg:gap-12">
      <div data-reveal="<?= $right ? 'right' : 'left' ?>" class="<?= $right ? 'lg:order-2' : '' ?>">
        <div class="relative overflow-hidden rounded-[2rem] border border-gray-100 shadow-[0_30px_80px_rgba(15,23,42,0.12)]">
          <?= $b->img('image', 'h-72 w-full object-cover md:h-[24rem]', $b->str('title')) ?>
        </div>
      </div>
      <div data-reveal="<?= $right ? 'left' : 'right' ?>">
        <?= section_heading($b, $tone, 'left') ?>
        <div class="st-prose <?= $tone === 'dark' ? 'st-prose-dark text-gray-300' : 'text-gray-600' ?> mt-5 text-base leading-relaxed"><?= $b->rich('body', 'Text', 'div') ?></div>
        <?php if ($b->has('button.label') || edit_mode()): ?>
        <div class="mt-8"><?= cta_button($b, 'button', 'primary') ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php
            break;

        case 'gallery':
            $cols = block_cols_class($b->str('columns', '3'));
            $open = $b->str('click', 'open') !== 'none';
            $shape = 'st-ar-' . (in_array($b->str('shape'), ['wide', 'square', 'portrait'], true) ? $b->str('shape') : 'landscape');
            $editing = edit_mode(); ?>
<section class="relative overflow-hidden py-10 <?= $bgClass ?>"<?= $attrs ?>>
  <div class="container mx-auto px-4 sm:px-6 lg:px-8">
    <div data-reveal class="mb-10"><?= section_heading($b, $tone) ?></div>
    <?php if ($b->count('items') > 0 || $editing): ?>
    <div class="grid <?= $cols ?> st-media-grid<?= $tone === 'dark' ? ' st-media-dark' : '' ?>" data-reveal-group data-media-gallery<?= $b->lst('items', 'item') ?>>
      <?php foreach ($b->each('items') as $j => $it):
          $m = gallery_media($it);
          if ($m['kind'] === 'image' && $m['src'] === '' && !$editing) continue;
          $title = $it->str('caption'); ?>
      <figure data-reveal class="st-media-item"<?= $b->item($j) ?>>
        <div class="st-media-frame <?= $shape ?>"<?= $it->edit([
            'image' => ['image', 'Photo or video file (MP4 / WebM) — for a YouTube item: optional cover picture'],
            'youtube' => ['text', 'YouTube link (plays this video instead of a file)'],
            'caption' => ['text', 'Title (shown below)'],
        ], 'Gallery item') ?>><?= gallery_media_html($m, $title, $open) ?></div>
        <?php if (show_field($it, 'caption')): ?>
        <figcaption class="st-media-caption"><?= $it->t('caption', 'Title (shown below)') ?></figcaption>
        <?php endif; ?>
      </figure>
      <?php endforeach; ?>
      <?php if ($editing): ?>
      <div class="st-media-item">
        <button type="button" class="cms-add-tile <?= $shape ?>" data-cms-add-media="<?= e($b->name . '|' . $b->p('items')) ?>">
          <span class="cms-add-plus" aria-hidden="true">+</span><b>Add new item</b><small>Image · Video · YouTube link</small>
        </button>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php
            break;

        case 'cards':
            $cols = block_cols_class($b->str('columns', '3')); ?>
<section class="relative overflow-hidden py-10 <?= $bgClass ?>"<?= $attrs ?>>
  <div class="container mx-auto px-4 sm:px-6 lg:px-8">
    <div data-reveal class="mb-10"><?= section_heading($b, $tone) ?></div>
    <div class="grid gap-4 <?= $cols ?>" data-reveal-group<?= $b->lst('items', 'card', 'image') ?>>
      <?php foreach ($b->each('items') as $j => $it): ?>
      <div data-reveal class="group overflow-hidden rounded-3xl border border-gray-200 bg-white text-left shadow-md transition-all duration-500 hover:-translate-y-1 hover:shadow-xl"<?= $b->item($j) ?>>
        <div class="relative h-48 overflow-hidden">
          <?= $it->img('image', 'absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-110', $it->str('title')) ?>
        </div>
        <div class="p-6">
          <h3 class="text-xl font-bold text-gray-900"><?= $it->t('title', 'Card title') ?></h3>
          <p class="mt-2 text-gray-600"><?= $it->ta('text', 'Card text') ?></p>
          <?php if ($it->has('href') || edit_mode()): ?>
          <a href="<?= $it->url('href') ?>"<?= $b->edit(["items.$j.href" => ['url', 'Card link (leave empty for no link)'], 'link_label' => ['text', 'Link text (all cards)']], 'Card link') ?>
             class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-sky-600 transition hover:text-sky-500"><?= $b->v('link_label') ?><?= arrow_icon('h-4 w-4') ?></a>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php
            break;

        case 'cta':
            echo cta_band($b, '', false, $attrs);
            break;

        case 'html':
            $contained = $b->bool('contained', true); ?>
<section class="relative <?= $bgClass ?> <?= $contained ? 'py-10' : '' ?>"<?= $attrs ?>>
  <?= $b->css('css', '[data-blk="' . $uid . '"]') ?>
  <?php if ($contained): ?><div class="container mx-auto px-4 sm:px-6 lg:px-8"><?php endif; ?>
  <?= $b->html('html') ?>
  <?php if ($contained): ?></div><?php endif; ?>
</section>
<?php
            break;

        default: // text
            $align = $b->str('align', 'center') === 'left' ? 'left' : 'center'; ?>
<section class="relative overflow-hidden py-10 <?= $bgClass ?>"<?= $attrs ?>>
  <div class="container mx-auto px-4 sm:px-6 lg:px-8">
    <div data-reveal>
      <?= section_heading($b, $tone, $align) ?>
      <div class="st-prose <?= $align === 'center' ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl' ?> <?= $tone === 'dark' ? 'st-prose-dark text-gray-300' : 'text-gray-700' ?> mt-6 text-base leading-relaxed"><?= $b->rich('body', 'Text', 'div') ?></div>
    </div>
  </div>
</section>
<?php
    }
    return (string)ob_get_clean();
}

/** Site-wide popups (Admin → Popups). Links to "#popup-{id}" open them. */
function render_popups(Doc $site): string
{
    $html = '';
    foreach ($site->each('popups') as $i => $p) {
        $id = slugify($p->str('id'));
        if ($id === '') {
            continue;
        }
        $width = in_array($p->str('width'), ['sm', 'md', 'lg', 'xl'], true) ? $p->str('width') : 'md';
        $html .= '<div class="st-popup" id="popup-' . e($id) . '" data-popup="' . e($id) . '" hidden role="dialog" aria-modal="true" aria-label="' . $p->e('title') . '">'
            . '<div class="st-popup-backdrop" data-popup-close></div>'
            . '<div class="st-popup-panel st-popup-' . $width . '"' . $p->edit([
                'title' => ['text', 'Popup name'],
                'html' => ['html', 'HTML'],
                'css' => ['css', 'CSS (only affects this popup)'],
                'width' => ['select', 'Width', [['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large'], ['xl', 'Extra large']], 'md'],
            ], 'Popup: ' . $p->str('title')) . '>'
            . '<button type="button" class="st-popup-x" data-popup-close aria-label="Close">&times;</button>'
            . $p->css('css', '#popup-' . $id . ' .st-popup-body')
            . '<div class="st-popup-body">' . $p->html('html') . '</div>'
            . '</div></div>';
    }
    return $html;
}
