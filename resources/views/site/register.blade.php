@extends('site.layouts.flow')

@section('title', 'Abre tu casillero gratis | IZIPRIME Logistics')

@section('content')
    <main class="rw">
        <section class="rintro">
            <p class="kick">Registro gratis</p>
            <h1>Abre tu casillero <span>en Miami</span></h1>
            <p>
                Completa tus datos y recibe tu dirección de casillero para comprar en cualquier tienda
                de Estados Unidos. Sin costo.
            </p>
            <ul>
                <li>Casillero gratis en Miami</li>
                <li>Consolidación sin costo</li>
                <li>Entrega en tu ciudad en 8 a 10 días hábiles</li>
            </ul>
        </section>

        {{-- Formulario de registro. Integración pendiente con la base de datos: hoy valida en el navegador y lleva a /gracias sin enviar datos.
             Cada campo tiene name para conectarlo al backend (POST). --}}
        <form
            class="rcard"
            id="registro"
            data-thanks-url="{{ route('site.thanks') }}"
            novalidate
        >
            @csrf

            <div class="rgrid">
                <label class="full">
                    Nombre completo
                    <input name="nombre" type="text" autocomplete="name" required>
                </label>

                <label>
                    Tipo de documento
                    <select name="tipo_documento" required>
                        <option value="">Selecciona</option>
                        <option>Cédula de ciudadanía</option>
                        <option>Cédula de extranjería</option>
                        <option>NIT</option>
                        <option>Pasaporte</option>
                    </select>
                </label>

                <label>
                    Número de documento
                    <input name="documento" type="text" inputmode="numeric" required>
                </label>

                <label>
                    Correo electrónico
                    <input name="correo" type="email" autocomplete="email" required>
                </label>

                <label>
                    Celular / WhatsApp
                    <input name="celular" type="tel" autocomplete="tel" placeholder="+57" required>
                </label>

                <label>
                    Ciudad de entrega
                    <input
                        name="ciudad"
                        type="text"
                        autocomplete="address-level2"
                        placeholder="Ej. Medellín"
                        required
                    >
                </label>

                <label>
                    Dirección de entrega
                    <input name="direccion" type="text" autocomplete="street-address" required>
                </label>

                <label>
                    Empresa o negocio (opcional)
                    <input name="empresa" type="text" autocomplete="organization">
                </label>

                <label>
                    ¿Qué vas a importar?
                    <select name="mercancia" required>
                        <option value="">Selecciona</option>
                        <option>Perfumería</option>
                        <option>Ropa y calzado</option>
                        <option>Suplementos</option>
                        <option>Skincare</option>
                        <option>Dulces y comestibles</option>
                        <option>Repuestos</option>
                        <option>Relojes y accesorios</option>
                        <option>Otro</option>
                    </select>
                </label>

                <label class="chk full">
                    <input name="acepto" type="checkbox" required>
                    Acepto los términos y la política de privacidad de IZIPRIME.
                </label>
            </div>

            <p class="rerr" id="rerr" role="alert" hidden>Revisa los campos marcados.</p>

            <button class="rbtn" type="submit">Crear mi casillero</button>
        </form>
    </main>
@endsection

@push('scripts')
    <script src="{{ asset('site/js/registro.js') }}?v={{ filemtime(public_path('site/js/registro.js')) }}" defer></script>
@endpush
