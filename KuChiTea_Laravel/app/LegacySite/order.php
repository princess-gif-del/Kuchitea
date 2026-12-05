<?php
/*
 * Customer order slip.
 * Displays the queue number and order details.
 * Payment is made at the cashier, who provides a wireless pager.
 * The private key (k=...) in the link identifies the order.
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orders.php';

// Initialize guest portal
portal_start('guest');

// Retrieve order using private tracking key
$key = clean_track_code(trim((string)($_GET['k'] ?? $_POST['k'] ?? '')));

$o = $key === '' ? false : q(
    'SELECT o.*, b.name AS branch
     FROM orders o
     JOIN branches b ON b.id=o.branch_id
     WHERE o.track_code=?',
    [$key]
)->fetch();

// Redirect if order does not exist
if (!$o) {
    flash('info', 'We couldn’t find that order. Place a new one by choosing a branch.');
    redirect('index.php#branches');
}

// Handle order cancellation while unpaid
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'cancel') {
    if (csrf_ok()) {
        $cerr = set_order_status((int)$o['id'], 'cancelled');
        flash($cerr ? 'danger' : 'success', $cerr ?: 'Your order was cancelled.');
    } else {
        flash('danger', 'Your session expired. Please try again.');
    }

    redirect('order.php?k=' . urlencode($o['track_code']));
}

// Load order details
$items = q(
    'SELECT * FROM order_items WHERE order_id=?',
    [$o['id']]
)->fetchAll();

$qno = '#' . str_pad((string)$o['queue_no'], 3, '0', STR_PAD_LEFT);
$isNew = isset($_GET['new']);

$title = 'Order ' . $qno;
include __DIR__ . '/includes/header.php';
?>

<div class="container py-4 py-md-5" style="max-width:820px">

    <!-- Order confirmation message -->
    <?php if ($isNew): ?>
        <div class="alert alert-success" role="status">
            <b>Order sent!</b>
            <?= $o['customer_name']
                ? ' Thank you, ' . e(explode(' ', $o['customer_name'])[0]) . '.'
                : '' ?>
        </div>
    <?php endif; ?>

    <!-- Queue number and payment instructions -->
    <div class="panel text-center mb-4">

        <div class="text-latte">
            Your queue number at <?= e($o['branch']) ?>
        </div>

        <div class="queue-no"><?= e($qno) ?></div>

        <?php if ($o['status'] === 'cancelled'): ?>
            <div class="fs-5 mt-2">This order was cancelled.</div>
        <?php else: ?>
            <div class="fs-5 mt-2">
                Pay <b class="text-caramel"><?= money($o['total']) ?></b> at the cashier
            </div>

            <div class="text-secondary small mt-1">
                We start making your order once you pay.
            </div>

            <div class="alert alert-info mt-3 mb-0 text-start small">
                <i class="bi bi-bell me-1"></i>
                You'll get a <b>pager</b> after paying. It buzzes when your order is ready.
            </div>
        <?php endif; ?>

    </div>

    <!-- Order summary -->
    <div class="panel">

        <h2 class="h5">Order <?= e($o['order_no']) ?></h2>

        <div class="table-responsive">
            <table class="table mb-3">
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td>
                                <?= (int)$it['qty'] ?> ×
                                <b><?= e($it['name']) ?></b>

                                <?= $it['options']
                                    ? '<div class="small text-secondary">' . e($it['options']) . '</div>'
                                    : '' ?>
                            </td>

                            <td class="text-end">
                                <?= money($it['price'] * $it['qty']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Order totals -->
        <dl class="row mb-0 justify-content-end">
            <dt class="col-8 col-md-9 text-end fw-normal">Subtotal</dt>
            <dd class="col-4 col-md-3 text-end">
                <?= money($o['subtotal']) ?>
            </dd>

            <dt class="col-8 col-md-9 text-end">Total</dt>
            <dd class="col-4 col-md-3 text-end fw-bold text-caramel">
                <?= money($o['total']) ?>
            </dd>
        </dl>

        <?php if ($o['notes']): ?>
            <p class="small text-secondary mt-3 mb-0">
                Note: <?= e($o['notes']) ?>
            </p>
        <?php endif; ?>

    </div>

    <!-- Order actions -->
    <div class="d-flex flex-wrap gap-2 mt-4">

        <a class="btn btn-soft"
           href="<?= e(url('menu.php?branch=' . $o['branch_id'])) ?>">
            Order again
        </a>

        <?php if ($o['status'] === 'pending'): ?>
            <form method="post" id="cancelForm" class="ms-auto"
                  onsubmit="return confirm('Cancel this order?')">

                <?= legacy_legacy_legacy_csrf_field() ?>

                <input type="hidden" name="k" value="<?= e($o['track_code']) ?>">
                <input type="hidden" name="do" value="cancel">

                <button class="btn btn-outline-danger">Cancel order</button>
            </form>
        <?php endif; ?>

    </div>

</div>

<?php
// Clear cart after successfully placing a new order
$pageScript = '<script>
' . ($isNew ? 'KC.clear(' . (int)$o['branch_id'] . ');' : '') . '
</script>';

include __DIR__ . '/includes/footer.php';
