<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\ReturnStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Review;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PrivacyAdminController extends Controller
{
    private const FINAL_ORDER_STATUSES = [
        OrderStatus::Delivered->value,
        OrderStatus::Canceled->value,
        OrderStatus::Returned->value,
    ];

    private const OPEN_RETURN_STATUSES = [
        ReturnStatus::Requested->value,
        ReturnStatus::Approved->value,
        ReturnStatus::Received->value,
    ];

    private const ANONYMOUS_NAME = 'Cliente anonimizado';

    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $customers = Customer::where(function ($q): void {
            $q->whereNotNull('data_deletion_requested_at')->orWhereNotNull('anonymized_at');
        })
            ->withCount([
                'orders as orders_count',
                'orders as open_orders_count' => fn ($q) => $q->whereNotIn('status', self::FINAL_ORDER_STATUSES),
                'returnRequests as open_returns_count' => fn ($q) => $q->whereIn('status', self::OPEN_RETURN_STATUSES),
            ])
            ->get();

        $rows = $customers
            ->map(fn (Customer $c) => [
                'customerId' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'status' => $c->anonymized_at ? 'anonymized' : 'pending',
                'requestedAt' => $c->data_deletion_requested_at?->toISOString(),
                'anonymizedAt' => $c->anonymized_at?->toISOString(),
                'reason' => $c->data_deletion_reason,
                'ordersCount' => (int) $c->orders_count,
                'openOrders' => (int) $c->open_orders_count,
                'openReturns' => (int) $c->open_returns_count,
                'hasAccount' => $c->password !== null,
            ])
            ->sort(function ($a, $b) {
                $byStatus = ($a['status'] === 'anonymized' ? 1 : 0) <=> ($b['status'] === 'anonymized' ? 1 : 0);
                if ($byStatus !== 0) {
                    return $byStatus;
                }

                return ($b['requestedAt'] ?? $b['anonymizedAt'] ?? '') <=> ($a['requestedAt'] ?? $a['anonymizedAt'] ?? '');
            })
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
    }

    public function anonymize(string $customerId, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Delete);

        $customer = Customer::findOrFail($customerId);

        if ($customer->anonymized_at) {
            throw DomainException::conflict('Este cadastro já foi anonimizado.');
        }
        if ($customer->data_deletion_requested_at === null) {
            throw DomainException::businessRule('O cliente ainda não pediu a exclusão dos dados.');
        }

        $openOrders = $customer->orders()->whereNotIn('status', self::FINAL_ORDER_STATUSES)->count();
        $openReturns = $customer->returnRequests()->whereIn('status', self::OPEN_RETURN_STATUSES)->count();
        if ($openOrders > 0 || $openReturns > 0) {
            throw DomainException::businessRule('Há pedidos ou trocas em andamento. Conclua antes de anonimizar.');
        }

        DB::transaction(function () use ($customer): void {
            $tag = substr($customer->id, -8);
            $anonEmail = "anonimizado-{$tag}@removido.invalid";

            Review::where('customer_id', $customer->id)->update(['author_name' => self::ANONYMOUS_NAME]);
            Address::where('customer_id', $customer->id)->delete();
            $customer->tokens()->delete();

            // forceFill: status/anonymized_at ficam fora do $fillable de Customer
            // (proteção mass-assignment). Ação administrativa LGPD gated por AdminAbility.
            $customer->forceFill([
                'name' => self::ANONYMOUS_NAME,
                'email' => $anonEmail,
                'cpf' => null,
                'phone' => '',
                'birth_date' => null,
                'notes' => null,
                'marketing_opt_in' => false,
                'status' => 'inactive',
                'data_deletion_reason' => null,
                'anonymized_at' => now(),
            ])->save();
        });

        return response()->noContent();
    }

    public function decline(string $customerId, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);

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
