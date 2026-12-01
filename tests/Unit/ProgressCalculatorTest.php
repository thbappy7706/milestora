<?php

use App\Enums\NodeStatus;
use App\Enums\TrackingMode;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use App\Support\ProgressCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->calculator = new ProgressCalculator;
});

it('scores checkbox leaves from their done status', function () {
    $roadmap = Roadmap::factory()->create();
    $leaf = Node::factory()->for($roadmap)->create([
        'tracking_mode' => TrackingMode::Checkbox,
        'status' => NodeStatus::Todo,
    ]);

    expect($this->calculator->leafProgress($leaf))->toBe(0.0);

    $leaf->forceFill(['status' => NodeStatus::Done])->saveQuietly();

    expect($this->calculator->leafProgress($leaf))->toBe(100.0);
});

it('clamps numeric and timed leaves to one hundred percent', function () {
    $roadmap = Roadmap::factory()->create();

    $numeric = Node::factory()->for($roadmap)->create([
        'tracking_mode' => TrackingMode::Numeric,
        'current_value' => 30,
        'target_value' => 60,
    ]);

    $timed = Node::factory()->for($roadmap)->create([
        'tracking_mode' => TrackingMode::Timed,
        'logged_minutes_cached' => 45,
        'estimate_minutes' => 120,
    ]);

    $over = Node::factory()->for($roadmap)->create([
        'tracking_mode' => TrackingMode::Numeric,
        'current_value' => 90,
        'target_value' => 60,
    ]);

    expect($this->calculator->leafProgress($numeric))->toBe(50.0)
        ->and($this->calculator->leafProgress($timed))->toBe(37.5)
        ->and($this->calculator->leafProgress($over))->toBe(100.0);
});

it('forces timed leaves to one hundred percent when done', function () {
    $leaf = Node::factory()->create([
        'tracking_mode' => TrackingMode::Timed,
        'status' => NodeStatus::Done,
        'logged_minutes_cached' => 5,
        'estimate_minutes' => 120,
    ]);

    expect($this->calculator->leafProgress($leaf))->toBe(100.0);
});

it('scores checklist leaves from their meta items', function () {
    $leaf = Node::factory()->create([
        'tracking_mode' => TrackingMode::Checklist,
        'meta' => [
            'checklist' => [
                ['label' => 'Read', 'done' => true],
                ['label' => 'Practice', 'done' => false],
            ],
        ],
    ]);

    expect($this->calculator->leafProgress($leaf))->toBe(50.0);
});

it('rolls siblings up by weight and excludes skipped children', function () {
    $roadmap = Roadmap::factory()->create();
    $parent = Node::factory()->for($roadmap)->create();

    Node::factory()->for($roadmap)->childOf($parent)->create([
        'weight' => 10,
        'progress_cached' => 100,
    ]);

    Node::factory()->for($roadmap)->childOf($parent)->create([
        'weight' => 30,
        'progress_cached' => 0,
    ]);

    Node::factory()->for($roadmap)->childOf($parent)->create([
        'weight' => 100,
        'progress_cached' => 100,
        'status' => NodeStatus::Skipped,
    ]);

    $this->calculator->recalculate($parent);

    expect($parent->fresh()->progress_cached)->toBe(25.0)
        ->and($parent->fresh()->status)->toBe(NodeStatus::InProgress);
});

it('ignores node types that do not count toward progress', function () {
    $roadmap = Roadmap::factory()->create();
    $noteType = NodeType::factory()->create(['counts_toward_progress' => false]);
    $parent = Node::factory()->for($roadmap)->create();

    Node::factory()->for($roadmap)->childOf($parent)->create([
        'weight' => 1000,
        'progress_cached' => 0,
        'node_type_id' => $noteType->id,
    ]);

    $done = Node::factory()->for($roadmap)->childOf($parent)->create([
        'weight' => 1,
        'progress_cached' => 100,
        'status' => NodeStatus::Done,
    ]);

    $this->calculator->recalculate($parent);

    expect($parent->fresh()->progress_cached)->toBe(100.0)
        ->and($done->fresh()->status)->toBe(NodeStatus::Done);
});

it('falls back to the estimate when a node weight is empty', function () {
    $node = Node::factory()->create([
        'weight' => 0,
        'estimate_minutes' => 90,
    ]);

    expect($this->calculator->weight($node))->toBe(90.0);
});

it('recalculates the ancestor chain and roadmap total', function () {
    $roadmap = Roadmap::factory()->create();
    $phase = Node::factory()->for($roadmap)->create();
    $section = Node::factory()->for($roadmap)->childOf($phase)->create();
    $leaf = Node::factory()->for($roadmap)->childOf($section)->done()->create();

    $this->calculator->recalculateChain($leaf);

    expect($leaf->fresh()->progress_cached)->toBe(100.0)
        ->and($section->fresh()->progress_cached)->toBe(100.0)
        ->and($section->fresh()->status)->toBe(NodeStatus::Done)
        ->and($phase->fresh()->progress_cached)->toBe(100.0)
        ->and($phase->fresh()->status)->toBe(NodeStatus::Done)
        ->and($this->calculator->roadmapProgress($roadmap))->toBe(100.0);
});
