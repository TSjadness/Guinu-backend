<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PrivacyAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $requests = Customer::whereNotNull('data_deletion_requested_at')
            ->whereNull('anonymized_at')
            ->orderBy('data_deletion_requested_at')
            ->get();

        return response()->json([
            'data' => $requests->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'requestedAt' => $c->data_deletion_requested_at?->toISOString(),
                'reason' => $c->data_deletion_reason,
            ])->values()->all(),
        ]);
    }

    public function anonymize(string $customerId, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $customer = Customer::findOrFail($customerId);

        $customer->update([
            'name' => 'Usuário Anonimizado',
            'email' => 'anonimizado+'.$customer->id.'@deleted.invalid',
            'phone' => '00000000000',
            'cpf' => null,
            'birth_date' => null,
            'notes' => null,
            'marketing_opt_in' => false,
            'anonymized_at' => now(),
        ]);

        return response()->noContent();
    }

    public function decline(string $customerId, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $customer = Customer::whereNotNull('data_deletion_requested_at')
            ->whereNull('anonymized_at')
            ->findOrFail($customerId);

        $customer->update([
            'data_deletion_requested_at' => null,
            'data_deletion_reason' => null,
        ]);

        return response()->noContent();
    }
}
