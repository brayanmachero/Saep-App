@php
    $isLibrary = $library ?? false;
    $hasFilters = !empty($filters['q']) || !empty($filters['categoria']) || !empty($filters['tipo']);
    $title = $isLibrary
        ? ($hasFilters ? 'No encontramos recursos con estos filtros' : 'La biblioteca aún no tiene recursos')
        : ($publicCount ? 'No encontramos publicaciones con estos filtros' : 'Este espacio comienza contigo');
    $message = $isLibrary
        ? ($hasFilters ? 'Prueba otro formato, tema o categoría para encontrar material de consulta.' : 'Los documentos, imágenes y videos del equipo de Prevención aparecerán aquí cuando se publiquen.')
        : ($publicCount ? 'Prueba otro tema o explora todas las categorías.' : 'Las novedades, campañas y materiales del equipo de Prevención aparecerán aquí cuando se publiquen.');
@endphp
<div class="pvp-card pvp-empty">
    <div class="pvp-empty-icon"><i class="bi {{ $isLibrary ? 'bi-collection' : 'bi-newspaper' }}"></i></div>
    <h3>{{ $title }}</h3>
    <p>{{ $message }}</p>
    @can('prevencion-publicaciones.crear')
        <a class="pvp-btn" style="margin-top:20px" href="{{ route('prevention.admin.create') }}">Crear una publicación</a>
    @endcan
</div>
