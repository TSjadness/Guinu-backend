<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    private const CATEGORIES = [
        'Marketing',
        'Embalagens',
        'Frete e logística',
        'Plataforma e ferramentas',
        'Impostos e taxas',
        'Equipe',
        'Produção',
        'Outras',
    ];

    /** Listar despesas operacionais. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::View);

        $expenses = FinanceService::listExpenses($request->query());

        return response()->json(['data' => $expenses->map(fn ($e) => [
            'id' => $e->id,
            'description' => $e->description,
            'category' => $e->category,
            'amountCents' => $e->amount_cents,
            'date' => $e->date->toDateString(),
            'createdAt' => $e->created_at->toISOString(),
        ])->all()]);
    }

    /** Registrar despesa operacional. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::Create);

        $request->validate([
            'description' => ['required', 'string', 'min:1', 'max:120'],
            'category' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'amountCents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $expense = FinanceService::createExpense($request->all(), $request->user());

        return response()->json(['data' => [
            'id' => $expense->id,
            'description' => $expense->description,
            'category' => $expense->category,
            'amountCents' => $expense->amount_cents,
            'date' => $expense->date->toDateString(),
        ]], 201);
    }

    /** Atualizar despesa. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::Edit);

        $request->validate([
            'description' => ['sometimes', 'string', 'min:1', 'max:120'],
            'category' => ['sometimes', 'string', Rule::in(self::CATEGORIES)],
            'amountCents' => ['sometimes', 'integer', 'min:1', 'max:100000000'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $expense = FinanceService::updateExpense($id, $request->all());

        return response()->json(['data' => [
            'id' => $expense->id,
            'description' => $expense->description,
            'category' => $expense->category,
            'amountCents' => $expense->amount_cents,
            'date' => $expense->date->toDateString(),
        ]]);
    }

    /** Excluir despesa. */
    public function destroy(string $id, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::Delete);

        FinanceService::deleteExpense($id);

        return response()->noContent();
    }
}
