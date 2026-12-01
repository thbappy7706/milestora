<?php

namespace App\Jobs;

use App\Domain\Import\Parsers\MarkdownParser;
use App\Enums\ImportStatus;
use App\Models\Import;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ParseImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $importId) {}

    /**
     * Extract and parse the uploaded file into the canonical draft.
     */
    public function handle(MarkdownParser $parser): void
    {
        $import = Import::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        $import->forceFill([
            'status' => ImportStatus::Parsing,
            'started_at' => now(),
        ])->save();

        try {
            $contents = Storage::disk('local')->get($import->path);

            if (! is_string($contents)) {
                throw new RuntimeException('The stored import was not readable.');
            }

            $parsed = $parser->parse($contents, [
                'daily_goal_minutes' => $import->user?->roadmaps()->value('daily_goal_minutes'),
            ]);

            $import->forceFill([
                'status' => ImportStatus::NeedsReview,
                'parsed_json' => $parsed->toArray(),
                'warnings' => $parsed->warnings,
                'error' => null,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            report($exception);

            $import->forceFill([
                'status' => ImportStatus::Failed,
                'error' => __('We could not read this file. Try exporting it as Markdown and uploading it again.'),
                'finished_at' => now(),
            ])->save();
        }
    }
}
