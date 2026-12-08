<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Settings;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StoreSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::View);

        $settings = Settings::firstOrCreate(['id' => 'main']);

        return response()->json(['data' => [
            'checkout' => $settings->checkout ?? [],
            'payments' => $settings->payments ?? [],
            'shipping' => $settings->shipping ?? [],
            'returns' => $settings->returns ?? [],
            'uploads' => $settings->uploads ?? [],
            'fiscal' => $settings->fiscal ?? [],
            'seo' => $settings->seo ?? [],
        ]]);
    }

    public function update(Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $request->validate([
            'checkout' => ['nullable', 'array'],
            'payments' => ['nullable', 'array'],
            'shipping' => ['nullable', 'array'],
            'returns' => ['nullable', 'array'],
            'uploads' => ['nullable', 'array'],
            'fiscal' => ['nullable', 'array'],
            'seo' => ['nullable', 'array'],
        ]);

        $settings = Settings::firstOrCreate(['id' => 'main']);

        $updates = array_filter($request->only(['checkout', 'payments', 'shipping', 'returns', 'uploads', 'fiscal', 'seo']), fn ($v) => $v !== null);

        if ($updates !== []) {
            $settings->update($updates);
        }

        return response()->noContent();
    }
}
