# Catálogo CDS observado en MariaDB

Los módulos pueden declarar qué tablas físicas deben observarse para construir
metadatos CDS a partir de la estructura real de MariaDB. La observación es
opcional y no sustituye al catálogo declarativo de `arp.cds`: son dos modos
explícitos y separados.

## Declaración en `module.yaml`

Dentro de `arp.cds` se admite `observations`, una lista de registros con el
identificador físico CDS y el nombre de tabla:

```yaml
arp:
  cds:
    logical:
      - cds/logical.yaml
    projections:
      - cds/projection.yaml
    observations:
      - physical: catalog.products
        table: catalog_products
```

Reglas estrictas:

- `observations` debe ser una lista de mapas.
- Cada registro admite exclusivamente `physical` y `table`.
- `physical` debe cumplir el identificador de los descriptores físicos ARP
  (`^[A-Za-z][A-Za-z0-9_-]*(\.[A-Za-z][A-Za-z0-9_-]*)+$`, máximo 128
  caracteres).
- `table` debe ser un identificador MariaDB simple
  (`^[A-Za-z_][A-Za-z0-9_]{0,63}$`): sin esquema, puntos, comillas ni
  rutas.
- No se admiten identificadores físicos ni nombres de tabla duplicados dentro
  de un mismo módulo.

Los manifiestos sin `arp` o sin `arp.cds.observations` siguen siendo válidos.
La lista vacía no aporta observaciones. La estructura se valida al descubrir el
manifiesto; el contenido lógico y las proyecciones solo se leen al construir el
catálogo.

## Construcción del catálogo observado

`ModuleManager::observedCds(): EffectiveCds` es la operación pública explícita:

1. Reúne únicamente los módulos instalados y activos en el orden de
   `loadOrder()`.
2. Construye el catálogo efectivo de diccionarios con esos mismos módulos.
3. Lee las definiciones `logical` y `projections` con `ModuleSourceReader` y
   las interpreta con `ReadResolver::parse()`, conservando los números exactos
   de ARP sin conversión a coma flotante.
4. Crea un `MariaDbObservationProvider` por cada observación declarada.
5. Entrega las definiciones lógicas, las proyecciones y los proveedores a
   `PhysicalCatalog`, que observa las tablas y ejecuta el resolutor CDS de ARP.
6. Devuelve el `ReadResult` original o los diagnósticos de ARP. Nunca publica un
   resultado parcial.

Las definiciones físicas estáticas de `arp.cds.physical` se ignoran por
completo en este modo. Si un modelo lógico referencia una tabla no declarada en
`observations`, ARP devuelve `CDS_READ_REFERENCE_NOT_FOUND`; no se reutiliza el
snapshot declarativo como respaldo silencioso.

## Conexiones y base de datos

La conexión y el nombre de esquema proceden exclusivamente de la configuración
de la aplicación (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`).
No se aceptan DSN, credenciales ni nombres de esquema en `module.yaml`.

Cada observador recibe una fábrica que abre una conexión PDO nueva, no
persistente y sin transacciones activas. `MariaDbObservationProvider` verifica
esas condiciones, inicia su propia transacción de solo lectura y la cierra al
terminar. La conexión PDO del gestor de módulos no se reutiliza para observar
tablas.

## Diagnósticos

- Los errores de estructura del manifiesto son `InvalidArgumentException` en el
  descubrimiento, igual que el resto del manifiesto.
- Las fuentes ausentes, ilegibles, inseguras o con codificación no soportada
  conservan los códigos `MODULE_CDS_*`.
- Los errores de esquema o referencias CDS conservan los códigos originales de
  ARP (`CDS_READ_SCHEMA_INVALID`, `CDS_READ_REFERENCE_NOT_FOUND`,
  `CDS_READ_DUPLICATE_ID`, etc.).
- Una tabla inexistente, permisos insuficientes o una observación incompleta se
  convierten en `CDS_READ_OBSERVATION_FAILED` en
  `/providers/<identificador-del-módulo-y-tabla>`.
- Los diagnósticos no incluyen credenciales, cadenas de conexión, SQL ni trazas.

## Uso

```bash
docker compose exec app php bin/console modules:cds:observed
```

La salida es el mismo grafo JSON de metadatos CDS o sus diagnósticos. El comando
`modules:cds` sigue resolviendo exclusivamente los snapshots físicos estáticos
declarados.

El módulo `catalog` declara `catalog.products` sobre la tabla real
`catalog_products`, reutilizando su modelo lógico y su proyección actuales.

## Límites

- No existe descubrimiento indiscriminado de tablas: solo se observan las
  declaraciones explícitas de módulos instalados y activos.
- No hay caché persistente ni snapshots observados en disco. Cada llamada
  construye un catálogo nuevo y vuelve a observar.
- No se detectan cambios DDL automáticamente fuera de una reconstrucción
  explícita del catálogo.
- La observación solo lee metadatos: no modifica datos ni estructuras y no
  ejecuta LIST/GET, CRUD, API HTTP ni frontend.
- Los límites de documentos, columnas, proveedores y profundidad son los de la
  revisión fijada de ARP-PHP; esta aplicación no duplica su parser, esquemas ni
  validaciones.
- El proveedor soporta tablas MariaDB; las vistas y los objetos no observables
  se rechazan con el diagnóstico sanitizado de ARP.
