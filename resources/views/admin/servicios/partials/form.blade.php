@php
    $esEdicion = $servicio !== null;
@endphp

{{-- Información del servicio --}}
<x-sigac.card title="Información del servicio"
    subtitle="Define la clasificación, el precio y las condiciones del servicio.">

    <div class="sigac-form-grid">

        {{-- Tipo de servicio --}}

        <div class="sigac-form-full">

            <label for="idtiposervicio" class="form-label">
                Tipo de servicio <span class="text-danger">*</span>
            </label>

            <select name="idtiposervicio" id="idtiposervicio"
                class="form-select @error('idtiposervicio') is-invalid @enderror" required>

                @unless ($esEdicion)
                    <option value="">
                        Seleccione un tipo de servicio
                    </option>
                @endunless

                @foreach ($tiposServicio as $tipo)
                    <option value="{{ $tipo->idtiposervicio }}" @selected(old('idtiposervicio', $servicio?->idtiposervicio) == $tipo->idtiposervicio)>

                        {{ $tipo->nombre }}

                    </option>
                @endforeach

            </select>

            @error('idtiposervicio')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror

        </div>

        {{-- Nombre --}}

        <div>

            <label for="nombre" class="form-label">
                Nombre del servicio <span class="text-danger">*</span>
            </label>

            <input type="text" name="nombre" id="nombre"
                class="form-control @error('nombre') is-invalid @enderror"
                value="{{ old('nombre', $servicio?->nombre) }}" maxlength="80" required>

            @error('nombre')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror

        </div>

        {{-- Precio --}}

        <div>

            <label for="precio" class="form-label">
                Precio <span class="text-danger">*</span>
            </label>

            <div class="input-group has-validation">

                <span class="input-group-text">$</span>

                <input type="number" name="precio" id="precio"
                    class="form-control @error('precio') is-invalid @enderror"
                    value="{{ old('precio', $servicio?->precio) }}" min="0" step="0.01" required>

                @error('precio')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror

            </div>

            <div class="form-text">
                Ingresa el precio del servicio en pesos colombianos.
            </div>

        </div>

        {{-- Prerrequisitos --}}

        <div class="sigac-form-full">

            <label for="prerequisitos" class="form-label">
                Prerrequisitos
            </label>

            <textarea name="prerequisitos" id="prerequisitos" class="form-control @error('prerequisitos') is-invalid @enderror"
                rows="4" placeholder="Indique los requisitos necesarios para realizar el servicio...">{{ old('prerequisitos', $servicio?->prerequisitos) }}</textarea>

            <div class="form-text">
                Especifica las condiciones previas necesarias para prestar el servicio, si aplica.
            </div>

            @error('prerequisitos')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror

        </div>

    </div>

</x-sigac.card>
