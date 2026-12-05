<section class="inicio-banner" id="agendar-cita" aria-label="Presentación de SIGAC">
    <div id="inicioHero" class="carousel slide carousel-fade" data-bs-ride="carousel" data-bs-interval="5000"
        data-bs-pause="hover" data-bs-wrap="true" data-bs-touch="true">

        <div class="carousel-indicators">
            <button type="button" data-bs-target="#inicioHero" data-bs-slide-to="0" class="active" aria-current="true"
                aria-label="Diapositiva 1"></button>

            <button type="button" data-bs-target="#inicioHero" data-bs-slide-to="1"
                aria-label="Diapositiva 2"></button>

            <button type="button" data-bs-target="#inicioHero" data-bs-slide-to="2"
                aria-label="Diapositiva 3"></button>
        </div>

        <div class="carousel-inner">

            {{-- Agendamiento --}}
            <div class="carousel-item active">
                <div class="inicio-slide inicio-slide-agendamiento">
                    <div class="container inicio-slide-container">
                        <div class="inicio-copy">
                            <span class="inicio-kicker">
                                TU SALUD, MÁS CERCA
                            </span>

                            <h1 class="inicio-heading">
                                Agenda tu cita médica en minutos.
                            </h1>

                            <p>
                                Consulta la disponibilidad y elige el horario
                                que mejor se adapte a ti.
                            </p>

                            <div class="inicio-buttons">
                                <a class="btn inicio-primary" href="{{ $agendar }}">
                                    {{ $usuario && !$esPaciente ? 'Ir a mi panel' : 'Agendar cita' }}
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>

                                <a class="btn btn-outline-light" href="#servicios">
                                    Ver servicios
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Pacientes --}}
            <div class="carousel-item">
                <div class="inicio-slide inicio-slide-paciente">
                    <div class="container inicio-slide-container">
                        <div class="inicio-copy">
                            <span class="inicio-kicker">
                                TU TIEMPO IMPORTA
                            </span>

                            <h2 class="inicio-heading">
                                Tus citas, en un solo lugar.
                            </h2>

                            <p>
                                Consulta y gestiona tus citas desde tu cuenta,
                                según las condiciones de agendamiento.
                            </p>

                            <div class="inicio-buttons">
                                <a class="btn inicio-primary" href="{{ $misCitas }}">
                                    {{ $usuario && !$esPaciente ? 'Ir a mi panel' : 'Mis citas' }}
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>

                                <a class="btn btn-outline-light" href="#servicios">
                                    Ver servicios
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Gestión institucional --}}
            <div class="carousel-item">
                <div class="inicio-slide inicio-slide-gestion">
                    <div class="container inicio-slide-container">
                        <div class="inicio-copy">
                            <span class="inicio-kicker">
                                GESTIÓN DIGITAL EN SALUD
                            </span>

                            <h2 class="inicio-heading">
                                Conectamos personas y servicios.
                            </h2>

                            <p>
                                Organiza sedes, profesionales y agendas
                                con una plataforma integral.
                            </p>

                            <div class="inicio-buttons">
                                <a class="btn inicio-primary" href="{{ $panel }}">
                                    {{ $usuario ? 'Ir a mi panel' : 'Iniciar sesión' }}
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>

                                <a class="btn btn-outline-light" href="#servicios">
                                    Ver servicios
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <button class="carousel-control-prev" type="button" data-bs-target="#inicioHero" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Anterior</span>
        </button>

        <button class="carousel-control-next" type="button" data-bs-target="#inicioHero" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden">Siguiente</span>
        </button>

    </div>
</section>
