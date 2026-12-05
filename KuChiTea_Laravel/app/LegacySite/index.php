<?php
require_once __DIR__ . '/includes/bootstrap.php';

portal_start('guest');

// Customer came from a café QR code: which branch did they scan?
$scanned = qr_landing();

$title = 'Taiwanese milk tea';

// Fetch active hero slides.
$slides = q(
    'SELECT * FROM slides WHERE active = 1 ORDER BY sort, id'
)->fetchAll();

/* The sticker-card promo is displayed in the Loyalty section. */
$slides = array_values(
    array_filter($slides, fn($sl) => $sl['visual'] !== 'card')
);

// Fetch featured products based on completed orders.
$featured = q("
    SELECT
        p.*,
        c.name AS cat,
        COALESCE(s.qty, 0) AS sold
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN (
        SELECT
            oi.product_id,
            SUM(oi.qty) AS qty
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE o.status = 'completed'
        GROUP BY oi.product_id
    ) s ON s.product_id = p.id
    WHERE
        p.active = 1
        AND p.featured = 1
        AND p.name <> 'Krispy Chicken' -- replaced by Sweet Glaze in Best sellers
        AND p.branch_id IS NULL
    ORDER BY sold DESC, p.id
    LIMIT 4
")->fetchAll();

/*
 * Extra best-seller cards, chosen by the team (shown after the featured items).
 * To change them, just edit the names in this list.
 */
$extraNames = [
    'Sweet Glaze',
    'Caramel Macchiato',
    'Caramel Cloud Macchiato',
    'Nacho Fries',
];

$extra = [];

$in   = implode(',', array_fill(0, count($extraNames), '?'));
$rows = q(
    "SELECT p.*, c.name AS cat
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.active = 1
       AND p.branch_id IS NULL
       AND p.name IN ($in)",
    $extraNames
)->fetchAll();

// Keep the same order as the list above, and skip anything already featured.
$featuredIds = array_map(fn($x) => (int) $x['id'], $featured);

foreach ($extraNames as $nm) {
    foreach ($rows as $r) {
        if ($r['name'] === $nm && !in_array((int) $r['id'], $featuredIds, true)) {
            $extra[] = $r;
            break;
        }
    }
}

// Cards shown in the Best sellers section.
$cards = array_merge($featured, $extra);

/*
 * Best-seller popup: when a best-seller card is clicked, the other menu items
 * from the same category (with their pictures) are shown. View only: ordering
 * still requires scanning the café's QR code.
 */
$priceLabel = function (array $p): string {
    if (!empty($p['sizes'])) {
        $parts = [];
        foreach (explode(',', $p['sizes']) as $sz) {
            $sz = trim($sz);
            if (strpos($sz, '=') !== false) {
                [$k, $v] = explode('=', $sz, 2);
                $parts[] = trim($k) . ' ' . money(trim($v));
            } else {
                $parts[] = $sz;
            }
        }
        return implode(' · ', $parts);
    }
    return money($p['price']);
};

$catIds = array_values(array_unique(array_filter(
    array_map(fn($x) => (int) $x['category_id'], $cards)
)));

$moreByCat = [];

if ($catIds) {
    $in   = implode(',', array_fill(0, count($catIds), '?'));
    $rows = q(
        "SELECT p.* FROM products p
         WHERE p.active = 1 AND p.branch_id IS NULL AND p.category_id IN ($in)
         ORDER BY p.name",
        $catIds
    )->fetchAll();

    foreach ($rows as $r) {
        $img = product_photo($r['name']);

        if (!$img && !empty($r['image'])) {
            $img = legacy_asset('assets/img/bestseller/' . $r['image']);
        }

        $moreByCat[(int) $r['category_id']][] = [
            'id'    => (int) $r['id'],
            'name'  => $r['name'],
            'desc'  => $r['description'],
            'price' => $priceLabel($r),
            'img'   => $img,
            'tone'  => $r['tone'],
        ];
    }
}

/*
 * Banner file lookup.
 * Supports JPG, JPEG, PNG, and WEBP.
 * Adds a cache-buster when the image is replaced.
 */
function banner_src(string $base): string
{
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $x) {
        $file = __DIR__ . '/assets/img/' . $base . '.' . $x;

        if (is_file($file)) {
            return legacy_asset('assets/img/' . $base . '.' . $x)
                . '?v=' . filemtime($file);
        }
    }

    return legacy_asset('assets/img/' . $base . '.jpg');
}

