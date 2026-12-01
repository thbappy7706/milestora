<?php

namespace App\Http\Controllers;

use App\Actions\Roadmap\CreateRoadmap;
use App\Enums\RoadmapKind;
use App\Http\Requests\Roadmap\StoreRoadmapRequest;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RoadmapController extends Controller
{
    use AuthorizesRequests;

    /**
     * List the current user's roadmaps.
     */
    public function index(Request $request): Response
    {
        $roadmaps = $request->user()->roadmaps()
            ->withCount('nodes')
            ->latest()
            ->get();

        return Inertia::render('roadmaps/index', [
            'roadmaps' => $roadmaps
                ->map(fn (Roadmap $roadmap): array => $this->summary($roadmap))
                ->all(),
        ]);
    }

    /**
     * Show the form for creating a roadmap.
     */
    public function create(): Response
    {
        return Inertia::render('roadmaps/create', [
            'kinds' => array_map(
                fn (RoadmapKind $kind): array => [
                    'value' => $kind->value,
                    'label' => Str::headline($kind->value),
                ],
                RoadmapKind::cases(),
            ),
        ]);
    }

    /**
     * Store a newly created roadmap.
     */
    public function store(StoreRoadmapRequest $request, CreateRoadmap $createRoadmap): RedirectResponse
    {
        /** @var array{title: string, description?: string|null, kind: string, daily_goal_minutes: int, start_date?: string|null, target_end_date?: string|null} $attributes */
        $attributes = $request->validated();

        $roadmap = $createRoadmap->handle($request->user(), $attributes);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Roadmap created.')]);

        return to_route('roadmaps.show', $roadmap);
    }

    /**
     * Display the roadmap.
     */
    public function show(Request $request, Roadmap $roadmap): Response
    {
        $this->authorize('view', $roadmap);

        $nodes = $roadmap->nodes()
            ->with(['nodeType', 'resources'])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return Inertia::render('roadmaps/show', [
            'roadmap' => [
                ...$this->summary($roadmap),
                'nodes_count' => $nodes->count(),
                'daily_goal_minutes' => $roadmap->daily_goal_minutes,
            ],
            'nodes' => $this->treeRows($nodes),
            'nodeTypes' => NodeType::query()
                ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()?->id))
                ->orderBy('id')
                ->get()
                ->map(fn (NodeType $type): array => [
                    'id' => $type->id,
                    'key' => $type->key,
                    'label' => $type->label,
                    'color' => $type->color,
                    'default_tracking_mode' => $type->default_tracking_mode,
                ])
                ->all(),
        ]);
    }

    /**
     * Flatten the node tree into depth-first rows for the editor.
     *
     * @param  Collection<int, Node>  $nodes
     * @return array<int, array<string, mixed>>
     */
    private function treeRows($nodes): array
    {
        /** @var array<int, list<Node>> $grouped */
        $grouped = [];
        /** @var array<int, string> $publicIds */
        $publicIds = [];

        foreach ($nodes as $node) {
            $grouped[$node->parent_id ?? 0][] = $node;
            $publicIds[$node->id] = $node->public_id;
        }

        $flatten = function (int $parentKey) use (&$flatten, $grouped, $publicIds): array {
            $rows = [];

            foreach ($grouped[$parentKey] ?? [] as $node) {
                $rows[] = [
                    'id' => $node->public_id,
                    'parent_id' => $node->parent_id === null
                        ? null
                        : ($publicIds[$node->parent_id] ?? null),
                    'title' => $node->title,
                    'description' => $node->description,
                    'depth' => $node->depth,
                    'node_type_id' => $node->node_type_id,
                    'type_key' => $node->nodeType?->key,
                    'type_label' => $node->nodeType?->label,
                    'type_color' => $node->nodeType?->color,
                    'tracking_mode' => $node->tracking_mode,
                    'status' => $node->status,
                    'progress' => (float) $node->progress_cached,
                    'estimate_minutes' => $node->estimate_minutes,
                    'difficulty' => $node->difficulty,
                    'weight' => (float) $node->weight,
                    'due_date' => $node->due_date === null ? null : Carbon::parse($node->due_date)->toDateString(),
                    'checklist' => $this->checklist($node),
                    'resources' => $node->resources
                        ->map(fn ($resource): array => [
                            'id' => $resource->id,
                            'title' => $resource->title,
                            'url' => $resource->url,
                            'kind' => $resource->kind,
                            'done' => (bool) $resource->done,
                        ])
                        ->all(),
                    'is_leaf' => ! isset($grouped[$node->id]),
                ];

                array_push($rows, ...$flatten($node->id));
            }

            return $rows;
        };

        return $flatten(0);
    }

    /**
     * Normalize the checklist stored in the node meta column.
     *
     * @return list<array{label: string, done: bool}>
     */
    private function checklist(Node $node): array
    {
        /** @var mixed $meta */
        $meta = $node->meta;
        $items = is_array($meta) && is_array($meta['checklist'] ?? null) ? $meta['checklist'] : [];
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item) || trim((string) ($item['label'] ?? '')) === '') {
                continue;
            }

            $normalized[] = [
                'label' => (string) $item['label'],
                'done' => (bool) ($item['done'] ?? false),
            ];
        }

        return $normalized;
    }

    /**
     * Build the serialized roadmap summary shared by the index and show pages.
     *
     * @return array<string, mixed>
     */
    private function summary(Roadmap $roadmap): array
    {
        return [
            'id' => $roadmap->public_id,
            'title' => $roadmap->title,
            'kind' => $roadmap->kind,
            'status' => $roadmap->status,
            'description' => $roadmap->description,
            'progress' => $roadmap->progress_cached,
            'nodes_count' => $roadmap->nodes_count ?? 0,
            'start_date' => $roadmap->start_date === null ? null : Carbon::parse($roadmap->start_date)->toDateString(),
            'target_end_date' => $roadmap->target_end_date === null ? null : Carbon::parse($roadmap->target_end_date)->toDateString(),
        ];
    }
}
