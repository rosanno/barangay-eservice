<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\AnalyzeDocument;
use App\Models\DocumentAnalysis;
use App\Models\DocumentRequest;
use App\Models\DocumentRequestAttachment;

class DocumentAnalysisController extends Controller
{
    public function index(DocumentRequest $documentRequest)
    {
        $analyses = DocumentAnalysis::where('document_request_id', $documentRequest->id)->get()->keyBy('attachment_id');

        $data = DocumentRequestAttachment::where('document_request_id', $documentRequest->id)->get()
            ->map(fn($a) => ['id' => $a->id, 'name' => $a->original_name, 'analysis' => $analyses->get($a->id)]);

        return response()->json(['data' => $data]);
    }

    public function store(DocumentRequest $documentRequest, int $attachment)
    {
        $file = DocumentRequestAttachment::where('document_request_id', $documentRequest->id)->findOrFail($attachment);

        $analysis = DocumentAnalysis::firstOrNew(['attachment_id' => $file->id]);
        $stuck = $analysis->updated_at?->lt(now()->subMinutes(5));
        abort_if(in_array($analysis->status, ['queued', 'processing']) && !$stuck, 409, 'Already processing.');

        $analysis->fill([
            'document_request_id' => $documentRequest->id,
            'status' => 'queued',
            'result' => null,
            'error' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ])->save();

        AnalyzeDocument::dispatch($analysis->id);

        return response()->json(['data' => $analysis], 202);
    }

    public function review(DocumentAnalysis $analysis)
    {
        DocumentRequest::findOrFail($analysis->document_request_id); // respects any scope on the model
        abort_unless($analysis->status === 'done', 422, 'Nothing to review yet.');
        $analysis->update(['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

        return response()->json(['data' => $analysis]);
    }
}