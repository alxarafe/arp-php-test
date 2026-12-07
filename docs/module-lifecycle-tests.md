# Cobertura de pruebas del ciclo de vida de módulos

Alcance: descubrimiento, manifiestos y ciclo de vida (`install`, `enable`,
`disable`, `loadOrder`, `boot`) sobre PHP 8.6 y la base de datos de integración
`arp_php_test_integration`.

## Escenarios cubiertos

### Descubrimiento y manifiestos

- Descubrimiento de módulos válidos y orden estable por identificador.
- Carpetas sin `module.yaml`, ficheros sueltos y directorio de módulos ausente.
- YAML que no representa un objeto y propiedades desconocidas.
- Manifiestos incompletos: id, nombre, versión o entrypoint ausentes o inválidos.
- Identificador distinto del nombre de la carpeta.
- Entrypoint con traversal o inexistente.
- Dependencias representadas como mapa en lugar de lista, con identificador
  inválido, duplicadas o hacia el propio módulo.
- El descubrimiento no ejecuta `bootstrap.php` ni código del módulo.

### Ciclo de vida

- Instalación, activación, desactivación y reactivación.
- Persistencia del estado entre instancias de `ModuleManager`.
- Dependencia no instalada, inexistente y desactivada.
- Dependencia obsoleta instalada en base de datos pero ausente del
  descubrimiento.
- Detección de ciclos en `loadOrder` y reversión de `enable` al detectar un ciclo.
- Bloqueo de `disable` cuando existe un dependiente activo descubierto.
- `bootstrap.php` se ejecuta solo para módulos instalados y activos; no se
  ejecuta al descubrir, instalar o activar, y deja de ejecutarse al desactivar.
- La desactivación conserva las tablas y los datos instalados.

## Escenarios pendientes o limitados

- `disable` solo comprueba dependientes presentes en el descubrimiento. Un
  dependiente activo instalado cuya carpeta ya no existe no bloquea la
  desactivación y deja el arranque posterior en estado inconsistente.
- La comprobación de identificadores duplicados en `ModuleDiscovery` no es
  alcanzable con el sistema de ficheros convencional, porque el manifiesto exige
  que el id coincida con el nombre de la carpeta.
- No se cubren fallos parciales de scripts SQL de instalación, concurrencia
  entre procesos ni retirada del entrypoint después del descubrimiento.

## Ejecución

```bash
docker compose exec -T app composer test
docker compose exec -T -e DB_NAME=arp_php_test_integration app composer test:integration
```
