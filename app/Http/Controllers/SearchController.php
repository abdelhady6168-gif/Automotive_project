<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Vehicle;
use App\Services\VehicleService;
use Illuminate\Http\JsonResponse;

/**
 * Supplies the full-screen search overlay with matching vehicles.
 *
 * A single-action ("invokable") controller: it only has __invoke(), so the
 * route can point at the class directly. Validation happens in SearchRequest
 * before this method runs; the searching itself is VehicleService's job.
 */
class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, VehicleService $vehicles): JsonResponse
    {
        $results = $vehicles->quickSearch($request->searchTerm())
            ->map(fn (Vehicle $vehicle) => [
                'manufacturer' => $vehicle->manufacturer->name,
                'model' => $vehicle->model,
                'url' => route('vehicles.show', $vehicle),
            ]);

        return response()->json(['results' => $results]);
    }
}
