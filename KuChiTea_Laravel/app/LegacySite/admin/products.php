<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_nav.php';
require_once __DIR__ . '/../includes/portal_layout.php';
require_once __DIR__ . '/../includes/orders.php';

portal_start('admin');

// Check admin access and branch scope
$user = require_admin_scope(['admin']);
$myB = (int)$user['branch_id'];
$branch = q('SELECT name FROM branches WHERE id=?', [$myB])->fetch();

// Check if the product belongs to this branch or is shared
$onMenu = fn(int $id) => q(
    'SELECT COUNT(*) FROM products WHERE id=? AND (branch_id IS NULL OR branch_id=?)',
    [$id, $myB]
)->fetchColumn() > 0;

// Handle product actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Try again.');
        legacy_redirect('admin/products.php');
    }

    $do = post('do');
    $id = (int)($_POST['id'] ?? 0);

    if ($do === 'product') {
        $name = post('name');
        $price = (float)($_POST['price'] ?? 0);

        $szList = parse_sizes(post('sizes'));
        $sizes = $szList
            ? implode(',', array_map(fn($z) => $z['l'] . '=' . $z['p'], $szList))
            : null;

        // Use the default size as the base price
        if ($szList) {
            $price = $szList[default_size_index($szList)]['p'];
        }

        $cat = (int)($_POST['category_id'] ?? 0) ?: null;
        $tone = preg_match('/^#[0-9a-fA-F]{6}$/', post('tone'))
            ? post('tone')
            : '#8a5a3b';

        if (mb_strlen($name) < 2 || $price <= 0 || $price > 9999) {
            flash('danger', 'Enter a product name and a price above zero.');
        } else {
            $vals = [
                $cat,
                $name,
                post('description') ?: null,
                $price,
                $sizes,
                $tone,
                isset($_POST['active']) ? 1 : 0
            ];

            if ($id) {
                $st = q(
                    'UPDATE products SET category_id=?,name=?,description=?,price=?,sizes=?,tone=?,active=? WHERE id=? AND branch_id=?',
                    array_merge($vals, [$id, $myB])
                );

                if (
                    $st->rowCount() ||
                    q('SELECT COUNT(*) FROM products WHERE id=? AND branch_id=?', [$id, $myB])->fetchColumn()
                ) {
                    log_action('product_updated', $name . ' ' . money($price));
                    flash('success', 'Product saved.');
                } else {
                    flash('danger', 'You can only edit this branch’s own items.');
                }
            } else {
                q(
                    'INSERT INTO products(category_id,name,description,price,sizes,tone,active,branch_id) VALUES(?,?,?,?,?,?,?,?)',
                    array_merge($vals, [$myB])
                );

                log_action('product_created', $name . ' ' . money($price));
                flash('success', 'Product added to ' . $branch['name'] . '.');
            }
        }
    } elseif ($do === 'delete_product') {
        $st = q(
            'DELETE FROM products WHERE id=? AND branch_id=?',
            [$id, $myB]
        );

        if ($st->rowCount()) {
            log_action('product_deleted', '#' . $id);
            flash('success', 'Product deleted. Past orders keep their item names.');
        } else {
            flash('danger', 'You can only delete this branch’s own items.');
        }
    } elseif ($do === 'branch_price') {
        // Update the shared product price for this branch only
        $raw = trim((string)($_POST['price'] ?? ''));
        $price = $raw === '' ? null : (float)$raw;

        if (!$onMenu($id)) {
            flash('danger', 'Product not found.');
        } elseif ($price !== null && ($price <= 0 || $price > 9999)) {
            flash('danger', 'Enter a price above zero, or leave it empty to use the shared price.');
        } else {
            q(
                'INSERT INTO branch_products(branch_id,product_id,price,hidden) VALUES(?,?,?,0) ON DUPLICATE KEY UPDATE price=VALUES(price)',
                [$myB, $id, $price]
            );

            log_action(
                'branch_price',
                'Product #' . $id . ' ' .
                ($price === null ? 'back to shared price' : money($price)) .
                ' at ' . $branch['name']
            );

            flash(
                'success',
                $price === null
                    ? 'This item now uses the shared price.'
                    : 'Price saved for ' . $branch['name'] . ' only.'
            );
        }
    } elseif ($do === 'branch_hide') {
        // Hide or show a shared product at this branch
        if (!$onMenu($id)) {
            flash('danger', 'Product not found.');
        } else {
            q(
                'INSERT INTO branch_products(branch_id,product_id,price,hidden) VALUES(?,?,NULL,1) ON DUPLICATE KEY UPDATE hidden=1-hidden',
                [$myB, $id]
            );

            log_action(
                'branch_menu',
                'Product #' . $id . ' hidden/shown at ' . $branch['name']
            );

            flash('success', 'Menu updated for ' . $branch['name'] . '.');
        }
    }

    legacy_redirect('admin/products.php');
}

