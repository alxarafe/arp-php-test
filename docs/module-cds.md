# Metadatos CDS declarados por módulos

Los módulos pueden aportar snapshots CDS (físico, lógico y proyecciones) mediante
su manifiesto. El núcleo no conoce módulos concretos: compone las definiciones de
los módulos instalados y activos y usa el resolutor público de ARP-PHP.

## Declaración en `module.yaml`

`arp.cds` es opcional. Admite `physical`, `logical` y `projections`, cada uno como
lista de rutas relativas al directorio del módulo. También admite
`observations` para el [modo observado](module-cds-observed.md), que no se
utiliza al resolver el catálogo declarativo:

```yaml
arp:
  dictionaries:
    - dictionaries/product.yaml
  cds:
    physical:
      - cds/physical.yaml
    logical:
      - cds/logical.yaml
    projections:
      - cds/projection.yaml
```

Los manifiestos anteriores sin `arp` o sin `arp.cds` siguen siendo válidos.
`arp.cds: {}` y las listas vacías tampoco aportan fuentes.

Las rutas siguen las mismas reglas que los diccionarios de ARP-002: relativas,
con `/`, sin segmentos `.` o `..`, sin rutas absolutas ni caracteres no
permitidos, sin duplicados y con extensión `.yaml`/`.yml` o `.json`. La lectura
segura se comparte con `ModuleSourceReader`, que resuelve la ruta real, exige
permanencia dentro del módulo y rechaza enlaces simbólicos.

## Resolución efectiva

`ModuleManager::effectiveCds(): EffectiveCds`:

1. Reúne los módulos instalados y activos en el orden de `loadOrder()`.
2. Construye previamente el catálogo efectivo de diccionarios con el mismo
   conjunto de módulos.
3. Si el catálogo de diccionarios falla, devuelve sus diagnósticos originales y
   no intenta resolver CDS.
4. Lee las fuentes CDS declaradas y llama una sola vez a
   `ReadResolver::resolveSources()` con los mapas `physical`, `logical`,
   `projections` y el catálogo de diccionarios validado.
5. Devuelve el `ReadResult` original de ARP o los diagnósticos de lectura, sin
   publicar resultados parciales.

Handles de fuente estables y únicos:

```text
module:<module-id>:<physical|logical|projections>:<ruta-relativa>
```

El handle aparece en el puntero `at` de los diagnósticos CDS, de modo que cada
incidencia conserva el módulo y el archivo de procedencia. El `providerId` de
las fuentes es `module:<module-id>`.

`EffectiveCds` expone:

- `isValid()`: verdadero solo si el resolutor produjo un resultado válido.
- `result`: el `ReadResult` inmutable de ARP, o `null` si falló una fuente o el
  catálogo de diccionarios previo.
- `issues`: diagnósticos propios de lectura cuando `result` es `null`.
- `projection()`: grafo de metadatos; en fallos previos devuelve un objeto con
  `valid: false` e `issues`.

`ReadResult` conserva los bytes exactos y los diagnósticos de ARP
(`CDS_READ_SCHEMA_INVALID`, `CDS_READ_DUPLICATE_ID`,
`CDS_READ_REFERENCE_NOT_FOUND`, `CDS_READ_SOURCE_INVALID`, etc.). No se
reinterpretan ni se reconstruyen los esquemas ni las reglas CDS.

## Consumo

```php
$effective = $applicationManager->effectiveCds();
if ($effective->isValid()) {
    $metadata = $effective->projection();
}
```

```bash
docker compose exec app php bin/console modules:cds
```

La salida JSON es el grafo de metadatos CDS o los diagnósticos correspondientes.

## Ejemplo real

El módulo `catalog` declara:

- `cds/physical.yaml`: tabla `catalog.products`, columnas `sku` y `name`.
- `cds/logical.yaml`: modelo `catalog.product` sobre la tabla anterior, con el
  campo `sku` enlazado al diccionario `catalog.product.sku`.
- `cds/projection.yaml`: proyección `catalog.product.view` con `LIST` y `GET`.

Cuando el módulo está instalado y activo, `modules:cds` resuelve la referencia
diccionario → modelo lógico → proyección.

El mismo módulo puede declarar `arp.cds.observations` para construir los
metadatos físicos desde MariaDB. Ese modo es independiente, se ejecuta con
`modules:cds:observed` y nunca usa los snapshots estáticos como respaldo;
consulta [module-cds-observed.md](module-cds-observed.md).

## Límites

- Las definiciones físicas de este modo son snapshots declarados por el
  desarrollador; no son evidencia de observación real de la base de datos. La
  observación real se documenta en [module-cds-observed.md](module-cds-observed.md).
- No se ejecuta LIST/GET, CRUD, API HTTP, autenticación ni frontend.
- Solo cuentan módulos instalados y activos; activar o desactivar reconstruye el
  resultado sin fuentes residuales.
- Los límites y la semántica CDS son los de la revisión fijada de ARP-PHP; esta
  aplicación no duplica su parser, esquemas ni validaciones.
