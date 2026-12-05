
<?php
require_once __DIR__ . '/includes/bootstrap.php';

portal_start('customer');

$user = require_role(['customer']);

$me = q(
    'SELECT * FROM users WHERE id = ?',
    [$user['id']]
)->fetch();

$orders = q(
    'SELECT o.*, b.name AS branch
     FROM orders o
     JOIN branches b ON b.id = o.branch_id
     WHERE o.user_id = ?
     ORDER BY o.id DESC
     LIMIT 20',
    [$user['id']]
)->fetchAll();

$need = STICKERS_FOR_FREE_DRINK;

$title = 'My account';

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row g-4">

        <!-- Loyalty Sticker Card -->
        <div class="col-lg-5">
            <div class="stamp-card w-100">

                <div class="d-flex justify-content-between mb-3">
                    <b>Sticker card</b>
                    <span class="text-secondary">
                        <?= (int) $me['stickers'] ?> of <?= $need ?>
                    </span>
                </div>

                <div class="stamps">
                    <?php for ($k = 1; $k <= $need; $k++): ?>
                        <div class="stamp <?= $k <= $me['stickers'] ? 'on' : ($k == $need ? 'gift' : '') ?>">
                            <i class="bi <?= $k == $need ? 'bi-gift-fill' : 'bi-cup-straw' ?>"></i>
                        </div>
                    <?php endfor; ?>
                </div>

                <p class="mt-3 mb-0">
                    <?php if ($me['free_drinks'] > 0): ?>
                        <span class="text-leaf">
                            <i class="bi bi-gift-fill"></i>
                            You have
                            <b><?= (int) $me['free_drinks'] ?></b>
                            free drink<?= $me['free_drinks'] > 1 ? 's' : '' ?>.
                            Tick “use a free drink” at checkout.
                        </span>
                    <?php else: ?>
                        <span class="text-secondary">
                            <?= max(0, $need - (int) $me['stickers']) ?>
                            more drink<?= ($need - $me['stickers']) > 1 ? 's' : '' ?>
                            until your free one.
                        </span>
                    <?php endif; ?>
                </p>

            </div>

            <!-- Customer Information -->
            <div class="panel mt-4">
                <h2 class="h5">
                    <?= e($me['name']) ?>
                </h2>

                <div class="text-secondary">
                    <?= e($me['email']) ?>
                </div>

                <a class="btn btn-primary mt-3"
                   href="<?= e(url('index.php#branches')) ?>">
                    Order now
                </a>
            </div>
        </div>

        <!-- Recent Orders -->
        <div class="col-lg-7">
            <div class="panel">

                <h2 class="h5 mb-3">Recent orders</h2>

                <?php if (!$orders): ?>

                    <p class="text-secondary mb-0">
                        No orders yet. Pick a branch and place your first one.
                    </p>

                <?php else: ?>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">

                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Branch</th>
                                    <th>Status</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($orders as $o): ?>
                                    <tr>
                                        <td>
                                            #<?= str_pad((string) $o['queue_no'], 3, '0', STR_PAD_LEFT) ?>

                                            <div class="small text-secondary">
                                                <?= e(date('M j, g:i A', strtotime($o['created_at']))) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <?= e(str_replace('Ku Chí Tea – ', '', $o['branch'])) ?>
                                        </td>

                                        <td>
                                            <span class="badge badge-soft">
                                                <?= e(status_label($o['status'])) ?>
                                            </span>
                                        </td>

                                        <td class="text-end">
                                            <?= money($o['total']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>

                        </table>
                    </div>

                <?php endif; ?>

            </div>
        </div>

    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
