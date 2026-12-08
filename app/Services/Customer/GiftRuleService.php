<?php

namespace App\Services\Customer;

use App\Enums\ActiveStatus;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\GiftRule;
use App\Services\Email\EmailService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GiftRuleService
{
    public static function listRules(): Collection
    {
        $recurringMin = AdminCustomerService::getRecurringMinOrders();

        return GiftRule::withCount([
            'notifiedCustomers as notified_count',
        ])->orderByDesc('created_at')->get()->map(function (GiftRule $rule) use ($recurringMin): GiftRule {
            $effectiveMin = max($rule->min_orders, $recurringMin);
            $eligible = Customer::where('stats_orders_count', '>=', $effectiveMin)->count();
            $pending = $eligible - $rule->notifiedCustomers()->count();

            $rule->setAttribute('eligible_count', max(0, $eligible));
            $rule->setAttribute('pending_count', max(0, $pending));
            $rule->setAttribute('effective_min_orders', $effectiveMin);
            $rule->setAttribute('recurring_min_orders', $recurringMin);

            return $rule;
        });
    }

    public static function getRule(string $id): GiftRule
    {
        $rule = GiftRule::findOrFail($id);
        $recurringMin = AdminCustomerService::getRecurringMinOrders();
        $effectiveMin = max($rule->min_orders, $recurringMin);

        $rule->setAttribute('effective_min_orders', $effectiveMin);
        $rule->setAttribute('recurring_min_orders', $recurringMin);

        return $rule;
    }

    public static function createRule(array $data): GiftRule
    {
        return GiftRule::create([
            'id' => (string) Str::uuid(),
            'name' => $data['name'],
            'gift' => $data['gift'],
            'min_orders' => $data['minOrders'] ?? 1,
            'min_purchase_cents' => $data['minPurchaseCents'] ?? 0,
            'message_subject' => $data['messageSubject'],
            'message_body' => $data['messageBody'],
            'status' => $data['status'] ?? 'active',
        ]);
    }

    public static function updateRule(string $id, array $data): GiftRule
    {
        $rule = GiftRule::findOrFail($id);

        $rule->update(array_filter([
            'name' => $data['name'] ?? null,
            'gift' => $data['gift'] ?? null,
            'min_orders' => $data['minOrders'] ?? null,
            'min_purchase_cents' => $data['minPurchaseCents'] ?? null,
            'message_subject' => $data['messageSubject'] ?? null,
            'message_body' => $data['messageBody'] ?? null,
            'status' => $data['status'] ?? null,
        ], fn ($v) => $v !== null));

        return $rule->fresh();
    }

    public static function setStatus(string $id, string $status): GiftRule
    {
        $rule = GiftRule::findOrFail($id);

        try {
            ActiveStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        $rule->update(['status' => $status]);

        return $rule->fresh();
    }

    public static function deleteRule(string $id): void
    {
        GiftRule::findOrFail($id)->delete();
    }

    public static function dispatch(string $id): int
    {
        $rule = GiftRule::with('notifiedCustomers')->findOrFail($id);
        $recurringMin = AdminCustomerService::getRecurringMinOrders();
        $effectiveMin = max($rule->min_orders, $recurringMin);

        $alreadyNotified = $rule->notifiedCustomers->pluck('id')->all();

        $eligible = Customer::where('status', 'active')
            ->where('stats_orders_count', '>=', $effectiveMin)
            ->whereNotIn('id', $alreadyNotified)
            ->get();

        $sent = 0;

        foreach ($eligible as $customer) {
            $firstName = explode(' ', $customer->name)[0];
            $valor = $rule->min_purchase_cents > 0
                ? 'R$ '.number_format($rule->min_purchase_cents / 100, 2, ',', '.')
                : 'qualquer valor';

            $body = str_replace(
                ['{nome}', '{brinde}', '{valor}'],
                [$firstName, $rule->gift, $valor],
                $rule->message_body,
            );

            EmailService::sendRaw(
                kind: 'gift_offer',
                to: $customer->email,
                subject: str_replace('{nome}', $firstName, $rule->message_subject),
                html: nl2br(htmlspecialchars($body)),
                relatedId: $rule->id,
            );

            DB::table('gift_rule_notified')->insert([
                'gift_rule_id' => $rule->id,
                'customer_id' => $customer->id,
                'notified_at' => now(),
            ]);

            $sent++;
        }

        $rule->update(['last_dispatch_at' => now(), 'last_dispatch_count' => $sent]);

        return $sent;
    }
}
