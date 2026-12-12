<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class SigacTestSchema
{
    private const TIPOS_DOCUMENTO = [
        'Cedula Ciudadania',
        'Tarjeta Identidad',
        'Cedula Extranjeria',
        'Pasaporte',
        'Registro Civil',
        'Permiso Proteccion Temporal',
        'Otro',
    ];

    public static function create(): void
    {
        self::ensureTestingEnvironment();

        self::createPacienteTable();
        self::createProfesionalTable();
    }

    private static function ensureTestingEnvironment(): void
    {
        if (
            !app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || DB::connection('sqlite')->getDatabaseName() !== ':memory:'
        ) {
            throw new RuntimeException(
                'El esquema de pruebas solo puede utilizarse '
                    . 'sobre SQLite en memoria.'
            );
        }
    }

    private static function createPacienteTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('paciente')) {
            return;
        }

        $schema->create('paciente', function (Blueprint $table) {
            $table->id('idpaciente');

            $table->enum('tipodoc', self::TIPOS_DOCUMENTO);
            $table->string('numdoc', 45)->unique();
            $table->string('telefono', 20);
            $table->string('direccion', 150);
            $table->string('ciudad', 60);

            $table->timestamp('fecharegistro')
                ->nullable()
                ->useCurrent();

            $table->enum('estadopaciente', [
                'Activo',
                'Inactivo',
            ])->default('Activo');

            $table->foreignId('idusuario')
                ->unique()
                ->constrained('users', 'id');
        });
    }

    private static function createProfesionalTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('profesionalsalud')) {
            return;
        }

        $schema->create('profesionalsalud', function (Blueprint $table) {
            $table->id('idprofesionalsalud');

            $table->enum('tipodoc', self::TIPOS_DOCUMENTO);
            $table->string('numdoc', 45)->unique();
            $table->string('telefono', 20);

            $table->enum('estadoprofesionalsalud', [
                'Activo',
                'Pendiente',
                'Inactivo',
            ])->default('Activo');

            $table->foreignId('idusuario')
                ->unique()
                ->constrained('users', 'id');
        });
    }

    public static function createDisponibilidad(): void
    {
        self::create();

        self::createSedeTable();
        self::createTipoServicioTable();
        self::createServicioTable();
        self::createPerfilServicioTable();
        self::createAgendaTable();
    }

    private static function createSedeTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('sede')) {
            return;
        }

        $schema->create('sede', function (Blueprint $table) {
            $table->id('idsede');
            $table->string('nombre', 80);
            $table->string('ciudad', 100);
            $table->string('direccion', 60);
            $table->string('detalles', 150);

            $table->enum('estadosede', [
                'Activo',
                'Inactivo',
                'Pendiente',
            ])->default('Activo');
        });
    }

    private static function createTipoServicioTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('tiposervicio')) {
            return;
        }

        $schema->create('tiposervicio', function (Blueprint $table) {
            $table->id('idtiposervicio');
            $table->string('nombre');
            $table->string('descripcion');

            $table->enum('estadotiposervicio', [
                'Activo',
                'Inactivo',
            ])->default('Activo');
        });
    }

    private static function createServicioTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('servicio')) {
            return;
        }

        $schema->create('servicio', function (Blueprint $table) {
            $table->id('idservicio');

            $table->foreignId('idtiposervicio')
                ->constrained('tiposervicio', 'idtiposervicio');

            $table->string('nombre');
            $table->decimal('precio', 12, 2);
            $table->string('prerequisitos');

            $table->enum('estadoservicio', [
                'Activo',
                'Inactivo',
            ])->default('Activo');
        });
    }

    private static function createPerfilServicioTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('perfilservicio')) {
            return;
        }

        $schema->create('perfilservicio', function (Blueprint $table) {
            $table->id('idperfilservicio');

            $table->foreignId('idprofesionalsalud')
                ->constrained(
                    'profesionalsalud',
                    'idprofesionalsalud'
                );

            $table->foreignId('idservicio')
                ->constrained('servicio', 'idservicio');

            $table->foreignId('idtiposervicio')
                ->constrained('tiposervicio', 'idtiposervicio');

            $table->date('fechaasignacion');

            $table->enum('estadoperfil', [
                'Activo',
                'Inactivo',
            ])->default('Activo');
        });
    }

    private static function createAgendaTable(): void
    {
        $schema = Schema::connection('sqlite');

        if ($schema->hasTable('agenda')) {
            return;
        }

        $schema->create('agenda', function (Blueprint $table) {
            $table->id('idhorariodispo');

            $table->foreignId('idprofesionalsalud')
                ->constrained(
                    'profesionalsalud',
                    'idprofesionalsalud'
                );

            $table->foreignId('idsede')
                ->constrained('sede', 'idsede');

            $table->date('fecha');
            $table->string('horainicio', 40);
            $table->string('consultorio', 45);
        });
    }
    public static function createCitas(): void
    {
        self::createDisponibilidad();

        Schema::create('cita', function (Blueprint $table) {
            $table->id('idcita');

            $table->foreignId('idpaciente')
                ->constrained('paciente', 'idpaciente');

            $table->foreignId('idtiposervicio')
                ->constrained('tiposervicio', 'idtiposervicio');

            $table->foreignId('idservicio')
                ->constrained('servicio', 'idservicio');

            $table->foreignId('idhorariodispo')
                ->constrained('agenda', 'idhorariodispo');

            $table->dateTime('fechacita');

            $table->string('detalle', 100)->nullable();

            $table->enum('estadocita', [
                'Pendiente',
                'Confirmada',
                'Realizada',
                'Cancelada',
                'NoAsistio',
            ])->default('Pendiente');

            $table->unsignedInteger('numreprogramaciones')
                ->default(0);
        });
    }
}
