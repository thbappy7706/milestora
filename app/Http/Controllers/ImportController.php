<?php

namespace App\Http\Controllers;

use App\Actions\Import\CommitImport;
use App\Actions\Import\StartImport;
use App\Enums\ImportStatus;
use App\Http\Requests\Import\StoreImportRequest;
use App\Models\Import;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    use AuthorizesRequests;

    /**
     * Show the upload form with recent imports.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Import::class);

        $imports = $request->user()->imports()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Import $import): array => $this->summary($import))
            ->all();

        return Inertia::render('imports/create', [
            'imports' => $imports,
            'maxSizeKb' => (int) config('import.max_size_kb', 10240),
        ]);
    }

    /**
     * Store the upload and start parsing it.
     */
    public function store(StoreImportRequest $request, StartImport $startImport): RedirectResponse
    {
        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return back()->withErrors(['file' => __('Upload a Markdown file to import.')]);
        }

        $import = $startImport->handle($request->user(), $file);

        return to_route('imports.show', $import);
    }

    /**
     * Show the review screen for an import draft.
     */
    public function show(Request $request, Import $import): Response
    {
        $this->authorize('view', $import);

        return Inertia::render('imports/show', [
            'import' => $this->summary($import) + [
                'draft' => $import->parsed_json,
                'error' => $import->error,
                'warnings' => $import->warnings ?? [],
            ],
        ]);
    }

    /**
     * Commit the reviewed draft into a roadmap.
     */
    public function commit(Request $request, Import $import, CommitImport $commitImport): RedirectResponse
    {
        $this->authorize('update', $import);

        if ($import->currentStatus() !== ImportStatus::NeedsReview) {
            return back()->withErrors([
                'import' => __('This import is not ready to review yet.'),
            ]);
        }

        $validated = $request->validate([
            'draft' => ['required', 'array'],
        ]);

        /** @var array<string, mixed> $draft */
        $draft = $validated['draft'];

        $roadmap = $commitImport->handle($import, $draft);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Roadmap imported.')]);

        return to_route('roadmaps.show', $roadmap);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Import $import): array
    {
        return [
            'id' => $import->public_id,
            'original_name' => $import->original_name,
            'status' => $import->currentStatus()->value,
            'parser' => $import->parser,
            'size' => $import->size,
            'created_at' => Carbon::parse($import->created_at)->toDateTimeString(),
        ];
    }
}
