# Evaluador de Rúbricas

Aplicación web para **evaluar trabajos en grupo con rúbricas** combinando la valoración del
profesorado (**heteroevaluación**), la de los compañeros de otros grupos (**coevaluación**) y la del
propio grupo (**autoevaluación**). Cada persona marca su valoración en una hoja de papel; las hojas se
escanean y la aplicación lee las marcas (OMR), calcula las notas y genera un informe PDF completo.

Pensada para el servidor local de un centro educativo: PHP puro, sin base de datos y sin frameworks.
Funciona en Linux y en Windows. Toma como base el motor de lectura de marcas de *Corrector de Test v3*.

## Qué hace

- **Rúbricas** de 3 a 10 aspectos y de 2 a 5 niveles de desempeño, con peso por aspecto (1-10),
  título y valor por nivel y descripción en cada celda. Editor con arrastrar y soltar, propuestas de
  niveles (dicotómicas, básicas, LOMLOE…), esquemas de valores y **rúbricas modelo** importables.
- El profesorado puede **proponer su rúbrica como modelo**; la administración la revisa y la aprueba.
- **Hoja de respuestas** en PDF: genérica (12 grupos × 10 aspectos × 5 niveles) o **adaptada** al
  trabajo (solo sus grupos, aspectos y niveles, con la leyenda de la rúbrica). Las dos tienen las
  burbujas en las mismas posiciones, así que se pueden mezclar.
- Lectura de **JPG, PNG o PDF de una o varias páginas**: endereza hojas torcidas o del revés, distingue
  marcas, borrones y marcas flojas y envía a **revisión** solo lo dudoso, con la imagen anotada.
- **Anónimo**: el alumnado se identifica por curso, línea y número de lista. No se guardan nombres.
- **Informe PDF**: resultados de la clase, resumen por grupos con gráfica, página por grupo (nota,
  diana/radar, criterios, estadísticas y calibración docente-autoevaluación-coevaluación), tabla
  global y una página por alumno con la rúbrica marcada con las cuatro valoraciones.
- **Cuentas** de administración y profesorado; la administración ve trabajos, imágenes, espacio y
  accesos de cada usuario. Diagnóstico de requisitos integrado.
- Tras descargar el informe se pueden **borrar los escaneos** para ahorrar espacio (las lecturas se
  conservan y el informe se puede regenerar).

## Requisitos

PHP 8.3 o superior con GD y mbstring. Recomendado: ImageMagick (o GraphicsMagick) y Poppler
(`pdftoppm`) para leer PDF. Detalles en [docs/INSTALACION.md](docs/INSTALACION.md).

## Empezar en un minuto

```bash
php -S localhost:8000 -t public
```

Abra `http://localhost:8000`, siga el instalador y cree una cuenta de profesor. Para verla funcionar
sin imprimir nada: cree un trabajo de **4 grupos**, importe la rúbrica modelo **«Proyecto de
investigación en grupo» (ESO)**, confírmela y suba `ejemplos/clase_ejemplo.pdf` (17 escaneos
sintéticos: 16 alumnos de 3º A y 3º B y una hoja de profesorado). En `ejemplos/` también están el
informe que resulta, las plantillas y la rúbrica en PDF. Para el uso diario publique solo la carpeta
`public/` en Apache, Nginx o IIS.

## Documentación

| Documento | Para quién |
|-----------|------------|
| [docs/INSTALACION.md](docs/INSTALACION.md) | Instalación en Linux y Windows, requisitos, copias de seguridad |
| [docs/MANUAL.md](docs/MANUAL.md) | Manual de uso para el profesorado y la administración |
| [docs/TECNICO.md](docs/TECNICO.md) | Arquitectura, datos, lector de marcas, fórmulas de cálculo |
| [docs/PUBLICACION.md](docs/PUBLICACION.md) | Fichas resumidas para tiendas, catálogos o GitHub |
| [herramientas/LEEME.md](herramientas/LEEME.md) | Banco de pruebas sintético del lector |
| [CHANGELOG.md](CHANGELOG.md) | Historial de versiones |

La documentación del código (estilo Doxygen) se genera con `doxygen Doxyfile` en `docs/api/`.

## Estructura

```
public/        Única carpeta que debe publicar el servidor web (index.php, CSS, JS, icono)
src/           Código PHP (Nucleo, Modelo, Controlador, Omr, Evaluacion, Pdf, Servicio)
plantillas/    Vistas HTML (PHP)
modelos/       Rúbricas modelo predefinidas (JSON)
recursos/      Propuestas de niveles de desempeño y valores (JSON)
lib/fpdf/      FPDF 1.9 (MIT)
storage/       Datos (usuarios, trabajos, escaneos, informes). Se puede mover fuera de la web.
herramientas/  Generador de escaneos sintéticos y medidor de precisión del lector
tests/         Pruebas automáticas: php tests/ejecutar.php
docs/          Documentación
```

## Créditos y licencia

- Autor: **David Martín Pascual** · <davidmartin@colegiopablovi.es>
- Licencia: **CC BY-SA 4.0** (Reconocimiento - Compartir igual). Ver [LICENSE](LICENSE).
- Incluye [FPDF 1.9](http://www.fpdf.org/) de Olivier Plathey, con licencia permisiva (equivalente a MIT)
  (ver `lib/fpdf/license.txt`), que conserva su licencia original.
