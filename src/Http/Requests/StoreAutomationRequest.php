<?php

namespace Whilesmart\Automations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Whilesmart\Automations\Enums\AutomationStatus;
use Whilesmart\Automations\Enums\StepType;
use Whilesmart\OwnerAccess\Concerns\AuthorizesOwnerRequest;

class StoreAutomationRequest extends FormRequest
{
    use AuthorizesOwnerRequest;

    public function authorize(): bool
    {
        return $this->authorizeOwnerInRequest();
    }

    public function rules(): array
    {
        return [
            'owner_type' => ['required', 'string'],
            'owner_id' => ['required'],
            'subject_type' => ['nullable', 'string', 'required_with:subject_id'],
            'subject_id' => ['nullable', 'required_with:subject_type'],
            'name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'trigger' => ['required', 'string', 'max:191'],
            'conditions' => ['nullable', 'array'],
            'conditions.*.field' => ['required_with:conditions', 'string'],
            'conditions.*.operator' => ['required_with:conditions', 'string'],
            'status' => ['nullable', 'string', 'in:'.implode(',', AutomationStatus::values())],
            'metadata' => ['nullable', 'array'],

            // A definition is either an explicit step graph or an actions
            // shorthand the controller expands into a linear chain of steps.
            'steps' => ['array', 'required_without:actions'],
            'steps.*.key' => ['required_with:steps', 'string', 'max:120'],
            'steps.*.name' => ['nullable', 'string', 'max:191'],
            'steps.*.type' => ['required_with:steps', 'string', 'in:'.implode(',', StepType::values())],
            'steps.*.config' => ['nullable', 'array'],
            'steps.*.next_key' => ['nullable', 'string', 'max:120'],
            'steps.*.position' => ['nullable', 'integer'],

            'actions' => ['array', 'required_without:steps'],
            'actions.*.action_type' => ['required_with:actions', 'string', 'max:120'],
            'actions.*.payload' => ['nullable', 'array'],
            'actions.*.risk' => ['nullable', 'string', 'max:20'],
        ];
    }
}
