<?php

namespace Whilesmart\Automations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Whilesmart\Automations\Http\Resources\AutomationRunResource;
use Whilesmart\Automations\Models\Automation;
use Whilesmart\Automations\Models\AutomationRun;
use Whilesmart\OwnerAccess\Concerns\AuthorizesOwnerController;

/**
 * Read-only audit of an automation's runs: what fired, in what state, and where
 * a conversational flow is currently parked.
 */
class AutomationRunController extends Controller
{
    use AuthorizesOwnerController;

    public function index(Automation $automation, Request $request): JsonResponse
    {
        $this->authorizeAccessTo($automation, $request->user());

        $runs = $automation->runs()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('created_at')
            ->paginate((int) $request->input('per_page', 25));

        return response()->json([
            'success' => true,
            'data' => AutomationRunResource::collection($runs)->response()->getData(true),
        ]);
    }

    public function show(AutomationRun $run, Request $request): JsonResponse
    {
        $this->authorizeAccessTo($run, $request->user());

        return response()->json([
            'success' => true,
            'data' => new AutomationRunResource($run),
        ]);
    }
}
