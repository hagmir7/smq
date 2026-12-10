<?php

use App\Models\Reclamation;
use App\Models\User;
use App\Notifications\ReclamationCreated;
use App\Notifications\ReclamationRegistered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();

    foreach (['commercial', 'dr_commercial', 'smq'] as $role) {
        Role::create(['name' => $role, 'guard_name' => 'web']);
    }

    $this->commercial = User::create([
        'full_name' => 'Agent commercial',
        'email' => 'commercial@example.com',
        'password' => 'password',
    ])->assignRole('commercial');

    $this->director = User::create([
        'full_name' => 'Directeur commercial',
        'email' => 'director@example.com',
        'password' => 'password',
    ])->assignRole('dr_commercial');

    $this->smq = User::create([
        'full_name' => 'SMQ',
        'email' => 'smq@example.com',
        'password' => 'password',
    ])->assignRole('smq');

    Sanctum::actingAs($this->commercial);
    $this->reclamationId = $this->postJson('/api/reclamations', [
        'claimant_date' => '10/12/2026',
        'claimant_name' => 'Client',
        'client_code' => 'CLIENT01',
        'object' => 'Quality issue',
        'description' => 'Quality issue description',
    ])->assertCreated()->assertJsonPath('message', 'Réclamation créée avec succès (étape 1).')
        ->json('data.id');
});

test('creation sends the created notification only', function () {
    Notification::assertSentTo($this->smq, ReclamationCreated::class, function ($notification, $channels) {
        expect($channels)->toBe(['mail', 'database']);
        expect($notification->toDatabase($this->smq)['message'])
            ->toBe('Réclamation créée : REC00001.');
        expect($notification->toMail($this->smq)->subject)
            ->toBe('Réclamation créée : REC00001');

        return true;
    });
    Notification::assertNotSentTo($this->smq, ReclamationRegistered::class);
    expect(Reclamation::findOrFail($this->reclamationId)->registration_date)->toBeNull();
});

test('director registration sends the registered notification once', function () {
    Sanctum::actingAs($this->director);
    $url = "/api/reclamations/{$this->reclamationId}/step-2";
    $data = [
        'post_analysis' => 'Analyse du directeur commercial',
        'is_recevable' => true,
        'corrective_action' => 'Corriger le défaut',
    ];

    $this->postJson($url, $data)->assertOk();

    Notification::assertSentTo($this->smq, ReclamationRegistered::class, function ($notification, $channels) {
        expect($channels)->toBe(['mail', 'database']);
        expect($notification->toDatabase($this->smq)['message'])
            ->toBe('Réclamation enregistrée : REC00001.');
        expect($notification->toMail($this->smq)->subject)
            ->toBe('Réclamation enregistrée : REC00001');

        return true;
    });
    expect(Reclamation::findOrFail($this->reclamationId)->registration_date)->not->toBeNull();

    $this->postJson($url, $data)->assertOk();
    Notification::assertSentToTimes($this->smq, ReclamationRegistered::class, 1);
});

test('invalid registration does not send a registered notification', function () {
    Sanctum::actingAs($this->director);

    $this->postJson("/api/reclamations/{$this->reclamationId}/step-2", [])
        ->assertUnprocessable();

    Notification::assertNotSentTo($this->smq, ReclamationRegistered::class);
    expect(Reclamation::findOrFail($this->reclamationId)->registration_date)->toBeNull();
});

test('creation and registration persist system notifications and generate emails', function () {
    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'array']);

    $id = $this->postJson('/api/reclamations', [
        'claimant_date' => '10/12/2026',
        'claimant_name' => 'Client',
        'client_code' => 'CLIENT02',
        'object' => 'Second quality issue',
        'description' => 'Description',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs($this->director);
    $this->postJson("/api/reclamations/{$id}/step-2", [
        'post_analysis' => 'Analyse du directeur commercial',
        'is_recevable' => true,
        'corrective_action' => 'Corriger le défaut',
    ])->assertOk();

    $notifications = $this->smq->notifications()->get();
    expect($notifications)->toHaveCount(2);
    expect($notifications->pluck('data.message')->all())->toContain(
        'Réclamation créée : REC00002.',
        'Réclamation enregistrée : REC00002.',
    );
    expect($notifications->every(fn ($notification) => $notification->read_at === null))->toBeTrue();

    Sanctum::actingAs($this->smq);
    $this->getJson('/api/notifications/unread')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('count', 2);

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(2);
    foreach ($messages as $index => $sentMessage) {
        $email = $sentMessage->getOriginalMessage();
        expect($email->getTo()[0]->getAddress())->toBe($this->smq->email);
        expect($email->getSubject())->toBe($index === 0
            ? 'Réclamation créée : REC00002'
            : 'Réclamation enregistrée : REC00002');
        expect($email->getHtmlBody())->toContain('Bonjour SMQ,');
        expect($email->getHtmlBody())->toContain('ouvrez l’application SMQ');
        expect($email->getHtmlBody())->not->toContain('href=', 'localhost', 'Laravel', 'into your web browser');
    }
});
