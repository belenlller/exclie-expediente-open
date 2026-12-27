{{-- Franja de avisos del sitio de demostración en las páginas que no pinta Vue. No se imprime. --}}
<div id="franja-demo" lang="{{ $idioma }}" role="note">
    <style>
        #franja-demo { position: sticky; top: 0; z-index: 2147483000; background: #7c2d12; color: #fff; padding: 4px 12px; font: 12px/1.45 "Hiragino Sans", "Hiragino Kaku Gothic ProN", "Yu Gothic", Meiryo, "Noto Sans JP", system-ui, sans-serif; text-align: left; }
        #franja-demo span { margin-right: .5em; } #franja-demo span:first-child { font-weight: 700; }
        @media (max-width: 600px) { #franja-demo { position: static; line-height: 1.5; padding: 6px 10px; } #franja-demo a { display: inline-block; padding: 6px 0; } }
        @media print { #franja-demo { display: none; } }
    </style>
    @foreach (['marca', 'franja', 'estado'] as $aviso)<span>{{ __('demo_japon.'.$aviso, [], $idioma) }}</span>@endforeach
</div>