// Fetch active branches.
$branches = branches();

// Put the café the customer scanned first in the list.
if ($scanned) {
    usort($branches, fn($a, $b) => ((int)$b['id'] === (int)$scanned['id']) <=> ((int)$a['id'] === (int)$scanned['id']));
}

/*
 * Branch photo lookup.
 * Accepts image filenames containing the branch name.
 * Ignores capitalization, spaces, dashes, and the "Ku Chi Tea" prefix.
 * No matching image = placeholder.
 */
function branch_photo(string $name): ?string
{
    $norm = fn($text) => preg_replace(
        '/[^a-z0-9]/',
        '',
        strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text)
    );

    $want = $norm(
        preg_replace('/^Ku Ch[ií] Tea\s*[–-]\s*/u', '', $name)
    );

    $dir = __DIR__ . '/assets/img/branches/';
    $best = null;

    $files = glob(
        $dir . '*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}',
        GLOB_BRACE
    ) ?: [];

    foreach ($files as $file) {

        $have = $norm(
            preg_replace(
                '/^Ku Ch[ií] Tea\s*[–-]?\s*/iu',
                '',
                pathinfo($file, PATHINFO_FILENAME)
            )
        );

        if ($want === '' || $have === '') {
            continue;
        }

        // Exact match wins.
        if ($have === $want) {
            $best = $file;
            break;
        }

        // Partial match for names such as Lipa and Lipa City.
        if (
            $best === null &&
            (
                strpos($have, $want) !== false ||
                (
                    strlen($have) >= 4 &&
                    strpos($want, $have) !== false
                )
            )
        ) {
            $best = $file;
        }
    }

    return $best
        ? legacy_asset('assets/img/branches/' . rawurlencode(basename($best)))
            . '?v=' . filemtime($best)
        : null;
}

/*
 * Determine branch operating status.
 * Reads hours in formats such as 9:00 AM – 9:30 PM.
 * Returns null if the hours cannot be read.
 */
function branch_open(string $hours): ?bool
{
    if (
        !preg_match(
            '/(\d{1,2}):(\d{2})\s*([AP]M)\s*[–-]\s*(\d{1,2}):(\d{2})\s*([AP]M)/iu',
            $hours,
            $m
        )
    ) {
        return null;
    }

    $toMinutes = fn($h, $mi, $ap) =>
        (((int) $h % 12) + (strtoupper($ap) === 'PM' ? 12 : 0)) * 60
        + (int) $mi;

    $start = $toMinutes($m[1], $m[2], $m[3]);
    $end = $toMinutes($m[4], $m[5], $m[6]);

    $now = (int) date('G') * 60 + (int) date('i');

    return $start <= $end
        ? ($now >= $start && $now < $end)
        : ($now >= $start || $now < $end);
}

include __DIR__ . '/includes/header.php';
?>

<!-- ==========================================
     HERO SECTION / CAROUSEL
========================================== -->

<?php if ($scanned): ?>
<!-- Shown only after scanning a café QR code -->
<div class="container pt-4">
    <div class="panel p-3 p-md-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <div class="text-secondary small">You are ordering at</div>
            <div class="h4 mb-0"><i class="bi bi-geo-alt-fill text-caramel"></i> <?= e($scanned['name']) ?></div>
            <div class="text-secondary small"><?= e($scanned['address']) ?></div>
        </div>
        <a class="btn btn-primary btn-lg px-4" href="<?= e(url('menu.php?branch=' . (int)$scanned['id'])) ?>">
            Start ordering <i class="bi bi-arrow-right"></i>
        </a>
    </div>
</div>
<?php endif; ?>

