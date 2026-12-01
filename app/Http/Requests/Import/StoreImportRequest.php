<?php

namespace App\Http\Requests\Import;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreImportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.(int) config('import.max_size_kb', 10240),
                'extensions:md,markdown,txt',
                'mimetypes:text/plain,text/markdown,text/x-markdown,application/octet-stream',
            ],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.extensions' => __('Upload a Markdown (.md) or plain text (.txt) file.'),
        ];
    }
}
