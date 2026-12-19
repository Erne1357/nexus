{{-- Línea de derechos (LG-03, AC-23): un solo texto para el login, el aviso de privacidad y la aceptación. --}}
<small {{ $attributes->merge(['data-testid' => 'copyright']) }}>© {{ \App\Modules\Core\Support\PrivacyNotice::COPYRIGHT_YEAR }} Instituto Tecnológico de Ciudad Juárez | Nexus. Todos los derechos reservados | Centro de Cómputo</small>
