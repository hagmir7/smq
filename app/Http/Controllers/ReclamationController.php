<?php

namespace App\Http\Controllers;

use App\Models\CorrectiveAction;
use App\Models\Reclamation;
use App\Models\User;
use App\Notifications\CorrectiveActionCreated;
use App\Notifications\ReclamationCreated;
use App\Notifications\ReclamationRegistered;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPdf\Facades\Pdf;
use Illuminate\Validation\Rule;

class ReclamationController extends Controller
{
    /**
     * List reclamations (basic pagination + optional filters).
     */
    public function index(Request $request): JsonResponse
    {
        $query = Reclamation::query()
            ->with('responsable', 'user')
            ->withCount(['correctiveActions as open_corrective_actions_count' => function ($q) {
                $q->whereNull('completion_date');
            }]);

        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }

        if ($request->filled('workflow_step')) {
            $query->where('workflow_step', $request->integer('workflow_step'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search');

            $query->where(function ($q) use ($search) {
                $q->where('claimant_name', 'like', "%{$search}%")
                    ->orWhere('client_code', 'like', "%{$search}%")
                    ->orWhere('client_phone', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('object', 'like', "%{$search}%")
                    ->orWhere('client_company_name', 'like', "%{$search}%");
            });
        }

        if ($request->filled('claimant_date_from')) {
            $query->whereDate('claimant_date', '>=', $request->date('claimant_date_from'));
        }

        if ($request->filled('claimant_date_to')) {
            $query->whereDate('claimant_date', '<=', $request->date('claimant_date_to'));
        }

        // if (auth()->user()->hasRole('pilote')) {
        //     $query = Reclamation::whereHas('correctiveActions', function ($query) {
        //         $query->where('responsable_id', auth()->id());
        //     });
        // }

        $reclamations = $query->latest()->paginate($request->integer('per_page', 15));

        return response()->json($reclamations);
    }

    /**
     * Show a single reclamation.
     */
    public function show(Reclamation $reclamation): JsonResponse
    {
        return response()->json($reclamation->load('responsable', 'user', 'media'));
    }

    /**
     * STEP 1 — Create the reclamation (intake / registration).
     */
    public function storeStepOne(Request $request): JsonResponse
    {
        if ($request->hasFile('attachments') && !is_array($request->file('attachments'))) {
            $request->files->set('attachments', [$request->file('attachments')]);
        }

        $validated = $request->validate([
            'claimant_date'        => ['required', 'date_format:d/m/Y'],
            'claimant_name'        => ['required', 'string', 'max:200'],
            'client_code'          => ['required', 'string', 'max:255'],
            'client_phone'         => ['nullable', 'string', 'max:30'],
            'client_company_name'  => ['nullable', 'string', 'max:200'],
            'reception_method'     => ['nullable', 'string', 'max:500'],
            'object'               => ['required', 'string', 'max:500'],
            'description'          => ['required', 'string'],
            'received_at'          => ['nullable', 'date_format:d/m/Y'],

            'attachments'          => ['nullable', 'array', 'max:10'],
            'attachments.*'        => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);

        // Normalize French-formatted dates to Y-m-d before they hit Eloquent
        $validated['claimant_date'] = Carbon::createFromFormat('d/m/Y', $validated['claimant_date'])->format('Y-m-d');
        $validated['workflow_step'] = 2;

        if (!empty($validated['received_at'])) {
            $validated['received_at'] = Carbon::createFromFormat('d/m/Y', $validated['received_at'])->format('Y-m-d');
        }

        $reclamation = DB::transaction(function () use ($request, $validated) {
            $reclamation = Reclamation::create([
                ...collect($validated)->except('attachments')->all(),
                'code'          => $this->generateCode('REC'),
                'user_id'       => Auth::id(),
                'statut'        => 'Ouverte',
                'workflow_step' => 1,
                'responsable_id' => 3
            ]);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $reclamation
                        ->addMedia($file)
                        ->usingFileName($file->getClientOriginalName())
                        ->toMediaCollection('attachments');
                }
            }

            $smqUsers = User::role('smq')->get();

            foreach ($smqUsers as $user) {
                $user->notify(new ReclamationCreated($reclamation));
            }

            return $reclamation;
        });

        return response()->json([
            'message' => 'Réclamation créée avec succès (étape 1).',
            'data'    => $reclamation->load('media'),
        ], 201);
    }

    /**
     * Add attachments to an existing reclamation.
     */
    public function storeAttachments(Request $request, Reclamation $reclamation): JsonResponse
    {
        // Normalize: if a single file was sent as "attachments" instead of "attachments[]",
        // wrap it into an array so validation works either way.
        if ($request->hasFile('attachments') && !is_array($request->file('attachments'))) {
            $request->files->set('attachments', [$request->file('attachments')]);
        }

        $request->validate([
            'attachments'   => ['required', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ]);

        foreach ($request->file('attachments') as $file) {
            $reclamation->addMedia($file)
                ->usingFileName($file->getClientOriginalName())
                ->toMediaCollection('attachments');
        }

        return response()->json([
            'message' => 'Pièces jointes ajoutées.',
            'data'    => $reclamation->load('media'),
        ]);
    }

    /**
     * Delete a single attachment.
     */
    public function destroyAttachment(Reclamation $reclamation, int $mediaId): JsonResponse
    {
        $media = $reclamation->media()->findOrFail($mediaId);
        $media->delete();

        return response()->json(['message' => 'Pièce jointe supprimée.']);
    }

    /**
     * STEP 2 — Post-reception analysis / admissibility.
     */
    public function storeStepTwo(Request $request, Reclamation $reclamation): JsonResponse
    {
        $this->ensureStep($reclamation, 1);

        $wasRegistered = $reclamation->registration_date !== null;

        $validated = $request->validate([
            'post_analysis'     => ['required', 'string'],
            'is_recevable'      => ['required', 'boolean'],
            'corrective_action' => ['nullable', 'string', 'required_if:is_recevable,true'],
            'responsable_id'    => ['nullable', 'exists:users,id'],
        ]);


        $reclamation->update([
            'post_analysis'     => $validated['post_analysis'],
            'is_recevable'      => intval($validated['is_recevable']),
            'corrective_action' => $validated['corrective_action'] ?? null,
            'responsable_id'    => $validated['responsable_id'] ?? $reclamation->responsable_id,
            'statut'            => intval($validated['is_recevable']) == 1 ? 'En cours' : 'Clôturée',
            'workflow_step'     => 2,
            'closing_date'      => intval($validated['is_recevable']) == 1 ? null : now(),
            'registration_date'      => now(),
        ]);

        if (!$wasRegistered) {
            foreach (User::role('smq')->get() as $user) {
                $user->notify(new ReclamationRegistered($reclamation));
            }
        }

        return response()->json([
            'message' => 'Analyse de recevabilité enregistrée (étape 2).',
            'data'    => $reclamation->fresh(),
        ]);
    }

    /**
     * STEP 3 — Processing / root cause analysis / closing.
     */
    public function storeStepThree(Request $request, Reclamation $reclamation): JsonResponse
    {
        $this->ensureStep($reclamation, 2);

        if (!$reclamation->is_recevable) {
            return response()->json([
                'message' => "Cette réclamation n'est pas recevable, Traitement n'est pas applicable.",
            ], 422);
        }

        $validated = $request->validate([
            'processing_analysis'   => ['required', 'string'],
            'is_justifiee'          => ['required', 'boolean'],
            'cause_analysis'        => ['nullable', 'string'],
            'priority'              => ['nullable', 'string', 'max:20'],
            'planned_closing_date'  => ['nullable', 'date'],
            'justification_file'    => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf,doc,docx',
                'max:10240', // 10 MB
            ],
        ]);

        $data = [
            'processing_analysis'  => $validated['processing_analysis'],
            'is_justifiee'         => $validated['is_justifiee'],
            'cause_analysis'       => $validated['cause_analysis'] ?? null,
            'priority'             => $validated['priority'] ?? $reclamation->priority,
            'planned_closing_date' => $validated['planned_closing_date'] ?? null,
            'workflow_step'        => 3,
        ];

        if ($request->hasFile('justification_file')) {
            // Remove the previous file if one exists
            if ($reclamation->justification_file) {
                Storage::disk('public')->delete($reclamation->justification_file);
            }

            $data['justification_file'] = $request->file('justification_file')
                ->store("reclamations/{$reclamation->id}/justifications", 'public');
        }

        $reclamation->update($data);

        return response()->json([
            'message' => 'Traitement finalisé, réclamation clôturée (étape 3).',
            'data'    => $reclamation->fresh(),
        ]);
    }
    /**
     * Generic update (e.g. editing fields without changing workflow step).
     */
    public function update(Request $request, Reclamation $reclamation): JsonResponse
    {
        $validated = $request->validate([
            'priority'       => ['sometimes', 'string', 'max:20'],
            'responsable_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'statut'         => ['sometimes', 'in:Ouverte,En cours,Clôturée'],
        ]);

        $reclamation->update($validated);

        return response()->json([
            'message' => 'Réclamation mise à jour.',
            'data'    => $reclamation->fresh(),
        ]);
    }

    public function downloadJustification(Reclamation $reclamation)
    {
        abort_unless($reclamation->justification_file, 404);

        return Storage::disk('local')->download($reclamation->justification_file);
    }

    /**
     * List corrective actions for a specific reclamation.
     */
    public function correctiveActions(Reclamation $reclamation): JsonResponse
    {
        $actions = $reclamation->correctiveActions()
            ->where('parent_id', null)
            ->with(['service', 'responsable', 'user', 'parent', 'children', 'children.person', 'media', 'children.media'])
            ->latest()
            ->get();

        return response()->json($actions);
    }


    public function storeCorrectiveActions(Request $request, Reclamation $reclamation): JsonResponse
    {
        $validated = $request->validate([
            'description'             => ['required', 'string'],
            'type'                    => ['nullable', 'string', 'max:30'],
            'effectiveness_criteria'  => ['nullable', 'string', 'max:500'],
            'due_date'                => [
                'nullable',
                'date',
                function ($attribute, $value, $fail) use ($reclamation) {
                    if (
                        $reclamation->planned_closing_date &&
                        $value &&
                        \Carbon\Carbon::parse($value)->gt($reclamation->planned_closing_date)
                    ) {
                        $fail("La date d'échéance doit être antérieure ou égale à la date de clôture prévue de la réclamation ({$reclamation->planned_closing_date->format('d/m/Y')}).");
                    }
                },
            ],
            'service_id'              => ['nullable', 'exists:services,id'],
            'responsable_id'          => ['nullable', 'exists:users,id'],
            'person_id'               => ['nullable', 'exists:people,id'],
            'parent_id'               => [
                'nullable',
                Rule::exists('corrective_actions', 'id')
                    ->where('reclamation_id', $reclamation->id),
            ],
        ]);

        // person_id and responsable_id are saved exactly as received.
        $isSubAction = !empty($validated['parent_id']);

        $correctiveAction = DB::transaction(function () use ($validated, $reclamation) {
            return CorrectiveAction::create([
                ...$validated,
                'code'            => $this->generateNextCode(),
                'type'            => $validated['type'] ?? 'Action corrective',
                'reclamation_id'  => $reclamation->id,
                'user_id'         => Auth::id(),
                'status'          => isset($validated['responsable_id'])
                    || isset($validated['person_id'])
                    || isset($validated['service_id'])
                    ? 'Affectée'
                    : 'Créée',
            ]);
        });

        // Only notify when a responsable (user) exists.
        $correctiveAction->responsable?->notify(new CorrectiveActionCreated($correctiveAction));

        return response()->json([
            'message' => $isSubAction
                ? 'Sous-action créée avec succès.'
                : 'Action corrective créée avec succès.',
            'data'    => $correctiveAction->load(['service', 'responsable', 'person', 'user', 'parent']),
        ], 201);
    }

    public function close(Request $request, Reclamation $reclamation): JsonResponse
    {
        $validated = $request->validate([
            'closing_date' => ['required', 'date'],
        ]);

        // Check if there are any corrective actions that are not closed
        $hasOpenCorrectiveActions = $reclamation->correctiveActions()
            ->whereNull('closing_date')
            ->exists();

        if ($hasOpenCorrectiveActions) {
            return response()->json([
                'message' => 'Impossible de clôturer la réclamation. Toutes les actions correctives doivent être clôturées avant de clôturer la réclamation.',
            ], 422);
        }

        $reclamation->update([
            'closing_date' => $validated['closing_date'],
            'statut' => 'Clôturée',
            'workflow_step' => 5,
        ]);

        return response()->json([
            'message' => 'Réclamation clôturée avec succès.',
            'data' => $reclamation->fresh(),
        ], 200);
    }







    public function destroy(Reclamation $reclamation): JsonResponse
    {
        $reclamation->delete();

        return response()->json(['message' => 'Réclamation supprimée.']);
    }

    /**
     * Guard: ensure the reclamation is at (or past) the expected step
     * before allowing the next step to be recorded.
     */
    private function ensureStep(Reclamation $reclamation, int $minStep): void
    {
        if ($reclamation->workflow_step < $minStep) {
            throw ValidationException::withMessages([
                'workflow_step' => "Vous devez d'abord compléter l'étape {$minStep}.",
            ]);
        }
    }


    /**
     * Generate the next unique numeric code (e.g. 1, 2, 3 ...).
     * Uses a lock to avoid race conditions under concurrent requests.
     */
    private function generateNextCode(): string
    {
        return DB::transaction(function () {
            $lastCode = CorrectiveAction::lockForUpdate()
                ->orderByDesc('id')
                ->value('code');

            $lastNumber = $lastCode
                ? (int) substr($lastCode, 2)
                : 0;

            return 'AC' . str_pad($lastNumber + 1, 5, '0', STR_PAD_LEFT);
        });
    }

    private function generateCode(string $prefix): string
    {
        return DB::transaction(function () use ($prefix) {
            $lastCode = Reclamation::where('code', 'like', $prefix . '%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('code');

            $lastNumber = $lastCode
                ? (int) substr($lastCode, strlen($prefix))
                : 0;

            return $prefix . str_pad($lastNumber + 1, 5, '0', STR_PAD_LEFT);
        });
    }


    public function download(Reclamation $reclamation)
    {
        $reclamation->load('responsable', 'user', 'media', 'correctiveActions', 'correctiveActions.service', 'correctiveActions.responsable', 'correctiveActions.user', 'correctiveActions.parent', 'correctiveActions.children', 'correctiveActions.improvementSheet');

        return Pdf::view('pdf.reclamation', [
            'reclamation' => $reclamation,
        ])
            ->format('a4')
            ->footerHtml('
                <div style="
                    font-size:15px;
                    text-align:center;
                    width:100%;
                    color:#555;
                ">
                    © Ce document ne doit être ni reproduit ni communiqué sans l’autorisation d’INTERCOCINA
                </div>
            ')->name(now()->format('Ymd_His') . '-reclamation.pdf');
    }

    public function userReclamations(Request $request)
    {
        $reclamations = Reclamation::whereHas('correctiveActions', function ($query) {
            $query->where('responsable_id', auth()->id());
        })
            ->with(['correctiveActions.media', 'correctiveActions' => function ($query) {
                $query->where('responsable_id', auth()->id());
            }])
            ->get();

        return response()->json($reclamations);
    }
}
