<?php

namespace App\Services\Customer;

use App\Models\Email;
use App\Services\Email\EmailService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EmailAdminService
{
    public static function listEmails(array $filters): LengthAwarePaginator
    {
        $q = Email::orderByDesc('created_at');

        if (! empty($filters['q'])) {
            $search = '%'.mb_strtolower($filters['q']).'%';
            $q->where(function ($w) use ($search): void {
                $w->whereRaw('LOWER(`to`) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$search]);
            });
        }

        if (! empty($filters['template'])) {
            $q->where('template', $filters['template']);
        }

        if (! empty($filters['unreadOnly'])) {
            $q->where('read', false);
        }

        return $q->paginate(25);
    }

    public static function getEmail(string $id): Email
    {
        $email = Email::findOrFail($id);
        $email->update(['read' => true]);

        return $email->fresh();
    }

    public static function getTemplateSettings(): array
    {
        $config = EmailService::getConfig();
        $kindTexts = EmailService::getAllKindTexts();
        $defaults = EmailService::getDefaultKinds();

        $kinds = [];
        foreach ($defaults as $kind => $defaultTexts) {
            $custom = $kindTexts[$kind] ?? [];
            $kinds[] = [
                'kind' => $kind,
                'subject' => ($custom['subject'] ?? '') ?: $defaultTexts['subject'],
                'title' => ($custom['title'] ?? '') ?: $defaultTexts['title'],
                'greeting' => ($custom['greeting'] ?? '') ?: $defaultTexts['greeting'],
                'intro' => ($custom['intro'] ?? '') ?: $defaultTexts['intro'],
                'buttonLabel' => ($custom['buttonLabel'] ?? '') ?: $defaultTexts['buttonLabel'],
                'isCustom' => ! empty($custom),
            ];
        }

        return compact('config', 'kinds');
    }

    public static function saveTemplateConfig(array $config): void
    {
        $allowed = ['fromName', 'fromEmail', 'storeName', 'logoUrl', 'accentColor', 'storeAddress', 'storePhone', 'storeWebsite', 'contactEmail'];
        $sanitized = array_intersect_key($config, array_flip($allowed));

        DB::table('app_settings')->updateOrInsert(
            ['key' => 'emailTemplateConfig'],
            ['value' => json_encode($sanitized), 'updated_at' => now()]
        );
    }

    public static function saveKindTexts(string $kind, array $texts): void
    {
        $defaults = EmailService::getDefaultKinds();

        if (! isset($defaults[$kind])) {
            throw new \InvalidArgumentException("Unknown email kind: {$kind}");
        }

        $limits = ['subject' => 120, 'title' => 90, 'greeting' => 80, 'intro' => 600, 'buttonLabel' => 40];

        $stored = EmailService::getAllKindTexts();
        $kindData = [];

        foreach (['subject', 'title', 'greeting', 'intro', 'buttonLabel'] as $field) {
            $value = $texts[$field] ?? '';
            $value = mb_substr($value, 0, $limits[$field]);

            if ($value === '' || $value === $defaults[$kind][$field]) {
                $value = '';
            }

            $kindData[$field] = $value;
        }

        // If all empty, remove the kind override
        if (array_filter($kindData) === []) {
            unset($stored[$kind]);
        } else {
            $stored[$kind] = $kindData;
        }

        DB::table('app_settings')->updateOrInsert(
            ['key' => 'emailKindTexts'],
            ['value' => json_encode($stored), 'updated_at' => now()]
        );
    }

    public static function sendTestEmail(string $to, string $kind = 'welcome'): void
    {
        $config = EmailService::getConfig();
        $texts = EmailService::getKindTexts($kind, ['nome' => 'Cliente Teste', 'pedido' => 'GN-000001']);

        $html = view('emails.transactional', [
            'texts' => $texts,
            'config' => $config,
            'actionUrl' => $config['storeWebsite'] ?? '#',
        ])->render();

        EmailService::sendRaw(
            kind: 'template_test',
            to: $to,
            subject: '[Teste] '.$texts['subject'],
            html: $html,
        );
    }
}
