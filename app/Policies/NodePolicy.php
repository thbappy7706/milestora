<?php

namespace App\Policies;

use App\Models\Node;
use App\Models\Roadmap;
use App\Models\User;

class NodePolicy
{
    /**
     * Determine whether the user can browse nodes.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the node.
     */
    public function view(User $user, Node $node): bool
    {
        return $this->ownsRoadmap($user, $node);
    }

    /**
     * Determine whether the user can add nodes to a roadmap.
     */
    public function create(User $user, Roadmap $roadmap): bool
    {
        return $roadmap->user_id === $user->id;
    }

    /**
     * Determine whether the user can update the node.
     */
    public function update(User $user, Node $node): bool
    {
        return $this->ownsRoadmap($user, $node);
    }

    /**
     * Determine whether the user can delete the node.
     */
    public function delete(User $user, Node $node): bool
    {
        return $this->ownsRoadmap($user, $node);
    }

    private function ownsRoadmap(User $user, Node $node): bool
    {
        return $node->roadmap->user_id === $user->id;
    }
}
