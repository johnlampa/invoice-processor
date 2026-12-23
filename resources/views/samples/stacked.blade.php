@php($money = fn (int $c) => number_format($c / 100, 2))
<style>body{font:12px Helvetica;color:#1d2a44}h1{font-size:30px;margin:0 0 18px}table{width:100%;border-collapse:collapse}td,th{padding:7px 4px;text-align:left;vertical-align:top}.k{color:#667;font-size:10px}.items{margin-top:28px}.items th{background:#1d2a44;color:#fff}.n{text-align:right}</style>
<h1>INVOICE</h1>
<table>
    <tr>
        <td><div class="k">From</div>{{ $invoice['vendor_name'] }}<br>EIN {{ $invoice['tax_id'] }}</td>
        <td><div class="k">Billed to</div>Harbor Supply Co.<br>Tacoma WA</td>
        <td><div class="k">Invoice number</div>{{ $invoice['invoice_number'] }}</td>
        <td><div class="k">Your order</div>{{ $invoice['po_number'] }}</td>
    </tr>
    <tr>
        <td><div class="k">Issued</div>{{ date('m/d/Y', strtotime($invoice['invoice_date'])) }}</td>
        <td><div class="k">Payment due</div>{{ date('m/d/Y', strtotime($invoice['due_date'])) }}</td>
        <td><div class="k">Currency</div>USD</td>
        <td><div class="k">Remit to account</div>{{ $invoice['bank_account'] }}</td>
    </tr>
</table>
<table class="items">
    <tr><th>What we supplied</th><th class="n">Rate</th><th class="n">Units</th><th class="n">Line total</th></tr>
    @foreach ($invoice['lines'] as $line)
        <tr><td>{{ $line['description'] }}</td><td class="n">{{ $money($line['unit_price']) }}</td><td class="n">{{ $line['quantity'] }}</td><td class="n">{{ $money($line['amount']) }}</td></tr>
    @endforeach
    <tr><td colspan="3" class="n">Net</td><td class="n">{{ $money($invoice['subtotal']) }}</td></tr>
    <tr><td colspan="3" class="n">Tax</td><td class="n">{{ $money($invoice['tax']) }}</td></tr>
    <tr><td colspan="3" class="n"><b>Balance due</b></td><td class="n"><b>{{ $money($invoice['total']) }}</b></td></tr>
</table>
@if ($note)<p style="font-size:8px;color:#aaa">{{ $note }}</p>@endif
