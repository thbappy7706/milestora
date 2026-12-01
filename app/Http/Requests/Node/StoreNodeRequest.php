<?php

namespace App\Http\Requests\Node;

use App\Enums\TrackingMode;
use App\Models\Roadmap;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNodeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $roadmap = $this->route('roadmap');

        return $roadmap instanceof Roadmap
            && ($this->user()?->can('update', $roadmap) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $roadmap = $this->route('roadmap');
        $roadmapId = $roadmap instanceof Roadmap ? $roadmap->id : 0;
        $userId = $this->user()?->id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'node_type_id' => [
                'required',
                Rule::exists('node_types', 'id')->where(
                    fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId),
                ),
            ],
            'parent_id' => [
                'nullable',
                'string',
                Rule::exists('nodes', 'public_id')->where('roadmap_id', $roadmapId),
            ],
            'tracking_mode' => ['nullable', Rule::enum(TrackingMode::class)],
            'estimate_minutes' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'difficulty' => ['nullable', 'integer', 'between:1,5'],
            'weight' => ['nullable', 'numeric', 'min:0.1', 'max:1000'],
            'due_date' => ['nullable', 'date'],
        ];
    }
}
