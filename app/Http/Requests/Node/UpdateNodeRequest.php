<?php

namespace App\Http\Requests\Node;

use App\Enums\TrackingMode;
use App\Models\Node;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNodeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $node = $this->route('node');

        return $node instanceof Node
            && ($this->user()?->can('update', $node) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'node_type_id' => [
                'sometimes',
                'required',
                Rule::exists('node_types', 'id')->where(
                    fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId),
                ),
            ],
            'tracking_mode' => ['sometimes', Rule::enum(TrackingMode::class)],
            'estimate_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'difficulty' => ['sometimes', 'integer', 'between:1,5'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0.1', 'max:1000'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'checklist' => ['sometimes', 'array', 'max:100'],
            'checklist.*.label' => ['required', 'string', 'max:255'],
            'checklist.*.done' => ['sometimes', 'boolean'],
            'resources' => ['sometimes', 'array', 'max:50'],
            'resources.*.title' => ['required', 'string', 'max:255'],
            'resources.*.url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'resources.*.kind' => ['sometimes', 'string', Rule::in(['video', 'doc', 'book', 'course', 'repo', 'other'])],
        ];
    }
}
