<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/portal_layout.php';
portal_start('staff');
$user = require_role(['staff']);
$bid = (int)$user['branch_id'];
$branch = q('SELECT * FROM branches WHERE id=?', [$bid])->fetch();
if (!$branch) { exit('Your account is not assigned to a branch yet. Ask an administrator to assign one.'); }
$tab = ($_GET['tab'] ?? 'queue') === 'stock' ? 'stock' : 'queue';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    if (post('do') === 'status') {
        $err = set_order_status((int)$_POST['order'], post('to'), $bid);
        if ($err) flash('danger', $err);
        elseif (post('to') === 'accepted') {
            $paid = q('SELECT * FROM orders WHERE id=?', [(int)$_POST['order']])->fetch();
            flash('success', 'Payment recorded for #' . str_pad((string)$paid['queue_no'], 3, '0', STR_PAD_LEFT) . '. Give the customer a pager (and a sticker card if they want one).');
        }
        redirect('staff/index.php');
    }
    if (post('do') === 'stock') {
        $pid = (int)$_POST['product'];
        if (!q('SELECT p.id FROM products p LEFT JOIN branch_products bp ON bp.product_id=p.id AND bp.branch_id=? WHERE p.id=? AND p.active=1 AND (p.branch_id IS NULL OR p.branch_id=?) AND COALESCE(bp.hidden,0)=0', [$bid, $pid, $bid])->fetch()) redirect('staff/index.php?tab=stock');
        if (q('SELECT 1 FROM branch_product_off WHERE branch_id=? AND product_id=?', [$bid, $pid])->fetch()) { q('DELETE FROM branch_product_off WHERE branch_id=? AND product_id=?', [$bid, $pid]); $a = 'available'; }
        else { q('INSERT INTO branch_product_off(branch_id,product_id) VALUES(?,?)', [$bid, $pid]); $a = 'sold out'; }
        log_action('availability', 'Product #' . $pid . ' marked ' . $a . ' at ' . $branch['name']);
        redirect('staff/index.php?tab=stock');
    }
}
$nav = ['index.php' => ['list-check', 'Order queue'], 'index.php?tab=stock' => ['box-seam', 'Stock']];
portal_head('Order queue', $tab === 'stock' ? 'index.php?tab=stock' : 'index.php', $nav);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div><h1 class="h3 mb-0"><?= e($branch['name']) ?></h1><div class="text-secondary"><?= $tab === 'stock' ? 'Mark what’s sold out. Customers see changes right away.' : 'Today’s orders. This page refreshes every 15 seconds.' ?></div></div>
  <div class="nav nav-pills"><a class="nav-link <?= $tab === 'queue' ? 'active' : '' ?>" href="index.php">Queue</a><a class="nav-link <?= $tab === 'stock' ? 'active' : '' ?>" href="index.php?tab=stock">Stock</a></div>
</div>
<?php if ($tab === 'queue'):
  $cols = ['pending' => ['Unpaid · at cashier', ['accepted' => 'Payment received', 'cancelled' => 'Decline']], 'accepted' => ['Paid · in queue', ['preparing' => 'Start preparing']], 'preparing' => ['Preparing', ['ready' => 'Mark ready']], 'ready' => ['Ready for pickup', ['completed' => 'Handed over']]];
  $orders = q("SELECT o.*, o.customer_name AS customer FROM orders o WHERE o.branch_id=? AND DATE(o.created_at)=CURDATE() AND o.status IN ('pending','accepted','preparing','ready') ORDER BY o.id", [$bid])->fetchAll();
  $items = []; foreach (q('SELECT i.* FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.branch_id=? AND DATE(o.created_at)=CURDATE()', [$bid])->fetchAll() as $i) $items[$i['order_id']][] = $i;
  $done = q("SELECT COUNT(*) c, COALESCE(SUM(total),0) t FROM orders WHERE branch_id=? AND status='completed' AND DATE(completed_at)=CURDATE()", [$bid])->fetch();
