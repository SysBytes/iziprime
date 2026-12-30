@extends('errors.layout', [
    'accentColor' => 'blue',
])

@section('code', '404')

@section('title', 'Página no encontrada')

@section('icon')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="11" cy="11" r="8" />
        <path d="m21 21-4.3-4.3" />
    </svg>
@endsection

@section('message', 'La dirección que intentas visitar no existe, fue movida o ya no está disponible. Puedes regresar al inicio o acceder a tu cuenta.')
