<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Customer\EmailAdminService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $paginator = EmailAdminService::listEmails($request->query());

        return response()->json([
            'data' => $paginator->map(fn ($e) => [
                'id' => $e->id,
                'to' => $e->to,
                'subject' => $e->subject,
                'template' => $e->template,
                'read' => $e->read,
                'relatedId' => $e->related_id,
                'createdAt' => $e->created_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $email = EmailAdminService::getEmail($id);

        return response()->json(['data' => [
            'id' => $email->id,
            'to' => $email->to,
            'subject' => $email->subject,
            'body' => $email->body,
            'html' => $email->html,
            'actionUrl' => $email->action_url,
            'actionLabel' => $email->action_label,
            'template' => $email->template,
            'read' => $email->read,
            'relatedId' => $email->related_id,
            'createdAt' => $email->created_at?->toISOString(),
        ]]);
    }

    public function getTemplates(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $settings = EmailAdminService::getTemplateSettings();

        return response()->json(['data' => $settings]);
    }

    public function saveTemplateConfig(Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $data = $request->validate([
            'fromName' => ['nullable', 'string', 'max:60'],
            'fromEmail' => ['nullable', 'email', 'max:120'],
            'storeName' => ['nullable', 'string', 'max:80'],
            'logoUrl' => ['nullable', 'url', 'max:500'],
            'accentColor' => ['nullable', 'string', 'max:20'],
            'storeAddress' => ['nullable', 'string', 'max:200'],
            'storePhone' => ['nullable', 'string', 'max:20'],
            'storeWebsite' => ['nullable', 'url', 'max:200'],
            'contactEmail' => ['nullable', 'email', 'max:120'],
        ]);

        EmailAdminService::saveTemplateConfig($data);

        return response()->noContent();
    }

    public function saveKindTexts(string $kind, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:90'],
            'greeting' => ['nullable', 'string', 'max:80'],
            'intro' => ['nullable', 'string', 'max:600'],
            'buttonLabel' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            EmailAdminService::saveKindTexts($kind, $data);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()->noContent();
    }

    public function sendTest(Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate([
            'to' => ['required', 'email'],
            'kind' => ['nullable', 'string'],
        ]);

        EmailAdminService::sendTestEmail($request->input('to'), $request->input('kind', 'welcome'));

        return response()->noContent();
    }
}