?>
  <div class="row g-3 mb-4"><div class="col-6 col-md-3"><div class="kpi"><div class="v"><?= count($orders) ?></div><div class="l">Open orders</div></div></div>
    <div class="col-6 col-md-3"><div class="kpi"><div class="v"><?= (int)$done['c'] ?></div><div class="l">Completed today</div></div></div>
    <div class="col-12 col-md-3"><div class="kpi"><div class="v"><?= money($done['t']) ?></div><div class="l">Sales today (this branch)</div></div></div></div>
  <div class="kanban">
  <?php foreach ($cols as $st => [$label, $acts]): $list = array_filter($orders, fn($o) => $o['status'] === $st); ?>
    <div class="kcol"><h2 class="h6 mb-3"><?= e($label) ?> <span class="badge badge-soft"><?= count($list) ?></span></h2>
      <?php if (!$list): ?><div class="text-secondary small">Nothing here.</div><?php endif; ?>
      <?php foreach ($list as $o): ?>
        <div class="ocard"><div class="d-flex justify-content-between align-items-start"><div class="qn">#<?= str_pad((string)$o['queue_no'], 3, '0', STR_PAD_LEFT) ?></div><div class="text-end small text-secondary"><?= e(date('g:i A', strtotime($o['created_at']))) ?><br><?= e($o['customer'] ?: 'Guest') ?></div></div>
          <ul class="list-unstyled small my-2"><?php foreach ($items[$o['id']] ?? [] as $i): ?><li><?= (int)$i['qty'] ?> × <?= e($i['name']) ?><?= $i['options'] ? ' <span class="text-secondary">(' . e($i['options']) . ')</span>' : '' ?></li><?php endforeach; ?></ul>
          <?php if ($o['notes']): ?><div class="small text-caramel mb-2"><i class="bi bi-chat-left-text"></i> <?= e($o['notes']) ?></div><?php endif; ?>
          <div class="d-flex justify-content-between mb-2"><b><?= money($o['total']) ?></b></div>
          <form method="post" class="d-flex gap-2 flex-wrap"><?= legacy_legacy_legacy_csrf_field() ?><input type="hidden" name="do" value="status"><input type="hidden" name="order" value="<?= (int)$o['id'] ?>">
            <?php foreach ($acts as $to => $txt): ?><button name="to" value="<?= e($to) ?>" class="btn btn-sm <?= $to === 'cancelled' ? 'btn-outline-danger' : 'btn-primary' ?>" <?= $to === 'cancelled' ? 'onclick="return confirm(\'Decline this order?\')"' : '' ?>><?= e($txt) ?></button><?php endforeach; ?></form>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php else:
  $prods = q('SELECT p.id,p.name,p.tone,c.name AS cat,(SELECT COUNT(*) FROM branch_product_off o WHERE o.product_id=p.id AND o.branch_id=?) AS off FROM products p LEFT JOIN categories c ON c.id=p.category_id LEFT JOIN branch_products bp ON bp.product_id=p.id AND bp.branch_id=? WHERE p.active=1 AND (p.branch_id IS NULL OR p.branch_id=?) AND COALESCE(bp.hidden,0)=0 ORDER BY c.sort,p.name', [$bid, $bid, $bid])->fetchAll();
