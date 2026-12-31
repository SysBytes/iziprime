<style>
    @media (min-width: 1024px) {
        .fi-topbar.fi-topbar-with-navigation > nav {
            height: auto !important;
            min-height: 4rem;
            flex-wrap: wrap !important;
            row-gap: 0 !important;
            padding-top: 0.625rem !important;
            padding-bottom: 0 !important;
        }

        /* Línea 1: Logo a la izquierda y utilidades (buscador, bodega, usuario) a la derecha */
        .fi-topbar.fi-topbar-with-navigation > nav > div:first-of-type {
            order: 1;
            padding-bottom: 0.625rem;
        }

        .fi-topbar.fi-topbar-with-navigation > nav > div.ms-auto {
            order: 2;
            padding-bottom: 0.625rem;
        }

        /* Línea 2: Menú principal a todo lo ancho */
        .fi-topbar.fi-topbar-with-navigation > nav > ul {
            order: 3;
            flex: 0 0 100% !important;
            width: 100%;
            margin-inline-end: 0 !important;
            padding: 0.5rem 0 !important;
            border-top: 1px solid #e2e8f0;
            column-gap: 0.75rem !important;
            flex-wrap: wrap;
        }

        .fi-topbar.fi-topbar-with-navigation .fi-topbar-item-label {
            white-space: nowrap !important;
        }
    }

    /* Separador visual debajo de Configuración (antes de las herramientas exclusivas de Developer) */
    .fi-topbar .fi-dropdown-list-item[href*="/backoffice/system-errors"] {
        position: relative;
        margin-top: 0.75rem;
    }

    .fi-topbar .fi-dropdown-list-item[href*="/backoffice/system-errors"]::before {
        content: '';
        position: absolute;
        top: -0.375rem;
        left: 0.5rem;
        right: 0.5rem;
        border-top: 1px solid #e2e8f0;
        pointer-events: none;
    }

    .fi-sidebar-item:has(a[href*="/backoffice/system-errors"]) {
        margin-top: 0.5rem;
        padding-top: 0.5rem;
        border-top: 1px solid #e2e8f0;
    }
</style>
