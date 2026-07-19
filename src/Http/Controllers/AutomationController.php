<?php

namespace Whilesmart\Automations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Whilesmart\Automations\Enums\AutomationStatus;
use Whilesmart\Automations\Http\Requests\StoreAutomationRequest;
use Whilesmart\Automations\Http\Requests\UpdateAutomationRequest;
use Whilesmart\Automations\Http\Resources\AutomationResource;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Support\StepDefinition;
use Whilesmart\OwnerAccess\Concerns\AuthorizesOwnerController;

class AutomationController extends Controller
{
    use AuthorizesOwnerController;

    public function index(Request $request): JsonResponse
    {
        $query = $this->scopeAccessibleOwners(Automation::query(), $request->user());

        if ($request->filled('owner_type') && $request->filled('owner_id')) {
            $query->forOwnerKey($request->input('owner_type'), $request->input('owner_id'));
        }

        if ($request->filled('trigger')) {
            $query->forTrigger($request->input('trigger'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $automations = $query->with('steps')
            ->orderByDesc('created_at')
            ->paginate((int) $request->input('per_page', 25));

        return response()->json([
            'success' => true,
            'data' => AutomationResource::collection($automations)->response()->getData(true),
        ]);
    }

    public function store(StoreAutomationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $steps = StepDefinition::fromInput($data);

        $automation = DB::transaction(function () use ($data, $steps) {
            $automation = Automation::create(Arr::except($data, ['steps', 'actions']));
            $automation->steps()->createMany($steps);

            return $automation;
        });

        return response()->json([
            'success' => true,
            'data' => new AutomationResource($automation->load('steps')),
        ], 201);
    }

    public function show(Automation $automation, Request $request): JsonResponse
    {
        $this->authorizeAccessTo($automation, $request->user());

        return response()->json([
            'success' => true,
            'data' => new AutomationResource($automation->load('steps')),
        ]);
    }

    public function update(UpdateAutomationRequest $request, Automation $automation): JsonResponse
    {
        $this->authorizeAccessTo($automation, $request->user());

        $data = $request->validated();
        $redefining = array_key_exists('steps', $data) || array_key_exists('actions', $data);

        DB::transaction(function () use ($automation, $data, $redefining) {
            $automation->fill(Arr::except($data, ['steps', 'actions']));
            $automation->version = $automation->version + 1;
            $automation->save();

            if ($redefining) {
                $automation->steps()->forceDelete();
                $automation->steps()->createMany(StepDefinition::fromInput($data));
            }
        });

        return response()->json([
            'success' => true,
            'data' => new AutomationResource($automation->fresh('steps')),
        ]);
    }

    public function destroy(Automation $automation, Request $request): JsonResponse
    {
        $this->authorizeAccessTo($automation, $request->user());

        $automation->delete();

        return response()->json(['success' => true]);
    }

    public function activate(Automation $automation, Request $request): JsonResponse
    {
        return $this->transition($automation, $request, AutomationStatus::Active);
    }

    public function pause(Automation $automation, Request $request): JsonResponse
    {
        return $this->transition($automation, $request, AutomationStatus::Paused);
    }

    private function transition(Automation $automation, Request $request, AutomationStatus $status): JsonResponse
    {
        $this->authorizeAccessTo($automation, $request->user());

        $automation->forceFill(['status' => $status->value])->save();

        return response()->json([
            'success' => true,
            'data' => new AutomationResource($automation->fresh('steps')),
        ]);
    }
}
