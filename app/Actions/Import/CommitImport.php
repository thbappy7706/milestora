<?php

namespace App\Actions\Import;

use App\Domain\Import\Dto\ParsedNode;
use App\Domain\Import\Dto\ParsedRoadmap;
use App\Enums\ImportStatus;
use App\Enums\NodeStatus;
use App\Enums\RoadmapKind;
use App\Enums\RoadmapStatus;
use App\Enums\TrackingMode;
use App\Models\Import;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use App\Support\ProgressCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CommitImport
{
    public function __construct(private readonly ProgressCalculator $calculator) {}

    /**
     * Turn an import draft into a roadmap in a single transaction.
     *
     * @param  array<string, mixed>|null  $draft
     */
    public function handle(Import $import, ?array $draft = null): Roadmap
    {
        /** @var mixed $storedDraft */
        $storedDraft = $import->parsed_json;

        /** @var array<string, mixed> $source */
        $source = $draft ?? (is_array($storedDraft) ? $storedDraft : []);

        $parsed = ParsedRoadmap::fromArray($source);

        return DB::transaction(function () use ($import, $parsed): Roadmap {
            $import->loadMissing('user');

            $roadmap = Roadmap::query()->create([
                'user_id' => $import->user_id,
                'title' => mb_substr($parsed->title, 0, 255),
                'description' => $parsed->description,
                'kind' => RoadmapKind::Learning,
                'status' => RoadmapStatus::Active,
                'start_date' => now()->toDateString(),
                'daily_goal_minutes' => is_numeric($parsed->meta['daily_minutes'] ?? null)
                    ? (int) $parsed->meta['daily_minutes']
                    : (int) config('import.default_daily_goal_minutes', 120),
                'timezone' => (string) ($import->user()->value('timezone') ?? 'Asia/Dhaka'),
                'source_import_id' => $import->id,
            ]);

            /** @var Collection<string, NodeType> $types */
            $types = NodeType::query()->whereNull('user_id')->get()->keyBy('key');

            $this->createNodes($roadmap, $parsed->nodes, null, $types, '');

            $this->calculator->recalculateRoadmap($roadmap);

            $import->forceFill([
                'status' => ImportStatus::Imported,
                'roadmap_id' => $roadmap->id,
                'finished_at' => now(),
            ])->save();

            return $roadmap;
        });
    }

    /**
     * Recursively insert parsed nodes, preserving order and paths.
     *
     * @param  list<ParsedNode>  $nodes
     * @param  Collection<string, NodeType>  $types
     */
    private function createNodes(Roadmap $roadmap, array $nodes, ?Node $parent, Collection $types, string $ancestorKey): void
    {
        $position = 1024;

        foreach ($nodes as $parsed) {
            $normalizedKey = $this->normalizeKey($ancestorKey.'/'.$parsed->title);
            $importKey = $this->uniqueImportKey($roadmap, $normalizedKey);

            $type = $types->get($parsed->type) ?? $types->get('task');

            $node = new Node;
            $node->roadmap_id = $roadmap->id;
            $node->parent_id = $parent instanceof Node ? $parent->getKey() : null;
            $node->node_type_id = max(0, $type instanceof NodeType ? $type->id : 0);
            $node->title = mb_substr($parsed->title, 0, 255);
            $node->description = $parsed->description;
            $node->tracking_mode = TrackingMode::Checkbox->value;
            $node->status = ($parsed->status === 'done' ? NodeStatus::Done : NodeStatus::Todo)->value;
            $node->completed_at = $parsed->status === 'done' ? now() : null;
            $node->estimate_minutes = $parsed->estimateMinutes === null ? null : max(0, $parsed->estimateMinutes);
            $node->weight = (float) ($parsed->estimateMinutes ?? 1);
            $node->depth = $parent instanceof Node ? $parent->depth + 1 : 0;
            $node->position = $position;
            $node->path = '';
            $node->import_key = $importKey;
            $node->confidence = max(0, min(100, $parsed->confidence));
            $node->save();

            $node->forceFill([
                'path' => ($parent instanceof Node ? $parent->path : '/').$node->id.'/',
                'meta' => $parsed->meta === [] ? null : $parsed->meta,
            ])->saveQuietly();

            foreach ($parsed->resources as $resource) {
                $node->resources()->create([
                    'title' => mb_substr($resource['title'], 0, 255),
                    'url' => $resource['url'],
                    'kind' => $resource['kind'],
                ]);
            }

            $this->createNodes($roadmap, $parsed->children, $node, $types, $normalizedKey);

            $position += 1024;
        }
    }

    private function normalizeKey(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return mb_strtolower(is_string($collapsed) ? $collapsed : $value);
    }

    private function uniqueImportKey(Roadmap $roadmap, string $normalizedKey): string
    {
        $key = substr(sha1($normalizedKey), 0, 40);
        $suffix = 2;

        while ($roadmap->nodes()->where('import_key', $key)->exists()) {
            $key = substr(sha1($normalizedKey.'#'.$suffix), 0, 40);
            $suffix++;
        }

        return $key;
    }
}
