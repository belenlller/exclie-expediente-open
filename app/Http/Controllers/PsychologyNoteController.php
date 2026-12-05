<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\Patient;
use App\Models\PsychologyNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class PsychologyNoteController extends Controller
{
    public function index(Patient $patient)
    {
        $this->authorize('viewAny', PsychologyNote::class);
        PatientAccessLogger::log($patient, 'view_psychology_notes', request());

        $notes = PsychologyNote::where('patient_id', $patient->id)
            ->with('psychologist:id,name,first_name,last_name_paternal')
            ->orderByDesc('consultation_date')
            ->paginate(10);

        return Inertia::render('Psychology/Index', [
            'patient' => $patient->only('id', 'first_name', 'last_name_paternal', 'last_name_maternal'),
            'notes' => $notes,
        ]);
    }

    public function create(Patient $patient)
    {
        $this->authorize('create', PsychologyNote::class);

        return Inertia::render('Psychology/Create', [
            'patient' => $patient->only('id', 'first_name', 'last_name_paternal', 'last_name_maternal'),
        ]);
    }

    public function store(Request $request, Patient $patient)
    {
        $this->authorize('create', PsychologyNote::class);

        $validated = $request->validate([
            'consultation_date' => 'required|date',
            'subjective' => 'required|string',
            'objective' => 'nullable|string',
            'assessment' => 'required|string',
            'plan' => 'required|string',
            'confidential_alert' => 'boolean',
        ]);

        $note = new PsychologyNote($validated);
        // «Objetivo» es opcional en el formulario, pero la columna es NOT NULL: vacío se guarda como texto vacío.
        $note->objective = (string) ($validated['objective'] ?? '');
        $note->patient_id = $patient->id;
        $note->user_id = Auth::id();
        $note->status = $request->input('finalize') ? 'finalized' : 'draft';
        if ($note->status === 'finalized') {
            $note->finalized_at = now();
        }
        $note->save();
        ClinicalAuditLogger::log('psychology_note.created', $note, $request, [
            'paciente_id' => (int) $patient->id,
            'estado' => $note->status,
        ]);

        return redirect()->route('v2.psychology.notes.index', $patient)
            ->with('success', 'Nota psicológica creada correctamente.');
    }

    public function show(PsychologyNote $note)
    {
        $this->authorize('view', $note);
        PatientAccessLogger::log((int) $note->patient_id, 'view_psychology_note', request());

        $note->load('patient', 'psychologist');

        return Inertia::render('Psychology/Show', [
            'note' => $note,
        ]);
    }

    /**
     * Las rutas son /{patient}/notes/{note}: el controlador recibe los dos (antes esperaba solo la nota y Laravel le
     * pasaba el id del paciente en su lugar, un 500 en cada PUT y DELETE). La nota tiene que ser de ese paciente.
     */
    public function update(Request $request, Patient $patient, PsychologyNote $note)
    {
        abort_unless((int) $note->patient_id === (int) $patient->id, 404);
        $this->authorize('update', $note);

        if ($note->isFinalized()) {
            return back()->with('error', 'No se puede editar una nota finalizada.');
        }

        $validated = $request->validate([
            'consultation_date' => 'required|date',
            'subjective' => 'required|string',
            'objective' => 'nullable|string',
            'assessment' => 'required|string',
            'plan' => 'required|string',
            'confidential_alert' => 'boolean',
        ]);

        $note->fill($validated);
        if (array_key_exists('objective', $validated)) {
            $note->objective = (string) ($validated['objective'] ?? '');
        }

        if ($request->input('finalize')) {
            $note->status = 'finalized';
            $note->finalized_at = now();
        }

        $note->save();
        ClinicalAuditLogger::log('psychology_note.updated', $note, $request, [
            'paciente_id' => (int) $note->patient_id,
            'campos' => array_values(array_diff(array_keys($note->getChanges()), ['updated_at'])),
            'estado' => $note->status,
        ]);

        return redirect()->route('v2.psychology.notes.index', $note->patient_id)
            ->with('success', 'Nota actualizada correctamente.');
    }

    public function destroy(Patient $patient, PsychologyNote $note)
    {
        abort_unless((int) $note->patient_id === (int) $patient->id, 404);
        $this->authorize('delete', $note);

        $note->delete();
        ClinicalAuditLogger::log('psychology_note.deleted', $note, request(), ['paciente_id' => (int) $note->patient_id]);

        return back()->with('success', 'Nota eliminada.');
    }
}
