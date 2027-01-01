<?php

namespace App\Jobs;

use App\Models\DocumentAnalysis;
use App\Models\DocumentRequest;
use App\Models\DocumentType;
use App\Models\DocumentRequestAttachment;
use App\Services\DocumentAnalyzer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AnalyzeDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 150;
    public int $tries = 1;

    public function __construct(public int $analysisId)
    {
    }

    public function handle(DocumentAnalyzer $analyzer): void
    {
        $analysis = DocumentAnalysis::findOrFail($this->analysisId);
        $analysis->update(['status' => 'processing']);

        $attachment = DocumentRequestAttachment::findOrFail($analysis->attachment_id);
        $request = DocumentRequest::findOrFail($analysis->document_request_id);
        $type = DocumentType::find($request->document_type_id);
        $user = $request->user;
        $rules = config('document_ai.requirements');

        $result = $analyzer->analyze(
            Storage::disk('private')->get($attachment->path),
            $attachment->mime_type,
            [
                'requested_document' => $type?->name,
                'file_label' => $attachment->label,
                'requirements' => $rules[$type?->name] ?? $rules['default'],
                'purpose' => $request->purpose,
                'details' => $request->details,
                'applicant' => ['name' => $user->name, 'birthdate' => $user->birthdate, 'address' => $user->address],
                'allowed_categories' => DocumentType::pluck('name')->all(),
            ]
        );

        $analysis->update(['status' => 'done', 'result' => $result, 'error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        DocumentAnalysis::whereKey($this->analysisId)
            ->update(['status' => 'failed', 'error' => 'Could not analyze this file. Review it manually or try again.']);
    }
}