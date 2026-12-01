<?php

use App\Enums\NodeStatus;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use App\Models\User;
use Database\Seeders\NodeTypeSeeder;

beforeEach(function () {
    $this->seed(NodeTypeSeeder::class);
});

function nodeTypeByKey(string $key): NodeType
{
    return NodeType::query()->where('key', $key)->firstOrFail();
}

function roadmapFor(User $user): Roadmap
{
    return Roadmap::factory()->for($user)->create();
}

it('adds nodes with materialized paths and depths', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.store', $roadmap), [
            'title' => 'Phase 1',
            'node_type_id' => nodeTypeByKey('phase')->id,
        ])
        ->assertRedirect();

    $phase = Node::query()->sole();

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.store', $roadmap), [
            'title' => 'Topic A',
            'node_type_id' => nodeTypeByKey('topic')->id,
            'parent_id' => $phase->public_id,
            'estimate_minutes' => 60,
        ])
        ->assertRedirect();

    $topic = Node::query()->where('title', 'Topic A')->sole();

    expect($phase->path)->toBe("/{$phase->id}/")
        ->and($phase->depth)->toBe(0)
        ->and($topic->path)->toBe("/{$phase->id}/{$topic->id}/")
        ->and($topic->depth)->toBe(1)
        ->and($topic->weight)->toBe(60.0)
        ->and($topic->parent->is($phase))->toBeTrue();
});

it('rejects guests and non-owners', function () {
    $roadmap = Roadmap::factory()->create();

    $this->post(route('roadmaps.nodes.store', $roadmap), [
        'title' => 'Sneaky',
        'node_type_id' => nodeTypeByKey('task')->id,
    ])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->post(route('roadmaps.nodes.store', $roadmap), [
            'title' => 'Sneaky',
            'node_type_id' => nodeTypeByKey('task')->id,
        ])
        ->assertForbidden();

    expect(Node::query()->count())->toBe(0);
});

it('renames nodes and validates the title', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);
    $node = Node::factory()->for($roadmap)->create(['title' => 'Old']);

    $this->actingAs($user)
        ->patch(route('roadmaps.nodes.update', [$roadmap, $node]), [
            'title' => 'New title',
        ])
        ->assertRedirect();

    expect($node->fresh()->title)->toBe('New title');

    $this->actingAs($user)
        ->patch(route('roadmaps.nodes.update', [$roadmap, $node]), [
            'title' => '',
        ])
        ->assertSessionHasErrors('title');
});

it('indents and outdents whole subtrees', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create(['title' => 'Phase']);
    $first = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'First']);
    $second = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'Second']);
    $grandchild = Node::factory()->for($roadmap)->childOf($second)->create(['title' => 'Deep']);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.move', [$roadmap, $second]), ['direction' => 'indent'])
        ->assertRedirect();

    expect($second->fresh()->parent_id)->toBe($first->id)
        ->and($second->fresh()->depth)->toBe(2)
        ->and($grandchild->fresh()->depth)->toBe(3)
        ->and($grandchild->fresh()->path)->toBe("/{$phase->id}/{$first->id}/{$second->id}/{$grandchild->id}/");

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.move', [$roadmap, $second]), ['direction' => 'outdent'])
        ->assertRedirect();

    expect($second->fresh()->parent_id)->toBe($phase->id)
        ->and($second->fresh()->depth)->toBe(1)
        ->and($grandchild->fresh()->depth)->toBe(2)
        ->and($grandchild->fresh()->path)->toBe("/{$phase->id}/{$second->id}/{$grandchild->id}/");
});

it('reorders siblings', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $first = Node::factory()->for($roadmap)->create(['title' => 'First', 'position' => 1024]);
    $second = Node::factory()->for($roadmap)->create(['title' => 'Second', 'position' => 2048]);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.move', [$roadmap, $second]), ['direction' => 'up'])
        ->assertRedirect();

    expect($second->fresh()->position)->toBe(1024)
        ->and($first->fresh()->position)->toBe(2048);
});

it('rolls progress up the ancestor chain when ticking leaves', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create(['title' => 'Phase']);
    $one = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'One']);
    $two = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'Two']);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.complete', [$roadmap, $one]), ['done' => true])
        ->assertRedirect();

    expect($one->fresh()->status)->toBe(NodeStatus::Done)
        ->and($phase->fresh()->progress_cached)->toBe(50.0)
        ->and($phase->fresh()->status)->toBe(NodeStatus::InProgress)
        ->and($roadmap->fresh()->progress_cached)->toBe(50.0);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.complete', [$roadmap, $two]), ['done' => true])
        ->assertRedirect();

    expect($phase->fresh()->progress_cached)->toBe(100.0)
        ->and($phase->fresh()->status)->toBe(NodeStatus::Done)
        ->and($roadmap->fresh()->progress_cached)->toBe(100.0);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.complete', [$roadmap, $one]), ['done' => false])
        ->assertRedirect();

    expect($one->fresh()->status)->toBe(NodeStatus::Todo)
        ->and($phase->fresh()->progress_cached)->toBe(50.0)
        ->and($roadmap->fresh()->progress_cached)->toBe(50.0);
});

