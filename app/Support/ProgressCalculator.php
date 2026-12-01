<?php

namespace App\Support;

use App\Enums\NodeStatus;
use App\Enums\TrackingMode;
use App\Models\Node;
use App\Models\Roadmap;
use Illuminate\Support\Collection;

class ProgressCalculator
{
    /**
     * Calculate the cached progress for a node, rolling up its children.
     */
    public function recalculate(Node $node): void
    {
        $children = $node->children()->with('nodeType')->get();

        if ($children->isEmpty()) {
            $node->forceFill([
                'progress_cached' => $node->currentStatus() === NodeStatus::Skipped ? 0.0 : $this->leafProgress($node),
            ])->saveQuietly();

            return;
        }

        $progress = $this->rollup($children);

        $considered = $children->filter(
            fn (Node $child): bool => $child->currentStatus() !== NodeStatus::Skipped && $this->countsTowardProgress($child),
        );

        $allDone = $considered->isNotEmpty()
            && $considered->every(fn (Node $child): bool => $child->currentStatus() === NodeStatus::Done);

        $status = match (true) {
            $allDone => NodeStatus::Done,
            $progress > 0 => NodeStatus::InProgress,
            default => NodeStatus::Todo,
        };

        $node->forceFill([
            'progress_cached' => $progress,
            'status' => $status,
            'completed_at' => $status === NodeStatus::Done ? ($node->completed_at ?? now()) : null,
        ])->saveQuietly();
    }

    /**
     * Recalculate a node and every ancestor above it, in bottom-up order.
     */
    public function recalculateChain(Node $node): void
    {
        $this->recalculate($node);

        foreach ($node->ancestors()->sortByDesc('depth') as $ancestor) {
            $this->recalculate($ancestor);
        }
    }

    /**
     * Recalculate every node of a roadmap from the deepest level upwards.
     */
    public function recalculateRoadmap(Roadmap $roadmap): void
    {
        $nodes = $roadmap->nodes()
            ->orderByDesc('depth')
            ->orderBy('position')
            ->get();

        foreach ($nodes as $node) {
            $this->recalculate($node);
        }

        $roadmap->forceFill([
            'progress_cached' => $this->roadmapProgress($roadmap),
        ])->save();
    }

    /**
     * Calculate the completion percentage of a node without persisting it.
     */
    public function progress(Node $node): float
    {
        if ($node->currentStatus() === NodeStatus::Skipped) {
            return 0.0;
        }

        if (! $node->relationLoaded('children')) {
            $node->load('children.nodeType');
        }

        if ($node->children->isEmpty()) {
            return $this->leafProgress($node);
        }

        return $this->rollup($node->children);
    }

    /**
     * Calculate a leaf node's progress from its tracking mode.
     */
    public function leafProgress(Node $node): float
    {
        if ($node->currentStatus() === NodeStatus::Done) {
            return 100.0;
        }

        return match ($node->currentTrackingMode()) {
            TrackingMode::Checkbox => 0.0,
            TrackingMode::Numeric => $this->ratio(
                (float) $node->current_value,
                (float) $node->target_value,
            ),
            TrackingMode::Timed => $this->ratio(
                (float) $node->logged_minutes_cached,
                (float) $node->estimate_minutes,
            ),
            TrackingMode::Checklist => $this->ratio(
                $this->doneChecklistItems($node),
                count($this->checklistItems($node)),
            ),
        };
    }

    /**
     * Weighted rollup of a set of sibling nodes.
     *
     * @param  Collection<int, Node>  $children
     */
    public function rollup(Collection $children): float
    {
        $numerator = 0.0;
        $denominator = 0.0;

        foreach ($children as $child) {
            if ($child->currentStatus() === NodeStatus::Skipped || ! $this->countsTowardProgress($child)) {
                continue;
            }

            $weight = $this->weight($child);
            $numerator += $weight * (float) $child->progress_cached;
            $denominator += $weight;
        }

        return $denominator > 0 ? $this->round($numerator / $denominator) : 0.0;
    }

    /**
     * The roadmap's overall progress, rolled up from its root nodes.
     */
    public function roadmapProgress(Roadmap $roadmap): float
    {
        $roots = $roadmap->nodes()
            ->whereNull('parent_id')
            ->with('nodeType')
            ->get();

        return $this->rollup($roots);
    }

    /**
     * The effective weight of a node: estimate minutes by default.
     */
    public function weight(Node $node): float
    {
        $weight = (float) $node->weight;

        if ($weight > 0) {
            return $weight;
        }

        return max(1.0, (float) ($node->estimate_minutes ?? 1));
    }

    /**
     * Whether the node's type participates in progress rollups.
     */
    public function countsTowardProgress(Node $node): bool
    {
        return $node->nodeType->counts_toward_progress;
    }

    /**
     * Convert a value/target pair into a clamped percentage.
     */
    private function ratio(float $value, float $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return $this->round(min(100.0, ($value / $total) * 100));
    }

    private function round(float $value): float
    {
        return round(max(0.0, $value), 2);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function checklistItems(Node $node): array
    {
        /** @var mixed $meta */
        $meta = $node->meta;

        if (! is_array($meta) || ! is_array($meta['checklist'] ?? null)) {
            return [];
        }

        $items = [];

        foreach ($meta['checklist'] as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function doneChecklistItems(Node $node): int
    {
        return count(array_filter(
            $this->checklistItems($node),
            fn (array $item): bool => (bool) ($item['done'] ?? false),
        ));
    }
}
