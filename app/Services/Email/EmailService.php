<?php

namespace App\Services\Email;

use App\Mail\TransactionalMail;
use App\Models\Email;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class EmailService
{
    /** Default texts for each email kind. */
    private static array $defaultKinds = [
        'welcome' => [
            'subject' => 'Bem-vindo à Guinnu Atacadão',
            'title' => 'Conta criada com sucesso',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Sua conta foi criada com sucesso. Bem-vindo à família GUINU!',
            'buttonLabel' => 'Acessar minha conta',
        ],
        'password_reset' => [
            'subject' => 'Redefinição de senha',
            'title' => 'Redefina sua senha',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Recebemos um pedido de redefinição de senha. Clique abaixo para criar uma nova senha. O link expira em 60 minutos.',
            'buttonLabel' => 'Redefinir senha',
        ],
        'password_changed' => [
            'subject' => 'Senha alterada',
            'title' => 'Senha alterada com sucesso',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Sua senha foi alterada. Se não foi você, entre em contato conosco imediatamente.',
            'buttonLabel' => 'Acessar minha conta',
        ],
        'contact_ack' => [
            'subject' => 'Recebemos sua mensagem',
            'title' => 'Mensagem recebida',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Recebemos sua mensagem e retornaremos em breve.',
            'buttonLabel' => 'Visitar a loja',
        ],
        'data_deletion_requested' => [
            'subject' => 'Solicitação de exclusão de dados recebida',
            'title' => 'Solicitação recebida',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Recebemos sua solicitação de exclusão de dados. Analisaremos e retornaremos em até 15 dias úteis.',
            'buttonLabel' => 'Visitar a loja',
        ],
        'data_deletion_declined' => [
            'subject' => 'Atualização sobre sua solicitação de dados',
            'title' => 'Solicitação analisada',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Analisamos sua solicitação e não foi possível processá-la. {motivo}',
            'buttonLabel' => 'Visitar a loja',
        ],
        'order_received' => [
            'subject' => 'Pedido {pedido} recebido',
            'title' => 'Pedido recebido',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} foi recebido e está aguardando pagamento.',
            'buttonLabel' => 'Ver pedido',
        ],
        'order_pending' => [
            'subject' => 'Pedido {pedido} aguardando pagamento',
            'title' => 'Aguardando pagamento',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} foi criado. Efetue o pagamento para confirmar.',
            'buttonLabel' => 'Pagar agora',
        ],
        'payment_approved' => [
            'subject' => 'Pagamento aprovado — Pedido {pedido}',
            'title' => 'Pagamento confirmado',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'O pagamento do pedido {pedido} foi aprovado. Em breve seu pedido será preparado.',
            'buttonLabel' => 'Ver pedido',
        ],
        'order_canceled' => [
            'subject' => 'Pedido {pedido} cancelado',
            'title' => 'Pedido cancelado',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} foi cancelado.',
            'buttonLabel' => 'Ver pedidos',
        ],
        'order_in_preparation' => [
            'subject' => 'Pedido {pedido} em preparação',
            'title' => 'Preparando seu pedido',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} está sendo preparado e em breve será enviado.',
            'buttonLabel' => 'Ver pedido',
        ],
        'order_ready_to_ship' => [
            'subject' => 'Pedido {pedido} pronto para envio',
            'title' => 'Pronto para envio',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} está pronto e aguardando retirada pela transportadora.',
            'buttonLabel' => 'Ver pedido',
        ],
        'order_shipped' => [
            'subject' => 'Pedido {pedido} enviado',
            'title' => 'Seu pedido está a caminho',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'O pedido {pedido} saiu para entrega.',
            'buttonLabel' => 'Acompanhar entrega',
        ],
        'order_delivered' => [
            'subject' => 'Pedido {pedido} entregue',
            'title' => 'Pedido entregue',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Seu pedido {pedido} foi entregue. Esperamos que goste!',
            'buttonLabel' => 'Avaliar produtos',
        ],
        'return_requested' => [
            'subject' => 'Solicitação de troca/devolução recebida',
            'title' => 'Solicitação recebida',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Recebemos sua solicitação de troca/devolução do pedido {pedido}. Analisaremos em breve.',
            'buttonLabel' => 'Ver solicitação',
        ],
        'return_approved' => [
            'subject' => 'Troca/devolução aprovada',
            'title' => 'Solicitação aprovada',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Sua solicitação de troca/devolução foi aprovada.',
            'buttonLabel' => 'Ver solicitação',
        ],
        'return_rejected' => [
            'subject' => 'Troca/devolução não aprovada',
            'title' => 'Solicitação não aprovada',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Infelizmente sua solicitação não foi aprovada. {motivo}',
            'buttonLabel' => 'Ver solicitação',
        ],
        'return_message' => [
            'subject' => 'Nova mensagem sobre sua troca/devolução',
            'title' => 'Nova mensagem',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Você tem uma nova mensagem sobre sua solicitação.',
            'buttonLabel' => 'Ver mensagem',
        ],
        'return_info_requested' => [
            'subject' => 'Informações solicitadas sobre sua troca/devolução',
            'title' => 'Informações necessárias',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Precisamos de mais informações sobre sua solicitação.',
            'buttonLabel' => 'Responder',
        ],
        'return_completed' => [
            'subject' => 'Troca/devolução concluída',
            'title' => 'Concluída',
            'greeting' => 'Olá, {nome}!',
            'intro' => 'Sua solicitação de troca/devolução foi concluída.',
            'buttonLabel' => 'Ver detalhes',
        ],
    ];

    /** Send a cataloged transactional email, logging it to the emails table. */
    public static function send(
        string $kind,
        string $to,
        array $vars = [],
        ?string $relatedId = null,
        ?string $actionUrl = null,
    ): Email {
        $config = static::getConfig();
        $texts = static::getKindTexts($kind, $vars);

        $html = static::renderHtml($texts, $config, $actionUrl);

        $email = Email::create([
            'id' => (string) Str::uuid(),
            'to' => $to,
            'subject' => $texts['subject'],
            'body' => $texts['intro'],
            'html' => $html,
            'action_url' => $actionUrl,
            'action_label' => $texts['buttonLabel'] ?? null,
            'template' => $kind,
            'related_id' => $relatedId,
        ]);

        Mail::to($to)->queue(new TransactionalMail(
            recipient: $to,
            emailSubject: $texts['subject'],
            htmlContent: $html,
            fromName: $config['fromName'] ?? config('mail.from.name'),
            fromEmail: $config['fromEmail'] ?? config('mail.from.address'),
        ));

        return $email;
    }

    /** Send a free-form email (contact, gift_offer, test) without editing config. */
    public static function sendRaw(
        string $kind,
        string $to,
        string $subject,
        string $html,
        ?string $relatedId = null,
    ): Email {
        $config = static::getConfig();

        $email = Email::create([
            'id' => (string) Str::uuid(),
            'to' => $to,
            'subject' => $subject,
            'body' => strip_tags($html),
            'html' => $html,
            'template' => $kind,
            'related_id' => $relatedId,
        ]);

        Mail::to($to)->queue(new TransactionalMail(
            recipient: $to,
            emailSubject: $subject,
            htmlContent: $html,
            fromName: $config['fromName'] ?? config('mail.from.name'),
            fromEmail: $config['fromEmail'] ?? config('mail.from.address'),
        ));

        return $email;
    }

    public static function getConfig(): array
    {
        $row = DB::table('app_settings')->where('key', 'emailTemplateConfig')->first();
        $stored = $row ? json_decode($row->value, true) : [];

        return array_merge([
            'fromName' => 'Guinnu Atacadão',
            'fromEmail' => 'noreply@guinnu.com.br',
            'storeName' => 'Guinnu Atacadão',
            'logoUrl' => null,
            'accentColor' => '#2563EB',
            'storeAddress' => 'Rua das Flores, 123',
            'storePhone' => '(11) 99999-0000',
            'storeWebsite' => 'https://www.guinnu.com.br',
            'contactEmail' => 'contato@guinnu.com.br',
        ], $stored ?? []);
    }

    public static function getDefaultKinds(): array
    {
        return static::$defaultKinds;
    }

    public static function getAllKindTexts(): array
    {
        $row = DB::table('app_settings')->where('key', 'emailKindTexts')->first();
        $stored = $row ? json_decode($row->value, true) : [];

        return $stored ?? [];
    }

    public static function getKindTexts(string $kind, array $vars = []): array
    {
        $defaults = static::$defaultKinds[$kind] ?? [
            'subject' => 'Mensagem da Guinnu Atacadão',
            'title' => 'Mensagem',
            'greeting' => 'Olá!',
            'intro' => '',
            'buttonLabel' => 'Acessar',
        ];

        $customTexts = static::getAllKindTexts()[$kind] ?? [];

        $texts = [];
        foreach ($defaults as $field => $default) {
            $value = ($customTexts[$field] ?? '') ?: $default;
            $texts[$field] = static::interpolate($value, $vars);
        }

        return $texts;
    }

    private static function interpolate(string $text, array $vars): string
    {
        foreach ($vars as $key => $value) {
            $text = str_replace("{{$key}}", (string) $value, $text);
        }

        // Remove unknown placeholders
        return preg_replace('/\{[a-z_]+\}/', '', $text);
    }

    private static function renderHtml(array $texts, array $config, ?string $actionUrl): string
    {
        return view('emails.transactional', [
            'texts' => $texts,
            'config' => $config,
            'actionUrl' => $actionUrl,
        ])->render();
    }
}
