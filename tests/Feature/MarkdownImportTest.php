<?php

use App\Domain\Import\Parsers\MarkdownParser;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use App\Models\User;
use Database\Seeders\NodeTypeSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(NodeTypeSeeder::class);
    Storage::fake('local');
});

function sampleRoadmapContents(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/imports/llm-nlp-roadmap-bn.md'));
}

/**
 * @param  list<array<string, mixed>>  $nodes
 * @return list<array<string, mixed>>
 */
function parsedFlat(array $nodes): array
{
    $flat = [];

    foreach ($nodes as $node) {
        $flat[] = $node;
        $flat = array_merge($flat, parsedFlat($node['children'] ?? []));
    }

    return $flat;
}

it('parses the golden sample roadmap into classified phases', function () {
    $parsed = (new MarkdownParser)->parse(sampleRoadmapContents());
    $flat = parsedFlat($parsed->toArray()['nodes']);

    $phases = array_filter($flat, fn (array $node): bool => $node['type'] === 'phase');
    $projects = array_filter($flat, fn (array $node): bool => $node['type'] === 'project');
    $checkpoints = array_filter($flat, fn (array $node): bool => $node['type'] === 'checkpoint');
    $notes = array_filter($flat, fn (array $node): bool => $node['type'] === 'note');

    expect($parsed->title)->toBe('Laravel Developer → LLM/NLP Engineer')
        ->and($parsed->meta['total_weeks'] ?? null)->toBe(36)
        ->and(count($phases))->toBe(8)
        ->and(count($projects))->toBeGreaterThanOrEqual(8)
        ->and(count($checkpoints))->toBeGreaterThanOrEqual(8)
        ->and($notes)->not->toBeEmpty()
        ->and($parsed->nodeCount())->toBeGreaterThan(60);
});

it('collects resource lists and tables as attachments', function () {
    $parsed = (new MarkdownParser)->parse(sampleRoadmapContents());
    $flat = parsedFlat($parsed->toArray()['nodes']);

    $resourceCount = array_sum(array_map(
        fn (array $node): int => count($node['resources'] ?? []),
        $flat,
    ));

    expect($resourceCount)->toBeGreaterThanOrEqual(5)
        ->and($parsed->warnings)->toContain('Resource table imported as resources.');
});

it('keeps routine sections out of progress as notes', function () {
    $parsed = (new MarkdownParser)->parse(sampleRoadmapContents());
    $flat = parsedFlat($parsed->toArray()['nodes']);

    $routine = array_values(array_filter(
        $flat,
        fn (array $node): bool => $node['title'] === 'Routine & Tracker',
    ));

    $noteType = NodeType::query()->where('key', 'note')->sole();

    expect($routine)->toHaveCount(1)
        ->and($routine[0]['type'])->toBe('note')
        ->and($noteType->counts_toward_progress)->toBeFalse();
});

it('uploads a markdown file and stores a reviewable draft', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('imports.store'), [
            'file' => UploadedFile::fake()->createWithContent(
                'roadmap.md',
                sampleRoadmapContents(),
            ),
        ])
        ->assertRedirect();

    $import = Import::query()->sole();

    expect($import->currentStatus())->toBe(ImportStatus::NeedsReview)
        ->and($import->parsed_json)->toBeArray()
        ->and($import->parsed_json['nodes'])->toHaveCount(10)
        ->and($import->user_id)->toBe($user->id);
});

it('rejects non markdown uploads', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('imports.store'), [
            'file' => UploadedFile::fake()->createWithContent('roadmap.pdf', '%PDF-1.4 fake'),
        ])
        ->assertSessionHasErrors('file');

    expect(Import::query()->count())->toBe(0);
});

it('commits the reviewed draft into a roadmap tree', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('imports.store'), [
        'file' => UploadedFile::fake()->createWithContent(
            'roadmap.md',
            sampleRoadmapContents(),
        ),
    ]);

    $import = Import::query()->sole();

    $this->actingAs($user)
        ->post(route('imports.commit', $import), ['draft' => $import->parsed_json])
        ->assertRedirect();

    $roadmap = Roadmap::query()->sole();

    expect($import->fresh()->currentStatus())->toBe(ImportStatus::Imported)
        ->and($import->fresh()->roadmap_id)->toBe($roadmap->id)
        ->and($roadmap->nodes()->count())->toBeGreaterThan(60)
        ->and($roadmap->source_import_id)->toBe($import->id);

    $phase = Node::query()
        ->where('roadmap_id', $roadmap->id)
        ->where('title', 'like', 'Phase 0%')
        ->sole();

    expect($phase->path)->toBe("/{$phase->id}/")
        ->and($phase->depth)->toBe(0)
        ->and($phase->import_key)->not->toBeNull()
        ->and($phase->children()->count())->toBeGreaterThan(0)
        ->and($phase->children()->where('depth', 1)->exists())->toBeTrue();

    $doneTask = Node::query()
        ->where('roadmap_id', $roadmap->id)
        ->where('title', 'Install Python and set up a virtual environment')
        ->sole();

    expect($doneTask->status->value)->toBe('done');
});

it('forbids reviewing another user import', function () {
    $import = Import::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('imports.show', $import))
        ->assertForbidden();
});
