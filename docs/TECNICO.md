# Guía técnica

Documento para quien quiera mantener, adaptar o auditar Evaluador de Rúbricas. La referencia detallada
de clases y métodos está en los comentarios Doxygen del código (`doxygen Doxyfile` genera `docs/api/`).

## Principios

- **PHP 8.3 sin frameworks ni Composer**, con `declare(strict_types=1)` en todos los ficheros y un
  autocargador propio (`src/autoload.php`, espacio de nombres `EvaluadorRubricas\`).
- **HTML5, CSS y JavaScript sin dependencias**. Ningún manejador en línea: la política CSP impide
  ejecutar JavaScript incrustado; los datos para el JS viajan en bloques `<script type="application/json">`.
- **Sin base de datos**: carpetas y ficheros JSON escritos de forma atómica.
- Dependencias mínimas: GD (imprescindible), FPDF 1.9 (incluida), ImageMagick/GraphicsMagick y
  Poppler opcionales mediante `exec` con argumentos escapados.
- Linux y Windows: rutas con `DIRECTORY_SEPARATOR`, detección de programas en `Program Files`, nunca
  `convert.exe` en Windows.

## Arquitectura

```
public/index.php ──► Nucleo\Aplicacion (controlador frontal, lista blanca de rutas ?r=...)
                        │
                        ├─ Controlador\*      (Acceso, Instalacion, Admin, Trabajos, Rubricas,
                        │                      Escaneos, Informes, Documentos)  ──► plantillas/*.php
                        ├─ Modelo\*           (Usuarios, Trabajos, Rubrica, Escaneos, Modelos)
                        ├─ Servicio\*         (Procesador de escaneos, Anotador, Diagnostico)
                        ├─ Omr\*              (lector de marcas)
                        ├─ Evaluacion\Calculadora
                        └─ Pdf\*              (plantillas de respuesta, rúbrica, informe)
```

| Carpeta | Contenido |
|---------|-----------|
| `src/Nucleo` | `Aplicacion` (rutas), `Vista` (plantillas con escape `e()`), `Sesion` (sesión, CSRF, avisos), `AlmacenJson`, `Config`, `LimiteAccesos`, `funciones.php` |
| `src/Modelo` | Persistencia y reglas de negocio |
| `src/Controlador` | Un controlador por área; `Base` reúne la autenticación, CSRF, respuestas JSON y descargas |
| `src/Omr` | `DisenoHoja` (geometría), `CargadorImagen`, `Imagen`, `Homografia`, `MedidorBurbujas`, `Clasificador`, `LectorHoja`, `ResultadoLectura`, `Rectificador`, `HerramientasExternas` |
| `src/Evaluacion` | `Calculadora` de notas, estadísticas y calibración |
| `src/Pdf` | `PdfBase` (FPDF ampliada), `GeneradorPlantilla`, `GeneradorRubrica`, `DibujoRubrica`, `DocumentoInforme`, `GeneradorInforme` |
| `src/Servicio` | `Procesador` (subida y lectura), `Anotador` (imagen de revisión), `Diagnostico` |

### Seguridad

- Contraseñas con `password_hash` (algoritmo por defecto de PHP); mínimo 8 caracteres con letras y números.
- Sesión con cookie `HttpOnly`, `SameSite=Lax` y `Secure` bajo HTTPS; identificador regenerado al entrar.
- Token CSRF en todos los POST (campo `_csrf` o cabecera `X-CSRF-Token` en las peticiones `fetch`).
- Limitación de intentos de acceso por IP (`LimiteAccesos`).
- Cabeceras `Content-Security-Policy`, `X-Content-Type-Options`, `Referrer-Policy` y `X-Frame-Options`.
- Identificadores validados con `^[a-z0-9-]{4,40}$` antes de construir rutas; cada docente solo accede
  a su carpeta. Las imágenes y PDF se sirven a través de PHP tras comprobar la propiedad.
- Carpetas internas protegidas con `.htaccess` (Apache) y `web.config` (IIS); lo recomendable es
  publicar solo `public/` y llevar los datos fuera de la web (`config.local.php`).

## Datos

```
storage/
├─ config.json            Configuración (centro, motor de imagen, umbrales, cuotas)
├─ usuarios.json          Cuentas (hash de contraseña, rol, accesos, último acceso)
├─ accesos.json           Intentos fallidos por IP
├─ tmp/                   Temporales de lectura
├─ modelos/
│  ├─ propuestas/<id>.json  Rúbricas propuestas por el profesorado
│  └─ aprobados/<id>.json   Rúbricas aprobadas (importables)
└─ datos/<usuario>/<trabajo>/
   ├─ trabajo.json        Trabajo, rúbrica, configuración e informe
   ├─ informe.pdf
   ├─ escaneos/<doc>.json + <doc>.<ext>   Documento subido (y _paginas/ mientras se divide un PDF)
   └─ hojas/<hoja>.json + <hoja>.jpg       Lectura de cada página e imagen enderezada
```

### trabajo.json

```json
{
  "id": "ca7c06c77b", "titulo": "...", "descripcion": "...", "grupos": 6,
  "creado": "2026-12-08T10:00:00+01:00", "modificado": "...",
  "rubrica": {
    "titulo": "...", "nivel_educativo": "ESO",
    "niveles":  [{"titulo": "Novel", "valor": 1}, ...],
    "aspectos": [{"titulo": "...", "peso": 2, "descriptores": ["...", "..."]}, ...]
  },
  "rubrica_estado": "borrador | definitiva", "rubrica_confirmada": "...", "propuesta_modelo": null,
  "alumnos_sin_hoja": [{"curso": 3, "linea": "A", "lista": 20, "grupo": 2}],
  "config_informe": {"modos": ["hetero","co","auto"], "pesos": {"hetero": 6, "auto": 1, "co": 3},
                     "nota_max": 10, "decimales": 1, "umbral": 5},
  "informe": {"generado": "...", "firma": "sha1", "config": {...}, "descargado": "...", "tamano": 134211,
              "alumnos": 24, "media": 7.4, "avisos": [], "escaneos_borrados": false}
}
```

El **estado** del trabajo no se guarda: se calcula. *Diseño* si la rúbrica no es definitiva;
*Finalizado* si hay informe descargado y su `firma` coincide con la firma actual de las hojas
(identificador, revisión e «ignorada» de cada hoja, alumnado sin hoja y número de grupos);
*Cargando* en cualquier otro caso. Así, subir o borrar hojas tras el informe lo marca como desactualizado.

### Hoja leída (hojas/<id>.json)

```json
{
  "id": "20261208-025846-70b7d6", "documento": "...", "archivo": "escaneos.pdf · pág. 1", "pagina": 1,
  "lectura": {
    "rotacion": 0, "homografia": [...], "pxmm": 6.0, "rellenos": {"1": [0.03, 0.04, 0.91, 0.05, 0.02], ...},
    "rellenosId": {...}, "rellenoProfesor": 0.02,
    "marcas": {"1": [2], "7": []}, "confianza": {"12": "baja"}, "avisos": {...},
    "curso": 3, "linea": "B", "lista": 4, "grupo": 4, "profesor": false, "idDudoso": [], "base": 0.04
  },
  "correcciones": {"12": 3, "15": -1}, "id_manual": {"lista": 9},
  "revisado": "...", "ignorada": false, "motor": "imagemagick"
}
```

Se guardan los **rellenos medidos** de las 120 filas, no solo las marcas: así se puede reclasificar
con otros umbrales sin volver a leer la imagen (botón *Reinterpretar lecturas*). `correcciones` guarda
la decisión manual de cada fila (`-1` = en blanco) y `id_manual` la identificación corregida; ambas
mandan sobre la lectura automática.

## La hoja de respuestas

A4 vertical, coordenadas en milímetros (`Omr\DisenoHoja`), medidas sobre la plantilla original:

| Elemento | Posición |
|----------|----------|
| Marcas de referencia (cuadrados de 7 mm) | centros (15, 15), (195, 15), (195, 282), (15, 282) |
| Marca de orientación (4 mm) | (15, 26) |
| Burbujas | radio 2,3 mm; filas cada 6,0 mm; opciones cada 6,2 mm |
| Bloques de grupo | columnas con la opción A en x = 34,5 / 76,5 / 117,5 / 159,5; filas de bloques con el aspecto 1 en y = 74 / 140 / 206 |
| Curso (1-6) | y = 32,7; x = 70,8 + 7·i |
| Línea (A-I) | y = 32,7; x = 127,2 + 7·i |
| Nº de lista | 1-17 en y = 40,82 y 18-34 en y = 47,83; x = 70,8 + 7·i |
| Grupo de trabajo (1-12) | y = 57,83; x = 70,8 + 7·i |
| Casilla Profesor | (182,8, 57,85) |

El grupo *g* ocupa la columna `(g-1) % 4` y la fila de bloques `intdiv(g-1, 4)`; la fila global es
`(g-1)·10 + aspecto` (1 a 120). `GeneradorPlantilla` dibuja con FPDF la versión **genérica** y la
**adaptada** usando exactamente estas coordenadas, por lo que ambas se leen igual.

## Lector de marcas (OMR)

Heredado de Corrector de Test v3 y adaptado a la nueva geometría:

1. **Carga** (`CargadorImagen`): ImageMagick, GraphicsMagick o GD; se normaliza a gris con el lado
   largo ≈ 1754 px. Los PDF se dividen en páginas JPG con `pdftoppm` (o ImageMagick + Ghostscript).
2. **Umbral de Otsu** para separar papel y tinta.
3. **Marcas de referencia**: búsqueda de cuadrados oscuros en las esquinas con una imagen integral.
4. **Orientación**: se prueban los 4 giros y se elige el que encaja con la marca de orientación
   (hojas del revés o apaisadas).
5. **Homografía** (DLT con los 4 puntos): corrige giro, escala y perspectiva.
6. **Ajuste fino por fila**: cada fila de burbujas busca su desplazamiento óptimo (estiramiento del
   alimentador) y los ajustes se suavizan con la mediana de 5 filas dentro de cada bloque de 10.
7. **Relleno** de cada burbuja normalizado entre el papel local y la tinta de las referencias.
8. **Clasificación relativa** (`Clasificador`): la base es la mediana de los rellenos de la propia
   hoja; una burbuja es marca si supera `umbral_marca` (0,45) sobre esa base y dudosa por encima de
   `umbral_duda` (0,20). Si la hoja tiene marcas flojas (lápiz suave), los umbrales se adaptan al
   nivel de marca de esa hoja. Dos marcas, o una marca con otra parecida, se envían a revisión.

Se miden siempre las 120 filas y toda la identificación; la interpretación según el trabajo
(`Modelo\Escaneos::interpretar`) se hace después: solo cuenta las filas de los grupos y aspectos del
trabajo, y una marca en un nivel que la rúbrica no tiene queda pendiente.

### Precisión medida

Con `herramientas/` (escaneos sintéticos con bolígrafo, lápiz y lápiz flojo, borrones, dobles marcas,
marcas parciales, giro, perspectiva, ruido, desenfoque, sombras, compresión JPEG y hojas del revés):

| Banco | Hojas | Filas | Correctas | A revisar | Errores silenciosos | Identificación |
|-------|-------|-------|-----------|-----------|---------------------|----------------|
| Plantilla adaptada, 6 grupos × 6 aspectos, nivel normal | 25 | 900 | 95,9 % | 4,1 % | **0 %** | 100 % |
| Plantilla genérica, 12 × 10 × 5, nivel difícil | 38 | 4 560 | 96,5 % | 3,5 % | **0 %** | 100 % |

Todas las marcas normales, en blanco y parciales se leen bien; lo que va a revisión son dobles marcas
(siempre) y parte de los borrones. Tiempo medio: 0,35 s por hoja con ImageMagick.

## Cálculo de notas (`Evaluacion\Calculadora`)

Notación: para un grupo *G* y una parte *P* (hetero, auto o co), sea *m(a)* la media de los valores
recibidos en el aspecto *a* (solo hojas con valoración válida en ese aspecto), *w(a)* su peso y
*vmax* el mayor valor de nivel de la rúbrica.

- Nota parcial: `N(P) = Σ w(a)·m(a) / Σ w(a)·vmax × nota_max`, sumando solo los aspectos con datos.
- Hetero: hojas con casilla P. Auto: hojas de los miembros de *G* sobre *G*. Co: hojas de alumnos de
  otros grupos sobre *G*.
- Final: `F = Σ peso(P)·N(P) / Σ peso(P)`, para las partes seleccionadas, con datos y peso > 0.
- Todos los miembros del grupo reciben *F*. El alumnado sin hoja añadido a mano también.
- La autoevaluación **personal** (la hoja de un alumno sobre su grupo) se calcula igual, solo para
  comparar.
- Hojas descartadas: ignoradas, sin identificación válida o de un grupo inexistente. Si un alumno
  tiene varias hojas se usa la última leída y se avisa.
- Estadísticas por grupo y parte: número de hojas, media por criterio, desviación típica, mínimo y
  máximo; calibración = diferencia auto − hetero, co − hetero y auto − co, global y por criterio (%).
- Globales: media, desviación, mínima, máxima, aprobados (nota ≥ mitad de la nota máxima) y en riesgo
  (por debajo del umbral).

Ejemplo (en `tests/ejecutar.php`): rúbrica de 3 aspectos con pesos 1-2-1 y valores 1-4. El docente
pone D-D-D al grupo 1 → 4·(1+2+1)/(4·4) = 10. Un miembro del grupo pone C-C-C → auto 7,5. Un alumno de
otro grupo pone D-(blanco)-D → co (4+4)/(4+4) = 10. Con pesos 6-1-3: F = (6·10 + 1·7,5 + 3·10)/10 = 9,75.

## Flujo de subida

1. `escaneos/subir` (POST multipart, un fichero): comprueba tamaño y cuota, guarda el original y, si
   es PDF, lo divide en páginas. Devuelve `{documento, paginas}`.
2. `escaneos/procesar` (POST `d`, `p`): lee una página, guarda la hoja y su imagen enderezada y
   devuelve un mensaje. El navegador repite este paso página a página (`public/assets/js/app.js`),
   lo que evita los límites de tiempo de PHP y permite mostrar el progreso.

## Editor de rúbricas

`public/assets/js/editor-rubrica.js` construye la tabla a partir de `#datos-editor` (rúbrica, escalas
y valores de `recursos/niveles.json`, consejos, modelos importables y límites) y envía
`POST rubricas/guardar` con `{"rubrica": {...}, "accion": "borrador" | "confirmar"}`. El servidor
normaliza siempre la rúbrica (`Modelo\Rubrica::normalizar`) y, al confirmar, la valida
(`Rubrica::errores`). Respuesta: `{ok, errores[], estado, aviso, ir}`.

## Ampliar la aplicación

- **Nuevas rúbricas modelo**: ficheros JSON en `modelos/` con `{"rubrica": {...}}`.
- **Nuevas escalas o valores**: `recursos/niveles.json`.
- **Otra hoja**: cambie `Omr\DisenoHoja` y `Pdf\GeneradorPlantilla`; el resto del lector usa solo la
  geometría. Mida la precisión con `herramientas/`.
- **Nueva ruta**: añádala a la lista blanca de `Nucleo\Aplicacion` y cree el método en su controlador.

## Pruebas

- `php tests/ejecutar.php`: 26 pruebas unitarias y de integración (solo PHP + GD).
- `herramientas/generar_banco.php` y `herramientas/evaluar.php`: banco sintético y medición de
  precisión (necesitan ImageMagick). Ver `herramientas/LEEME.md`.