<header class="hero" id="top">

    <div
        id="heroCarousel"
        class="carousel slide carousel-fade"
        data-bs-ride="carousel"
        data-bs-interval="6500"
        aria-label="Featured at Ku Chí Tea"
    >

        <!-- Carousel Indicators -->
        <div class="carousel-indicators">

            <?php foreach ($slides as $i => $s): ?>

                <button
                    type="button"
                    data-bs-target="#heroCarousel"
                    data-bs-slide-to="<?= $i ?>"
                    class="<?= $i ? '' : 'active' ?>"
                    aria-label="Slide <?= $i + 1 ?>"
                ></button>

            <?php endforeach; ?>

        </div>

        <!-- Carousel Slides -->
        <div class="carousel-inner">

            <?php foreach ($slides as $i => $s): ?>

                <div class="carousel-item <?= $i ? '' : 'active' ?>">

                    <?php if ($s['visual'] === 'logo'): ?>

                        <!-- Full-width banner slide -->
                        <div class="slide-banner">

                            <img
                                class="sb-square"
                                src="<?= e(banner_src('hero-banner')) ?>"
                                alt="Ku Chí Tea milk tea creations"
                            >

                            <img
                                class="sb-wide"
                                src="<?= e(banner_src('hero-banner-wide')) ?>"
                                alt=""
                                aria-hidden="true"
                            >

                        </div>

                    <?php else: ?>

                        <div
                            class="slide"
                            style="background:linear-gradient(120deg,<?= e($s['tone']) ?> 0%,#241510 100%)"
                        >

                            <div class="container position-relative">

                                <div class="row align-items-center g-4">

                                    <!-- Slide Text -->
                                    <div class="col-lg-6 order-2 order-lg-1 pb-4 pb-lg-0">

                                        <?php if ($s['badge']): ?>

                                            <span class="badge badge-soft mb-3 fs-6">
                                                <?= e($s['badge']) ?>
                                            </span>

                                        <?php endif; ?>

                                        <h1 class="mb-3">
                                            <?= e($s['title']) ?>
                                        </h1>

                                        <?php if (!empty($s['vision'])): ?>

                                            <div class="mv mb-4">

                                                <div class="mv-item">
                                                    <h2 class="mv-label">Mission</h2>
                                                    <p><?= e($s['subtitle']) ?></p>
                                                </div>

                                                <div class="mv-item">
                                                    <h2 class="mv-label">Vision</h2>
                                                    <p><?= e($s['vision']) ?></p>
                                                </div>

                                            </div>

                                        <?php else: ?>

                                            <p class="lead mb-4">
                                                <?= e($s['subtitle']) ?>
                                            </p>

                                        <?php endif; ?>

                                        <?php if (trim((string) $s['cta_text']) !== ''): ?>

                                            <a
                                                class="btn btn-primary btn-lg px-4"
                                                href="<?= e($s['cta_link']) ?>"
                                            >
                                                <?= e($s['cta_text']) ?>
                                            </a>

                                        <?php endif; ?>

                                    </div>

                                    <!-- Slide Image -->
                                    <div class="col-lg-6 order-1 order-lg-2">

                                        <div class="slide-art">

                                            <?php if ($s['visual'] === 'logo'): ?>

                                                <img
                                                    class="big-logo"
                                                    src="<?= e(legacy_asset('assets/img/logo.png')) ?>"
                                                    alt="Ku Chí Tea milk tea creations"
                                                >

                                            <?php elseif ($s['visual'] === 'card'): ?>

                                                <img
                                                    class="card-img"
                                                    src="<?= e(legacy_asset('assets/img/sticker-card.png')) ?>"
                                                    alt="Ku Chí Tea sticker card: collect 9 stickers, get 1 free drink"
                                                >

                                            <?php else: ?>

                                                <img
                                                    class="cup-img"
                                                    src="<?= e(legacy_asset('assets/img/boba.png')) ?>"
                                                    alt="<?= e($s['title']) ?>"
                                                >

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </div>

                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- Carousel Controls -->
        <button
            class="carousel-control-prev"
            type="button"
            data-bs-target="#heroCarousel"
            data-bs-slide="prev"
        >
            <span class="carousel-control-prev-icon"></span>
            <span class="visually-hidden">Previous</span>
        </button>

        <button
            class="carousel-control-next"
            type="button"
            data-bs-target="#heroCarousel"
            data-bs-slide="next"
        >
            <span class="carousel-control-next-icon"></span>
            <span class="visually-hidden">Next</span>
        </button>

    </div>

