<?php

namespace App\Http\Controllers;

use App\Actions\Node\CompleteNode;
use App\Actions\Node\CreateNode;
use App\Actions\Node\CreateNodesFromOutline;
use App\Actions\Node\DeleteNode;
use App\Actions\Node\MoveNode;
use App\Actions\Node\RestoreNode;
use App\Actions\Node\UpdateNode;
use App\Http\Requests\Node\BulkStoreNodesRequest;
use App\Http\Requests\Node\CompleteNodeRequest;
use App\Http\Requests\Node\MoveNodeRequest;
use App\Http\Requests\Node\ReorderNodeRequest;
use App\Http\Requests\Node\StoreNodeRequest;
use App\Http\Requests\Node\UpdateNodeRequest;
use App\Models\Node;
use App\Models\NodeType;
use App\Models\Roadmap;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class NodeController extends Controller
{
    use AuthorizesRequests;

    /**
     * Add a node to the roadmap tree.
     */
    public function store(StoreNodeRequest $request, Roadmap $roadmap, CreateNode $createNode): RedirectResponse
    {
        $parentId = $request->input('parent_id');

        $parent = is_string($parentId) && $parentId !== ''
            ? $roadmap->nodes()->where('public_id', $parentId)->firstOrFail()
            : null;

        $createNode->handle($roadmap, $request->validated(), $parent);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Node added.')]);

        return back();
    }

    /**
     * Add a whole indented outline in one request.
     */
    public function bulk(BulkStoreNodesRequest $request, Roadmap $roadmap, CreateNodesFromOutline $createNodes): RedirectResponse
    {
        $outline = $request->string('outline')->toString();

        $rootTypeId = NodeType::query()->where('user_id', null)->where('key', 'phase')->value('id')
            ?? NodeType::query()->where('key', 'phase')->value('id');
        $childTypeId = NodeType::query()->where('user_id', null)->where('key', 'task')->value('id')
            ?? NodeType::query()->where('key', 'task')->value('id');

        if (! is_int($rootTypeId) || ! is_int($childTypeId)) {
            throw ValidationException::withMessages([
                'outline' => __('Node types are not seeded yet.'),
            ]);
        }

        $created = $createNodes->handle($roadmap, $outline, $rootTypeId, $childTypeId);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice('{1} :count node added.|[2,*] :count nodes added.', $created, ['count' => $created]),
        ]);

        return back();
    }

    /**
     * Update a node's details.
     */
    public function update(UpdateNodeRequest $request, Roadmap $roadmap, Node $node, UpdateNode $updateNode): RedirectResponse
    {
        $this->authorize('update', $node);

        $updateNode->handle($node, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Node updated.')]);

        return back();
    }

    /**
     * Move a node up, down, in, or out.
     */
    public function move(MoveNodeRequest $request, Roadmap $roadmap, Node $node, MoveNode $moveNode): RedirectResponse
    {
        $this->authorize('update', $node);

        /** @var array{direction: string} $attributes */
        $attributes = $request->validated();

        $moveNode->handle($node, $attributes['direction']);

        return back();
    }

    /**
     * Move a node to an explicit parent and position (drag and drop).
     */
    public function reorder(ReorderNodeRequest $request, Roadmap $roadmap, Node $node, MoveNode $moveNode): RedirectResponse
    {
        $this->authorize('update', $node);

        /** @var array{parent_id?: string|null, before_id?: string|null} $attributes */
        $attributes = $request->validated();

        $parentId = $attributes['parent_id'] ?? null;
        $beforeId = $attributes['before_id'] ?? null;

        $parent = $parentId === null
            ? null
            : $roadmap->nodes()->where('public_id', $parentId)->firstOrFail();

        $before = $beforeId === null
            ? null
            : $roadmap->nodes()->where('public_id', $beforeId)->firstOrFail();

        $moveNode->handleReorder($node, $parent, $before);

        return back();
    }

    /**
     * Tick or reopen a leaf node.
     */
    public function complete(CompleteNodeRequest $request, Roadmap $roadmap, Node $node, CompleteNode $completeNode): RedirectResponse
    {
        $this->authorize('update', $node);

        if (! $node->isLeaf()) {
            throw ValidationException::withMessages([
                'node' => __('Only leaf nodes can be completed directly.'),
            ]);
        }

        $completeNode->handle($node, $request->boolean('done'));

        return back();
    }

    /**
     * Restore a soft deleted node and its subtree (used by undo).
     */
    public function restore(Request $request, Roadmap $roadmap, string $node, RestoreNode $restoreNode): RedirectResponse
    {
        $this->authorize('update', $roadmap);

        $target = $roadmap->nodes()->withTrashed()->where('public_id', $node)->firstOrFail();

        $restoreNode->handle($target);

        return back();
    }

    /**
     * Delete a node and its whole subtree.
     */
    public function destroy(Roadmap $roadmap, Node $node, DeleteNode $deleteNode): RedirectResponse
    {
        $this->authorize('delete', $node);

        $deleteNode->handle($node);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Node deleted.')]);

        return back();
    }
}
