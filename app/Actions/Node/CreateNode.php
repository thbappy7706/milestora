<?php

namespace App\Actions\Node;

use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use App\Models\Roadmap;
use Illuminate\Support\Facades\DB;

class CreateNode
{
    /**
     * Create a node at the end of its parent's children.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Roadmap $roadmap, array $attributes, ?Node $parent = null): Node
    {
        return DB::transaction(function () use ($roadmap, $attributes, $parent): Node {
            $node = new Node;
            $node->fill($attributes);
            $node->roadmap_id = $roadmap->id;
            $node->parent_id = $parent?->id;
            $node->depth = max(0, ($parent instanceof Node ? $parent->depth : -1) + 1);
            $node->position = max(0, Node::nextPosition($roadmap->id, $parent?->id));
            $node->path = '';

            if (! array_key_exists('weight', $attributes) || $attributes['weight'] === null) {
                $node->weight = (float) ($attributes['estimate_minutes'] ?? 1);
            }

            $node->save();

            $node->forceFill([
                'path' => ($parent instanceof Node ? $parent->path : '/').$node->id.'/',
            ])->saveQuietly();

            RecalculateProgressJob::dispatchDebounced($roadmap->id, $node->id);

            return $node->refresh();
        });
    }
}
