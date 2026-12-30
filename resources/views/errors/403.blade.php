@extends('errors.layout', [
    'accentColor' => 'rose',
])

@section('code', '403')

@section('title', 'Acceso no autorizado')

@section('icon')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10" />
        <path d="m14.5 9.5-5 5" />
        <path d="m9.5 9.5 5 5" />
    </svg>
@endsection

@section('message', 'No tienes permisos para acceder a esta sección o recurso. Regresa al inicio o inicia sesión con una cuenta autorizada.')
