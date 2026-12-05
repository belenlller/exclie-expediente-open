<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePrescriptionTemplateRequest;
use App\Http\Requests\UpdatePrescriptionTemplateRequest;
use App\Models\PrescriptionTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PrescriptionTemplateController extends Controller
{
    /**
     * Display a listing of templates
     */
    public function index(): Response
    {
        $user = auth()->user();
        $templates = PrescriptionTemplate::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Auto-generar plantillas default si el usuario no tiene ninguna
        if ($templates->isEmpty()) {
            try {
                \Database\Seeders\DefaultTemplatesSeeder::createForUser($user->id);
                $templates = PrescriptionTemplate::where('user_id', $user->id)
                    ->orderBy('created_at', 'desc')
                    ->get();
            } catch (\Throwable $e) {
                Log::warning('No se pudieron auto-generar plantillas de receta', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
                // La página cargará sin plantillas; el usuario puede crear una manualmente
            }
        }

        return Inertia::render('Admin/Templates/Index', [
            'templates' => $templates,
        ]);
    }

    /**
     * Show the designer for a template
     */
    public function designer(?PrescriptionTemplate $template = null): Response
    {
        abort_if($template && $template->user_id !== auth()->id(), 403);

        $templateData = $template;
        $templateType = $template?->type ?? request('type', 'prescription');

        if (! $templateData) {
            $templateData = PrescriptionTemplate::getActiveForUser(auth()->id(), $templateType);
        }

        return Inertia::render('Admin/Templates/Designer', [
            'template' => $templateData,
            'availableFields' => $this->getAvailableFields($templateType),
            'defaultType' => $templateType,
            'paperPresets' => collect(PrescriptionTemplate::PAPER_PRESETS)
                ->map(fn ($p, $key) => ['value' => $key, 'title' => $p['label'], 'width' => $p['width'], 'height' => $p['height']])
                ->values(),
        ]);
    }

    /**
     * Store a new template
     */
    public function store(StorePrescriptionTemplateRequest $request)
    {
        $validated = $request->validated();

        $template = new PrescriptionTemplate([
            'user_id' => auth()->id(),
            'name' => $validated['name'],
            'type' => $validated['type'],
            'layout_data' => $validated['layout_data'],
            'is_active' => $validated['is_active'] ?? true,
        ]);
        $this->applyPaper($template, $validated);

        // Handle background image upload
        if ($request->hasFile('background_image')) {
            $path = $request->file('background_image')->store('prescription-backgrounds', 'public');
            $template->background_image_path = $path;
        }

        $template->save();

        // If this template is active, deactivate others
        // Solo una activa POR TIPO: activar una receta no debe apagar la orden predeterminada.
        if ($template->is_active) {
            PrescriptionTemplate::where('user_id', auth()->id())
                ->where('type', $template->type)
                ->where('id', '!=', $template->id)
                ->update(['is_active' => false]);
        }

        return redirect()->route('templates.designer', $template)
            ->with('success', 'Plantilla creada exitosamente.');
    }

    /**
     * Update the template
     */
    public function update(UpdatePrescriptionTemplateRequest $request, PrescriptionTemplate $template)
    {
        $validated = $request->validated();

        $template->name = $validated['name'];
        $template->type = $validated['type'];
        $template->layout_data = $validated['layout_data'];
        $template->is_active = $validated['is_active'] ?? $template->is_active;
        $this->applyPaper($template, $validated);

        // Handle background image
        if ($request->boolean('remove_background') && $template->background_image_path) {
            Storage::disk('public')->delete($template->background_image_path);
            $template->background_image_path = null;
        }

        if ($request->hasFile('background_image')) {
            // Delete old image if exists
            if ($template->background_image_path) {
                Storage::disk('public')->delete($template->background_image_path);
            }
            $path = $request->file('background_image')->store('prescription-backgrounds', 'public');
            $template->background_image_path = $path;
        }

        $template->save();

        // If this template is active, deactivate others
        // Solo una activa POR TIPO: activar una receta no debe apagar la orden predeterminada.
        if ($template->is_active) {
            PrescriptionTemplate::where('user_id', auth()->id())
                ->where('type', $template->type)
                ->where('id', '!=', $template->id)
                ->update(['is_active' => false]);
        }

        return back()->with('success', 'Plantilla actualizada exitosamente.');
    }

    /**
     * Delete a template
     */
    public function destroy(PrescriptionTemplate $template)
    {
        if ($template->user_id !== auth()->id()) {
            abort(403);
        }

        // Delete background image if exists
        if ($template->background_image_path) {
            Storage::disk('public')->delete($template->background_image_path);
        }

        $template->delete();

        return redirect()->route('templates.index')
            ->with('success', 'Plantilla eliminada exitosamente.');
    }

    /**
     * Plantillas del médico para el selector "¿En qué hoja imprimes?" (fuera de la consulta: p. ej. la
     * pestaña Recetas del expediente).
     */
    public function options(string $type)
    {
        abort_unless(in_array($type, ['prescription', 'study_order'], true), 404);

        return response()->json(
            PrescriptionTemplate::where('user_id', auth()->id())->where('type', $type)
                ->orderBy('is_active', 'desc')->orderBy('created_at', 'desc')
                ->get()
                ->map(fn (PrescriptionTemplate $t) => [
                    'id' => $t->id, 'name' => $t->name, 'is_active' => $t->is_active, 'paper_label' => $t->paperLabel(),
                ])
        );
    }

    /**
     * Hoja de calibración: cuadrícula cada 36pt (½ in), cajas de cada campo y texto de muestra,
     * para imprimir sobre la hoja pre-impresa y ajustar offset X/Y.
     */
    public function calibration(PrescriptionTemplate $template)
    {
        abort_if($template->user_id !== auth()->id(), 403);
        abort_unless($template->isOverlay(), 422, 'La calibración aplica a plantillas de hoja pre-impresa.');

        $sample = [
            'patient_name' => 'NOMBRE DEL PACIENTE DE PRUEBA', 'patient_age' => '45 años', 'patient_sex' => 'Femenino',
            'patient_birth_date' => '01/01/1980', 'patient_phone' => '614 000 0000', 'current_date' => now()->format('d/m/Y'),
            'date_long' => now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY'), 'consultation_folio' => '#000000',
            'diagnosis' => 'Diagnóstico de prueba para calibrar la posición del texto',
            'prescriptions' => [[['MEDICAMENTO DE PRUEBA 500 MG', true], ['1 tableta cada 8 horas por 7 días', false]]],
            'studies_list' => [[['Estudio de prueba 1', false]], [['Estudio de prueba 2', false]]],
            'doctor_name' => trim((auth()->user()->professional_title ?? '').' '.auth()->user()->name),
            'doctor_specialty' => (string) (auth()->user()->specialty ?? ''),
            'doctor_license' => (string) (auth()->user()->professional_license ?? ''),
            'doctor_university' => (string) (auth()->user()->institution ?? ''),
        ];

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('clinical.pdf.overlay', [
            'pages' => array_slice(app(\App\Domain\Clinical\Services\Printing\OverlayPrintLayout::class)->pages($template, $sample), 0, 1),
            'template' => $template,
            'calibration' => true,
            'title' => 'Calibración - '.$template->name,
        ])->setPaper($template->paperBox())->stream('calibracion-'.$template->id.'.pdf');
    }

    /**
     * Tamaño de hoja: con preset → hoja pre-impresa (solo texto, sin fondo); sin preset → clásica.
     */
    private function applyPaper(PrescriptionTemplate $template, array $validated): void
    {
        if (! array_key_exists('paper_preset', $validated)) {
            return;
        }
        $preset = $validated['paper_preset'] ? PrescriptionTemplate::PAPER_PRESETS[$validated['paper_preset']] : null;
        $template->paper_preset = $validated['paper_preset'] ?: null;
        $template->paper_width_pt = $preset['width'] ?? null;
        $template->paper_height_pt = $preset['height'] ?? null;
        $template->print_background = $preset === null;
        $template->offset_x_pt = (float) ($validated['offset_x_pt'] ?? 0);
        $template->offset_y_pt = (float) ($validated['offset_y_pt'] ?? 0);
        $template->print_rotation = $preset ? (int) ($validated['print_rotation'] ?? 0) : 0;
    }

    /**
     * Get available fields for the designer
     */
    private function getAvailableFields(string $type = 'prescription'): array
    {
        // Campos comunes para ambos tipos
        $commonFields = [
            ['key' => 'patient_name', 'label' => 'Nombre del Paciente', 'type' => 'text'],
            ['key' => 'patient_age', 'label' => 'Edad', 'type' => 'text'],
            ['key' => 'patient_sex', 'label' => 'Sexo', 'type' => 'text'],
            ['key' => 'patient_birth_date', 'label' => 'Fecha de Nacimiento', 'type' => 'text'],
            ['key' => 'patient_phone', 'label' => 'Celular del Paciente', 'type' => 'text'],
            ['key' => 'current_date', 'label' => 'Fecha Actual', 'type' => 'text'],
            ['key' => 'consultation_folio', 'label' => 'Folio', 'type' => 'text'],
            ['key' => 'doctor_name', 'label' => 'Nombre del Médico', 'type' => 'text'],
            ['key' => 'doctor_license', 'label' => 'Cédula Profesional', 'type' => 'text'],
            ['key' => 'doctor_specialty', 'label' => 'Especialidad', 'type' => 'text'],
            ['key' => 'doctor_university', 'label' => 'Universidad', 'type' => 'text'],
            ['key' => 'doctor_signature', 'label' => 'Firma Digital', 'type' => 'image'],
            ['key' => 'doctor_logo', 'label' => 'Logo', 'type' => 'image'],
        ];

        // Campos específicos para recetas
        $prescriptionFields = [
            ['key' => 'diagnosis', 'label' => 'Diagnóstico', 'type' => 'textarea'],
            ['key' => 'prescriptions', 'label' => 'Cuerpo de la Receta', 'type' => 'block'],
        ];

        // Campos específicos para informes de aseguradoras (basados en el legacy)
        $insuranceReportFields = [
            ['key' => 'diagnosis_list', 'label' => 'Diagnóstico (Lista CIE-10)', 'type' => 'block'],
            ['key' => 'subjective', 'label' => 'Subjetivo (S)', 'type' => 'block'],
            ['key' => 'objective', 'label' => 'Objetivo (O)', 'type' => 'block'],
            ['key' => 'assessment', 'label' => 'Análisis (A)', 'type' => 'block'],
            ['key' => 'plan', 'label' => 'Plan (P)', 'type' => 'block'],
            ['key' => 'age_full', 'label' => 'Edad Completa (ej: 41 AÑOS)', 'type' => 'text'],
            ['key' => 'sex_full', 'label' => 'Sexo (MASCULINO/FEMENINO)', 'type' => 'text'],
            ['key' => 'date_long', 'label' => 'Fecha Larga (ej: 31 de Enero de 2026)', 'type' => 'text'],
            ['key' => 'patient_full_info', 'label' => 'Info Paciente Completa', 'type' => 'text'],
        ];

        // Campos específicos para órdenes de estudios
        $studyOrderFields = [
            ['key' => 'diagnosis', 'label' => 'Diagnóstico / Impresión Clínica', 'type' => 'textarea'],
            ['key' => 'studies_list', 'label' => 'Estudios Solicitados', 'type' => 'block'],
        ];

        // Campos específicos para recibos de honorarios
        $receiptFields = [
            ['key' => 'service_description', 'label' => 'Descripción de Servicios', 'type' => 'block'],
            ['key' => 'total_amount', 'label' => 'Total', 'type' => 'text'],
            ['key' => 'tax_info', 'label' => 'Datos Fiscales', 'type' => 'block'],
        ];

        return match ($type) {
            'insurance_report' => array_merge($commonFields, $insuranceReportFields),
            'study_order' => array_merge($commonFields, $studyOrderFields),
            'receipt' => array_merge($commonFields, $receiptFields),
            default => array_merge($commonFields, $prescriptionFields),
        };
    }
}
