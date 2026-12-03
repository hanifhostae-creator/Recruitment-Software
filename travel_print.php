<?php
// Printable travel sheet: "client" = statement for the customer (no costs), "internal" = costing sheet with profit.
require __DIR__ . '/inc/boot.php';
require_module('travel');
$b = row('SELECT * FROM travel_bookings WHERE id=? AND archived=0', [(int)g('id')]);
if (!$b) { http_response_code(404); exit('Booking not found.'); }
$internal = g('kind') === 'internal';
$invoice = g('kind') === 'invoice';
if ($invoice && !$b['invoice_no']) { redirect(ent_url('travel_bookings', $b['id'])); }
$brand = travel_brand();
audit('print', 'travel_bookings', $b['id'], null, ['kind' => $internal ? 'internal' : ($invoice ? 'invoice' : 'client')]);
$items = rows('SELECT * FROM travel_items WHERE booking_id=? AND archived=0 ORDER BY id', [$b['id']]);
$m = travel_money($b); $net = $m['sale'] - $m['vat'];
$cur = setting('currency', 'AED');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($invoice ? 'Invoice ' . $b['invoice_no'] : (($internal ? 'Costing sheet ' : 'Statement ') . $b['ref_no'])) ?></title>
<style>
body{font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0f1a3a;margin:0;background:#eef1f7}
.page{max-width:820px;margin:24px auto;background:#fff;padding:36px 40px;border-radius:14px;box-shadow:0 10px 30px -18px rgba(15,26,58,.4)}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:3px solid #3d6bff;padding-bottom:16px;margin-bottom:20px}
.top img{width:54px;height:54px;border-radius:50%}.co{display:flex;gap:12px;align-items:center}.co b{font-size:17px;display:block}.co small,.muted{color:#78819c}
h1{font-size:20px;margin:0 0 4px;text-align:right}.ref{font-family:ui-monospace,monospace;color:#3d6bff}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:8px 30px;margin-bottom:18px}.grid div span{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#78819c}
table{width:100%;border-collapse:collapse;margin:8px 0 16px}th{background:#f3f5fa;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#56607e;padding:8px}td{padding:8px;border-bottom:1px solid #e4e8f1;vertical-align:top}
td.n,th.n{text-align:right;white-space:nowrap}tr.t td{font-weight:700;border-top:2px solid #0f1a3a;border-bottom:0}
.sum{margin-left:auto;width:320px}.sum div{display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid #eef1f7}.sum .big{font-size:17px;font-weight:800;border-bottom:0}.good{color:#16a673}.bad{color:#e0445f}
.foot{margin-top:28px;font-size:12px;color:#78819c;text-align:center}.bar{max-width:820px;margin:16px auto 0;text-align:right}.bar button{font:600 14px system-ui;padding:9px 16px;border-radius:10px;border:0;background:#3d6bff;color:#fff;cursor:pointer}
.tag{display:inline-block;background:#fdf2dd;color:#b26b00;font-size:11px;font-weight:700;padding:2px 8px;border-radius:99px;text-transform:uppercase;letter-spacing:.06em}
@media print{body{background:#fff}.page{box-shadow:none;margin:0;max-width:none;border-radius:0;padding:10px 0}.bar{display:none}}
</style></head><body>
<div class="bar"><button type="button" id="pr">Print / Save as PDF</button></div>
<div class="page">
<div class="top"><div class="co"><img src="assets/img/rh-mark.png" alt=""><div><b><?= e($brand['name']) ?></b><small><?= e(implode(' · ', array_filter([$brand['address'], $brand['phone'], $brand['email'], $brand['website']]))) ?><?= $brand['trn'] ? '<br>TRN ' . e($brand['trn']) : '' ?></small></div></div>
<div><h1><?= $internal ? 'Costing sheet' : ($invoice ? ($m['vat'] ? 'Tax invoice' : 'Invoice') : 'Travel statement') ?></h1><div style="text-align:right"><span class="ref"><?= e($invoice ? $b['invoice_no'] : $b['ref_no']) ?></span><br><small class="muted"><?= e(dfmt($invoice ? $b['invoice_date'] : today())) ?><?= $invoice ? ' · Booking ' . e($b['ref_no']) : '' ?></small><?= $internal ? '<br><span class="tag">Internal — do not give to the client</span>' : '' ?></div></div></div>
<div class="grid">
<div><span><?= $invoice ? 'Bill to' : 'Client' ?></span><b><?= e($b['customer']) ?></b><?= $b['phone'] ? '<br>' . e($b['phone']) : '' ?><?= !empty($b['email']) ? '<br>' . e($b['email']) : '' ?></div>
<div><span>Service</span><?= e($b['service'] ?: '—') ?><?= $b['destination'] ? ' · ' . e($b['destination']) : '' ?></div>
<div><span>Travel date</span><?= e(dfmt($b['travel_date'])) ?><?= $b['return_date'] ? ' – ' . e(dfmt($b['return_date'])) : '' ?> · <?= (int)$b['pax'] ?> traveller<?= (int)$b['pax'] === 1 ? '' : 's' ?></div>
<div><span>Booking reference</span><?= e($b['booking_ref'] ?: '—') ?></div>
</div>
<table><thead><tr><th>Item</th><th>Description</th><th class="n">Qty</th><th class="n">Price</th><?= $m['vat'] ? '<th class="n">VAT</th>' : '' ?><th class="n">Total</th><?= $internal ? '<th class="n">Our cost</th><th class="n">Profit</th>' : '' ?></tr></thead><tbody>
<?php $tot = ['total' => 0, 'cost' => 0, 'profit' => 0, 'vat' => 0];
foreach ($items as $it) { $l = travel_line($it); foreach ($tot as $k => $v) $tot[$k] += $l[$k];
  echo '<tr><td><b>' . e($it['item_type']) . '</b></td><td>' . e($it['description']) . ($internal && $it['supplier'] ? '<br><small class="muted">' . e($it['supplier']) . '</small>' : '') . '</td><td class="n">' . rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.') . '</td><td class="n">' . money($it['sale_price']) . '</td>'
    . ($m['vat'] ? '<td class="n">' . ($l['vat'] ? money($l['vat']) : '—') . '</td>' : '') . '<td class="n">' . money($l['total']) . '</td>' . ($internal ? '<td class="n">' . money($l['cost']) . '</td><td class="n ' . ($l['profit'] >= 0 ? 'good' : 'bad') . '">' . money($l['profit']) . '</td>' : '') . '</tr>'; }
if (!$items) echo '<tr><td><b>' . e($b['service'] ?: 'Travel') . '</b></td><td>' . e($b['details'] ?: $b['destination']) . '</td><td class="n">' . (int)$b['pax'] . '</td><td class="n">—</td>' . ($m['vat'] ? '<td></td>' : '') . '<td class="n">' . money($b['sale_price']) . '</td>' . ($internal ? '<td class="n">' . money($b['supplier_cost']) . '</td><td class="n">' . money($b['sale_price'] - $b['supplier_cost']) . '</td>' : '') . '</tr>';
?>
</tbody></table>
<div class="sum">
<?php if ($m['vat']): ?><div><span>Amount before VAT</span><b><?= money($net) ?></b></div><div><span>VAT</span><b><?= money($m['vat']) ?></b></div><?php endif; ?>
<div class="big"><span>Total</span><span><?= money($m['sale']) ?></span></div>
<div><span>Paid</span><b class="good"><?= money($m['in']) ?></b></div>
<div class="big"><span>Balance due</span><span class="<?= $m['owes'] > 0.004 ? 'bad' : 'good' ?>"><?= money(max(0, $m['owes'])) ?></span></div>
<?php if ($internal): ?>
<div style="margin-top:10px"><span>Supplier cost</span><b><?= money($b['supplier_cost']) ?></b></div>
<?php if ((float)$b['other_costs']): ?><div><span>Other costs</span><b><?= money($b['other_costs']) ?></b></div><?php endif; ?>
<?php if ((float)$b['card_fee']): ?><div><span>Card / bank charges</span><b><?= money($b['card_fee']) ?></b></div><?php endif; ?>
<div><span>Paid to suppliers</span><b><?= money($m['out']) ?></b></div><div><span>Still to pay suppliers</span><b><?= money(max(0, $m['payable'])) ?></b></div>
<div class="big"><span>Profit</span><span class="<?= $m['margin'] >= 0 ? 'good' : 'bad' ?>"><?= money($m['margin']) ?> · <?= $net > 0 ? round($m['margin'] / $net * 100) : 0 ?>%</span></div>
<?php endif; ?>
</div>
<?php if (!$internal && $brand['bank']): ?><div style="margin-top:18px;padding:12px 14px;border:1px solid #e4e8f1;border-radius:10px;white-space:pre-line;font-size:13px"><b>Payment details</b><br><?= e($brand['bank']) ?></div><?php endif; ?>
<div class="foot"><?= e($brand['note'] ?: 'Thank you for travelling with us.') ?> <?= $internal ? 'Prepared by ' . e(me()['name']) . ' · ' . e(dtfmt(now())) : 'Amounts in ' . e($cur) . '.' ?></div>
</div>
<script nonce="<?= csp_nonce() ?>">document.getElementById('pr').addEventListener('click',function(){window.print();});</script>
</body></html>
