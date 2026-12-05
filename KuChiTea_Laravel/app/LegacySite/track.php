<?php
/*
 * Order tracking without an account.
 * Customers can find their orders using the tracking number
 * provided after checkout (e.g. K7M2-9QXH).
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orders.php';

// Initialize guest portal
portal_start('guest');

// Retrieve and validate tracking number
$raw = trim((string)($_GET['code'] ?? $_POST['code'] ?? ''));
$code = clean_track_code($raw);

$o = null;
$err = null;

// Find order and limit failed tracking attempts
if ($raw !== '') {

    // Allow only 10 failed attempts within 10 minutes
    $miss = array_values(array_filter(
        $_SESSION['trk_miss'] ?? [],
        fn($t) => $t > time() - 600
    ));

    if (count($miss) >= 10) {
        $err = 'Too many tries. Please wait a few minutes and try again.';
    } else {
        if ($code !== '') {
            $o = q(
                'SELECT o.*, b.name AS branch
                 FROM orders o
                 JOIN branches b ON b.id=o.branch_id
                 WHERE o.track_code=?',
                [$code]
            )->fetch();
        }

        if (!$o) {
            $miss[] = time();
            $err = 'We couldn’t find an order with that tracking number. Check it and try again.';
        }
    }

    $_SESSION['trk_miss'] = $miss;
}

// Handle order cancellation
if ($o && $_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'cancel') {
    if (csrf_ok()) {
        $cerr = set_order_status((int)$o['id'], 'cancelled');
        flash($cerr ? 'danger' : 'success', $cerr ?: 'Your order was cancelled.');
    } else {
        flash('danger', 'Your session expired. Please try again.');
    }

    redirect('track.php?code=' . urlencode($o['track_code']));
}

// Show tracking form if no order is found
if (!$o) {
    $title = 'Track my order';
    include __DIR__ . '/includes/header.php';
    ?>

    <div class="container py-5" style="max-width:620px">
        <div class="panel">
            <h1 class="h3 mb-1">Track my order</h1>

            <p class="text-secondary">
                Type the tracking number you got after placing your order. No account needed.
            </p>

            <?php if ($err): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($err) ?>
                </div>
            <?php endif; ?>

            <form method="get" action="<?= e(url('track.php')) ?>" class="d-flex gap-2">
                <input
                    class="form-control form-control-lg text-uppercase code-input"
                    name="code"
                    value="<?= e($raw) ?>"
                    maxlength="12"
                    placeholder="K7M2-9QXH"
                    autocomplete="off"
                    aria-label="Tracking number"
                    required
                    autofocus
                >

                <button class="btn btn-primary btn-lg">Track</button>
            </form>
        </div>

        <!-- Recently placed orders -->
        <div class="panel mt-4 d-none" id="recentBox">
            <h2 class="h5 mb-3">Orders placed on this device</h2>
            <div id="recentList"></div>
        </div>
    </div>

    <?php
    // Display recent orders saved on the device
    $pageScript = '<script>
    function esc(s){return String(s).replace(/[&<>"\']/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","\'":"&#39;"}[c]})}

    var list=KC.orders();

    if(list.length){
      document.getElementById("recentBox").classList.remove("d-none");

      list.forEach(function(r){
        document.getElementById("recentList").insertAdjacentHTML("beforeend","<a class=\"d-flex justify-content-between align-items-center py-2 border-bottom text-decoration-none\" style=\"border-color:var(--line)!important\" href=\"' . e(url('track.php')) . '?code="+encodeURIComponent(r.code)+"\"><span><b>#"+esc(String(r.queue).padStart(3,"0"))+"</b> · "+esc(r.branch)+"<span class=\"d-block small text-secondary\">"+esc(r.code)+" · "+esc(new Date(r.at).toLocaleString("en-PH",{month:"short",day:"numeric",hour:"numeric",minute:"2-digit"}))+"</span></span><i class=\"bi bi-chevron-right\"></i></a>");
      });
    }
    </script>';

    include __DIR__ . '/includes/footer.php';
    return;
}

// Load order details and queue information
$items = q(
    'SELECT * FROM order_items WHERE order_id=?',
    [$o['id']]
)->fetchAll();

$qi = queue_info($o);

$flow = ['pending', 'accepted', 'preparing', 'ready', 'completed'];
$idx = array_search($o['status'], $flow, true);

$isNew = isset($_GET['new']);

$title = 'Order ' . $o['track_code'];
include __DIR__ . '/includes/header.php';
?>

<div class="container py-5" style="max-width:820px">

    <!-- New order confirmation -->
    <?php if ($isNew): ?>
        <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2"
             role="status">

            <div>
                <b>Order sent!</b>
                Keep your tracking number so you can check this order again anytime<?= $o['customer_name'] ? ', ' . e(explode(' ', $o['customer_name'])[0]) : '' ?>.
            </div>

            <button class="btn btn-sm btn-soft"
                    type="button"
                    id="copyBtn"
                    data-code="<?= e($o['track_code']) ?>">
                <i class="bi bi-clipboard"></i> Copy
            </button>
        </div>
    <?php endif; ?>

    <!-- Queue number and order status -->
    <div class="panel text-center mb-4">

        <div class="text-latte">
            Your queue number at <?= e($o['branch']) ?>
        </div>

        <div class="queue-no">
            #<?= str_pad((string)$o['queue_no'], 3, '0', STR_PAD_LEFT) ?>
        </div>

        <div class="fs-5 mt-1" id="statusLabel">
            <?= e(status_label($o['status'])) ?>
        </div>

        <div class="text-secondary" id="queueLine"></div>

        <div class="mt-3 small text-secondary">
            Tracking number
            <b class="text-light fs-6 ms-1" style="letter-spacing:.08em">
                <?= e($o['track_code']) ?>
            </b>
        </div>

        <div class="small text-secondary mt-2" id="etaNote"></div>
    </div>

    <!-- Order progress steps -->
    <?php if ($o['status'] === 'cancelled'): ?>
        <div class="alert alert-secondary">
            This order was cancelled.
        </div>
    <?php else: ?>
        <div class="steps mb-4" role="list">
            <?php foreach ($flow as $i => $s):
                $cls = $i < $idx ? 'done' : ($i == $idx ? 'now' : '');
            ?>
                <div class="step <?= $cls ?>" role="listitem">
                    <?= e([
                        'pending' => 'Sent',
                        'accepted' => 'Accepted',
                        'preparing' => 'Preparing',
                        'ready' => 'Ready',
                        'completed' => 'Done'
                    ][$s]) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Payment and pager instructions -->
    <?php if ($o['status'] === 'pending'): ?>
        <div class="alert alert-info">
            <i class="bi bi-cash-coin me-1"></i>
            Pay <b><?= money($o['total']) ?></b> at the cashier. We start making your order once you pay.
        </div>

    <?php elseif (in_array($o['status'], ['accepted', 'preparing'], true)): ?>
        <div class="alert alert-info">
            <i class="bi bi-bell me-1"></i>
            Payment received. Your pager buzzes when your order is ready.
        </div>
    <?php endif; ?>

    <!-- Order summary -->
    <div class="panel">

        <h2 class="h5">Order <?= e($o['order_no']) ?></h2>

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

        <!-- Order totals -->
        <dl class="row mb-0 justify-content-end">

            <dt class="col-8 col-md-9 text-end fw-normal">
                Subtotal
            </dt>

            <dd class="col-4 col-md-3 text-end">
                <?= money($o['subtotal']) ?>
            </dd>

            <dt class="col-8 col-md-9 text-end">
                Total
            </dt>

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
    <div class="d-flex gap-2 mt-4">

        <a class="btn btn-soft" href="<?= e(url('track.php')) ?>">
            Track another order
        </a>

        <a class="btn btn-soft"
           href="<?= e(url('menu.php?branch=' . $o['branch_id'])) ?>">
            Order again
        </a>

        <?php if ($o['status'] === 'pending'): ?>
            <form method="post"
                  class="ms-auto"
                  onsubmit="return confirm('Cancel this order?')">

                <?= legacy_legacy_legacy_csrf_field() ?>

                <input type="hidden" name="code" value="<?= e($o['track_code']) ?>">
                <input type="hidden" name="do" value="cancel">

                <button class="btn btn-outline-danger">Cancel order</button>
            </form>
        <?php endif; ?>

    </div>

</div>

<?php
// Configure live order tracking
$live = in_array(
    $o['status'],
    ['pending', 'accepted', 'preparing', 'ready'],
    true
) ? 'true' : 'false';

// Handle cart clearing, tracking history, and live updates
$pageScript = '<script>
' . ($isNew ? 'KC.clear(' . (int)$o['branch_id'] . ');' : '') . '

KC.saveOrder({
    code:' . json_encode($o['track_code']) . ',
    queue:' . (int)$o['queue_no'] . ',
    branch:' . json_encode(
        str_replace('Ku Chí Tea – ', '', $o['branch']),
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
    ) . ',
    at:Date.now()
});

// Copy tracking number
var cb=document.getElementById("copyBtn");

if(cb)cb.addEventListener("click",function(){
    var c=cb.dataset.code;

    (navigator.clipboard?navigator.clipboard.writeText(c):Promise.reject())
    .then(function(){
        cb.textContent="Copied";
    },function(){
        cb.textContent="Select and copy: "+c;
    });
});

// Update queue information
var current=' . json_encode($o['status']) . ';

function line(d){
    var el=document.getElementById("queueLine"),
        nt=document.getElementById("etaNote");

    if(d.status==="ready"){
        el.textContent="Your order is ready. Please get it at the counter.";
        nt.textContent="";
    }
    else if(d.status==="pending"){
        el.textContent="";
        nt.textContent="";
    }
    else if(["accepted","preparing"].indexOf(d.status)>-1){
        el.textContent=d.ahead===0?"You are next":d.ahead+" order"+(d.ahead>1?"s":"")+" ahead of you";
        nt.textContent="";
    }
    else{
        el.textContent="";
        nt.textContent="";
    }
}

// Fetch latest order status
function poll(){
    fetch("' . e(url('api/order_status.php?code=' . urlencode($o['track_code']))) . '")
    .then(function(r){return r.json()})
    .then(function(d){
        if(d.error)return;
        if(d.status!==current){
            location.reload();
            return;
        }
        line(d);
    });
}

// Refresh tracking information every 6 seconds
if(' . $live . '){
    poll();
    setInterval(poll,6000);
}
</script>';

include __DIR__ . '/includes/footer.php';
