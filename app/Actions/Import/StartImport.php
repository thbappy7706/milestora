<?php

namespace App\Actions\Import;

use App\Enums\ImportStatus;
use App\Jobs\ParseImportJob;
use App\Models\Import;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class StartImport
{
    /**
     * Store an uploaded file outside the public disk and queue its parse.
     */
    public function handle(User $user, UploadedFile $file): Import
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: 'md');
        $path = $file->storeAs('imports', Str::ulid().'.'.$extension, 'local');

        if (! is_string($path)) {
            throw new RuntimeException('The upload could not be stored.');
        }

        $import = $user->imports()->create([
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize() ?: 0,
            'status' => ImportStatus::Pending,
            'parser' => 'md',
        ]);

        ParseImportJob::dispatch($import->id);

        return $import;
    }
}
