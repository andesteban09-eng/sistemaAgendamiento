<?php

use App\Models\User;
use App\Services\Profile\ProfileService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component {
    public string $name = '';
    public string $last_name = '';
    public string $tipodoc = '';
    public string $numdoc = '';
    public string $telefono = '';
    public string $direccion = '';
    public string $ciudad = '';

    #[Computed]
    public function profile(): User
    {
        return app(ProfileService::class)->getProfile(Auth::user());
    }

    public function mount(): void
    {
        $this->loadInformation();
    }

    private function loadInformation(): void
    {
        $user = $this->profile;

        $this->name = $user->name;
        $this->last_name = $user->last_name;

        if ($user->rol === 'paciente') {
            $this->tipodoc = $user->paciente?->tipodoc ?? '';
            $this->numdoc = $user->paciente?->numdoc ?? '';
            $this->telefono = $user->paciente?->telefono ?? '';
            $this->direccion = $user->paciente?->direccion ?? '';
            $this->ciudad = $user->paciente?->ciudad ?? '';
        }

        if ($user->rol === 'profesional') {
            $this->tipodoc = $user->profesional?->tipodoc ?? '';
            $this->numdoc = $user->profesional?->numdoc ?? '';
            $this->telefono = $user->profesional?->telefono ?? '';
        }
    }

    public function updateProfileInformation(): void
    {
        $this->resetValidation();

        app(ProfileService::class)->update(Auth::user(), [
            'name' => $this->name,
            'last_name' => $this->last_name,
            'tipodoc' => $this->tipodoc,
            'numdoc' => $this->numdoc,
            'telefono' => $this->telefono,
            'direccion' => $this->direccion,
            'ciudad' => $this->ciudad,
        ]);

        unset($this->profile);

        $this->loadInformation();

        $this->dispatch('profile-updated', name: $this->name);

        session()->flash('profile_status', 'Tu información personal se actualizó correctamente.');
    }
};

?>

