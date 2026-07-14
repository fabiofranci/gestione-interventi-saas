<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Site;
use App\Models\TenantUser;

class AttachmentPolicy
{
    public function view(TenantUser $user, Attachment $attachment): bool
    {
        if ($user->active && $user->is_admin) {
            return true;
        }

        $operator = $user->operator;
        if (! $user->active || ! $operator?->active || $attachment->trashed() || $attachment->is_confidential || ! $attachment->is_operational || ! ($attachment->attachable instanceof Site)) {
            return false;
        }

        return $attachment->attachable->interventions()
            ->assignedTo($operator)
            ->where(fn ($query) => $query->whereBetween('scheduled_start', [today()->startOfDay(), today()->addDay()->endOfDay()])->orWhere('status', 'in_progress'))
            ->exists();
    }

    public function manage(TenantUser $user, Attachment $attachment): bool
    {
        return $user->active && $user->is_admin;
    }

    public function forceDelete(TenantUser $user, Attachment $attachment): bool
    {
        return $this->manage($user, $attachment);
    }
}