// Get categories and branch products
$cats = q('SELECT * FROM categories ORDER BY sort,id')->fetchAll();

$prods = q(
    'SELECT p.*, c.name AS cat, bp.price AS bprice, COALESCE(bp.hidden,0) AS bhidden
     FROM products p
     LEFT JOIN categories c ON c.id=p.category_id
     LEFT JOIN branch_products bp ON bp.product_id=p.id AND bp.branch_id=?
     WHERE p.branch_id IS NULL OR p.branch_id=?
     ORDER BY c.sort, p.name',
    [$myB, $myB]
)->fetchAll();

portal_head('Menu & prices', 'products.php', admin_nav($user));
?>

<!-- Page heading -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Menu &amp; prices · <?= e($branch['name']) ?></h1>
        <div class="text-secondary">
            Prices and visibility you change here apply to <b>this branch only</b>.
            Sold-out marking is done by your staff.
        </div>
    </div>

    <button
        class="btn btn-primary"
        data-new
        data-modal="prodModal"
        data-title="Add an item for this branch"
    >
        <i class="bi bi-plus-lg"></i> Add item for this branch
    </button>
</div>

<!-- Product list -->
<div class="panel">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="text-end">Price here</th>
                    <th>Status here</th>
                    <th></th>
                </tr>
            </thead>

            <tbody>
                <?php
                // Products are already sorted by category, so a new heading row is
                // shown every time the category changes.
                $catCount = array_count_values(array_map(fn($x) => $x['cat'] ?? 'Other', $prods));
                $lastCat  = null;

                foreach ($prods as $p):
                    $own = (int)$p['branch_id'] === $myB;
                    $eff = $own ? $p['price'] : ($p['bprice'] ?? $p['price']);
                    $cn  = $p['cat'] ?? 'Other';

                    // Dim the row when the item is hidden or off the menu.
                    $off = (!$own && !$p['active']) || $p['bhidden'] || ($own && !$p['active']);

                    // Product photo from assets/img/menu/ (same helper used by the menu page).
                    $ph = product_photo($p['name']);
                ?>
                    <?php if ($cn !== $lastCat): $lastCat = $cn; ?>
                        <!-- Category heading -->
                        <tr class="cat-row">
                            <td colspan="4">
                                <i class="bi bi-tag-fill me-1"></i> <?= e($cn) ?>
                                <span class="badge badge-soft ms-1"><?= (int)$catCount[$cn] ?></span>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <tr class="<?= $off ? 'is-off' : '' ?>">
                        <td>
                          <div class="d-flex align-items-center gap-3">
                            <!-- Product picture (falls back to a cup icon if there is no photo) -->
                            <span class="stock-thumb" style="--tone:<?= e($p['tone']) ?>">
                                <?php if ($ph): ?>
                                    <img src="<?= e($ph) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                                <?php else: ?>
                                    <i class="bi bi-cup-straw"></i>
                                <?php endif; ?>
                            </span>

                            <div>
                            <b><?= e($p['name']) ?></b>

                            <?= $own ? '<span class="badge badge-soft">Only at this branch</span>' : '' ?>

                            <div class="small text-secondary">
                                <?= e($p['description']) ?>
                            </div>

                            <?php if ($p['sizes']): ?>
                                <div class="small text-secondary">
                                    Sizes: <?= e(str_replace(',', ' · ', $p['sizes'])) ?>
                                </div>
                            <?php endif; ?>
                            </div>
                          </div>
                        </td>

                        <td class="text-end">
                            <?= money($eff) ?>

                            <?php if (!$own && $p['bprice'] !== null): ?>
                                <div class="small text-secondary">
                                    shared price <?= money($p['price']) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if (!$own && !$p['active']): ?>
                                <span class="badge text-bg-secondary">Off the shared menu</span>
                            <?php elseif ($p['bhidden'] || ($own && !$p['active'])): ?>
                                <span class="badge text-bg-secondary">Hidden</span>
                            <?php else: ?>
                                <span class="badge text-bg-success">On menu</span>
                            <?php endif; ?>
                        </td>

                        <td class="text-end text-nowrap">
                            <?php if ($own): ?>
                                <button
                                    class="btn btn-sm btn-soft"
                                    data-edit="<?= e(json_encode($p)) ?>"
                                    data-modal="prodModal"
                                    data-title="Edit item"
                                >
                                    Edit
                                </button>

                                <form
                                    method="post"
                                    class="d-inline"
                                    onsubmit="return confirm('Delete this item?')"
                                >
                                    <?= legacy_legacy_legacy_csrf_field() ?>
                                    <input type="hidden" name="do" value="delete_product">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

                                    <button class="btn btn-sm btn-outline-danger">
                                        Delete
                                    </button>
                                </form>

                            <?php elseif ($p['active']): ?>
                                <button
                                    class="btn btn-sm btn-soft"
                                    data-edit="<?= e(json_encode(['id' => $p['id'], 'price' => $p['bprice']])) ?>"
                                    data-modal="priceModal"
                                    data-title="Price of <?= e($p['name']) ?> at this branch"
                                >
                                    Set price
                                </button>

                                <form method="post" class="d-inline">
                                    <?= legacy_legacy_legacy_csrf_field() ?>
                                    <input type="hidden" name="do" value="branch_hide">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

                                    <button class="btn btn-sm <?= $p['bhidden'] ? 'btn-outline-light' : 'btn-outline-danger' ?>">
                                        <?= $p['bhidden'] ? 'Show' : 'Hide' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add or edit product modal -->
