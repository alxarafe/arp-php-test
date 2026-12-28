# Inicio rápido

[English](../../en/getting-started/getting-started.md)

Utiliza una copia nueva de desarrollo de la [aplicación de referencia](../../../../README_es.md).

## Requisitos e instalación

Utiliza Git, Docker con Compose y curl. El contenedor proporciona PHP 8.6,
Composer y las extensiones necesarias; MariaDB 12.3 se ejecuta en otro servicio.
No es necesario instalar PHP en el equipo. El requisito actual de Composer es PHP >=8.6.

Desde una copia nueva:

```bash
git clone https://github.com/alxarafe/arp-php-test.git
cd arp-php-test
cp .env.example .env
docker compose up --build -d
```

Cuando finalicen el arranque y la instalación de Composer, comprueba el servicio:

```bash
curl --fail http://127.0.0.1:8088/health
```

Si el arranque no ha terminado, consulta `docker compose logs app` y reintenta.
El puerto HTTP solo escucha en loopback; cambia `APP_PORT` en `.env` si está ocupado.
No expongas públicamente la demostración ni incorpores `.env` a Git.

## Ejemplo básico

Desde la misma copia, instala y activa el módulo de ejemplo items y lee hasta dos registros:

```bash
docker compose exec app php bin/console modules:install items
docker compose exec app php bin/console modules:enable items
docker compose exec app php bin/console modules:read '{"target":"demo.items","operation":"LIST","inputs":{"limit":2}}'
```

## Inspeccionar los metadatos del módulo

```bash
docker compose exec app php bin/console modules:list
docker compose exec app php bin/console modules:catalog
docker compose exec app php bin/console modules:cds
docker compose exec app php bin/console modules:cds:observed
```

Detén los servicios con `docker compose down`. El volumen de base de datos se conserva.

Siguiente: [integración de módulos (English)](../../en/modules/integration.md) y [operaciones de recursos (English)](../../en/resources/operations.md).
