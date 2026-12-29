{{-- Celda con el logo para el encabezado de los PDF. Va incrustado para que DomPDF no dependa de la URL del sitio. --}}
@php($logo = public_path('images/brand/perfumes-europeos.png'))
@if (is_file($logo))
    <td style="width: 118px; vertical-align: top"><img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="{{ $appName }}" style="width: 106px"></td>
@endif
