import { router } from '@inertiajs/react';
import { Eye, EyeOff, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import ReactMarkdown from 'react-markdown';
import rehypeSanitize from 'rehype-sanitize';
import remarkGfm from 'remark-gfm';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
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
import { update } from '@/routes/roadmaps/nodes';
import type { HistoryEntry } from './use-node-history';
import { perform } from './use-node-history';
import type { NodeRow, NodeTypeOption } from './types';

const fieldClassName =
    'border-input flex h-9 w-full rounded-md border bg-background px-3 py-1 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-ring/50 dark:bg-neutral-900 dark:text-neutral-100';

const resourceKinds = ['video', 'doc', 'book', 'course', 'repo', 'other'];

type ChecklistDraft = { label: string; done: boolean };
type ResourceDraft = { title: string; url: string; kind: string };

export function NodeForm({
    roadmapId,
    node,
    nodeTypes,
    onClose,
    onSaved,
}: {
    roadmapId: string;
    node: NodeRow;
    nodeTypes: NodeTypeOption[];
    onClose: () => void;
    onSaved: (entry: HistoryEntry) => void;
}) {
    const t = useTranslation();
    const [title, setTitle] = useState(node.title);
    const [description, setDescription] = useState(node.description ?? '');
    const [nodeTypeId, setNodeTypeId] = useState(String(node.node_type_id));
    const [trackingMode, setTrackingMode] = useState(node.tracking_mode);
    const [estimate, setEstimate] = useState(
        node.estimate_minutes === null ? '' : String(node.estimate_minutes),
    );
    const [difficulty, setDifficulty] = useState(String(node.difficulty));
    const [weight, setWeight] = useState(String(node.weight));
    const [dueDate, setDueDate] = useState(node.due_date ?? '');
    const [previewing, setPreviewing] = useState(false);
    const [checklist, setChecklist] = useState<ChecklistDraft[]>(
        node.checklist.map((item) => ({ label: item.label, done: item.done })),
    );
    const [resources, setResources] = useState<ResourceDraft[]>(
        node.resources.map((resource) => ({
            title: resource.title,
            url: resource.url ?? '',
            kind: resource.kind,
        })),
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (title.trim() === '') {
            return;
        }

        const url = update.url({ roadmap: roadmapId, node: node.id });

        const payload = {
            title: title.trim(),
            description: description.trim() === '' ? null : description,
            node_type_id: Number(nodeTypeId),
            tracking_mode: trackingMode,
            estimate_minutes: estimate === '' ? null : Number(estimate),
            difficulty: Number(difficulty),
            weight: Number(weight),
            due_date: dueDate === '' ? null : dueDate,
            checklist: checklist
                .map((item) => ({ label: item.label.trim(), done: item.done }))
                .filter((item) => item.label !== ''),
            resources: resources
                .map((item) => ({
                    title: item.title.trim(),
                    url: item.url.trim() === '' ? null : item.url.trim(),
                    kind: item.kind,
                }))
                .filter((item) => item.title !== ''),
        };

        const previous = {
            title: node.title,
            description: node.description,
            node_type_id: node.node_type_id,
            tracking_mode: node.tracking_mode,
            estimate_minutes: node.estimate_minutes,
            difficulty: node.difficulty,
            weight: node.weight,
            due_date: node.due_date,
            checklist: node.checklist,
            resources: node.resources.map((item) => ({
                title: item.title,
                url: item.url,
                kind: item.kind,
            })),
        };

        router.patch(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                onSaved({
                    label: t('Edit node'),
                    undo: () =>
                        perform({ method: 'patch', url, data: previous }),
                    redo: () =>
                        perform({ method: 'patch', url, data: payload }),
                });
                onClose();
            },
        });
    };

    return (
        <form
            onSubmit={submit}
            className="max-h-[80vh] space-y-4 overflow-y-auto pr-1"
        >
            <DialogHeader>
                <DialogTitle>{t('Node details')}</DialogTitle>
                <DialogDescription>
                    {t(
                        'Estimates set the default weight, so longer topics count for more in the rollup.',
                    )}
                </DialogDescription>
            </DialogHeader>

            <div className="grid gap-2">
                <Label htmlFor="node-title">{t('Title')}</Label>
                <Input
                    id="node-title"
                    value={title}
                    onChange={(event) => setTitle(event.target.value)}
                    required
                />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="node-type">{t('Type')}</Label>
                    <select
                        id="node-type"
                        value={nodeTypeId}
                        onChange={(event) => setNodeTypeId(event.target.value)}
                        className={fieldClassName}
                    >
                        {nodeTypes.map((type) => (
                            <option
                                key={type.id}
                                value={type.id}
                                className="bg-background text-foreground dark:bg-neutral-900 dark:text-neutral-100"
                            >
                                {t(type.label)}
                            </option>
                        ))}
                    </select>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="node-tracking">{t('Tracking')}</Label>
                    <select
                        id="node-tracking"
                        value={trackingMode}
                        onChange={(event) =>
                            setTrackingMode(event.target.value)
                        }
                        className={fieldClassName}
                    >
                        {['checkbox', 'numeric', 'timed', 'checklist'].map(
                            (mode) => (
                                <option
                                    key={mode}
                                    value={mode}
                                    className="bg-background text-foreground dark:bg-neutral-900 dark:text-neutral-100"
                                >
                                    {t(mode)}
                                </option>
                            ),
                        )}
                    </select>
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                    <Label htmlFor="node-estimate">
                        {t('Estimate (minutes)')}
                    </Label>
                    <Input
                        id="node-estimate"
                        type="number"
                        min={1}
                        value={estimate}
                        onChange={(event) => setEstimate(event.target.value)}
                    />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="node-difficulty">{t('Difficulty')}</Label>
                    <select
                        id="node-difficulty"
                        value={difficulty}
                        onChange={(event) => setDifficulty(event.target.value)}
                        className={fieldClassName}
                    >
                        {[1, 2, 3, 4, 5].map((level) => (
                            <option
                                key={level}
                                value={level}
                                className="bg-background text-foreground dark:bg-neutral-900 dark:text-neutral-100"
                            >
                                {level}
                            </option>
                        ))}
                    </select>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="node-weight">{t('Weight')}</Label>
                    <Input
                        id="node-weight"
                        type="number"
                        min={0.1}
                        step={0.1}
                        value={weight}
                        onChange={(event) => setWeight(event.target.value)}
                    />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="node-due-date">{t('Due date')}</Label>
                <Input
                    id="node-due-date"
                    type="date"
                    value={dueDate}
                    onChange={(event) => setDueDate(event.target.value)}
                />
            </div>

            <div className="grid gap-2">
                <div className="flex items-center justify-between">
                    <Label htmlFor="node-description">{t('Description')}</Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setPreviewing((value) => !value)}
                    >
                        {previewing ? <EyeOff /> : <Eye />}
                        {previewing ? t('Edit') : t('Preview')}
                    </Button>
                </div>

                {previewing ? (
                    <div className="min-h-24 space-y-2 rounded-md border p-3 text-sm [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground [&_code]:rounded [&_code]:bg-muted [&_code]:px-1 [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-medium [&_li]:ml-4 [&_li]:list-disc [&_ol>li]:list-decimal [&_p]:leading-relaxed">
                        {description.trim() === '' ? (
                            <p className="text-muted-foreground">
                                {t('Nothing to preview yet.')}
                            </p>
                        ) : (
                            <ReactMarkdown
                                remarkPlugins={[remarkGfm]}
                                rehypePlugins={[rehypeSanitize]}
                            >
                                {description}
                            </ReactMarkdown>
                        )}
                    </div>
                ) : (
                    <Textarea
                        id="node-description"
                        rows={5}
                        value={description}
                        onChange={(event) => setDescription(event.target.value)}
                        placeholder={t('Markdown supported.')}
                    />
                )}
            </div>

            <div className="grid gap-2">
                <div className="flex items-center justify-between">
                    <Label>{t('Checklist')}</Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() =>
                            setChecklist((items) => [
                                ...items,
                                { label: '', done: false },
                            ])
                        }
                    >
                        <Plus />
                        {t('Add item')}
                    </Button>
                </div>

                {checklist.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'Checklist items drive progress for nodes using the checklist tracking mode.',
                        )}
                    </p>
                ) : (
                    <div className="space-y-2">
                        {checklist.map((item, index) => (
                            <div
                                key={index}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    checked={item.done}
                                    onCheckedChange={(checked) =>
                                        setChecklist((items) =>
                                            items.map((entry, position) =>
                                                position === index
                                                    ? {
                                                          ...entry,
                                                          done:
                                                              checked === true,
                                                      }
                                                    : entry,
                                            ),
                                        )
                                    }
                                    aria-label={t('Mark item as done')}
                                />
                                <Input
                                    value={item.label}
                                    onChange={(event) =>
                                        setChecklist((items) =>
                                            items.map((entry, position) =>
                                                position === index
                                                    ? {
                                                          ...entry,
                                                          label: event.target
                                                              .value,
                                                      }
                                                    : entry,
                                            ),
                                        )
                                    }
                                    placeholder={t('Checklist item')}
                                    className="h-8"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 text-muted-foreground hover:text-destructive"
                                    aria-label={t('Remove item')}
                                    onClick={() =>
                                        setChecklist((items) =>
                                            items.filter(
                                                (_, position) =>
                                                    position !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-3.5" />
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <div className="grid gap-2">
                <div className="flex items-center justify-between">
                    <Label>{t('Resources')}</Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() =>
                            setResources((items) => [
                                ...items,
                                { title: '', url: '', kind: 'other' },
                            ])
                        }
                    >
                        <Plus />
                        {t('Add resource')}
                    </Button>
                </div>

                {resources.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        {t('Attach books, videos, courses, or repositories.')}
                    </p>
                ) : (
                    <div className="space-y-2">
                        {resources.map((resource, index) => (
                            <div
                                key={index}
                                className="grid gap-2 sm:grid-cols-[1fr_1fr_auto_auto]"
                            >
                                <Input
                                    value={resource.title}
                                    onChange={(event) =>
                                        setResources((items) =>
                                            items.map((entry, position) =>
                                                position === index
                                                    ? {
                                                          ...entry,
                                                          title: event.target
                                                              .value,
                                                      }
                                                    : entry,
                                            ),
                                        )
                                    }
                                    placeholder={t('Title')}
                                    className="h-8"
                                />
                                <Input
                                    value={resource.url}
                                    onChange={(event) =>
                                        setResources((items) =>
                                            items.map((entry, position) =>
                                                position === index
                                                    ? {
                                                          ...entry,
                                                          url: event.target
                                                              .value,
                                                      }
                                                    : entry,
                                            ),
                                        )
                                    }
                                    placeholder="https://"
                                    className="h-8"
                                />
                                <select
                                    value={resource.kind}
                                    onChange={(event) =>
                                        setResources((items) =>
                                            items.map((entry, position) =>
                                                position === index
                                                    ? {
                                                          ...entry,
                                                          kind: event.target
                                                              .value,
                                                      }
                                                    : entry,
                                            ),
                                        )
                                    }
                                    aria-label={t('Resource kind')}
                                    className={cn(fieldClassName, 'h-8')}
                                >
                                    {resourceKinds.map((kind) => (
                                        <option
                                            key={kind}
                                            value={kind}
                                            className="bg-background text-foreground dark:bg-neutral-900 dark:text-neutral-100"
                                        >
                                            {t(kind)}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 text-muted-foreground hover:text-destructive"
                                    aria-label={t('Remove resource')}
                                    onClick={() =>
                                        setResources((items) =>
                                            items.filter(
                                                (_, position) =>
                                                    position !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-3.5" />
                                </Button>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <DialogFooter>
                <Button type="button" variant="outline" onClick={onClose}>
                    {t('Cancel')}
                </Button>
                <Button type="submit">
                    <Pencil />
                    {t('Save changes')}
                </Button>
            </DialogFooter>
        </form>
    );
}
