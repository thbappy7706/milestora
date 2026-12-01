import { Head, Link, router } from '@inertiajs/react';
import { FileText, UploadCloud } from 'lucide-react';
import { type DragEvent, type FormEvent, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { create, show, store } from '@/routes/imports';

type ImportSummary = {
    id: string;
    original_name: string;
    status: string;
    parser: string;
    size: number;
    created_at: string;
};

const statusVariants: Record<string, string> = {
    pending: 'bg-muted text-muted-foreground',
    parsing: 'bg-sky-500/10 text-sky-600',
    needs_review: 'bg-amber-500/10 text-amber-600',
    imported: 'bg-emerald-500/10 text-emerald-600',
    failed: 'bg-destructive/10 text-destructive',
};

export default function CreateImport({
    imports,
    maxSizeKb,
}: {
    imports: ImportSummary[];
    maxSizeKb: number;
}) {
    const t = useTranslation();
    const inputRef = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const [dragging, setDragging] = useState(false);
    const [uploading, setUploading] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (file === null) {
            return;
        }

        setUploading(true);

        router.post(
            store.url(),
            { file },
            {
                forceFormData: true,
                onFinish: () => setUploading(false),
            },
        );
    };

    const handleDrop = (event: DragEvent<HTMLDivElement>) => {
        event.preventDefault();
        setDragging(false);

        const dropped = event.dataTransfer.files[0];

        if (dropped !== undefined) {
            setFile(dropped);
        }
    };

    return (
        <>
            <Head title={t('Import roadmap')} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">
                        {t('Import roadmap')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Upload a Markdown roadmap and review the generated tree before saving it.',
                        )}
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Markdown file')}</CardTitle>
                        <CardDescription>
                            {t(
                                'Headings become phases and sections, bullets become tasks, and resource tables become attachments.',
                            )}
                        </CardDescription>
                    </CardHeader>

                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div
                                onDragOver={(event) => {
                                    event.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={handleDrop}
                                onClick={() => inputRef.current?.click()}
                                className={cn(
                                    'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-10 text-center transition',
                                    dragging
                                        ? 'border-primary bg-primary/5'
                                        : 'hover:border-primary/50 hover:bg-muted/40',
                                )}
                            >
                                <UploadCloud className="size-8 text-muted-foreground" />
                                <p className="text-sm font-medium">
                                    {file === null
                                        ? t(
                                              'Drop a file here or click to browse',
                                          )
                                        : file.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {t('Markdown or text files up to')}{' '}
                                    {Math.round(maxSizeKb / 1024)} MB
                                </p>
                                <input
                                    ref={inputRef}
                                    type="file"
                                    accept=".md,.markdown,.txt,text/markdown,text/plain"
                                    className="hidden"
                                    onChange={(event) =>
                                        setFile(event.target.files?.[0] ?? null)
                                    }
                                />
                            </div>

                            <Button
                                type="submit"
                                disabled={file === null || uploading}
                            >
                                <FileText />
                                {uploading ? t('Uploading…') : t('Upload')}
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                {imports.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Recent imports')}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {imports.map((item) => (
                                <Link
                                    key={item.id}
                                    href={show(item.id)}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm transition hover:border-primary/40"
                                >
                                    <span className="min-w-0 truncate">
                                        {item.original_name}
                                    </span>
                                    <span className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <span>{item.created_at}</span>
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                'border-transparent',
                                                statusVariants[item.status],
                                            )}
                                        >
                                            {t(item.status)}
                                        </Badge>
                                    </span>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

CreateImport.layout = {
    breadcrumbs: [
        {
            title: 'Import',
            href: create(),
        },
    ],
};
