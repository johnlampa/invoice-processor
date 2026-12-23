<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Exceptions\UnreadableInvoice;
use App\Jobs\ExportInvoice;
use App\Jobs\ProcessInvoice;
use App\Models\Invoice;
use App\Models\Vendor;
use App\Models\WorkflowError;
use App\Services\InvoiceIntake;
use App\Services\Metrics;
use App\Support\PdfReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request, Metrics $metrics): View
    {
        $view = $request->query('view') === 'all' ? 'all' : 'waiting';

        return view('invoices.index', [
            'invoices' => Invoice::with('vendor')
                ->when($view === 'waiting', fn ($q) => $q
                    ->where(fn ($q) => $q->whereIn('status', [InvoiceStatus::NeedsReview, InvoiceStatus::Failed])->orWhereNotNull('export_error'))
                    ->orderByRaw('due_date is null, due_date'))
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'view' => $view,
            'metrics' => $metrics->since(now()->subDays(30)),
            'workflowErrors' => WorkflowError::where('created_at', '>=', now()->subDay())->latest()->limit(5)->get(),
        ]);
    }

    public function store(Request $request, InvoiceIntake $intake): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240']]);

        $file = $request->file('file');
        $invoice = $intake->receive($file->getContent(), $file->getClientOriginalName(), 'upload');

        return redirect()->route('invoices.show', $invoice)->with(
            'status',
            $invoice->wasRecentlyCreated ? 'Invoice received.' : 'This exact file was already uploaded.',
        );
    }

    public function show(Invoice $invoice): View
    {
        return view('invoices.show', [
            'invoice' => $invoice->load(['vendor', 'purchaseOrder', 'lines.purchaseOrderLine', 'events', 'reviewer']),
            'vendors' => Vendor::orderBy('name')->get(),
        ]);
    }

    public function file(Invoice $invoice): StreamedResponse
    {
        return Storage::response($invoice->file_path, $invoice->file_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** First page as an image, because many phone browsers cannot show a PDF inside a page. */
    public function preview(Invoice $invoice, PdfReader $pdf): Response
    {
        try {
            $image = $pdf->withPageImages(Storage::path($invoice->file_path), 1, fn (array $pages) => File::get($pages[0]));
        } catch (UnreadableInvoice) {
            abort(404);
        }

        return response($image, headers: ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function retry(Invoice $invoice): RedirectResponse
    {
        if ($invoice->status === InvoiceStatus::Failed) {
            $invoice->update(['status' => InvoiceStatus::Received]);
            ProcessInvoice::dispatch($invoice);
        } elseif ($invoice->status === InvoiceStatus::Approved && $invoice->export_error !== null) {
            $invoice->update(['export_error' => null]);
            ExportInvoice::dispatch($invoice);
        }

        return back()->with('status', 'Queued for another attempt.');
    }
}
