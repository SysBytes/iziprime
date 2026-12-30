@extends('errors.layout', [
    'accentColor' => 'amber',
    'panel' => $panel ?? null,
])

@section('code', '419')

@section('title', 'Tu sesión o página ha expirado')

@section('icon')
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10" />
        <polyline points="12 6 12 12 16 14" />
    </svg>
@endsection

@section('message', 'Por seguridad, el formulario o tu sesión venció tras un periodo de inactividad. Vuelve a iniciar sesión para continuar de forma segura.')
