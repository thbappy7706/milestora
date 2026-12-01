<?php

namespace App\Actions\Node;

use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use Illuminate\Support\Facades\DB;

class RestoreNode
{
    /**
     * Restore a soft deleted node together with its subtree.
     */
    public function handle(Node $node): Node
    {
        return DB::transaction(function () use ($node): Node {
            $node->descendants()
                ->onlyTrashed()
                ->get()
                ->each(fn (Node $descendant): mixed => $descendant->restore());

            $node->restore();

            RecalculateProgressJob::dispatchDebounced($node->roadmap_id, $node->parent_id);

            return $node->refresh();
        });
    }
}