it('refuses to complete a parent node directly', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create();
    Node::factory()->for($roadmap)->childOf($phase)->create();

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.complete', [$roadmap, $phase]), ['done' => true])
        ->assertSessionHasErrors('node');

    expect($phase->fresh()->status)->not->toBe(NodeStatus::Done);
});

it('deletes a node together with its subtree', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create();
    $child = Node::factory()->for($roadmap)->childOf($phase)->create();
    $grandchild = Node::factory()->for($roadmap)->childOf($child)->create();

    $this->actingAs($user)
        ->delete(route('roadmaps.nodes.destroy', [$roadmap, $phase]))
        ->assertRedirect();

    expect(Node::query()->count())->toBe(0)
        ->and(Node::withTrashed()->count())->toBe(3)
        ->and($roadmap->fresh()->progress_cached)->toBe(0.0)
        ->and(Node::query()->find($grandchild->id))->toBeNull();
});

it('reorders a node to an explicit parent and position', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create(['title' => 'Phase']);
    $first = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'First', 'position' => 1024]);
    $second = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'Second', 'position' => 2048]);
    $third = Node::factory()->for($roadmap)->childOf($phase)->create(['title' => 'Third', 'position' => 3072]);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.reorder', [$roadmap, $third]), [
            'parent_id' => $phase->public_id,
            'before_id' => $first->public_id,
        ])
        ->assertRedirect();

    $titles = $phase->children()->pluck('title')->all();

    expect($titles)->toBe(['Third', 'First', 'Second'])
        ->and($third->fresh()->parent_id)->toBe($phase->id);

    $other = Node::factory()->for($roadmap)->create(['title' => 'Other phase']);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.reorder', [$roadmap, $third]), [
            'parent_id' => $other->public_id,
        ])
        ->assertRedirect();

    expect($third->fresh()->parent_id)->toBe($other->id)
        ->and($third->fresh()->depth)->toBe(1)
        ->and($third->fresh()->path)->toBe("/{$other->id}/{$third->id}/");
});

it('restores a deleted subtree', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $phase = Node::factory()->for($roadmap)->create();
    $child = Node::factory()->for($roadmap)->childOf($phase)->create();

    $this->actingAs($user)
        ->delete(route('roadmaps.nodes.destroy', [$roadmap, $phase]))
        ->assertRedirect();

    expect(Node::query()->count())->toBe(0);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.restore', [$roadmap, $phase->public_id]))
        ->assertRedirect();

    expect(Node::query()->count())->toBe(2)
        ->and($phase->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->path)->toBe("/{$phase->id}/{$child->id}/");
});

it('creates nodes from a pasted indented outline', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.bulk', $roadmap), [
            'outline' => implode("\n", [
                'Phase 1: Foundations',
                '    Week 1: Basics',
                '        Read the intro',
                '    Week 2: Practice',
                'Phase 2: Projects',
            ]),
        ])
        ->assertRedirect();

    $phase = Node::query()->where('title', 'Phase 1: Foundations')->sole();
    $week = Node::query()->where('title', 'Week 1: Basics')->sole();
    $task = Node::query()->where('title', 'Read the intro')->sole();

    expect(Node::query()->count())->toBe(5)
        ->and($phase->depth)->toBe(0)
        ->and($week->parent_id)->toBe($phase->id)
        ->and($week->depth)->toBe(1)
        ->and($task->parent_id)->toBe($week->id)
        ->and($task->path)->toBe("/{$phase->id}/{$week->id}/{$task->id}/")
        ->and($task->nodeType->key)->toBe('task');
});

it('stores checklist items and resources with recalculated progress', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);
    $node = Node::factory()->for($roadmap)->create([
        'tracking_mode' => 'checklist',
        'node_type_id' => nodeTypeByKey('topic')->id,
    ]);

    $this->actingAs($user)
        ->patch(route('roadmaps.nodes.update', [$roadmap, $node]), [
            'checklist' => [
                ['label' => 'Read the chapter', 'done' => true],
                ['label' => 'Solve three exercises', 'done' => false],
            ],
            'resources' => [
                ['title' => 'Kaggle Learn', 'url' => 'https://www.kaggle.com/learn', 'kind' => 'course'],
            ],
        ])
        ->assertRedirect();

    $node->refresh();

    expect($node->meta['checklist'])->toHaveCount(2)
        ->and($node->progress_cached)->toBe(50.0)
        ->and($node->resources()->count())->toBe(1)
        ->and($node->resources()->sole()->kind)->toBe('course');
});

it('scopes node binding to the roadmap and validates parents', function () {
    $user = User::factory()->create();
    $roadmap = roadmapFor($user);
    $otherRoadmap = roadmapFor($user);

    $foreignParent = Node::factory()->for($otherRoadmap)->create();
    $node = Node::factory()->for($roadmap)->create();

    $this->actingAs($user)
        ->post(route('roadmaps.nodes.store', $roadmap), [
            'title' => 'Topic',
            'node_type_id' => nodeTypeByKey('topic')->id,
            'parent_id' => $foreignParent->public_id,
        ])
        ->assertSessionHasErrors('parent_id');

    $this->actingAs($user)
        ->patch(route('roadmaps.nodes.update', [$otherRoadmap, $node]), [
            'title' => 'Wrong roadmap',
        ])
        ->assertNotFound();
});
