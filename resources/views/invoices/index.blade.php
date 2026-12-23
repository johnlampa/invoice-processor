@use('App\Support\Money')
<x-layout title="Invoices">
    <div class="heading">
        <h1>Invoices</h1>
        <nav class="tabs" aria-label="Filter invoices">
            <a href="{{ route('invoices.index') }}" @if ($view === 'waiting') aria-current="page" @endif>Needs a decision</a>
            <a href="{{ route('invoices.index', ['view' => 'all']) }}" @if ($view === 'all') aria-current="page" @endif>All</a>
        </nav>
    </div>

    <dl class="stats">
        <div><dt>Received, last 30 days</dt><dd>{{ $metrics['received'] }}</dd></div>
        <div><dt>Needs a decision</dt><dd>{{ $metrics['waiting'] }}</dd></div>
        <div><dt>Value on hold</dt><dd>{{ Money::format($metrics['held_value']) }}</dd></div>
        <div><dt>Approved automatically</dt><dd>{{ $metrics['approved_automatically'] }}</dd></div>
    </dl>

    @if ($workflowErrors->isNotEmpty())
        <section class="notice bad">
            <strong>Workflow errors in the last 24 hours</strong>
            <ul>@foreach ($workflowErrors as $error)<li>{{ $error->workflow }}{{ $error->node ? ' / '.$error->node : '' }}: {{ $error->message }}</li>@endforeach</ul>
        </section>
    @endif

    <form class="upload" method="post" action="{{ route('invoices.store') }}" enctype="multipart/form-data">
        @csrf
        <label>Add an invoice (PDF) <input type="file" name="file" accept="application/pdf" required></label>
        <button>Upload</button>
        @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    </form>

    @if ($invoices->isEmpty())
        <p class="panel empty">{{ $view === 'waiting' ? 'Nothing needs a decision.' : 'No invoices yet. Upload one above or send it through the upload form.' }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Vendor</th><th class="num">Total</th><th>Due</th><th>Status</th><th>Why it is here</th></tr></thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td class="lead">
                                <a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->vendor->name ?? $invoice->vendor_name ?? 'Unknown vendor' }}</a>
                                <span class="muted">{{ $invoice->invoice_number ?? $invoice->file_name }}</span>
                            </td>
                            <td class="num">{{ Money::format($invoice->total, $invoice->currency) }}</td>
                            <td class="nowrap">{{ $invoice->due_date?->format('M j') }}</td>
                            <td class="nowrap">{{ $invoice->status->label() }}</td>
                            <td>
                                @if ($invoice->export_error)
                                    <span class="tag urgent">Export failed</span>
                                @elseif ($invoice->status->isPaymentCommitted())
                                    <span class="muted">{{ $invoice->auto_approved ? 'Passed every check' : 'Approved by a person' }}</span>
                                @else
                                    @foreach ($invoice->openFindings() as $finding)<span class="tag {{ $finding->issue->isBlocking() ? 'urgent' : 'warm' }}">{{ $finding->issue->label() }}</span> @endforeach
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pager :page="$invoices" />
    @endif
</x-layout>
