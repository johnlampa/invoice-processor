<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InvoiceIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceUploadController extends Controller
{
    public function __invoke(Request $request, InvoiceIntake $intake): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
            'source' => ['required', 'string', 'max:50'],
        ]);

        $file = $request->file('file');
        $invoice = $intake->receive($file->getContent(), $file->getClientOriginalName(), $request->string('source'));

        return response()->json(
            ['id' => $invoice->id, 'status' => $invoice->status->value],
            $invoice->wasRecentlyCreated ? 202 : 200,
        );
    }
}
