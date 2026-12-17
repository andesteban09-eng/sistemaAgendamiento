<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sigac:citas-inasistencias')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('sigac:procesar-desactivaciones')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('sigac:citas-recordatorios')
    ->everyMinute()
    ->withoutOverlapping();
