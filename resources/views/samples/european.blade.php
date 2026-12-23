@php($money = fn (int $c) => number_format($c / 100, 2, ',', '.'))
<style>body{font:12px Helvetica}h1{font-size:18px}table{width:100%;border-collapse:collapse;margin-top:24px}td,th{padding:6px 4px;border:1px solid #999;text-align:left}.n{text-align:right}</style>
<h1>{{ $invoice['vendor_name'] }}</h1>
<div>VAT No: {{ $invoice['tax_id'] }}</div>
<div>IBAN: {{ trim(chunk_split($invoice['bank_account'], 4, ' ')) }}</div>
<br>
<div>Invoice #: {{ $invoice['invoice_number'] }}</div>
<div>Date: {{ date('d M Y', strtotime($invoice['invoice_date'])) }}</div>
<div>Payment due: {{ date('d M Y', strtotime($invoice['due_date'])) }}</div>
<div>Purchase order: {{ $invoice['po_number'] }}</div>
<div>All amounts in USD</div>
<table>
    <tr><th>Article</th><th>Description</th><th class="n">Quantity</th><th class="n">Unit</th><th class="n">Sum</th></tr>
    @foreach ($invoice['lines'] as $line)
        <tr><td>{{ $line['sku'] }}</td><td>{{ $line['description'] }}</td><td class="n">{{ $line['quantity'] }}</td><td class="n">{{ $money($line['unit_price']) }}</td><td class="n">{{ $money($line['amount']) }}</td></tr>
    @endforeach
</table>
<p class="n">Subtotal &nbsp; &nbsp; &nbsp; {{ $money($invoice['subtotal']) }}</p>
<p class="n">Total &nbsp; &nbsp; &nbsp; {{ $money($invoice['total']) }}</p>
<p>Harbor Supply Co. is the recipient of this invoice.</p>
