<?php

namespace App\Policies;

use App\Models\Import;
use App\Models\User;

class ImportPolicy
{
    /**
     * Determine whether the user can browse imports.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the import.
     */
    public function view(User $user, Import $import): bool
    {
        return $import->user_id === $user->id;
    }

    /**
     * Determine whether the user can start an import.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can commit the import.
     */
    public function update(User $user, Import $import): bool
    {
        return $import->user_id === $user->id;
    }

    /**
     * Determine whether the user can delete the import.
     */
    public function delete(User $user, Import $import): bool
    {
        return $import->user_id === $user->id;
    }
}
