<?php

namespace App\Console\Commands;

use App\Models\Roadmap;
use App\Support\ProgressCalculator;
use Illuminate\Console\Command;

class RecalculateRoadmapProgress extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'roadmap:recalc {roadmap : The roadmap public id or database id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate every node and the overall progress of a roadmap';

    /**
     * Execute the console command.
     */
    public function handle(ProgressCalculator $calculator): int
    {
        $identifier = (string) $this->argument('roadmap');

        $roadmap = Roadmap::query()
            ->where('public_id', $identifier)
            ->orWhere('id', $identifier)
            ->first();

        if ($roadmap === null) {
            $this->error("Roadmap [{$identifier}] not found.");

            return self::FAILURE;
        }

        $calculator->recalculateRoadmap($roadmap);

        $this->info(sprintf(
            'Recalculated %d nodes. Roadmap progress: %.2f%%.',
            $roadmap->nodes()->count(),
            $roadmap->refresh()->progress_cached,
        ));

        return self::SUCCESS;
    }
}
