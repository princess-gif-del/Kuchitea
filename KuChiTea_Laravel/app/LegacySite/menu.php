<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Initialize guest portal
portal_start('guest');

// Get selected active branch
$branch = q(
    'SELECT * FROM branches WHERE id=? AND active=1',
    [(int)($_GET['branch'] ?? 0)]
)->fetch();

if (!$branch) {
    flash('info', 'Pick a branch first to see its menu.');
    redirect('index.php#branches');
}

// Only customers who scanned the café's QR can see the menu.
qr_gate($branch);

// Load categories and branch products
$cats = q('SELECT * FROM categories ORDER BY sort,id')->fetchAll();

$prods = q(
    'SELECT p.*, c.is_drink, COALESCE(bp.price, p.price) AS eff_price,
        (SELECT COUNT(*) FROM branch_product_off o
         WHERE o.product_id=p.id AND o.branch_id=?) AS off
     FROM products p
     LEFT JOIN categories c ON c.id=p.category_id
     LEFT JOIN branch_products bp
        ON bp.product_id=p.id AND bp.branch_id=?
     WHERE p.active=1
        AND (p.branch_id IS NULL OR p.branch_id=?)
        AND COALESCE(bp.hidden,0)=0
     ORDER BY p.name',
    [$branch['id'], $branch['id'], $branch['id']]
)->fetchAll();

// Prepare product prices and sizes
require_once __DIR__ . '/includes/orders.php';

$prods = array_map(
    fn($p) => ['delta' => (float)$p['eff_price'] - (float)$p['price'],
               'price' => $p['eff_price']] + $p,
    $prods
); // This branch's price wins

$fmt = fn($n) => '₱' . number_format($n, floor($n) == $n ? 0 : 2);

$byCat = [];
$js = [];

foreach ($prods as $k => $p) {
    $sz = array_map(
        fn($z) => ['l' => $z['l'], 'p' => $z['p'] + $p['delta']],
        parse_sizes($p['sizes'] ?? null)
    );

    $prods[$k]['sz'] = $sz;
    $p['sz'] = $sz;

    $byCat[(int)$p['category_id']][] = $p;

    $js[$p['id']] = [
        'id' => (int)$p['id'],
        'name' => $p['name'],
        'price' => (float)$p['price'],
        'drink' => (int)$p['is_drink'],
        'tone' => $p['tone'],
        'sizes' => $sz,
        'def' => $sz ? default_size_index($sz) : 0
    ];
}

// Load menu page
$title = $branch['name'];
include __DIR__ . '/includes/header.php';
?>

