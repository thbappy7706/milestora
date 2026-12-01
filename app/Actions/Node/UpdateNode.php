<?php

namespace App\Actions\Node;

use App\Jobs\RecalculateProgressJob;
use App\Models\Node;
use Illuminate\Support\Facades\DB;

class UpdateNode
{
    /**
     * Update a node's editable attributes and refresh progress.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Node $node, array $attributes): Node
    {
        return DB::transaction(function () use ($node, $attributes): Node {
            $checklist = $attributes['checklist'] ?? null;
            $resources = $attributes['resources'] ?? null;

            unset($attributes['checklist'], $attributes['resources']);

            if (array_key_exists('weight', $attributes) && $attributes['weight'] === null) {
                $attributes['weight'] = $attributes['estimate_minutes']
                    ?? $node->estimate_minutes
                    ?? 1;
            }

            if (is_array($checklist)) {
                /** @var mixed $storedMeta */
                $storedMeta = $node->meta;
                /** @var array<string, mixed> $meta */
                $meta = is_array($storedMeta) ? $storedMeta : [];
                $meta['checklist'] = $this->normalizeChecklist($checklist);
                $attributes['meta'] = $meta;
            }

            $node->fill($attributes)->save();

            if (is_array($resources)) {
                $node->resources()->delete();

                foreach ($this->normalizeResources($resources) as $resource) {
                    $node->resources()->create($resource);
                }
            }

            RecalculateProgressJob::dispatchDebounced($node->roadmap_id, $node->id);

            return $node->refresh();
        });
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{label: string, done: bool}>
     */
    private function normalizeChecklist(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $normalized[] = ['label' => $label, 'done' => (bool) ($item['done'] ?? false)];
        }

        return $normalized;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array{title: string, url: string|null, kind: string}>
     */
    private function normalizeResources(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = trim((string) ($item['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $url = trim((string) ($item['url'] ?? ''));

            $normalized[] = [
                'title' => mb_substr($title, 0, 255),
                'url' => $url === '' ? null : mb_substr($url, 0, 2048),
                'kind' => in_array($item['kind'] ?? null, ['video', 'doc', 'book', 'course', 'repo', 'other'], true)
                    ? (string) $item['kind']
                    : 'other',
            ];
        }

        return $normalized;
    }
}
