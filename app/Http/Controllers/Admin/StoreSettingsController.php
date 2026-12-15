<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Settings;
use App\Support\AdminAbility;
use App\Support\StoreProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreSettingsController extends Controller
{
    /** Perfil público da loja (identidade, contato, redes e pontos de retirada). */
    public function show(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::View);

        return response()->json(['data' => StoreProfile::current()]);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'legalName' => ['nullable', 'string', 'max:120'],
            'cnpj' => ['nullable', 'string', 'max:20'],
            'stateRegistration' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'array'],
            'address.zipCode' => ['nullable', 'string', 'max:9'],
            'address.street' => ['nullable', 'string', 'max:120'],
            'address.number' => ['nullable', 'string', 'max:20'],
            'address.complement' => ['nullable', 'string', 'max:60'],
            'address.district' => ['nullable', 'string', 'max:80'],
            'address.city' => ['nullable', 'string', 'max:80'],
            'address.state' => ['nullable', 'string', 'max:2'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'serviceHours' => ['nullable', 'string', 'max:120'],
            'socials' => ['nullable', 'array'],
            'socials.instagram' => ['nullable', 'string', 'max:200'],
            'socials.facebook' => ['nullable', 'string', 'max:200'],
            'socials.tiktok' => ['nullable', 'string', 'max:200'],
            'socials.pinterest' => ['nullable', 'string', 'max:200'],
            'socials.youtube' => ['nullable', 'string', 'max:200'],
            'pickupPoints' => ['nullable', 'array', 'max:6'],
            'pickupPoints.*.id' => ['required', 'string', 'max:60'],
            'pickupPoints.*.name' => ['required', 'string', 'max:60'],
            'pickupPoints.*.address' => ['required', 'string', 'max:160'],
            'pickupPoints.*.schedule' => ['required', 'string', 'max:120'],
            'logoDark' => ['nullable', 'string', 'max:500'],
            'logoLight' => ['nullable', 'string', 'max:500'],
            // Configurações operacionais (persistidas em colunas próprias).
            'checkout' => ['sometimes', 'array'],
            'payments' => ['sometimes', 'array'],
            'shipping' => ['sometimes', 'array'],
            'returns' => ['sometimes', 'array'],
            'uploads' => ['sometimes', 'array'],
            'fiscal' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array'],
        ]);

        $operationalKeys = ['checkout', 'payments', 'shipping', 'returns', 'uploads', 'fiscal', 'seo'];
        $operational = array_intersect_key($data, array_flip($operationalKeys));
        $profile = array_diff_key($data, array_flip($operationalKeys));

        $settings = Settings::firstOrCreate(['id' => 'main']);

        if ($profile !== []) {
            $settings->store = array_merge(StoreProfile::current($settings), $profile);
        }
        foreach ($operational as $key => $value) {
            $settings->{$key} = $value;
        }
        $settings->save();

        return response()->json(['data' => StoreProfile::current($settings->fresh())]);
    }
}
