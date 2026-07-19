<?php

use Illuminate\Support\Facades\Route;
use Whilesmart\Automations\Http\Controllers\AutomationController;
use Whilesmart\Automations\Http\Controllers\AutomationRunController;
use Whilesmart\Automations\Http\Controllers\TriggerController;

Route::get('automations', [AutomationController::class, 'index']);
Route::post('automations', [AutomationController::class, 'store']);

// Literal segments are declared before the {automation} routes so they are not
// swallowed by the model binding.
Route::get('automations/triggers', [TriggerController::class, 'index']);

Route::get('automations/{automation}', [AutomationController::class, 'show']);
Route::match(['put', 'patch'], 'automations/{automation}', [AutomationController::class, 'update']);
Route::delete('automations/{automation}', [AutomationController::class, 'destroy']);
Route::post('automations/{automation}/activate', [AutomationController::class, 'activate']);
Route::post('automations/{automation}/pause', [AutomationController::class, 'pause']);
Route::get('automations/{automation}/runs', [AutomationRunController::class, 'index']);

Route::get('automation-runs/{run}', [AutomationRunController::class, 'show']);
