import { router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Check,
    ClipboardPaste,
    GripVertical,
    IndentDecrease,
    IndentIncrease,
    Plus,
    Redo2,
    Settings2,
    Trash2,
    Undo2,
} from 'lucide-react';
import {
    type DragEvent,
    type FormEvent,
    type KeyboardEvent,
    useEffect,
    useRef,
    useState,
} from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import {
    bulk,
    complete,
    destroy,
    move,
    reorder,
    restore,
    store,
    update,
} from '@/routes/roadmaps/nodes';
import { NodeForm } from './node-form';
import type { NodeRow, NodeTypeOption } from './types';
import { perform, useNodeHistory } from './use-node-history';

export type { NodeRow, NodeTypeOption } from './types';

type Props = {
    roadmapId: string;
    nodes: NodeRow[];
    nodeTypes: NodeTypeOption[];
};

type DropPosition = 'before' | 'after' | 'inside';

const directions: Record<string, 'up' | 'down' | 'indent' | 'outdent'> = {
    ArrowUp: 'up',
    ArrowDown: 'down',
    ArrowLeft: 'outdent',
    ArrowRight: 'indent',
};

function siblingRows(rows: NodeRow[], node: NodeRow): NodeRow[] {
    return rows.filter((row) => row.parent_id === node.parent_id);
}

function nextSiblingId(rows: NodeRow[], node: NodeRow): string | null {
    const siblings = siblingRows(rows, node);
    const index = siblings.findIndex((sibling) => sibling.id === node.id);

    return index === -1 ? null : (siblings[index + 1]?.id ?? null);
}

function isDescendant(
    rows: NodeRow[],
    candidateId: string,
    ancestorId: string,
): boolean {
    let current = rows.find((row) => row.id === candidateId) ?? null;
    let guard = 0;

    while (current !== null && current.parent_id !== null && guard < 1000) {
        if (current.parent_id === ancestorId) {
            return true;
        }

        const parentId = current.parent_id;
        current = rows.find((row) => row.id === parentId) ?? null;
        guard++;
    }

    return false;
}