<div class="modal fade" id="prodModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= legacy_legacy_legacy_csrf_field() ?>
            <input type="hidden" name="do" value="product">
            <input type="hidden" name="id" value="">

            <div class="modal-header">
                <h2 class="modal-title h5">Item</h2>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>

            <div class="modal-body row g-3">
                <div class="col-12">
                    <div class="form-text mt-0">
                        This item will only appear at <?= e($branch['name']) ?>.
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label" for="pn">Name</label>
                    <input class="form-control" id="pn" name="name" required>
                </div>

                <div class="col-12">
                    <label class="form-label" for="pd">Short description</label>
                    <input class="form-control" id="pd" name="description" maxlength="200">
                </div>

                <div class="col-6">
                    <label class="form-label" for="pc">Category</label>
                    <select class="form-select" id="pc" name="category_id">
                        <option value="">None</option>
                        <?php foreach ($cats as $c): ?>
                            <option value="<?= (int)$c['id'] ?>">
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-3">
                    <label class="form-label" for="pp">Price (₱)</label>
                    <input
                        class="form-control"
                        type="number"
                        step="0.01"
                        min="1"
                        id="pp"
                        name="price"
                        required
                    >
                </div>

                <div class="col-3">
                    <label class="form-label" for="pt">Cup color</label>
                    <input
                        class="form-control form-control-color w-100"
                        type="color"
                        id="pt"
                        name="tone"
                        value="#8a5a3b"
                    >
                </div>

                <div class="col-12">
                    <label class="form-label" for="ps">Sizes (optional)</label>
                    <input
                        class="form-control"
                        id="ps"
                        name="sizes"
                        maxlength="120"
                        placeholder="S=79,M=89,L=99"
                    >
                    <div class="form-text">
                        Name = price, separated by commas. The price above follows
                        the Medium size (or the first size). Leave empty if the item has one size.
                    </div>
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            id="pa"
                            name="active"
                            checked
                        >
                        <label class="form-check-label" for="pa">
                            Visible on the menu
                        </label>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button class="btn btn-primary">Save item</button>
            </div>
        </form>
    </div>
</div>

<!-- Branch price modal -->
<div class="modal fade" id="priceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= legacy_legacy_legacy_csrf_field() ?>
            <input type="hidden" name="do" value="branch_price">
            <input type="hidden" name="id" value="">

            <div class="modal-header">
                <h2 class="modal-title h5">Price at this branch</h2>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>

            <div class="modal-body">
                <label class="form-label" for="bpr">
                    Price at <?= e($branch['name']) ?> (₱)
                </label>

                <input
                    class="form-control"
                    type="number"
                    step="0.01"
                    min="1"
                    id="bpr"
                    name="price"
                >

                <div class="form-text">
                    Only this branch is affected. For items with sizes, this is the
                    price of the default size (Medium), and the other sizes move by
                    the same amount. Leave empty to use the shared price.
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button class="btn btn-primary">Save price</button>
            </div>
        </form>
    </div>
</div>

<?php
portal_foot('<script src="' . e(url('assets/js/admin.js')) . '"></script>');
?>