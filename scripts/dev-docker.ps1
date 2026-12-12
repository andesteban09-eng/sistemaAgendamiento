$ErrorActionPreference = "Stop"

$projectRoot = Split-Path -Parent $PSScriptRoot

Push-Location $projectRoot

try {
    Write-Host "Validando configuracion Docker..." -ForegroundColor Cyan

    docker compose `
        -f compose.yaml `
        -f compose.dev.yaml `
        --profile background `
        config --quiet

    if ($LASTEXITCODE -ne 0) {
        throw "La configuracion Docker no es valida."
    }

    Write-Host "Construyendo e iniciando SIGAC..." -ForegroundColor Cyan

    docker compose `
        --profile background `
        up -d --build

    if ($LASTEXITCODE -ne 0) {
        throw "No fue posible iniciar SIGAC."
    }

    Write-Host "Iniciando sincronizacion automatica..." -ForegroundColor Green

    docker compose `
        -f compose.yaml `
        -f compose.dev.yaml `
        --profile background `
        watch --no-up

    if ($LASTEXITCODE -ne 0) {
        throw "Docker Compose Watch termino con un error."
    }
}
finally {
    Pop-Location
}
