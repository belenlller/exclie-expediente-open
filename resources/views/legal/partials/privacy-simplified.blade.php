{{-- Aviso de privacidad SIMPLIFICADO para los puntos de captura. Versión en config/privacy.php (documents.privacy_simplified). --}}
<div class="aviso-simplificado">
    <p>
        <strong>{{ $responsable ?? 'Tu médico o la clínica que te atiende' }}</strong> es responsable de los datos de tu
        expediente clínico y <strong>[Razón social del responsable]</strong> los trata por su cuenta, y es
        responsable de tu cuenta del portal.
    </p>
    <p>
        Tus datos de identificación, contacto y <strong>salud (datos sensibles)</strong> se usan para integrar tu
        expediente, atenderte (también a distancia), emitir recetas y documentos, agendar citas y darte acceso al portal.
        Con tu autorización se usan herramientas de inteligencia artificial de apoyo, que siempre revisa tu médico; puedes
        oponerte en <em>Mi privacidad</em>. Usamos estadísticas anónimas y avisos de novedades como finalidades
        adicionales; puedes negarte escribiendo a [correo de privacidad].
    </p>
    <p>
        Puedes ejercer tus derechos ARCO y revocar tu consentimiento en el portal o en [correo de privacidad]. Consulta el
        aviso integral en <a href="{{ route('privacy.policy') }}" target="_blank" rel="noopener">{{ route('privacy.policy') }}</a>.
    </p>
</div>
