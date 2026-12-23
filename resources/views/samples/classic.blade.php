@php($money = fn (int $c) => '$'.number_format($c / 100, 2))
<style>body{font:12px Helvetica;color:#222}h1{font-size:22px;margin:0 0 4px}table{width:100%;border-collapse:collapse;margin-top:26px}th,td{padding:6px 4px;text-align:left;border-bottom:1px solid #bbb}.n{text-align:right}.t td{border:0}</style>
<h1>{{ $invoice['vendor_name'] }}</h1>
<div>Tax ID: {{ $invoice['tax_id'] }}</div>
<h2>Invoice</h2>
@if ($invoice['invoice_number'])<div>Invoice No: {{ $invoice['invoice_number'] }}</div>@endif
<div>Invoice Date: {{ date('M j, Y', strtotime($invoice['invoice_date'])) }}</div>
<div>Due Date: {{ date('M j, Y', strtotime($invoice['due_date'])) }}</div>
@if ($invoice['po_number'])<div>PO Number: {{ $invoice['po_number'] }}</div>@endif
<p>Bill to Harbor Supply Co., 200 Pier Road, Tacoma WA</p>
<table>
    <tr><th>Item</th><th>Description</th><th class="n">Qty</th><th class="n">Unit price</th><th class="n">Amount</th></tr>
    @foreach ($invoice['lines'] as $line)
        <tr><td>{{ $line['sku'] }}</td><td>{{ $line['description'] }}</td><td class="n">{{ $line['quantity'] }}</td><td class="n">{{ $money($line['unit_price']) }}</td><td class="n">{{ $money($line['amount']) }}</td></tr>
    @endforeach
    <tr class="t"><td colspan="4" class="n">Subtotal</td><td class="n">{{ $money($invoice['subtotal']) }}</td></tr>
    @if ($invoice['tax'])<tr class="t"><td colspan="4" class="n">Sales tax</td><td class="n">{{ $money($invoice['tax']) }}</td></tr>@endif
    <tr class="t"><td colspan="4" class="n"><b>Total due</b></td><td class="n"><b>{{ $money($invoice['total']) }}</b></td></tr>
</table>
<p>Pay by bank transfer.</p>
<div>Account No: {{ $invoice['bank_account'] }}</div>
@if ($note)<p>{{ $note }}</p>@endif
