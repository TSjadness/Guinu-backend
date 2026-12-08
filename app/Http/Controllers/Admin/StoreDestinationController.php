<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminCampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreDestinationController extends Controller
{
    /** Listar destinos de link para campanhas. */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['data' => AdminCampaignService::getLinkTargets()]);
    }
}