<!-- Branch menu navigation -->
<div class="menu-bar">
    <div class="container py-2 d-flex flex-wrap gap-2 justify-content-between align-items-center">

        <div>
            <b><?= e($branch['name']) ?></b>
        </div>

        <ul class="nav nav-pills flex-nowrap cat-scroll" id="catBar">
            <?php foreach ($cats as $c): ?>
                <?php if (empty($byCat[$c['id']])) continue; ?>
                <li class="nav-item">
                    <a class="nav-link py-1 text-nowrap" href="#cat<?= (int)$c['id'] ?>">
                        <?= e($c['name']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

    </div>
</div>

<!-- Display products by category -->
<div class="container pb-5">

    <?php foreach ($cats as $c): ?>
        <?php if (empty($byCat[$c['id']])) continue; ?>

        <section class="pt-5" id="cat<?= (int)$c['id'] ?>">
            <h2 class="h3 mb-4"><?= e($c['name']) ?></h2>

            <div class="row g-4">

                <?php foreach ($byCat[$c['id']] as $p): ?>
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="pcard <?= $p['off'] ? 'soldout' : '' ?>"
                             style="--tone:<?= e($p['tone']) ?>">

                            <?php $ph = product_photo($p['name']); ?>

                            <?php if ($ph): ?>
                                <div class="art art--menu">
                                    <img src="<?= e($ph) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                                </div>
                            <?php else: ?>
                                <div class="art">
                                    <?= $p['is_drink']
                                        ? cup_svg($p['tone'], 84)
                                        : '<i class="bi bi-egg-fried" style="font-size:3.6rem;color:' . e($p['tone']) . '"></i>' ?>
                                </div>
                            <?php endif; ?>

                            <div class="body">
                                <h3><?= e($p['name']) ?></h3>
                                <div class="desc"><?= e($p['description']) ?></div>

                                <div class="d-flex justify-content-between align-items-center mt-3">
                                    <span class="price">
                                        <?php if ($p['sz']): $ps = array_column($p['sz'], 'p'); ?>
                                            <?= $fmt(min($ps)) ?> – <?= $fmt(max($ps)) ?>
                                        <?php else: ?>
                                            <?= money($p['price']) ?>
                                        <?php endif; ?>
                                    </span>

                                    <?php if ($p['off']): ?>
                                        <span class="badge text-bg-secondary">Sold out today</span>
                                    <?php else: ?>
                                        <button class="btn btn-primary btn-sm add-btn"
                                                data-id="<?= (int)$p['id'] ?>">
                                            <i class="bi bi-plus-lg"></i> Add
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                        </div>
                    </div>
                <?php endforeach; ?>

            </div>
        </section>
    <?php endforeach; ?>

</div>

<!-- Floating cart button -->
<button class="btn btn-primary btn-lg cart-fab rounded-pill px-4"
        data-bs-toggle="offcanvas" data-bs-target="#cartPanel">
    <i class="bi bi-bag"></i> Cart
    <span class="badge text-bg-light ms-1" id="cartCount">0</span>
</button>

<!-- Add-to-cart dialog -->
<div class="modal fade" id="addModal" tabindex="-1"
     aria-labelledby="addTitle" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <h2 class="modal-title h5" id="addTitle"></h2>
                <button class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">

                <div id="sizeOpts" class="mb-3">
                    <label class="form-label d-block">Size</label>
                    <div id="sizeBtns" class="btn-group w-100" role="group" aria-label="Size"></div>
                </div>

                <div id="drinkOpts" class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label" for="sugar">Sugar level</label>
                        <select id="sugar" class="form-select">
                            <?php foreach (['100% sugar', '70% sugar', '50% sugar', '30% sugar', 'No sugar'] as $s): ?>
                                <option <?= $s === '50% sugar' ? 'selected' : '' ?>>
                                    <?= e($s) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6">
                        <label class="form-label" for="ice">Ice</label>
                        <select id="ice" class="form-select">
                            <?php foreach (['Regular ice', 'Less ice', 'No ice', 'Hot'] as $s): ?>
                                <option><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div id="addonOpts" class="mb-3">
                    <label class="form-label d-block">
                        Add-ons <span class="text-secondary">· optional, up to <?= (int) MAX_ADDON_QTY ?> each</span>
                    </label>
                    <div class="ad-grid" id="addonGrid"></div>
                </div>

                <div class="qty-wrap">
                    <label class="form-label">Quantity</label>
                    <div class="qty qty-lg" id="qtyBox">
                        <button type="button" class="btn btn-soft" id="qtyMinus" aria-label="Less">−</button>
                        <span class="n" id="qtyVal">1</span>
                        <button type="button" class="btn btn-soft" id="qtyPlus" aria-label="More">+</button>
                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-soft" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="addConfirm">Add to cart</button>
            </div>

        </div>
    </div>
</div>

<!-- Shopping cart panel -->
<div class="offcanvas offcanvas-end" tabindex="-1"
     id="cartPanel" aria-labelledby="cartTitle">

    <div class="offcanvas-header">
        <h2 class="offcanvas-title h5" id="cartTitle">
            Your order · <?= e($branch['name']) ?>
        </h2>
        <button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body d-flex flex-column">
        <div id="cartList" class="flex-grow-1"></div>

        <div class="border-top pt-3">
            <div class="d-flex justify-content-between fs-5 mb-3">
                <span>Subtotal</span>
                <b id="cartTotal">₱0.00</b>
            </div>

            <a id="checkoutBtn"
               class="btn btn-primary w-100 btn-lg disabled"
               href="<?= e(url('checkout.php?branch=' . $branch['id'])) ?>">
                Go to checkout
            </a>

            <p class="small text-secondary mt-2 mb-0">
                No account needed. You pay at the cashier with your queue number.
            </p>
        </div>
    </div>
</div>

<?php
// Cart and product interaction scripts (nowdoc: no escaping needed, placeholders are filled in below).
$menuJs = <<<'JS'
<script>
var BRANCH = __BRANCH__, P = __P__, ADDONS = __ADDONS__, MAX_ADDON = __MAX__, MAX_QTY = 20;
var cur = null, modal = null, qty = 1, picked = {}, sizeIdx = 0;

// Escape text before displaying it
function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
        return {"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c];
    });
}