</header>


<!-- ==========================================
     FEATURED PRODUCTS SECTION
========================================== -->

<section class="section" id="featured">

    <div class="container">

        <div class="section-head">
            <span class="eyebrow">Best sellers</span>
            <h2>Our best picks</h2>
        </div>

        <?php
        $n = count($cards);
        $lg = $n >= 4 ? 3 : ($n ? intdiv(12, $n) : 12);
        ?>

        <div class="row g-4 justify-content-center">

            <?php foreach ($cards as $i => $p): ?>

                <div class="col-12 col-sm-6 col-lg-<?= $lg ?>">

                    <div
                        class="pcard pcard--feat feat-click"
                        tabindex="0"
                        role="button"
                        data-cat="<?= (int) $p['category_id'] ?>"
                        data-pid="<?= (int) $p['id'] ?>"
                        data-catname="<?= e($p['cat'] ?? '') ?>"
                        aria-label="See more from <?= e($p['cat'] ?? 'this category') ?>"
                        style="--tone:<?= e($p['tone']) ?>"
                    >


                    <!-- Product Image -->
                    <?php
                    $bestSellerPath = '';

                    if (!empty($p['image'])) {
                        $candidate = __DIR__ . '/assets/img/bestseller/' . basename($p['image']);

                        if (is_file($candidate)) {
                            $bestSellerPath = legacy_asset('assets/img/bestseller/' . basename($p['image']));
                        }
                    }

                    $productImage = $bestSellerPath ?: product_photo($p['name']);
                    ?>

                    <?php if ($productImage): ?>

                        <div class="art art--photo">
                            <img
                                src="<?= e($productImage) ?>"
                                alt="<?= e($p['name']) ?>"
                                loading="lazy"
                            >
                        </div>

                    <?php else: ?>

                        <div class="art">
                            <?= cup_svg($p['tone'], 132) ?>
                        </div>

                    <?php endif; ?>


                        <!-- Product Information -->
                        <div class="body">

                            <?php if (!empty($p['cat'])): ?>

                                <div class="cat">
                                    <?= e($p['cat']) ?>
                                </div>

                            <?php endif; ?>

                            <h3><?= e($p['name']) ?></h3>

                            <div class="desc">
                                <?= e($p['description']) ?>
                            </div>

                            <?php if (!empty($moreByCat[(int) $p['category_id']])): ?>
                                <div class="feat-more">
                                    See more <?= e($p['cat'] ?? '') ?>
                                    <i class="bi bi-arrow-right"></i>
                                </div>
                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>

</section>


<!-- ==========================================
     BEST SELLER POPUP: more items from the same category
========================================== -->

<div class="modal fade" id="moreModal" tabindex="-1" aria-labelledby="moreTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <div>
                    <div class="eyebrow mb-1">More from</div>
                    <h2 class="modal-title h4 mb-0" id="moreTitle"></h2>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="more-grid" id="moreGrid"></div>
            </div>

        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Items of each category, prepared by PHP at the top of this file.
    var DATA = <?= json_encode($moreByCat, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    var modalEl = document.getElementById('moreModal');
    if (!modalEl || !window.bootstrap) return;

    var modal = new bootstrap.Modal(modalEl);
    var grid  = document.getElementById('moreGrid');
    var title = document.getElementById('moreTitle');

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Fill the popup with the items of the clicked card's category.
    function openFor(card) {
        var pid   = parseInt(card.dataset.pid, 10);
        var items = (DATA[card.dataset.cat] || []).slice();

        // The clicked best seller goes first.
        items.sort(function (a, b) { return (b.id === pid) - (a.id === pid); });

        title.textContent = card.dataset.catname || 'Menu';

        grid.innerHTML = items.map(function (it) {
            var pic = it.img
                ? '<img src="' + esc(it.img) + '" alt="' + esc(it.name) + '" loading="lazy">'
                : '<i class="bi bi-cup-straw"></i>';

            return '<div class="more-item' + (it.id === pid ? ' is-picked' : '') + '">'
                +    '<span class="more-pic" style="--tone:' + esc(it.tone) + '">' + pic + '</span>'
                +    '<div class="more-info">'
                +      '<div class="more-name">' + esc(it.name)
                +         (it.id === pid ? ' <span class="badge badge-soft">Best seller</span>' : '') + '</div>'
                +      '<div class="more-desc">' + esc(it.desc) + '</div>'
                +      '<div class="more-price">' + esc(it.price) + '</div>'
                +    '</div>'
                +  '</div>';
        }).join('') || '<p class="text-secondary mb-0">No other items in this category yet.</p>';

        modal.show();
    }

    // Open on click, or on Enter / Space for keyboard users.
    document.querySelectorAll('.feat-click').forEach(function (card) {
        card.addEventListener('click', function () { openFor(card); });
        card.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); openFor(card); }
        });
    });
});
</script>


