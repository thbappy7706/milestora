<?php

namespace App\Models;

use App\Enums\NodeStatus;
use App\Enums\TrackingMode;
use Database\Factories\NodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

#[Fillable([
    'roadmap_id',
    'parent_id',
    'node_type_id',
    'path',
    'depth',
    'position',
    'title',
    'description',
    'tracking_mode',
    'status',
    'target_value',
    'current_value',
    'unit',
    'estimate_minutes',
    'difficulty',
    'weight',
    'due_date',
    'start_date',
    'completed_at',
    'score_self',
    'evidence_url',
    'import_key',
    'confidence',
    'recurrence',
    'meta',
])]
class Node extends Model
{
    /** @use HasFactory<NodeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tracking_mode' => TrackingMode::class,
            'status' => NodeStatus::class,
            'target_value' => 'float',
            'current_value' => 'float',
            'estimate_minutes' => 'integer',
            'difficulty' => 'integer',
            'weight' => 'float',
            'due_date' => 'date',
            'start_date' => 'date',
            'completed_at' => 'datetime',
            'progress_cached' => 'float',
            'logged_minutes_cached' => 'integer',
            'score_self' => 'integer',
            'confidence' => 'integer',
            'recurrence' => 'array',
            'meta' => 'array',
        ];
    }

    /**
     * Resolve the status enum regardless of how the attribute was hydrated.
     */
    public function currentStatus(): NodeStatus
    {
        $status = $this->getAttribute('status');

        return $status instanceof NodeStatus ? $status : NodeStatus::from((string) $status);
    }

    /**
     * Resolve the tracking mode enum regardless of how the attribute was hydrated.
     */
    public function currentTrackingMode(): TrackingMode
    {
        $mode = $this->getAttribute('tracking_mode');

        return $mode instanceof TrackingMode ? $mode : TrackingMode::from((string) $mode);
    }

    /**
     * Boot the model.
     */
    protected static function booted(): void
    {
        static::creating(function (Node $node): void {
            $node->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return BelongsTo<Roadmap, $this>
     */
    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
    }

    /**
     * @return BelongsTo<Node, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Node, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /**
     * @return BelongsTo<NodeType, $this>
     */
    public function nodeType(): BelongsTo
    {
        return $this->belongsTo(NodeType::class);
    }

    /**
     * @return HasMany<\App\Models\Resource, $this>
     */
    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * @param  Builder<Node>  $query
     */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * Determine whether this node has any children.
     */
    public function isLeaf(): bool
    {
        return ! $this->children()->exists();
    }

    /**
     * Get the ancestors ordered from the root down to the direct parent.
     *
     * @return Collection<int, Node>
     */
    public function ancestors(): Collection
    {
        $ids = array_values(array_filter(
            explode('/', $this->path),
            fn (string $id): bool => $id !== '',
        ));

        array_pop($ids);

        if ($ids === []) {
            return new Collection;
        }

        /** @var Collection<int, Node> $ancestors */
        $ancestors = static::query()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Node $ancestor): int => (int) array_search($ancestor->id, $ids, true))
            ->values();

        return $ancestors;
    }

    /**
     * Query every node nested below this one.
     *
     * @return Builder<Node>
     */
    public function descendants(): Builder
    {
        /** @var Builder<Node> $query */
        $query = static::query()
            ->where('roadmap_id', $this->roadmap_id)
            ->where('path', 'like', $this->path.'%')
            ->whereKeyNot($this->getKey())
            ->orderBy('position');

        return $query;
    }

    /**
     * Determine whether this node sits somewhere below the given node.
     */
    public function isDescendantOf(Node $node): bool
    {
        return $this->path !== $node->path && str_starts_with($this->path, $node->path);
    }

    /**
     * The next free ordering slot among a parent's children.
     */
    public static function nextPosition(int $roadmapId, ?int $parentId): int
    {
        $maximum = static::query()
            ->where('roadmap_id', $roadmapId)
            ->where('parent_id', $parentId)
            ->max('position');

        return $maximum === null ? 1024 : ((int) $maximum) + 1024;
    }

    /**
     * Re-space a parent's children so ordering gaps stay healthy.
     */
    public static function renumberSiblings(int $roadmapId, ?int $parentId): void
    {
        $siblings = static::query()
            ->where('roadmap_id', $roadmapId)
            ->where('parent_id', $parentId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $position = 1024;

        foreach ($siblings as $sibling) {
            if ($sibling->position !== $position) {
                $sibling->forceFill(['position' => $position])->saveQuietly();
            }

            $position += 1024;
        }
    }

    /**
     * Re-parent this node and rewrite the paths and depths of its subtree.
     */
    public function moveTo(?Node $parent, ?int $position = null): void
    {
        if ($parent !== null && $parent->isDescendantOf($this)) {
            throw new RuntimeException('A node cannot be moved beneath one of its own descendants.');
        }

        $oldPath = $this->path;
        $oldDepth = $this->depth;
        $newPath = ($parent instanceof self ? $parent->path : '/').$this->getKey().'/';
        $newDepth = max(0, ($parent instanceof self ? $parent->depth : -1) + 1);

        DB::transaction(function () use ($parent, $position, $oldPath, $oldDepth, $newPath, $newDepth): void {
            $this->forceFill([
                'parent_id' => $parent?->getKey(),
                'path' => $newPath,
                'depth' => $newDepth,
                'position' => max(0, $position ?? static::nextPosition($this->roadmap_id, $parent?->getKey())),
            ])->save();

            $depthDelta = $newDepth - $oldDepth;

            $descendants = static::query()
                ->where('roadmap_id', $this->roadmap_id)
                ->where('path', 'like', $oldPath.'%')
                ->whereKeyNot($this->getKey())
                ->get();

            foreach ($descendants as $descendant) {
                $descendant->forceFill([
                    'path' => $newPath.Str::after($descendant->path, $oldPath),
                    'depth' => max(0, $descendant->depth + $depthDelta),
                ])->saveQuietly();
            }
        });
    }
}
