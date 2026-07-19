<?php

namespace Whilesmart\Automations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Whilesmart\Automations\Enums\AutomationStatus;
use Whilesmart\Automations\Enums\StepType;
use Whilesmart\OwnerAccess\Concerns\AuthorizesOwnerRequest;

class UpdateAutomationRequest extends FormRequest
{
    use AuthorizesOwnerRequest;

    public function authorize(): bool
    {
        return $this->authorizeOwnerOfBoundModel('automation');
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'trigger' => ['sometimes', 'string', 'max:191'],
            'conditions' => ['nullable', 'array'],
            'conditions.*.field' => ['required_with:conditions', 'string'],
            'conditions.*.operator' => ['required_with:conditions', 'string'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', AutomationStatus::values())],
            'metadata' => ['nullable', 'array'],

            'steps' => ['sometimes', 'array'],
            'steps.*.key' => ['required_with:steps', 'string', 'max:120'],
            'steps.*.name' => ['nullable', 'string', 'max:191'],
            'steps.*.type' => ['required_with:steps', 'string', 'in:'.implode(',', StepType::values())],
            'steps.*.config' => ['nullable', 'array'],
            'steps.*.next_key' => ['nullable', 'string', 'max:120'],
            'steps.*.position' => ['nullable', 'integer'],

            'actions' => ['sometimes', 'array'],
            'actions.*.action_type' => ['required_with:actions', 'string', 'max:120'],
            'actions.*.payload' => ['nullable', 'array'],
            'actions.*.risk' => ['nullable', 'string', 'max:20'],
        ];
    }
}
