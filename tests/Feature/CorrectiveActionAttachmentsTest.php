<?php

use App\Models\CorrectiveAction;
use App\Models\Reclamation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');

    $user = User::create([
        'full_name' => 'Attachment tester',
        'email' => 'attachments@example.com',
        'password' => 'password',
    ]);
    Sanctum::actingAs($user);

    $reclamation = Reclamation::create([
        'claimant_date' => '2026-12-10',
        'code' => 'REC00001',
        'claimant_name' => 'Client',
        'client_code' => 'CLIENT01',
        'object' => 'Quality issue',
        'description' => 'Quality issue description',
        'user_id' => $user->id,
    ]);

    $this->action = CorrectiveAction::create([
        'code' => 'AC00001',
        'description' => 'Resolve the quality issue',
        'reclamation_id' => $reclamation->id,
        'user_id' => $user->id,
    ]);
});

test('multiple attachments are stored and shown with file URLs', function () {
    $url = "/api/corrective-actions/{$this->action->id}/attachments";

    $this->postJson($url, [
        'attachments' => [
            UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\nTest report\n%%EOF"),
            UploadedFile::fake()->image('evidence.png'),
        ],
    ])->assertOk()->assertJsonCount(2, 'data.media');

    $this->action->refresh();
    foreach ($this->action->getMedia('attachments') as $media) {
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
    }

    $this->getJson($url)->assertOk()->assertJsonCount(2)
        ->assertJsonPath('0.file_name', 'report.pdf')
        ->assertJsonStructure([['id', 'file_name', 'mime_type', 'size', 'original_url']]);

    $this->getJson("/api/corrective-actions/{$this->action->id}")
        ->assertOk()->assertJsonCount(2, 'media');

    $this->getJson("/api/reclamations/{$this->action->reclamation_id}/corrective-actions")
        ->assertOk()->assertJsonCount(2, '0.media');
});

test('single uploads append to existing attachments', function () {
    $url = "/api/corrective-actions/{$this->action->id}/attachments";

    foreach (['first.pdf', 'second.pdf'] as $name) {
        $this->postJson($url, [
            'attachments' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nTest report\n%%EOF"),
        ])->assertOk();
    }

    $this->getJson($url)->assertOk()->assertJsonCount(2);
});

test('invalid attachment batches are rejected before storing files', function (array $attachments, string $error) {
    $this->postJson("/api/corrective-actions/{$this->action->id}/attachments", [
        'attachments' => $attachments,
    ])->assertUnprocessable()->assertJsonValidationErrors($error);

    expect($this->action->media()->count())->toBe(0);
})->with([
    'empty' => [[], 'attachments'],
    'too many' => [array_fill(0, 11, UploadedFile::fake()->create('report.pdf', 1, 'application/pdf')), 'attachments'],
    'oversized' => [[UploadedFile::fake()->create('report.pdf', 10241, 'application/pdf')], 'attachments.0'],
    'unsupported type' => [[UploadedFile::fake()->create('script.txt', 1, 'text/plain')], 'attachments.0'],
]);

test('attachments require authentication', function () {
    auth()->forgetGuards();

    $this->getJson("/api/corrective-actions/{$this->action->id}/attachments")->assertUnauthorized();
    $this->postJson("/api/corrective-actions/{$this->action->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('report.pdf', 20, 'application/pdf')],
    ])->assertUnauthorized();
});
