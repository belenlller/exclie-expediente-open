{{-- Cumplimiento 2026 · Fase 4: leyenda discreta si la consulta (o sus recetas/órdenes) salió de un borrador de IA confirmado por el médico. Sin procedencia no imprime nada. --}}
@php($aiLegend = isset($consultation) ? \App\Domain\Clinical\Services\AiProvenanceRecorder::legendForConsultation($consultation) : null)
@if($aiLegend)
    <div style="{{ $style ?? 'font-size: 7px; color: #777; margin-top: 4px;' }}">{{ $aiLegend['text'] }}</div>
@endif