?>
  <div class="panel">
    <div class="row g-2 mb-3 align-items-center no-print">
      <div class="col-12 col-lg-5">
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-search"></i></span>
          <input type="search" id="stockSearch" class="form-control" placeholder="Search product or category…" autocomplete="off" aria-label="Search products">
        </div>
      </div>
      <div class="col-12 col-sm-6 col-lg-3">
        <select id="stockCat" class="form-select" aria-label="Filter by category">
          <option value="">All categories</option>
          <?php foreach (array_values(array_unique(array_filter(array_column($prods, 'cat')))) as $cn): ?><option value="<?= e(mb_strtolower($cn)) ?>"><?= e($cn) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-sm-6 col-lg-4">
        <div class="btn-group w-100" role="group" id="stockFilter" aria-label="Filter by status">
          <button type="button" class="btn btn-sm btn-primary" data-f="all">All</button>
          <button type="button" class="btn btn-sm btn-soft" data-f="on">Available</button>
          <button type="button" class="btn btn-sm btn-soft" data-f="off">Sold out</button>
        </div>
      </div>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Product</th><th>Category</th><th>Status</th><th></th></tr></thead><tbody id="stockBody">
    <?php foreach ($prods as $p): ?><tr data-name="<?= e(mb_strtolower($p['name'] . ' ' . ($p['cat'] ?? ''))) ?>" data-off="<?= $p['off'] ? 1 : 0 ?>" data-n="<?= e(mb_strtolower($p['name'])) ?>" data-cat="<?= e(mb_strtolower($p['cat'] ?? '')) ?>" class="<?= $p['off'] ? 'is-off' : '' ?>"><td><div class="d-flex align-items-center gap-3"><?php $ph = product_photo($p['name']); ?><span class="stock-thumb" style="--tone:<?= e($p['tone']) ?>"><?php if ($ph): ?><img src="<?= e($ph) ?>" alt="<?= e($p['name']) ?>" loading="lazy"><?php else: ?><i class="bi bi-cup-straw"></i><?php endif; ?></span><span class="fw-semibold"><?= e($p['name']) ?></span></div></td><td class="text-secondary"><?= e($p['cat']) ?></td>
      <td><?= $p['off'] ? '<span class="badge text-bg-secondary">Sold out</span>' : '<span class="badge text-bg-success">Available</span>' ?></td>
      <td class="text-end"><form method="post"><?= legacy_legacy_legacy_csrf_field() ?><input type="hidden" name="do" value="stock"><input type="hidden" name="product" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-soft"><?= $p['off'] ? 'Mark available' : 'Mark sold out' ?></button></form></td></tr><?php endforeach; ?>
    <tr id="stockNone" hidden><td colspan="4" class="text-secondary text-center py-4">No products match your search.</td></tr>
  </tbody></table></div></div>
<?php endif;
$stockJs = <<<'JS'
<script>
(function(){
  var q=document.getElementById('stockSearch'); if(!q) return;
  var rows=[].slice.call(document.querySelectorAll('#stockBody tr[data-name]')),
      none=document.getElementById('stockNone'),
      btns=[].slice.call(document.querySelectorAll('#stockFilter button')),
      tb=document.getElementById('stockBody'), catSel=document.getElementById('stockCat'),
      f='all', KEY='kcStockSearch';
  function apply(){
    var t=q.value.trim().toLowerCase(), shown=0;
    rows.forEach(function(r){
      var ok=(!t||r.dataset.name.indexOf(t)>-1)&&(!catSel.value||r.dataset.cat===catSel.value)&&(f==='all'||(f==='off'&&r.dataset.off==='1')||(f==='on'&&r.dataset.off==='0'));
      r.hidden=!ok; if(ok) shown++;
    });
    none.hidden=shown>0;
    btns.forEach(function(b){ var on=b.dataset.f===f; b.classList.toggle('btn-primary',on); b.classList.toggle('btn-soft',!on); });
    try{ sessionStorage.setItem(KEY,JSON.stringify({t:q.value,f:f,c:catSel.value})); }catch(e){}
  }
  q.addEventListener('input',apply); catSel.addEventListener('change',apply);
  btns.forEach(function(b){ b.addEventListener('click',function(){ f=b.dataset.f; apply(); }); });
  /* keep the search after pressing "Mark sold out" (the page reloads) */
  try{ var s=JSON.parse(sessionStorage.getItem(KEY)||'null'); if(s){ q.value=s.t||''; f=s.f||'all'; catSel.value=s.c||''; if(catSel.selectedIndex<0) catSel.value=''; } }catch(e){}
  apply();
})();
</script>
JS;
portal_foot($tab === 'queue' ? '<script>setTimeout(function(){location.reload()},15000)</script>' : $stockJs);