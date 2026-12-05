{{-- Medicamento controlado (grupos I a III): rótulo del grupo y leyenda de tramadol y demás sustancias del DOF
     15-ene-2026 (ControlledSubstances::printNotice). $aviso = ['titulo', 'leyendas', 'falta_cedula'] o null. --}}
@if(! empty($aviso))
    <div class="control-notice" style="margin-top: 10px; padding: 6px 8px; border: 1px solid #64748b; border-radius: 4px; font-size: 9.5px; line-height: 1.35; color: #1e293b;">
        <strong>{{ $aviso['titulo'] }}</strong>
        @foreach($aviso['leyendas'] as $leyenda)
            <br>{{ $leyenda }}
        @endforeach
        @if($aviso['falta_cedula'])
            <br><strong>Falta la cédula profesional del médico: la ley la exige en esta receta.</strong>
        @endif
    </div>
@endif
