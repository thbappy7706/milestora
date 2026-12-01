<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Import>
 */
class ImportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'roadmap_id' => null,
            'original_name' => 'roadmap.md',
            'path' => 'imports/'.Str::ulid().'.md',
            'mime' => 'text/markdown',
            'size' => 1024,
            'status' => ImportStatus::Pending,
            'parser' => 'md',
            'parsed_json' => null,
            'warnings' => null,
            'error' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }

    /**
     * Indicate that the import has a ready draft.
     *
     * @param  array<string, mixed>  $draft
     */
    public function reviewed(array $draft): static
    {
        return $this->state(fn (): array => [
            'status' => ImportStatus::NeedsReview,
            'parsed_json' => $draft,
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }
}
