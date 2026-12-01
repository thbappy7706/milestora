<?php

namespace App\Actions\Node;

use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use Illuminate\Support\Facades\DB;

class DeleteNode
{
    /**
     * Soft delete a node together with its whole subtree.
     */
    public function handle(Node $node): void
    {
        DB::transaction(function () use ($node): void {
            $roadmapId = $node->roadmap_id;
            $parentId = $node->parent_id;

            $node->descendants()->get()->each(
                fn (Node $descendant): mixed => $descendant->delete(),
            );

            $node->delete();

            RecalculateProgressJob::dispatchDebounced($roadmapId, $parentId);
        });
    }
}