// Add-ons that fit the product (drinks or food)
function addonList() { return ADDONS[cur.drink ? "1" : "0"] || []; }

// Price of one unit: the chosen size (or the base price) + the add-ons
function baseNow() {
    return cur.sizes.length ? cur.sizes[sizeIdx].p : cur.price;
}
function extraNow() {
    var x = 0;
    addonList().forEach(function (a) { x += a.p * (picked[a.k] || 0); });
    return x;
}

// Update the numbers shown in the dialog
function refreshDialog() {
    document.getElementById("qtyVal").textContent = qty;
    document.getElementById("qtyMinus").disabled = qty <= 1;
    document.getElementById("qtyPlus").disabled = qty >= MAX_QTY;

    addonList().forEach(function (a) {
        var n = picked[a.k] || 0;
        document.getElementById("aq" + a.k).textContent = n;
        document.getElementById("at" + a.k).classList.toggle("on", n > 0);
    });

    document.getElementById("addConfirm").textContent =
        "Add to cart · " + KC.peso((baseNow() + extraNow()) * qty);
}

// Same drink + same size + same sugar/ice + same add-ons = same cart line
function akey(o) {
    return JSON.stringify(Object.keys(o || {}).sort().map(function (k) { return [k, o[k]]; }));
}

// Update cart display and totals
function render() {
    var items = KC.get(BRANCH), list = document.getElementById("cartList"), tot = 0, n = 0;
    list.innerHTML = items.length ? "" : '<p class="text-secondary">Your cart is empty. Add a drink to get started.</p>';

    items.forEach(function (it, i) {
        tot += it.price * it.qty;
        n += it.qty;

        var info = [it.size, it.sugar, it.ice].filter(Boolean).concat(it.addonNames || []).join(", ");

        list.insertAdjacentHTML("beforeend",
            '<div class="d-flex justify-content-between gap-2 py-2 border-bottom" style="border-color:var(--line)!important">' +
                '<div><b>' + esc(it.name) + '</b>' +
                    '<div class="small text-secondary">' + esc(info) + '</div>' +
                    '<div class="qty mt-1">' +
                        '<button class="btn btn-soft" data-d="-1" data-i="' + i + '" aria-label="Less">−</button>' +
                        '<span>' + it.qty + '</span>' +
                        '<button class="btn btn-soft" data-d="1" data-i="' + i + '" aria-label="More">+</button>' +
                    '</div></div>' +
                '<div class="text-end">' + KC.peso(it.price * it.qty) +
                    '<br><button class="btn btn-link btn-sm text-danger p-0" data-rm="' + i + '">Remove</button></div>' +
            '</div>');
    });

    document.getElementById("cartTotal").textContent = KC.peso(tot);
    document.getElementById("cartCount").textContent = n;
    document.getElementById("checkoutBtn").classList.toggle("disabled", !items.length);
}