<section class="sigac-profile-section">

    @php
        $user = $this->profile;

        $details = match ($user->rol) {
            'paciente' => $user->paciente,
            'profesional' => $user->profesional,
            default => null,
        };

        $completarPerfil = $user->rol === 'paciente' && $details === null;
    @endphp

    <header class="sigac-profile-section-header">
        <i class="bi bi-person-vcard"></i>

        <div>
            <h5>Información personal</h5>
            <p>Consulta y actualiza tus datos personales.</p>
        </div>
    </header>

    @if (session('profile_status'))
        <div class="alert alert-success">
            {{ session('profile_status') }}
        </div>
    @endif

    @error('profile')
        <div class="alert alert-warning">
            {{ $message }}
        </div>
    @enderror

    @if ($completarPerfil)
        <div class="alert alert-warning">
            <strong>Completa tu perfil</strong>

            <div>
                Registra tu documento de identidad y tus datos
                de contacto para acceder a los servicios de SIGAC.
            </div>
        </div>
    @endif

    <form wire:submit="updateProfileInformation">

        <div class="sigac-profile-grid">

            <div class="sigac-profile-field">
                <label for="profile_name">Nombres</label>

                <input id="profile_name" wire:model="name" type="text" maxlength="255"
                    class="form-control @error('name') is-invalid @enderror" required>

                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="sigac-profile-field">
                <label for="profile_last_name">Apellidos</label>

                <input id="profile_last_name" wire:model="last_name" type="text" maxlength="255"
                    class="form-control @error('last_name') is-invalid @enderror" required>

                @error('last_name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            @if ($completarPerfil)

                <div class="sigac-profile-field">
                    <label for="profile_tipodoc">
                        Tipo de documento
                    </label>

                    <select id="profile_tipodoc" wire:model="tipodoc"
                        class="form-select @error('tipodoc') is-invalid @enderror" required>

                        <option value="">
                            Selecciona una opción
                        </option>

                        @foreach (ProfileService::TIPOS_DOCUMENTO as $valor => $etiqueta)
                            <option value="{{ $valor }}">
                                {{ $etiqueta }}
                            </option>
                        @endforeach

                    </select>

                    @error('tipodoc')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="sigac-profile-field">
                    <label for="profile_numdoc">
                        Número de documento
                    </label>

                    <input id="profile_numdoc" wire:model="numdoc" type="text" maxlength="45"
                        class="form-control @error('numdoc') is-invalid @enderror" required>

                    @error('numdoc')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            @elseif ($details)
                <div class="sigac-profile-field">
                    <label for="profile_tipodoc">
                        Tipo de documento
                    </label>

                    <input id="profile_tipodoc" type="text" class="form-control sigac-profile-readonly"
                        value="{{ $details->tipodoc }}" readonly>
                </div>

                <div class="sigac-profile-field">
                    <label for="profile_numdoc">
                        Número de documento
                    </label>

                    <input id="profile_numdoc" type="text" class="form-control sigac-profile-readonly"
                        value="{{ $details->numdoc }}" readonly>
                </div>

            @endif

        </div>

        @if ($completarPerfil)
            <p class="small text-muted mt-2">
                Verifica tu documento antes de guardar.
                No podrás modificarlo directamente después
                de completar tu perfil.
            </p>
        @endif

        @if ($details || $completarPerfil)

            <h6 class="sigac-profile-subtitle">
                <i class="bi bi-telephone me-2"></i>
                Información de contacto
            </h6>

            <div class="sigac-profile-grid">

                <div class="sigac-profile-field">
                    <label for="profile_telefono">Teléfono</label>

                    <input id="profile_telefono" wire:model="telefono" type="tel" maxlength="20"
                        class="form-control @error('telefono') is-invalid @enderror" required>

                    @error('telefono')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                @if ($user->rol === 'paciente')
                    <div class="sigac-profile-field">
                        <label for="profile_ciudad">Ciudad</label>

                        <input id="profile_ciudad" wire:model="ciudad" type="text" maxlength="60"
                            class="form-control @error('ciudad') is-invalid @enderror" required>

                        @error('ciudad')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="sigac-profile-field sigac-profile-full">
                        <label for="profile_direccion">Dirección</label>

                        <input id="profile_direccion" wire:model="direccion" type="text" maxlength="150"
                            class="form-control @error('direccion') is-invalid @enderror" required>

                        @error('direccion')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                @endif

            </div>

        @endif

        <h6 class="sigac-profile-subtitle">
            <i class="bi bi-info-circle me-2"></i>
            Información de la cuenta
        </h6>

        <div class="sigac-profile-grid">

            <div class="sigac-profile-field">
                <label for="profile_rol">Rol</label>

                <input id="profile_rol" type="text" class="form-control sigac-profile-readonly"
                    value="{{ ucfirst($user->rol) }}" readonly>
            </div>

            <div class="sigac-profile-field">
                <label for="profile_estado">
                    Estado de la cuenta
                </label>

                <input id="profile_estado" type="text" class="form-control sigac-profile-readonly"
                    value="{{ ucfirst($user->estado) }}" readonly>
            </div>

            @if ($user->rol === 'paciente' && $details)
                <div class="sigac-profile-field">
                    <label for="profile_fecharegistro">
                        Fecha de registro del paciente
                    </label>

                    <input id="profile_fecharegistro" type="text" class="form-control sigac-profile-readonly"
                        value="{{ $details->fecharegistro ?? 'No registrada' }}" readonly>
                </div>

                <div class="sigac-profile-field">
                    <label for="profile_estadopaciente">
                        Estado del paciente
                    </label>

                    <input id="profile_estadopaciente" type="text" class="form-control sigac-profile-readonly"
                        value="{{ $details->estadopaciente }}" readonly>
                </div>
            @elseif ($user->rol === 'profesional' && $details)
                <div class="sigac-profile-field">
                    <label for="profile_estadoprofesional">
                        Estado del profesional
                    </label>

                    <input id="profile_estadoprofesional" type="text" class="form-control sigac-profile-readonly"
                        value="{{ $details->estadoprofesionalsalud }}" readonly>
                </div>
            @endif

        </div>

        @if ($user->rol === 'profesional' && !$details)
            <div class="alert alert-warning mt-3">
                Tu cuenta todavía no tiene un perfil asociado.
                Comunícate con el administrador.
            </div>
        @else
            <div class="sigac-profile-actions">

                <button type="submit" class="sigac-profile-btn" wire:loading.attr="disabled"
                    wire:target="updateProfileInformation">

                    <i class="bi bi-floppy me-2"></i>

                    <span wire:loading.remove wire:target="updateProfileInformation">

                        {{ $completarPerfil ? 'Completar perfil' : 'Guardar cambios' }}

                    </span>

                    <span wire:loading wire:target="updateProfileInformation">

                        Guardando...

                    </span>

                </button>

            </div>
        @endif

    </form>

    <h6 class="sigac-profile-subtitle">
        <i class="bi bi-envelope me-2"></i>
        Correo electrónico
    </h6>

    <div class="sigac-profile-email">

        <div>
            <span>{{ $user->email }}</span>

            @if ($user->hasVerifiedEmail())
                <small class="text-success d-block">
                    <i class="bi bi-patch-check-fill"></i>
                    Correo verificado
                </small>
            @endif
        </div>

    </div>

</section>
