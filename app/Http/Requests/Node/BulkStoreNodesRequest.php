<?php

namespace App\Http\Requests\Node;

use App\Models\Roadmap;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BulkStoreNodesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $roadmap = $this->route('roadmap');

        return $roadmap instanceof Roadmap
            && ($this->user()?->can('create', $roadmap) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'outline' => ['required', 'string', 'max:20000'],
        ];
    }
}