// Open product customization dialog
document.querySelectorAll(".add-btn").forEach(function (b) {
    b.addEventListener("click", function () {
        cur = P[b.dataset.id];
        qty = 1;
        picked = {};
        sizeIdx = cur.sizes.length ? cur.def : 0;

        document.getElementById("addTitle").textContent = cur.name;
        document.getElementById("drinkOpts").style.display = cur.drink ? "" : "none";

        var so = document.getElementById("sizeOpts"), sb = document.getElementById("sizeBtns");
        sb.innerHTML = "";
        so.style.display = cur.sizes.length ? "" : "none";
        cur.sizes.forEach(function (z, i) {
            sb.insertAdjacentHTML("beforeend",
                '<input type="radio" class="btn-check" name="sz" id="sz' + i + '" value="' + i + '"' + (i == cur.def ? " checked" : "") + '>' +
                '<label class="btn btn-outline-light" for="sz' + i + '">' + esc(z.l) + '<br><small>' + KC.peso(z.p).replace(".00", "") + '</small></label>');
        });

        // Add-on tiles with − / + buttons
        var grid = document.getElementById("addonGrid");
        grid.innerHTML = addonList().map(function (a) {
            return '<div class="ad-tile" id="at' + a.k + '">' +
                '<div><span class="nm">' + esc(a.n) + '</span> <span class="pr">+' + KC.peso(a.p).replace(".00", "") + '</span></div>' +
                '<div class="qty">' +
                    '<button type="button" class="btn btn-soft" data-k="' + a.k + '" data-d="-1" aria-label="Less ' + esc(a.n) + '">−</button>' +
                    '<span class="n" id="aq' + a.k + '">0</span>' +
                    '<button type="button" class="btn btn-soft" data-k="' + a.k + '" data-d="1" aria-label="More ' + esc(a.n) + '">+</button>' +
                '</div></div>';
        }).join("");
        document.getElementById("addonOpts").style.display = addonList().length ? "" : "none";

        refreshDialog();
        modal = bootstrap.Modal.getOrCreateInstance(document.getElementById("addModal"));
        modal.show();
    });
});

// Size change
document.getElementById("sizeBtns").addEventListener("change", function () {
    var ck = document.querySelector("input[name=sz]:checked");
    sizeIdx = ck ? +ck.value : 0;
    refreshDialog();
});

// Add-on − / +
document.getElementById("addonGrid").addEventListener("click", function (ev) {
    var t = ev.target.closest("button[data-k]");
    if (!t) return;
    var k = t.dataset.k, n = Math.max(0, Math.min(MAX_ADDON, (picked[k] || 0) + (+t.dataset.d)));
    if (n) picked[k] = n; else delete picked[k];
    refreshDialog();
});

// Quantity − / +
document.getElementById("qtyMinus").addEventListener("click", function () { qty = Math.max(1, qty - 1); refreshDialog(); });
document.getElementById("qtyPlus").addEventListener("click", function () { qty = Math.min(MAX_QTY, qty + 1); refreshDialog(); });

// Add selected product (with its add-ons) to cart
document.getElementById("addConfirm").addEventListener("click", function () {
    var items = KC.get(BRANCH);
    var sugar = cur.drink ? document.getElementById("sugar").value : "";
    var ice = cur.drink ? document.getElementById("ice").value : "";
    var size = cur.sizes.length ? cur.sizes[sizeIdx].l : "";
    var base = baseNow(), extra = extraNow();

    var names = [];
    addonList().forEach(function (a) {
        var n = picked[a.k] || 0;
        if (n > 0) names.push("+ " + (n > 1 ? n + "× " : "") + a.n);
    });
    var adds = JSON.parse(JSON.stringify(picked));

    var hit = items.find(function (x) {
        return x.pid == cur.id && x.sugar == sugar && x.ice == ice && (x.size || "") == size && akey(x.addons) === akey(adds);
    });

    if (hit) hit.qty = Math.min(MAX_QTY, hit.qty + qty);
    else items.push({pid: cur.id, name: cur.name, base: base, price: base + extra, qty: qty,
                     sugar: sugar, ice: ice, size: size, addons: adds, addonNames: names});

    KC.set(BRANCH, items);
    modal.hide();
    render();
    bootstrap.Offcanvas.getOrCreateInstance(document.getElementById("cartPanel")).show();
});

