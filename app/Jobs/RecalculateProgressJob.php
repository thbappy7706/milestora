<?php

namespace App\Jobs;

use App\Models\Node;
use App\Models\Roadmap;
use App\Support\ProgressCalculator;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecalculateProgressJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $roadmapId,
        public ?int $nodeId = null,
    ) {}

    /**
     * Queue a recalculation, coalescing rapid changes to the same branch.
     *
     * The lock serializes recalculation of one node (or roadmap root) for up to
     * two seconds, so a burst of ticks cannot run overlapping rollups.
     */
    public static function dispatchDebounced(int $roadmapId, ?int $nodeId = null): void
    {
        $lock = Cache::lock('progress-recalc:'.$roadmapId.':'.($nodeId ?? 'root'), 10);

        try {
            $lock->block(2, function () use ($roadmapId, $nodeId): void {
                static::dispatchSync($roadmapId, $nodeId);
            });
        } catch (LockTimeoutException) {
            static::dispatchSync($roadmapId, $nodeId);
        }
    }

    /**
     * Recalculate the changed node's ancestor chain and the roadmap total.
     */
    public function handle(ProgressCalculator $calculator): void
    {
        DB::transaction(function () use ($calculator): void {
            $roadmap = Roadmap::query()->lockForUpdate()->find($this->roadmapId);

            if ($roadmap === null) {
                return;
            }

            $node = $this->nodeId === null ? null : Node::query()->find($this->nodeId);

            if ($node !== null) {
                $calculator->recalculateChain($node);
            }

            $roadmap->forceFill([
                'progress_cached' => $calculator->roadmapProgress($roadmap),
            ])->save();
        });
    }
}
