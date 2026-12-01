import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Check, Loader2, Trash2 } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { commit, create, show } from '@/routes/imports';

type DraftResource = {
    title: string;
    url: string | null;
    kind: string;
};

type DraftNode = {
    title: string;
    type: string;
    confidence: number;
    estimate_minutes: number | null;
    description: string | null;
    status: string | null;
    meta: Record<string, string | number | boolean | null>;
    resources: DraftResource[];
    children: DraftNode[];
};

type Draft = {
    title: string;
    description: string | null;
    meta: Record<string, string | number | boolean | null>;
    nodes: DraftNode[];
    warnings: string[];
};

type ImportSummary = {
    id: string;
    original_name: string;
    status: string;
    parser: string;
    size: number;
    created_at: string;
    draft: Draft | null;
    error: string | null;
    warnings: string[];
};

const typeOptions = [
    'phase',
    'section',
    'topic',
    'task',
    'project',
    'checkpoint',
    'milestone',
    'note',
];

type FlatNode = {
    node: DraftNode;
    path: number[];
    depth: number;
};

function flatten(
    nodes: DraftNode[],
    path: number[] = [],
    depth = 0,
): FlatNode[] {
    return nodes.flatMap((node, index) => {
        const nodePath = [...path, index];

        return [
            { node, path: nodePath, depth },
            ...flatten(node.children, nodePath, depth + 1),
        ];
    });
}

function updateAt(
    nodes: DraftNode[],
    path: number[],
    updater: (node: DraftNode) => DraftNode,
): DraftNode[] {
    const [head, ...rest] = path;

    return nodes.map((node, index) => {
        if (index !== head) {
            return node;
        }

        if (rest.length === 0) {
            return updater(node);
        }

        return { ...node, children: updateAt(node.children, rest, updater) };
    });
}

function removeAt(nodes: DraftNode[], path: number[]): DraftNode[] {
    const [head, ...rest] = path;

    if (rest.length === 0) {
        return nodes.filter((_, index) => index !== head);
    }

    return nodes.map((node, index) =>
        index === head
            ? { ...node, children: removeAt(node.children, rest) }
            : node,
    );
}

