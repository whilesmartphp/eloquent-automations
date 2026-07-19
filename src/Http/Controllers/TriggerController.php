<?php

namespace Whilesmart\Automations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Whilesmart\Automations\Support\TriggerRegistry;

class TriggerController extends Controller
{
    public function index(TriggerRegistry $registry): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $registry->all(),
        ]);
    }
}
