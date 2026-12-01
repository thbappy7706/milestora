<?php

namespace App\Actions\Node;

use App\Enums\NodeStatus;
use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CompleteNode
{
    /**
     * Tick or untick a leaf node and recalculate its ancestors.
     */
    public function handle(Node $node, bool $done = true): void
    {
        if (! $node->isLeaf()) {
            throw new RuntimeException('Only leaf nodes can be completed directly.');
        }

        DB::transaction(function () use ($node, $done): void {
            $node->forceFill([
                'status' => $done ? NodeStatus::Done : NodeStatus::Todo,
                'completed_at' => $done ? now() : null,
            ])->save();

            RecalculateProgressJob::dispatchDebounced($node->roadmap_id, $node->id);
        });
    }
}
