<footer class="sigac-public-footer">

    <div class="container">

        <div class="row g-3 g-lg-4 align-items-start">

            <div class="col-12 col-lg-6">

                <div class="sigac-footer-brand">
                   <img src="{{ asset('img/favicon.png') }}?v2" alt="" type="image/x-icon">

                    <div>
                        <span class="sigac-footer-name">
                            SIGAC
                        </span>

                        <span class="sigac-footer-tagline">
                            Gestión digital en salud
                        </span>
                    </div>
                </div>

                <p class="sigac-footer-description">
                    Sistema Integral Web de Gestión,
                    Automatización y Agendamiento de Citas.
                </p>

            </div>

            <div class="col-6 col-lg-3">

                <h2 class="sigac-footer-heading">
                    Navegación
                </h2>

                <a href="{{ route('inicio') }}">
                    Inicio
                </a>

                <a href="{{ route('inicio') }}#servicios">
                    Servicios de salud
                </a>

            </div>

            <div class="col-6 col-lg-3">

                <h2 class="sigac-footer-heading">
                    Mi cuenta
                </h2>

                @guest
                    <a href="{{ route('login') }}">
                        Iniciar sesión
                    </a>

                    <a href="{{ route('register') }}">
                        Crear cuenta
                    </a>
                @else
                    <a href="{{ route('dashboard') }}">
                        Mi panel
                    </a>

                    <a href="{{ route('profile') }}">
                        Mi perfil
                    </a>
                @endguest

            </div>

        </div>

        <div class="sigac-footer-bottom">

            <span>
                &copy; {{ now()->year }} SIGAC
            </span>

            <span>
                <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>
                Boyacá, Colombia
            </span>

        </div>

    </div>

</footer>