<!-- ==========================================
     LOYALTY / STICKER CARD SECTION
========================================== -->

<section class="section" id="sticker-card">

    <div class="container">

        <div class="panel sticker-promo sticker-promo--card">

            <div class="sp-text d-flex align-items-md-center gap-3 gap-md-4">

                <div class="sticker-icon" aria-hidden="true">
                    <i class="bi bi-gift"></i>
                </div>

                <div>

                    <span class="eyebrow">Loyalty</span>

                    <h2 class="h4 mb-1">
                        Ask the cashier for a sticker card
                    </h2>

                    <p class="text-secondary mb-0">
                        Get a sticker with your purchase.
                        Once your card is full, you get
                        <b class="text-caramel">one free drink</b>.
                        No account needed.
                    </p>

                </div>

            </div>

            <div class="sp-art">

                <img
                    src="<?= e(legacy_asset('assets/img/sticker-card.png')) ?>"
                    alt="Ku Chí Tea sticker card: collect 9 stickers, get 1 free drink"
                    loading="lazy"
                >

            </div>

        </div>

    </div>

</section>


<!-- ==========================================
     BRANCHES SECTION
========================================== -->

<section class="section" id="branches">

    <div class="container">

        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 section-head" style="max-width:none">

            <div>

                <h2>Pick a branch to see the menu</h2>

                <p class="text-secondary mb-0" id="locateMsg">
                    No account needed.
                    Menus and sold-out items are different per branch.
                </p>

            </div>

        </div>

        <div class="row g-4" id="branchGrid">

            <?php foreach ($branches as $b): ?>

                <div
                    class="col-md-6 col-lg-4"
                    data-lat="<?= e($b['lat']) ?>"
                    data-lng="<?= e($b['lng']) ?>"
                >

                    <?php $photo = branch_photo($b['name']); ?>

                    <div class="bcard">

                        <!-- Branch Photo -->
                        <div class="b-photo">

                            <?php if ($photo): ?>

                                <img
                                    src="<?= e($photo) ?>"
                                    alt="<?= e($b['name']) ?> storefront"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <i class="bi bi-shop" aria-hidden="true"></i>

                            <?php endif; ?>

                        </div>

                        <!-- Branch Information -->
                        <div class="b-body">

                            <h3><?= e($b['name']) ?>
                                <?php if ($scanned && (int)$b['id'] === (int)$scanned['id']): ?>
                                    <span class="badge badge-soft ms-1">You are here</span>
                                <?php endif; ?>
                            </h3>

                            <div class="meta">
                                <i class="bi bi-geo-alt"></i>
                                <span><?= e($b['address']) ?></span>
                            </div>

                            <div class="meta">
                                <i class="bi bi-clock"></i>
                                <span><?= e($b['hours']) ?></span>
                            </div>

                            <?php if ($b['phone']): ?>

                                <div class="meta">
                                    <i class="bi bi-telephone"></i>
                                    <span><?= e($b['phone']) ?></span>
                                </div>

                            <?php endif; ?>

                            <div class="dist text-leaf small"></div>

                            <!-- View Menu Button -->
                            <a
                                class="btn btn-primary mt-auto"
                                href="<?= e(url('menu.php?branch=' . $b['id'])) ?>"
                            >
                                View menu &amp; order
                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>

</section>

<?php include __DIR__ . '/includes/footer.php'; ?>