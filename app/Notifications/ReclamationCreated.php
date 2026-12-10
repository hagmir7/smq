<?php

namespace App\Notifications;

use App\Models\Reclamation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReclamationCreated extends Notification
{
    use Queueable;

    public function __construct(public Reclamation $reclamation)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    protected function title(): string
    {
        return 'Réclamation créée';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->view('emails.notification', [
                'notificationTitle' => $this->title(),
                'reference' => $this->reclamation->code,
                'details' => [
                    'Réclamant' => $this->reclamation->claimant_name,
                    'Objet' => $this->reclamation->object,
                    'Date de réception' => $this->reclamation->received_at?->format('d/m/Y'),
                ],
                'instructions' => 'Pour consulter cette réclamation, ouvrez l’application SMQ et recherchez le code ci-dessous.',
            ])
            ->subject("{$this->title()} : {$this->reclamation->code}")
            ->greeting("Bonjour {$notifiable->full_name},")
            ->line("Merci de procéder à son analyse.");
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reclamation_id' => $this->reclamation->id,
            'code'           => $this->reclamation->code,
            'claimant_name'  => $this->reclamation->claimant_name,
            'object'         => $this->reclamation->object,
            'received_at'    => $this->reclamation->received_at?->format('Y-m-d'),
            'message'        => "{$this->title()} : {$this->reclamation->code}.",
        ];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}