export function NodeTree({ roadmapId, nodes, nodeTypes }: Props) {
    const t = useTranslation();
    const { push, undo, redo, busy, canUndo, canRedo, undoLabel, redoLabel } =
        useNodeHistory();
    const [addingTo, setAddingTo] = useState<string | null | undefined>(
        undefined,
    );
    const [draftTitle, setDraftTitle] = useState('');
    const [editingId, setEditingId] = useState<string | null>(null);
    const [editingTitle, setEditingTitle] = useState('');
    const [detailNode, setDetailNode] = useState<NodeRow | null>(null);
    const [deletingNode, setDeletingNode] = useState<NodeRow | null>(null);
    const [draggingId, setDraggingId] = useState<string | null>(null);
    const [dropTarget, setDropTarget] = useState<{
        nodeId: string;
        position: DropPosition;
    } | null>(null);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [outline, setOutline] = useState('');
    const [bulkSubmitting, setBulkSubmitting] = useState(false);

    const nodesRef = useRef(nodes);

    useEffect(() => {
        nodesRef.current = nodes;
    }, [nodes]);

    useEffect(() => {
        const handler = (event: globalThis.KeyboardEvent) => {
            const target = event.target as HTMLElement | null;

            if (target === null) {
                return;
            }

            if (
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) ||
                target.isContentEditable
            ) {
                return;
            }

            if (!event.metaKey && !event.ctrlKey) {
                return;
            }

            const key = event.key.toLowerCase();

            if (key !== 'z' && key !== 'y') {
                return;
            }

            event.preventDefault();

            if (key === 'y' || event.shiftKey) {
                void redo();
            } else {
                void undo();
            }
        };

        window.addEventListener('keydown', handler);

        return () => window.removeEventListener('keydown', handler);
    }, [undo, redo]);

    const phaseType =
        nodeTypes.find((type) => type.key === 'phase') ?? nodeTypes[0];
    const taskType =
        nodeTypes.find((type) => type.key === 'task') ?? nodeTypes[0];

    const reorderNode = (
        node: NodeRow,
        parentId: string | null,
        beforeId: string | null,
    ) =>
        perform({
            method: 'post',
            url: reorder.url({ roadmap: roadmapId, node: node.id }),
            data: { parent_id: parentId, before_id: beforeId },
        });

    const addNode = async (parentId: string | null, title: string) => {
        const trimmed = title.trim();

        if (trimmed === '') {
            return;
        }

        const knownIds = new Set(nodesRef.current.map((row) => row.id));

        const payload = {
            title: trimmed,
            parent_id: parentId,
            node_type_id: parentId === null ? phaseType?.id : taskType?.id,
        };

        const created = await perform({
            method: 'post',
            url: store.url({ roadmap: roadmapId }),
            data: payload,
        });

        if (!created) {
            return;
        }

        push({
            label: t('Add node'),
            undo: async () => {
                const node = nodesRef.current
                    .filter(
                        (row) =>
                            row.parent_id === parentId &&
                            row.title === trimmed &&
                            !knownIds.has(row.id),
                    )
                    .at(-1);

                if (node === undefined) {
                    return false;
                }

                return perform({
                    method: 'delete',
                    url: destroy.url({ roadmap: roadmapId, node: node.id }),
                });
            },
            redo: () =>
                perform({
                    method: 'post',
                    url: store.url({ roadmap: roadmapId }),
                    data: payload,
                }),
        });
    };

    const submitAdd = async (event: FormEvent, parentId: string | null) => {
        event.preventDefault();
        await addNode(parentId, draftTitle);
        setDraftTitle('');
        setAddingTo(undefined);
    };

    const saveTitle = async (node: NodeRow) => {
        const title = editingTitle.trim();

        setEditingId(null);

        if (title === '' || title === node.title) {
            return;
        }

        const url = update.url({ roadmap: roadmapId, node: node.id });
        const previousTitle = node.title;

        if (
            await perform({
                method: 'patch',
                url,
                data: { title },
            })
        ) {
            push({
                label: t('Rename node'),
                undo: () =>
                    perform({
                        method: 'patch',
                        url,
                        data: { title: previousTitle },
                    }),
                redo: () => perform({ method: 'patch', url, data: { title } }),
            });
        }
    };

    const moveNode = async (
        node: NodeRow,
        direction: 'up' | 'down' | 'indent' | 'outdent',
    ) => {
        const previousParentId = node.parent_id;
        const previousNextId = nextSiblingId(nodesRef.current, node);

        const url = move.url({ roadmap: roadmapId, node: node.id });
        const data = { direction };

        if (await perform({ method: 'post', url, data })) {
            push({
                label: t('Move node'),
                undo: () => reorderNode(node, previousParentId, previousNextId),
                redo: () => perform({ method: 'post', url, data }),
            });
        }
    };

    const toggleDone = async (node: NodeRow) => {
        const done = node.status !== 'done';
        const url = complete.url({ roadmap: roadmapId, node: node.id });

        if (await perform({ method: 'post', url, data: { done } })) {
            push({
                label: done ? t('Complete node') : t('Reopen node'),
                undo: () =>
                    perform({ method: 'post', url, data: { done: !done } }),
                redo: () => perform({ method: 'post', url, data: { done } }),
            });
        }
    };

    const handleKeyDown = (
        event: KeyboardEvent<HTMLDivElement>,
        node: NodeRow,
    ) => {
        if (!event.altKey) {
            return;
        }

        const direction = directions[event.key];

        if (direction === undefined) {
            return;
        }

        event.preventDefault();
        void moveNode(node, direction);
    };

    const confirmDelete = async () => {
        if (deletingNode === null) {
            return;
        }

        const node = deletingNode;
        setDeletingNode(null);

        const destroyUrl = destroy.url({ roadmap: roadmapId, node: node.id });

        if (await perform({ method: 'delete', url: destroyUrl })) {
            push({
                label: t('Delete node'),
                undo: () =>
                    perform({
                        method: 'post',
                        url: restore.url({
                            roadmap: roadmapId,
                            node: node.id,
                        }),
                    }),
                redo: () => perform({ method: 'delete', url: destroyUrl }),
            });
        }
    };

    const handleDragStart = (
        event: DragEvent<HTMLDivElement>,
        node: NodeRow,
    ) => {
        setDraggingId(node.id);
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', node.id);
    };

    const handleDragOver = (
        event: DragEvent<HTMLDivElement>,
        node: NodeRow,
    ) => {
        if (draggingId === null || draggingId === node.id) {
            return;
        }

        if (isDescendant(nodesRef.current, node.id, draggingId)) {
            setDropTarget(null);

            return;
        }

        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';

        const rect = event.currentTarget.getBoundingClientRect();
        const ratio = (event.clientY - rect.top) / rect.height;

        setDropTarget({
            nodeId: node.id,
            position:
                ratio < 0.25 ? 'before' : ratio > 0.75 ? 'after' : 'inside',
        });
    };

    const handleDrop = async (
        event: DragEvent<HTMLDivElement>,
        node: NodeRow,
    ) => {
        event.preventDefault();

        const target = dropTarget;
        const dragged =
            draggingId === null
                ? undefined
                : nodesRef.current.find((row) => row.id === draggingId);

        setDraggingId(null);
        setDropTarget(null);

        if (
            target === null ||
            dragged === undefined ||
            target.nodeId !== node.id
        ) {
            return;
        }

        if (
            dragged.id === node.id ||
            isDescendant(nodesRef.current, node.id, dragged.id)
        ) {
            return;
        }

        let parentId: string | null;

        if (target.position === 'inside') {
            parentId = node.id;
        } else {
            parentId = node.parent_id;
        }

        const beforeId =
            target.position === 'inside'
                ? null
                : target.position === 'before'
                  ? node.id
                  : nextSiblingId(nodesRef.current, node);

        const previousParentId = dragged.parent_id;
        const previousNextId = nextSiblingId(nodesRef.current, dragged);

        if (previousParentId === parentId && previousNextId === beforeId) {
            return;
        }

        if (await reorderNode(dragged, parentId, beforeId)) {
            push({
                label: t('Move node'),
                undo: () =>
                    reorderNode(dragged, previousParentId, previousNextId),
                redo: () => reorderNode(dragged, parentId, beforeId),
            });
        }
    };

    const submitBulk = (event: FormEvent) => {
        event.preventDefault();

        if (outline.trim() === '') {
            return;
        }

        setBulkSubmitting(true);

        router.post(
            bulk.url({ roadmap: roadmapId }),
            { outline },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setOutline('');
                    setBulkOpen(false);
                },
                onFinish: () => setBulkSubmitting(false),
            },
        );
    };

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => void undo()}
                        disabled={!canUndo || busy}
                        title={
                            undoLabel === null
                                ? t('Undo')
                                : `${t('Undo')}: ${undoLabel}`
                        }
                    >
                        <Undo2 />
                        {t('Undo')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => void redo()}
                        disabled={!canRedo || busy}
                        title={
                            redoLabel === null
                                ? t('Redo')
                                : `${t('Redo')}: ${redoLabel}`
                        }
                    >
                        <Redo2 />
                        {t('Redo')}
                    </Button>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setBulkOpen(true)}
                >
                    <ClipboardPaste />
                    {t('Paste outline')}
                </Button>
            </div>

            <form
                onSubmit={(event) => void submitAdd(event, null)}
                className="flex items-center gap-2"
            >
                <Input
                    value={draftTitle}
                    onChange={(event) => setDraftTitle(event.target.value)}
                    placeholder={t('Add a phase or task…')}
                    aria-label={t('Add a phase or task…')}
                />
                <Button type="submit" disabled={draftTitle.trim() === ''}>
                    <Plus />
                    {t('Add')}
                </Button>
            </form>

            <p className="text-xs text-muted-foreground">
                {t(
                    'Click a title to rename, drag rows to reorder or re-parent, tick leaves to roll progress up, and use Alt + arrow keys to indent, outdent, or reorder. Undo with Ctrl/⌘ + Z.',
                )}
            </p>

            {nodes.length === 0 ? (
                <div className="flex min-h-40 flex-col items-center justify-center gap-1 rounded-lg border border-dashed p-8 text-center">
                    <p className="text-sm font-medium">{t('No nodes yet')}</p>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        {t(
                            'Add a phase above, then nest topics, projects, and checkpoints beneath it.',
                        )}
                    </p>
                </div>
            ) : (
                <div role="tree" className="space-y-0.5">
                    {nodes.map((node) => {
                        const drop =
                            dropTarget?.nodeId === node.id
                                ? dropTarget.position
                                : null;

                        return (
                            <div key={node.id}>
                                <div
                                    role="treeitem"
                                    aria-level={node.depth + 1}
                                    tabIndex={0}
                                    draggable={editingId !== node.id}
                                    onDragStart={(event) =>
                                        handleDragStart(event, node)
                                    }
                                    onDragEnd={() => {
                                        setDraggingId(null);
                                        setDropTarget(null);
                                    }}
                                    onDragOver={(event) =>
                                        handleDragOver(event, node)
                                    }
                                    onDragLeave={() => {
                                        if (dropTarget?.nodeId === node.id) {
                                            setDropTarget(null);
                                        }
                                    }}
                                    onDrop={(event) =>
                                        void handleDrop(event, node)
                                    }
                                    onKeyDown={(event) =>
                                        handleKeyDown(event, node)
                                    }
                                    className={cn(
                                        'group flex items-center gap-2 rounded-lg px-2 py-1.5 outline-none hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring/40',
                                        draggingId === node.id && 'opacity-50',
                                        drop === 'before' &&
                                            'border-t-2 border-primary',
                                        drop === 'after' &&
                                            'border-b-2 border-primary',
                                        drop === 'inside' &&
                                            'bg-primary/10 ring-1 ring-primary/40',
                                    )}
                                    style={{
                                        paddingLeft: 8 + node.depth * 20,
                                    }}
                                >
                                    <GripVertical
                                        className="size-3.5 shrink-0 cursor-grab text-muted-foreground/60"
                                        aria-hidden
                                    />

                                    {node.is_leaf ? (
                                        <Checkbox
                                            checked={node.status === 'done'}
                                            onCheckedChange={() =>
                                                void toggleDone(node)
                                            }
                                            aria-label={t('Mark as done')}
                                            className="size-4 shrink-0"
                                        />
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-5 shrink-0 rounded-full"
                                            aria-label={t('Add child node')}
                                            title={t('Add child node')}
                                            onClick={() => {
                                                setAddingTo(node.id);
                                                setDraftTitle('');
                                            }}
                                        >
                                            <Plus className="size-3.5" />
                                        </Button>
                                    )}

                                    <span
                                        className="size-2 shrink-0 rounded-full"
                                        style={{
                                            backgroundColor:
                                                node.type_color ??
                                                'currentColor',
                                        }}
                                        aria-hidden
                                    />

                                    {editingId === node.id ? (
                                        <Input
                                            autoFocus
                                            value={editingTitle}
                                            onChange={(event) =>
                                                setEditingTitle(
                                                    event.target.value,
                                                )
                                            }
                                            onBlur={() => void saveTitle(node)}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.preventDefault();
                                                    void saveTitle(node);
                                                }

                                                if (event.key === 'Escape') {
                                                    setEditingId(null);
                                                }
                                            }}
                                            className="h-7 max-w-md flex-1 py-0"
                                        />
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setEditingId(node.id);
                                                setEditingTitle(node.title);
                                            }}
                                            className={cn(
                                                'min-w-0 flex-1 truncate text-left text-sm',
                                                node.status === 'done' &&
                                                    'text-muted-foreground line-through',
                                            )}
                                        >
                                            {node.title}
                                        </button>
                                    )}

                                    <span className="hidden shrink-0 text-xs text-muted-foreground sm:inline">
                                        {t(
                                            node.type_label ??
                                                node.type_key ??
                                                '',
                                        )}
                                    </span>

                                    <span className="w-11 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                        {node.status === 'done' ? (
                                            <Check className="ml-auto size-3.5 text-success" />
                                        ) : (
                                            `${Math.round(node.progress)}%`
                                        )}
                                    </span>

                                    <div className="flex shrink-0 items-center gap-0.5 opacity-0 transition group-focus-within:opacity-100 group-hover:opacity-100">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={t('Add child node')}
                                            title={t('Add child node')}
                                            onClick={() => {
                                                setAddingTo(node.id);
                                                setDraftTitle('');
                                            }}
                                        >
                                            <Plus className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="hidden size-7 sm:inline-flex"
                                            aria-label={t('Move up')}
                                            title={t('Move up (Alt + ↑)')}
                                            onClick={() =>
                                                void moveNode(node, 'up')
                                            }
                                        >
                                            <ArrowUp className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="hidden size-7 sm:inline-flex"
                                            aria-label={t('Move down')}
                                            title={t('Move down (Alt + ↓)')}
                                            onClick={() =>
                                                void moveNode(node, 'down')
                                            }
                                        >
                                            <ArrowDown className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="hidden size-7 sm:inline-flex"
                                            aria-label={t('Outdent')}
                                            title={t('Outdent (Alt + ←)')}
                                            onClick={() =>
                                                void moveNode(node, 'outdent')
                                            }
                                        >
                                            <IndentDecrease className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="hidden size-7 sm:inline-flex"
                                            aria-label={t('Indent')}
                                            title={t('Indent (Alt + →)')}
                                            onClick={() =>
                                                void moveNode(node, 'indent')
                                            }
                                        >
                                            <IndentIncrease className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={t('Node details')}
                                            title={t('Node details')}
                                            onClick={() => setDetailNode(node)}
                                        >
                                            <Settings2 className="size-3.5" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="size-7 text-muted-foreground hover:text-destructive"
                                            aria-label={t('Delete')}
                                            title={t('Delete')}
                                            onClick={() =>
                                                setDeletingNode(node)
                                            }
                                        >
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </div>
                                </div>

                                {addingTo === node.id && (
                                    <form
                                        onSubmit={(event) =>
                                            void submitAdd(event, node.id)
                                        }
                                        className="flex items-center gap-2 py-1"
                                        style={{
                                            paddingLeft:
                                                8 + (node.depth + 1) * 20,
                                        }}
                                    >
                                        <Input
                                            autoFocus
                                            value={draftTitle}
                                            onChange={(event) =>
                                                setDraftTitle(
                                                    event.target.value,
                                                )
                                            }
                                            onKeyDown={(event) => {
                                                if (event.key === 'Escape') {
                                                    setAddingTo(undefined);
                                                }
                                            }}
                                            placeholder={t('Add child node…')}
                                            className="h-8 max-w-md"
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={draftTitle.trim() === ''}
                                        >
                                            {t('Add')}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setAddingTo(undefined)
                                            }
                                        >
                                            {t('Cancel')}
                                        </Button>
                                    </form>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            <Dialog open={bulkOpen} onOpenChange={setBulkOpen}>
                <DialogContent>
                    <form onSubmit={submitBulk} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>{t('Paste an outline')}</DialogTitle>
                            <DialogDescription>
                                {t(
                                    'Paste an indented outline or Markdown headings. Each level becomes a child node of the line above it.',
                                )}
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="bulk-outline">{t('Outline')}</Label>
                            <Textarea
                                id="bulk-outline"
                                rows={10}
                                value={outline}
                                onChange={(event) =>
                                    setOutline(event.target.value)
                                }
                                placeholder={t(
                                    'Phase 1: Foundations\n    Week 1: Basics\n        Read the intro\nPhase 2: Practice',
                                )}
                                className="font-mono text-xs"
                                required
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setBulkOpen(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    bulkSubmitting || outline.trim() === ''
                                }
                            >
                                <ClipboardPaste />
                                {t('Add nodes')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={detailNode !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDetailNode(null);
                    }
                }}
            >
                <DialogContent>
                    {detailNode && (
                        <NodeForm
                            key={detailNode.id}
                            roadmapId={roadmapId}
                            node={detailNode}
                            nodeTypes={nodeTypes}
                            onClose={() => setDetailNode(null)}
                            onSaved={push}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={deletingNode !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingNode(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Delete node?')}</DialogTitle>
                        <DialogDescription>
                            {t(
                                'This also deletes every child node beneath it. You can undo the deletion from the toolbar while you stay on this page.',
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeletingNode(null)}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => void confirmDelete()}
                        >
                            {t('Delete')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
