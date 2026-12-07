<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Bem-vindo à Guinnu Atacadão!')
            ->greeting("Olá, {$notifiable->name}!")
            ->line('Sua conta foi criada com sucesso.')
            ->action('Acessar minha conta', config('app.frontend_url', config('app.url')).'/minha-conta')
            ->line('Obrigado por se cadastrar!');
    }

    public function toArray(object $notifiable): array
    {
        return [];
    }
}
