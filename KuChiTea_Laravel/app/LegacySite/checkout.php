
<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orders.php';

portal_start('guest');

// Get active branch.
$branch = q(
    'SELECT * FROM branches WHERE id = ? AND active = 1',
    [(int) ($_GET['branch'] ?? $_POST['branch'] ?? 0)]
)->fetch();

if (!$branch) {
    legacy_redirect('index.php#branches');
}

// Only customers who scanned the café's QR can order.
qr_gate($branch);

// Process checkout form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_ok()) {
        flash('danger', 'Your session expired. Please try again.');
        legacy_redirect('checkout.php?branch=' . $branch['id']);
    }

    // Validate CAPTCHA on the server.
    if (!captcha_ok()) {
        flash('danger', captcha_error());
        legacy_redirect('checkout.php?branch=' . $branch['id']);
    }

    $cart = json_decode((string) ($_POST['cart_json'] ?? '[]'), true);
    $custName = mb_substr(post('customer_name'), 0, 60);

    // Validate and calculate cart prices.
    $priced = price_cart(
        (int) $branch['id'],
        is_array($cart) ? $cart : []
    );

    if (isset($priced['error'])) {
        flash('danger', $priced['error']);
    } else {

        // Place customer order.
        $placed = place_order(
            (int) $branch['id'],
            $priced,
            post('notes'),
            $custName
        );

        // Record order activity.
        log_action(
            'order_placed',
            $placed['order_no'] . ' ' . money($priced['total']) . ' at ' . $branch['name'],
            [
                'id' => null,
                'name' => $custName !== '' ? $custName : 'guest',
                'role' => 'guest',
                'branch_id' => (int) $branch['id']
            ],
            (int) $branch['id']
        );

        // Go to the order tracking page.
        legacy_redirect(
            'order.php?k=' . urlencode($placed['track']) . '&new=1'
        );
    }
}

$title = 'Checkout';

include __DIR__ . '/includes/header.php';
?>

<div class="container py-5">

    <h1 class="h2 mb-1">Checkout</h1>

    <p class="text-secondary mb-4">
        Ordering from
        <b class="text-light"><?= e($branch['name']) ?></b>.

        <a href="<?= e(url('menu.php?branch=' . $branch['id'])) ?>">
            Edit cart
        </a>
    </p>

    <form method="post" id="coForm" class="row g-4">

        <?= legacy_legacy_legacy_csrf_field() ?>

        <input
            type="hidden"
            name="branch"
            value="<?= (int) $branch['id'] ?>"
        >

        <input
            type="hidden"
            name="cart_json"
            id="cartJson"
        >

        <div class="col-lg-7">
            <div class="panel">

                <h2 class="h5 mb-3">Your items</h2>

                <div id="lines"></div>

                <div class="mt-4">
                    <label class="form-label" for="customer_name">
                        Name for the order
                        <span class="text-secondary fw-normal">
                            (optional)
                        </span>
                    </label>

                    <input
                        class="form-control"
                        id="customer_name"
                        name="customer_name"
                        maxlength="60"
                        autocomplete="given-name"
                        value="<?= e(post('customer_name')) ?>"
                        placeholder="So the crew can call you when it’s ready"
                    >
                </div>

                <div class="mt-3">
                    <label class="form-label" for="notes">
                        Notes for the crew (optional)
                    </label>

                    <input
                        class="form-control"
                        id="notes"
                        name="notes"
                        maxlength="200"
                        placeholder="e.g. no straw, please pack separately"
                    >
                </div>

            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel">

                <h2 class="h5 mb-3">Order summary</h2>

                <dl class="row mb-0">

                    <dt class="col-6 fw-normal">
                        Subtotal
                    </dt>

                    <dd class="col-6 text-end" id="sSub">
                        ₱0.00
                    </dd>

                    <dt class="col-6 fs-5">
                        Total
                    </dt>

                    <dd class="col-6 text-end fs-4 fw-bold text-caramel" id="sTotal">
                        ₱0.00
                    </dd>

                </dl>

                <hr class="my-3" style="border-color:var(--line);opacity:1">

                <script>
                    var kcCaptchaPassed = false;

                    function kcUpdatePlaceButton() {
                        var button = document.getElementById("placeBtn");
                        var cartInput = document.getElementById("cartJson");

                        if (!button || !cartInput) return;

                        var hasCart = false;

                        try {
                            var cart = JSON.parse(cartInput.value || "[]");
                            hasCart = Array.isArray(cart) && cart.length > 0;
                        } catch (error) {
                            hasCart = false;
                        }

                        button.disabled = !(hasCart && kcCaptchaPassed);
                    }

                    function kcCaptchaOk() {
                        var answer = document.getElementById("kcAnswer");

                        if (answer && answer.value.trim() === "") {
                            kcCaptchaPassed = false;
                        } else {
                            kcCaptchaPassed = true;
                        }

                        kcUpdatePlaceButton();
                    }

                    function kcCaptchaOff() {
                        kcCaptchaPassed = false;
                        kcUpdatePlaceButton();
                    }
                </script>

                <!-- Google reCAPTCHA widget -->
                <?= captcha_html(true) ?>

                <button
                    class="btn btn-primary btn-lg w-100 mt-3"
                    id="placeBtn"
                    type="submit"
                    disabled
                >
                    Place order
                </button>

                <p class="small text-secondary mt-2 mb-0">
                    No account needed and no online payment.
                    You’ll get a queue number, then pay at the cashier.
                    The cashier gives you a pager that buzzes when your
                    order is ready.
                </p>

            </div>
        </div>

    </form>
</div>

<?php

$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$checkoutJs = <<<'JS'
<script>

var BRANCH = __BRANCH__;
var MENU_URL = __MENU_URL__;

function esc(s) {
    return String(s).replace(/[&<>"']/g, function(c) {
        return {"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c];
    });
}

var items = KC.get(BRANCH);
var lines = document.getElementById("lines");
var sub = 0;

if (!items.length) {
    lines.innerHTML = '<p class="text-secondary">Your cart is empty. <a href="' + esc(MENU_URL) + '">Back to the menu</a></p>';
}

items.forEach(function(it) {
    sub += it.price * it.qty;

    var info = [it.size, it.sugar, it.ice].filter(Boolean).concat(it.addonNames || []).join(", ");

    lines.insertAdjacentHTML("beforeend",
        '<div class="py-3 border-bottom" style="border-color:var(--line)!important">' +
            '<div class="d-flex justify-content-between gap-3">' +
                '<div>' + it.qty + ' × <b>' + esc(it.name) + '</b>' +
                    '<div class="small text-secondary">' + esc(info) + '</div></div>' +
                '<div class="fw-semibold">' + KC.peso(it.price * it.qty) + '</div>' +
            '</div>' +
        '</div>'
    );
});

// Data sent to the server.
document.getElementById("cartJson").value = JSON.stringify(items);

document.getElementById("sSub").textContent = KC.peso(sub);
document.getElementById("sTotal").textContent = KC.peso(sub);

// Update button after the cart has loaded.
kcUpdatePlaceButton();

</script>
JS;

$pageScript = str_replace(
    ['__BRANCH__', '__MENU_URL__'],
    [
        (int) $branch['id'],
        json_encode(url('menu.php?branch=' . $branch['id']), $jsFlags),
    ],
    $checkoutJs
);

include __DIR__ . '/includes/footer.php';

?>