export default function ReviewImport({
    import: record,
}: {
    import: ImportSummary;
}) {
    const t = useTranslation();
    const [draft, setDraft] = useState<Draft | null>(record.draft);
    const [saving, setSaving] = useState(false);

    const waiting = record.status === 'pending' || record.status === 'parsing';

    useEffect(() => {
        if (!waiting) {
            return;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['import'] });
        }, 2000);

        return () => window.clearInterval(timer);
    }, [waiting]);

    useEffect(() => {
        if (record.draft !== null) {
            setDraft(record.draft);
        }
    }, [record.draft]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (draft === null) {
            return;
        }

        setSaving(true);

        router.post(
            commit.url({ import: record.id }),
            { draft },
            { onFinish: () => setSaving(false) },
        );
    };

    const rows = draft === null ? [] : flatten(draft.nodes);

    return (
        <>
            <Head title={t('Review import')} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold">
                            {t('Review import')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {record.original_name}
                        </p>
                    </div>

                    <Button variant="outline" asChild>
                        <Link href={create()}>
                            <ArrowLeft />
                            {t('Back to imports')}
                        </Link>
                    </Button>
                </div>

                {waiting && (
                    <Card>
                        <CardContent className="flex items-center gap-3 py-6 text-sm text-muted-foreground">
                            <Loader2 className="size-4 animate-spin" />
                            {t(
                                'Parsing your file. This page refreshes automatically.',
                            )}
                        </CardContent>
                    </Card>
                )}

                {record.error !== null && (
                    <Card className="border-destructive/40">
                        <CardContent className="flex items-center gap-3 py-6 text-sm text-destructive">
                            <AlertTriangle className="size-4" />
                            {record.error}
                        </CardContent>
                    </Card>
                )}

                {draft !== null && (
                    <form onSubmit={submit} className="space-y-4">
                        {(record.warnings.length > 0 ||
                            draft.warnings.length > 0) && (
                            <Card>
                                <CardContent className="space-y-1 py-4 text-xs text-muted-foreground">
                                    {[
                                        ...draft.warnings,
                                        ...record.warnings,
                                    ].map((warning) => (
                                        <p key={warning}>• {warning}</p>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>{t('Draft roadmap')}</CardTitle>
                                <CardDescription>
                                    {t(
                                        'Edit titles and types before importing. Amber badges mark low-confidence guesses.',
                                    )}
                                </CardDescription>
                            </CardHeader>

                            <CardContent className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="draft-title">
                                        {t('Roadmap title')}
                                    </Label>
                                    <Input
                                        id="draft-title"
                                        value={draft.title}
                                        onChange={(event) =>
                                            setDraft({
                                                ...draft,
                                                title: event.target.value,
                                            })
                                        }
                                    />
                                </div>

                                <div className="space-y-1">
                                    {rows.length === 0 ? (
                                        <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                            {t(
                                                'No nodes were detected in this file.',
                                            )}
                                        </p>
                                    ) : (
                                        rows.map(({ node, path, depth }) => (
                                            <div
                                                key={path.join('-')}
                                                className="flex flex-wrap items-center gap-2 rounded-lg border px-2 py-1.5"
                                                style={{
                                                    marginLeft: depth * 20,
                                                }}
                                            >
                                                <span
                                                    className="size-2 shrink-0 rounded-full bg-primary/60"
                                                    aria-hidden
                                                />

                                                <Input
                                                    value={node.title}
                                                    aria-label={t('Node title')}
                                                    onChange={(event) =>
                                                        setDraft({
                                                            ...draft,
                                                            nodes: updateAt(
                                                                draft.nodes,
                                                                path,
                                                                (current) => ({
                                                                    ...current,
                                                                    title: event
                                                                        .target
                                                                        .value,
                                                                }),
                                                            ),
                                                        })
                                                    }
                                                    className="h-8 min-w-40 flex-1"
                                                />

                                                <select
                                                    value={node.type}
                                                    aria-label={t('Type')}
                                                    onChange={(event) =>
                                                        setDraft({
                                                            ...draft,
                                                            nodes: updateAt(
                                                                draft.nodes,
                                                                path,
                                                                (current) => ({
                                                                    ...current,
                                                                    type: event
                                                                        .target
                                                                        .value,
                                                                }),
                                                            ),
                                                        })
                                                    }
                                                    className="h-8 rounded-md border border-input bg-background px-2 text-xs dark:bg-neutral-900"
                                                >
                                                    {typeOptions.map((type) => (
                                                        <option
                                                            key={type}
                                                            value={type}
                                                            className="bg-background dark:bg-neutral-900"
                                                        >
                                                            {t(
                                                                type
                                                                    .charAt(0)
                                                                    .toUpperCase() +
                                                                    type.slice(
                                                                        1,
                                                                    ),
                                                            )}
                                                        </option>
                                                    ))}
                                                </select>

                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'tabular-nums',
                                                        node.confidence < 60 &&
                                                            'border-amber-500/60 text-amber-600',
                                                    )}
                                                    title={t('Confidence')}
                                                >
                                                    {node.confidence}%
                                                </Badge>

                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    aria-label={t(
                                                        'Remove node',
                                                    )}
                                                    onClick={() =>
                                                        setDraft({
                                                            ...draft,
                                                            nodes: removeAt(
                                                                draft.nodes,
                                                                path,
                                                            ),
                                                        })
                                                    }
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="submit" disabled={saving}>
                                <Check />
                                {saving ? t('Importing…') : t('Import roadmap')}
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href={show(record.id)}>
                                    {t('Reload draft')}
                                </Link>
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </>
    );
}

ReviewImport.layout = {
    breadcrumbs: [
        {
            title: 'Import',
            href: create(),
        },
    ],
};
