<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Sua senha foi alterada — Guinnu Atacadão')
            ->greeting("Olá, {$notifiable->name}!")
            ->line('Sua senha foi alterada com sucesso.')
            ->line('Se você não realizou esta alteração, entre em contato com o atendimento imediatamente.')
            ->action('Acessar minha conta', config('app.frontend_url', config('app.url')).'/minha-conta');
    }

    public function toArray(object $notifiable): array
    {
        return [];
    }
}
