<?php

namespace App\Actions\Node;

use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MoveNode
{
    /**
     * Reorder or re-parent a node.
     *
     * Supported directions: up, down, indent, outdent.
     */
    public function handle(Node $node, string $direction): void
    {
        $this->run($node, function () use ($node, $direction): void {
            match ($direction) {
                'up' => $this->swapWithSibling($node, -1),
                'down' => $this->swapWithSibling($node, 1),
                'indent' => $this->indent($node),
                'outdent' => $this->outdent($node),
                default => null,
            };
        });
    }

    /**
     * Place a node under an explicit parent, optionally before a sibling.
     *
     * Passing a null parent makes the node a root; a null "before" appends it
     * to the end of the parent's children.
     */
    public function handleReorder(Node $node, ?Node $parent, ?Node $before = null): void
    {
        $this->run($node, fn () => $this->place($node, $parent, $before));
    }

    /**
     * Run a move and refresh the progress of both the old and new branches.
     */
    private function run(Node $node, Closure $operation): void
    {
        DB::transaction(function () use ($node, $operation): void {
            $previousParentId = $node->parent_id;

            $operation();

            $node->refresh();

            RecalculateProgressJob::dispatchDebounced($node->roadmap_id, $previousParentId);
            RecalculateProgressJob::dispatchDebounced($node->roadmap_id, $node->id);
        });
    }

    private function place(Node $node, ?Node $parent, ?Node $before): void
    {
        if ($parent !== null) {
            $valid = $parent->roadmap_id === $node->roadmap_id
                && ! $parent->is($node)
                && ! $parent->isDescendantOf($node);
            $beforeValid = ! $before instanceof Node || (
                $before->roadmap_id === $node->roadmap_id
                && ! $before->is($node)
                && $before->parent_id === $parent->id
            );

            if (! $valid || ! $beforeValid) {
                throw new RuntimeException('Invalid move target.');
            }
        }

        $siblings = $this->siblingsOf($node, $parent)
            ->reject(fn (Node $sibling): bool => $sibling->is($node))
            ->values();

        $index = $before instanceof Node
            ? $siblings->search(fn (Node $sibling): bool => $sibling->is($before))
            : false;

        if ($index === false) {
            $index = $siblings->count();
        }

        $node->moveTo($parent, $this->positionAt($siblings, (int) $index, $node->roadmap_id, $parent?->id));
    }

    /**
     * Pick an ordering slot that sorts between the neighbours at the index.
     *
     * @param  Collection<int, Node>  $siblings
     */
    private function positionAt(Collection $siblings, int $index, int $roadmapId, ?int $parentId): int
    {
        if ($siblings->isEmpty()) {
            return 1024;
        }

        if ($index <= 0) {
            $first = $siblings->first();

            if ($first->position > 1) {
                return intdiv($first->position, 2);
            }

            Node::renumberSiblings($roadmapId, $parentId);

            return 512;
        }

        $previous = $siblings->get($index - 1);
        $next = $siblings->get($index);

        if ($previous === null) {
            return 1024;
        }

        if ($next === null) {
            return $previous->position + 1024;
        }

        $gap = $next->position - $previous->position;

        if ($gap < 2) {
            Node::renumberSiblings($roadmapId, $parentId);

            return $previous->position + 512;
        }

        return $previous->position + intdiv($gap, 2);
    }

    private function swapWithSibling(Node $node, int $offset): void
    {
        $siblings = $this->siblingsOf($node, $node->parent);
        $index = $siblings->search(fn (Node $sibling): bool => $sibling->is($node));

        if ($index === false) {
            return;
        }

        $target = $siblings->get($index + $offset);

        if ($target === null) {
            return;
        }

        $position = $node->position;
        $node->forceFill(['position' => $target->position])->save();
        $target->forceFill(['position' => $position])->save();
    }

    private function indent(Node $node): void
    {
        $siblings = $this->siblingsOf($node, $node->parent);
        $index = $siblings->search(fn (Node $sibling): bool => $sibling->is($node));

        if ($index === false || $index === 0) {
            return;
        }

        $previous = $siblings->get($index - 1);

        if ($previous !== null) {
            $node->moveTo($previous);
        }
    }

    private function outdent(Node $node): void
    {
        $parent = $node->parent;

        if ($parent === null) {
            return;
        }

        $node->moveTo($parent->parent, $parent->position + 512);

        Node::renumberSiblings($node->roadmap_id, $parent->parent?->id);
    }

    /**
     * @return Collection<int, Node>
     */
    private function siblingsOf(Node $node, ?Node $parent): Collection
    {
        return Node::query()
            ->where('roadmap_id', $node->roadmap_id)
            ->where('parent_id', $parent?->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
