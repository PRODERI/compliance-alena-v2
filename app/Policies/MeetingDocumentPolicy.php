<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MeetingDocument;
use App\Models\User;

/** Corrige §1.3: en v1 cualquier usuario autenticado podía ver, editar o borrar actas ajenas. */
class MeetingDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ActasIndex->value);
    }

    public function view(User $user, MeetingDocument $meetingDocument): bool
    {
        return $this->viewAny($user) && $this->reaches($user, $meetingDocument);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo(Permission::ActasCreate->value);
    }

    public function update(User $user, MeetingDocument $meetingDocument): bool
    {
        return $user->checkPermissionTo(Permission::ActasEdit->value) && $this->reaches($user, $meetingDocument);
    }

    public function delete(User $user, MeetingDocument $meetingDocument): bool
    {
        return $user->checkPermissionTo(Permission::ActasDelete->value) && $this->reaches($user, $meetingDocument);
    }

    private function reaches(User $user, MeetingDocument $meetingDocument): bool
    {
        return $user->can_view_all_actas || $meetingDocument->user_id === $user->id;
    }
}
