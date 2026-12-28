# Diccionarios ARP declarados por módulos

Los módulos pueden aportar fuentes de diccionario ARP sin que el núcleo conozca
módulos concretos. La declaración vive en el manifiesto y el catálogo se compone
en tiempo de ejecución con la API pública de ARP-PHP.

## Declaración en `module.yaml`

La propiedad `arp` es opcional y admite `dictionaries`, `cds`, `read` y `write`.
Este documento describe `dictionaries`, una lista de rutas relativas al
directorio del módulo:

```yaml
id: catalog
name: Product Catalog
version: 0.1.0
entrypoint: bootstrap.php
dependencies: []
arp:
  dictionaries:
    - dictionaries/product.yaml
```

Los manifiestos que no declaran `arp` siguen siendo válidos y no aportan
fuentes ARP. `arp: {}` y `arp.dictionaries: []` tampoco aportan fuentes de
diccionario. Las otras declaraciones se describen en las guías de
[CDS](module-cds.md), [lectura](module-read.md) y [escritura](module-write.md).

### Reglas de rutas

- Deben ser relativas, con separador `/`, y apuntar a un archivo regular.
- Se rechazan rutas absolutas, segmentos `.` o `..`, rutas vacías, barras
  invertidas, caracteres fuera de `[A-Za-z0-9._/-]` y declaraciones duplicadas.
- La extensión determina la codificación ARP: `.yaml`/`.yml` usan `yaml` y
  `.json` usa `json`; otra extensión produce
  `MODULE_DICTIONARY_UNSUPPORTED_ENCODING`.
- En la construcción del catálogo se resuelve la ruta real, se exige que
  permanezca dentro del directorio del módulo y se rechaza cualquier enlace
  simbólico en el camino (`MODULE_DICTIONARY_UNSAFE_PATH`).

El descubrimiento solo parsea el manifiesto: no ejecuta código ni lee el
contenido de los diccionarios. La lectura y validación del contenido ocurren al
construir el catálogo efectivo.

## Catálogo efectivo

`ModuleManager::effectiveCatalog(): EffectiveCatalog` es la operación pública de
consumo. Recorre los módulos instalados y activos en el orden de carga que
calcula `loadOrder()`, crea un `Source` por archivo y llama una sola vez a
`CatalogBuilder::buildCatalog()`.

Identificadores estables:

- `Source::providerId`: `module:<module-id>`.
- `Source::sourceId`: `module:<module-id>/<ruta-relativa>`.

`EffectiveCatalog` expone `catalog` (instancia inmutable de ARP o `null`) e
`issues`. Si falta un archivo, es ilegible, usa una ruta insegura o ARP rechaza
el contenido, `catalog` es `null` y nunca se publica un catálogo parcial. Los
diagnósticos de ARP se conservan sin reescribir, incluidos `providerId`,
`sourceId`, `path` y, cuando aplica, `elementId`. Los diagnósticos propios de
lectura usan los códigos `MODULE_DICTIONARY_NOT_FOUND`,
`MODULE_DICTIONARY_UNREADABLE`, `MODULE_DICTIONARY_UNSAFE_PATH` y
`MODULE_DICTIONARY_UNSUPPORTED_ENCODING`.

Como el estado se consulta en cada llamada, activar o desactivar módulos cambia
el catálogo efectivo sin fuentes residuales. Solo cuentan los módulos
instalados y activos; los descubiertos pero no instalados, los desactivados y
los ausentes no aportan fuentes.

La procedencia de cada elemento queda disponible con
`Catalog::provenance()` y la resolución/validación se hace con
`Catalog::resolve()` y `Catalog::validate()` de ARP.

## Consumo desde CLI

```bash
docker compose exec app php bin/console modules:catalog
```

La salida JSON incluye `valid`, `issues` e `ids` del catálogo efectivo.

## Ejemplo real

`modules/catalog/dictionaries/product.yaml` declara `catalog.product.sku` como
cadena de 10 caracteres con el patrón `^[A-Z0-9-]{10}$`. El módulo `catalog` ya
lo anuncia en su manifiesto, de modo que el catálogo efectivo lo incorpora
cuando el módulo está instalado y activo.

## Límites

- No se cargan diccionarios de módulos no instalados o desactivados.
- No se soportan diccionarios remotos ni rutas compartidas entre módulos fuera
  de sus propios directorios.
- Las reglas de estructura, tipos y duplicados son las de ARP-PHP; esta
  aplicación no duplica su parser ni sus validaciones.

Los metadatos CDS declarados por módulos se resuelven con el mismo catálogo de
diccionarios validado; consulta [module-cds.md](module-cds.md).
