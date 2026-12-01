<?php

namespace App\Http\Requests\Node;

use App\Models\Node;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReorderNodeRequest extends FormRequest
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
        return [
            'parent_id' => ['nullable', 'string', 'size:26'],
            'before_id' => ['nullable', 'string', 'size:26'],
        ];
    }
}
