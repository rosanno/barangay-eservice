<?php

namespace App\Policies;

use App\Models\DocumentRequest;
use App\Models\User;
use App\Support\Permissions;

class DocumentRequestPolicy
{
    /**
     * Staff-side listing of ALL requests (also gates "sensitive" resource fields).
     * Anyone who may view document requests: captain, secretary, treasurer, kagawad, staff, admin...
     */
    public function viewAny(User $user): bool
    {
        return Permissions::can($user, 'documents.view');
    }

    public function view(User $user, DocumentRequest $documentRequest): bool
    {
        return $user->id === $documentRequest->user_id
            || Permissions::can($user, 'documents.view');
    }

    public function create(User $user): bool
    {
        return true; // residents are gated by the resident.services route middleware; office staff by documents.create
    }

    public function cancel(User $user, DocumentRequest $documentRequest): bool
    {
        return $user->id === $documentRequest->user_id;
    }

    /** Approve / process / release — captain, secretary, staff, admin, or anyone individually authorized. */
    public function updateStatus(User $user, DocumentRequest $documentRequest): bool
    {
        return Permissions::can($user, 'documents.approve');
    }
}