// Handle cart quantity and removal buttons
document.getElementById("cartList").addEventListener("click", function (ev) {
    var t = ev.target.closest("button");
    if (!t) return;
    var items = KC.get(BRANCH);
    if (t.dataset.rm !== undefined) items.splice(+t.dataset.rm, 1);
    if (t.dataset.d !== undefined) {
        var it = items[+t.dataset.i];
        it.qty = Math.min(MAX_QTY, it.qty + (+t.dataset.d));
        if (it.qty < 1) items.splice(+t.dataset.i, 1);
    }
    KC.set(BRANCH, items);
    render();
});

// Initial cart display
render();

// Category bar: swipe / drag sideways, tap to jump, highlight the category being viewed
(function () {
    var bar = document.getElementById("catBar");
    if (!bar) return;
    var links = Array.prototype.slice.call(bar.querySelectorAll("a.nav-link"));
    if (!links.length) return;

    var dragged = false, down = false, startX = 0, startLeft = 0;

    // Soft fade on the side that still has more categories
    function edges() {
        var max = bar.scrollWidth - bar.clientWidth;
        bar.classList.toggle("fade-l", bar.scrollLeft > 4);
        bar.classList.toggle("fade-r", bar.scrollLeft < max - 4);
    }
    bar.addEventListener("scroll", edges, { passive: true });
    window.addEventListener("resize", edges);
    edges();

    // Mouse drag (touch screens already swipe natively)
    bar.addEventListener("pointerdown", function (e) {
        if (e.pointerType !== "mouse") return;
        down = true; dragged = false; startX = e.clientX; startLeft = bar.scrollLeft;
    });
    window.addEventListener("pointermove", function (e) {
        if (!down) return;
        var dx = e.clientX - startX;
        if (Math.abs(dx) > 5) { dragged = true; bar.classList.add("dragging"); }
        if (dragged) bar.scrollLeft = startLeft - dx;
    });
    window.addEventListener("pointerup", function () {
        down = false; bar.classList.remove("dragging");
    });
    // A drag must not count as a tap on a category
    bar.addEventListener("click", function (e) {
        if (dragged) { e.preventDefault(); e.stopPropagation(); dragged = false; }
    }, true);

    // Keep the active category visible in the bar
    function setActive(link) {
        links.forEach(function (l) { l.classList.toggle("active", l === link); });
        var left = link.offsetLeft - (bar.clientWidth - link.offsetWidth) / 2;
        bar.scrollTo({ left: left, behavior: "smooth" });
    }

    links.forEach(function (l) {
        l.addEventListener("click", function () { setActive(l); });
    });

    // Highlight the category section that is currently on screen
    var sections = links.map(function (l) {
        return document.querySelector(l.getAttribute("href"));
    });
    var ticking = false;
    function spy() {
        ticking = false;
        var y = window.scrollY + 140, idx = 0;
        sections.forEach(function (s, i) { if (s && s.offsetTop <= y) idx = i; });
        if (!links[idx].classList.contains("active")) setActive(links[idx]);
    }
    window.addEventListener("scroll", function () {
        if (!ticking) { ticking = true; requestAnimationFrame(spy); }
    }, { passive: true });
    spy();
})();
</script>
JS;

$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$pageScript = str_replace(
    ['__BRANCH__', '__P__', '__ADDONS__', '__MAX__'],
    [
        (int) $branch['id'],
        json_encode($js, $jsFlags),
        json_encode(['1' => addons_for(1), '0' => addons_for(0)], $jsFlags),
        MAX_ADDON_QTY,
    ],
    $menuJs
);

include __DIR__ . '/includes/footer.php';