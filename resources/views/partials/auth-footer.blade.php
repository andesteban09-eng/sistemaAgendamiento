<footer class="auth-footer sigac-auth-footer">

    <div class="container">

        <div class="d-flex flex-column flex-md-row
            align-items-center justify-content-between gap-3">

            <div class="sigac-auth-footer-brand">

                <img src="{{ asset('img/favicon.png') }}?v2" alt="" type="image/x-icon">

                <div>
                    <span class="sigac-auth-footer-name">
                        SIGAC
                    </span>

                    <p class="sigac-auth-footer-copyright">
                        &copy; {{ now()->year }} SIGAC.
                        Todos los derechos reservados.
                    </p>
                </div>

            </div>

            <nav class="d-flex flex-wrap
                justify-content-center align-items-center gap-3"
                aria-label="Navegación del pie de página">

                <a href="{{ route('inicio') }}">
                    <i class="bi bi-house-door me-1" aria-hidden="true"></i>
                    Volver al inicio
                </a>

            </nav>

        </div>

    </div>

</footer>
