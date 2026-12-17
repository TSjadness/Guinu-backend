<?php

namespace App\Services\Customer;

use App\Enums\ActiveStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminCustomerService
{
    public static function listCustomers(array $filters): LengthAwarePaginator
    {
        $q = Customer::orderByDesc('created_at');

        if (! empty($filters['q'])) {
            $search = '%'.mb_strtolower($filters['q']).'%';
            $q->where(function ($w) use ($search): void {
                $w->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$search])
                    ->orWhere('phone', 'LIKE', $search);
            });
        }

        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }

        if (! empty($filters['type'])) {
            $q->where('type', $filters['type']);
        }

        if (! empty($filters['segment'])) {
            match ($filters['segment']) {
                'recurring' => $q->whereRaw('stats_orders_count >= ?', [static::getRecurringMinOrders()]),
                'pending_deletion' => $q->whereNotNull('data_deletion_requested_at')->whereNull('anonymized_at'),
                default => null,
            };
        }

        return $q->paginate(20);
    }

    public static function getCustomer(string $id): Customer
    {
        return Customer::with([
            'addresses',
            'orders' => fn ($q) => $q->withSum('items as items_count', 'qty')->latest()->limit(20),
            'reviews' => fn ($q) => $q->latest(),
            'returnRequests' => fn ($q) => $q->latest(),
        ])->findOrFail($id);
    }

    public static function saveNotes(string $id, string $notes): Customer
    {
        $customer = Customer::findOrFail($id);
        $customer->update(['notes' => $notes]);

        return $customer;
    }

    public static function setStatus(string $id, string $status): Customer
    {
        $customer = Customer::findOrFail($id);

        try {
            $statusEnum = ActiveStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        // forceFill: status está fora do $fillable de Customer (proteção mass-assignment).
        $customer->forceFill(['status' => $statusEnum])->save();

        return $customer->fresh();
    }

    public static function listRecurringCustomers(array $filters = []): LengthAwarePaginator
    {
        $min = static::getRecurringMinOrders();

        $q = Customer::where('stats_orders_count', '>=', $min)
            ->where('status', 'active')
            ->orderByDesc('stats_orders_count');

        if (! empty($filters['q'])) {
            $search = '%'.mb_strtolower($filters['q']).'%';
            $q->where(function ($w) use ($search): void {
                $w->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
            });
        }

        return $q->paginate(20);
    }

    public static function getRecurringCustomer(string $id): Customer
    {
        $min = static::getRecurringMinOrders();

        $customer = Customer::with([
            'addresses',
            'orders' => fn ($q) => $q->with('items')->latest()->limit(50),
        ])
            ->where('stats_orders_count', '>=', $min)
            ->findOrFail($id);

        return $customer;
    }

    public static function getRecurringMinOrders(): int
    {
        $row = DB::table('app_settings')->where('key', 'recurringMinOrders')->first();

        return $row ? (int) $row->value : 2;
    }

    public static function setRecurringMinOrders(int $min): void
    {
        if ($min < 1 || $min > 100) {
            throw DomainException::validation('Valor inválido para mínimo de pedidos.');
        }

        DB::table('app_settings')->updateOrInsert(
            ['key' => 'recurringMinOrders'],
            ['value' => (string) $min, 'updated_at' => now()]
        );
    }
}
