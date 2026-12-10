<?php

namespace App\Notifications;

class ReclamationRegistered extends ReclamationCreated
{
    protected function title(): string
    {
        return 'Réclamation enregistrée';
    }
}
