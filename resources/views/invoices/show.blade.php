@use('App\Support\Money')
@use('App\Enums\Issue')
@php($reviewing = $invoice->status->value === 'needs_review')
@php($amount = fn (?int $cents) => $cents === null ? '' : Money::decimal($cents))
<x-layout :title="$invoice->invoice_number ?? 'Invoice'">
    <p><a href="{{ route('invoices.index') }}">Back to invoices</a></p>
    <div class="heading">
        <h1>{{ $invoice->vendor->name ?? $invoice->vendor_name ?? 'Unknown vendor' }}</h1>
        <p><strong>{{ Money::format($invoice->total, $invoice->currency) }}</strong> &nbsp; {{ $invoice->status->label() }}</p>
    </div>

    <div class="columns even">
        <section class="document">
            <a href="{{ route('invoices.file', $invoice) }}" target="_blank" rel="noopener"><img src="{{ route('invoices.preview', $invoice) }}" alt="First page of {{ $invoice->file_name }}"></a>
            <p class="muted"><a href="{{ route('invoices.file', $invoice) }}" target="_blank" rel="noopener">Open the full PDF</a></p>
        </section>

        <div class="decision">
            @if ($reviewing)
                <section class="panel">
                    <h2>{{ $invoice->findings ? 'Check before approving' : 'Ready to approve' }}</h2>
                    @if ($invoice->findings)
                        <ul class="plain findings">
                            @foreach ($invoice->openFindings() as $finding)
                                <li><span class="tag {{ $finding->issue->isBlocking() ? 'urgent' : 'warm' }}">{{ $finding->issue->isBlocking() ? 'Must fix' : 'Check' }}</span> <span>{{ $finding->message }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($invoice->hasFinding(Issue::BankDetailsChanged) && $invoice->vendor)
                        <form method="post" action="{{ route('invoices.confirm-bank', $invoice) }}">
                            @csrf
                            <label>Who confirmed the new account, and how? <input name="bank_note" value="{{ old('bank_note') }}" maxlength="500" required></label>
                            @error('bank_note')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                            <button>Use the new bank details</button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('invoices.approve', $invoice) }}">
                        @csrf
                        <label>Note <input name="note" value="{{ old('note') }}" maxlength="500"></label>
                        @error('note')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        <div class="actions">
                            @unless ($invoice->isBlocked())<button class="primary">Approve for payment</button>@endunless
                            <button class="link" formaction="{{ route('invoices.reject', $invoice) }}">Reject invoice</button>
                        </div>
                    </form>
                </section>
            @elseif ($invoice->status->value === 'failed' || $invoice->export_error)
                <section class="panel">
                    <h2>{{ $invoice->export_error ? 'The bill was not created' : 'Processing failed' }}</h2>
                    @if ($invoice->export_error)<p>{{ $invoice->export_error }}</p>@endif
                    <form method="post" action="{{ route('invoices.retry', $invoice) }}">@csrf<button class="primary">Try again</button></form>
                </section>
            @elseif ($invoice->approved_at)
                <section class="panel">
                    <h2>{{ $invoice->auto_approved ? 'Approved automatically' : 'Approved by '.($invoice->reviewer->name ?? 'a former user') }}</h2>
                    <p>{{ $invoice->review_note ?? ($invoice->auto_approved ? 'It matched the vendor, order and delivery, and is within the automatic limit.' : '') }}</p>
                    @if ($invoice->bill_id)<p class="muted">Accounting bill {{ $invoice->bill_id }}</p>@endif
                </section>
            @elseif ($invoice->review_note)
                <section class="panel"><h2>Rejected by {{ $invoice->reviewer->name ?? 'a former user' }}</h2><p>{{ $invoice->review_note }}</p></section>
            @endif

            <section class="panel">
                <h2>Details</h2>
                @if ($errors->hasAny(['invoice_number', 'po_number', 'invoice_date', 'due_date', 'subtotal', 'tax', 'total', 'lines.*']))
                    <p class="notice bad" role="alert">{{ $errors->first() }}</p>
                @endif
                <form method="post" action="{{ route('invoices.correct', $invoice) }}">
                    @csrf
                    <fieldset @disabled(! $reviewing)>
                        <label>Vendor
                            <select name="vendor_id">
                                <option value="">Not matched{{ $invoice->vendor_name ? ' (printed: '.$invoice->vendor_name.')' : '' }}</option>
                                @foreach ($vendors as $vendor)<option value="{{ $vendor->id }}" @selected((string) old('vendor_id', $invoice->vendor_id) === (string) $vendor->id)>{{ $vendor->name }}</option>@endforeach
                            </select>
                        </label>
                        <div class="fields">
                            <label>Invoice number <input name="invoice_number" value="{{ old('invoice_number', $invoice->invoice_number) }}"></label>
                            <label>PO number <input name="po_number" value="{{ old('po_number', $invoice->po_number) }}"></label>
                            <label>Invoice date <input type="date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date?->toDateString()) }}"></label>
                            <label>Due date <input type="date" name="due_date" value="{{ old('due_date', $invoice->due_date?->toDateString()) }}"></label>
                        </div>
                        <div class="lines">
                            <table>
                                <thead><tr><th>Item</th><th>Description</th><th>Qty</th><th>Price</th><th>Amount</th></tr></thead>
                                <tbody>
                                    @for ($i = 0; $i < $invoice->lines->count() + ($reviewing ? max(1, 3 - $invoice->lines->count()) : 0); $i++)
                                        @php($line = $invoice->lines[$i] ?? null)
                                        <tr>
                                            <td><input aria-label="Item, line {{ $i + 1 }}" name="lines[{{ $i }}][sku]" value="{{ old("lines.$i.sku", $line?->sku) }}"></td>
                                            <td class="wide"><input aria-label="Description, line {{ $i + 1 }}" name="lines[{{ $i }}][description]" value="{{ old("lines.$i.description", $line?->description) }}"></td>
                                            <td><input aria-label="Quantity, line {{ $i + 1 }}" name="lines[{{ $i }}][quantity]" inputmode="decimal" value="{{ old("lines.$i.quantity", $line?->quantity) }}"></td>
                                            <td><input aria-label="Price, line {{ $i + 1 }}" name="lines[{{ $i }}][unit_price]" inputmode="decimal" value="{{ old("lines.$i.unit_price", $amount($line?->unit_price)) }}"></td>
                                            <td><input aria-label="Amount, line {{ $i + 1 }}" name="lines[{{ $i }}][amount]" inputmode="decimal" value="{{ old("lines.$i.amount", $amount($line?->amount)) }}"></td>
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                        <div class="fields three">
                            <label>Subtotal <input name="subtotal" inputmode="decimal" value="{{ old('subtotal', $amount($invoice->subtotal)) }}"></label>
                            <label>Tax <input name="tax" inputmode="decimal" value="{{ old('tax', $amount($invoice->tax)) }}"></label>
                            <label>Total <input name="total" inputmode="decimal" value="{{ old('total', $amount($invoice->total)) }}"></label>
                        </div>
                        @if ($reviewing)<button>Save and check again</button>@endif
                    </fieldset>
                </form>
            </section>

            <section class="panel">
                <h2>History</h2>
                <ol class="plain">
                    @foreach ($invoice->events as $event)
                        <li>
                            {{ ucfirst(str_replace(['_', 'ai '], [' ', 'AI '], $event->type)) }}{{ $event->actor ? ($event->actor === 'Automatic' ? ' automatically' : ' by '.$event->actor) : '' }}
                            <span class="muted">{{ $event->created_at->format('M j, H:i') }}</span>
                            @if ($detail = $event->context['note'] ?? $event->context['reason'] ?? null)<br><span class="muted">{{ $detail }}</span>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</x-layout>
