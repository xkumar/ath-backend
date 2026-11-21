<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mock bank</title>
<style>body{font-family:Inter,Arial,sans-serif;background:#f4f4f2;margin:0;padding:32px 16px;color:#1a1a1a}.c{max-width:440px;margin:0 auto;background:#fff;border-radius:16px;padding:28px}h1{font-size:20px;margin:0 0 4px}p{margin:0 0 16px;color:#555}b{color:#111}button{display:block;width:100%;margin:8px 0 0;padding:12px;border-radius:10px;border:0;font:600 15px Inter,Arial;cursor:pointer}.ok{background:#efbf04}.no{background:#eee}.warn{font-size:12px;color:#b3261e;margin-top:16px}</style></head>
<body><div class="c"><h1>Mock bank payment page</h1><p>Development only. Pretend to be the customer.</p>
<p>Order <b>{{ $p->reference }}</b><br>Amount <b>USD {{ number_format($p->total_cents / 100, 2) }}</b></p>
<form method="post" action="{{ url('/mock-pay/'.$p->reference) }}">@csrf
<button class="ok" name="outcome" value="paid">Pay successfully</button>
<button class="no" name="outcome" value="failed">Card declined</button>
<button class="no" name="outcome" value="cancelled">Cancel</button></form>
<p class="warn">This page does not exist when the real bank is switched on.</p></div></body></html>
