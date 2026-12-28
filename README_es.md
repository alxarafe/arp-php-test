# Aplicación de pruebas de integración ARP para PHP

[English](README.md)

[![CI](https://github.com/alxarafe/arp-php-test/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/alxarafe/arp-php-test/actions/workflows/ci.yml)

ARP-PHP-Test es una aplicación modular de referencia y un banco de pruebas de
integración de [ARP-PHP](https://github.com/alxarafe/arp-php). Demuestra cómo una
aplicación consume las API públicas de ARP sin framework de aplicación ni ORM.
No es una implementación independiente de ARP ni un ERP completo.

## Qué demuestra

- Descubrimiento, instalación, activación y desactivación de módulos de confianza.
- Composición de diccionarios y metadatos CDS declarativos u observados.
- Operaciones reales LIST/GET y CREATE/UPDATE sobre MariaDB mediante CLI.
- Restricciones de base de datos y políticas de acceso propias de la aplicación.

La interfaz HTTP solo expone `/health`. No se admite DELETE.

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

Detén los servicios con `docker compose down`. El volumen de base de datos se conserva.

Consulta la [guía de inicio rápido](docs/public/es/getting-started/getting-started.md) para inspeccionar metadatos.

## Desarrollo y documentación

Es una referencia de desarrollo, no un despliegue de producción. ARP-PHP se consume
desde `dev-main` con la revisión exacta fijada en `composer.lock`; la instalación
utiliza ese archivo en lugar de resolver la última revisión del motor.

Ejecuta `./bin/check` con los servicios activos para comprobar análisis estático,
arquitectura, estilo y pruebas unitarias y de integración. Las pruebas de integración
modifican la base de datos de pruebas dedicada y no deben ejecutarse concurrentemente
ni sobre datos de la aplicación.

Consulta las [guías públicas (English)](docs/public/README.md), el
[índice documental (English)](docs/README.md) y las [normas para agentes](AGENTS.md).
Consulta también las [normas de contribución (English)](CONTRIBUTING.md)
y el [historial de cambios (English)](CHANGELOG.md).

## Licencia

[Apache License 2.0 (English)](LICENSE).
