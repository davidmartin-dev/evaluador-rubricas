# Fichas para publicación

Textos listos para copiar en GitHub, catálogos de recursos educativos o tiendas de aplicaciones.

## Nombre

**Evaluador de Rúbricas**

## Lema (una línea)

Hetero, co y autoevaluación de trabajos en grupo con rúbricas en papel, corregidas automáticamente.

## Descripción corta (≤ 350 caracteres)

Aplicación web para evaluar trabajos en grupo con rúbricas. El profesorado y el alumnado marcan sus
valoraciones en una hoja de papel; la aplicación lee los escaneos, combina heteroevaluación,
coevaluación y autoevaluación con los pesos que elija el docente y genera un informe PDF completo.
PHP sin base de datos.

## Descripción larga

Evaluador de Rúbricas ayuda al profesorado a evaluar actividades en grupo de forma justa y
transparente. El docente diseña una rúbrica (3 a 10 aspectos, 2 a 5 niveles, con pesos) o importa un
modelo, imprime una hoja de respuestas adaptada y la reparte. Cada alumno valora a su propio grupo y a
los demás; el profesorado rellena su propia hoja.

Las hojas se escanean (JPG o PDF de varias páginas) y la aplicación reconoce las marcas aunque las
hojas estén torcidas o del revés, distingue borrones y envía a revisión solo lo dudoso. Después calcula
la nota de cada grupo combinando la heteroevaluación, la coevaluación (media de los otros grupos) y la
autoevaluación con los pesos elegidos, y genera un informe con gráficas, dianas de comparación,
calibración entre docente y alumnado y una ficha por alumno con la rúbrica marcada.

Es anónima (el alumnado se identifica por curso, línea y número de lista), funciona en el servidor del
propio centro, no necesita base de datos ni conexión a Internet y se instala en Linux o Windows.

## Características

- Editor de rúbricas con arrastrar y soltar, propuestas de niveles de desempeño y esquemas de valores.
- Rúbricas modelo para Primaria, ESO y Bachillerato/FP; el profesorado puede proponer las suyas.
- Hoja de respuestas genérica o adaptada al trabajo (hasta 12 grupos).
- Lectura óptica de marcas robusta: 0 errores silenciosos en los bancos de prueba.
- Revisión visual de las marcas dudosas.
- Informe PDF con resultados de la clase, por grupo y por alumno.
- Cuentas de administración y profesorado; panel de uso por usuario.
- Liberación del espacio de los escaneos tras descargar el informe.

## Requisitos

PHP 8.3+ con GD y mbstring. Opcional: ImageMagick o GraphicsMagick y Poppler (para PDF).
Servidor Apache, Nginx o IIS en Linux o Windows.

## Palabras clave

rúbrica, evaluación, coevaluación, autoevaluación, heteroevaluación, trabajo en grupo, aprendizaje
cooperativo, OMR, lectura óptica de marcas, LOMLOE, PHP, sin base de datos

## Público

Profesorado de Primaria, ESO, Bachillerato y Formación Profesional; equipos directivos y
coordinadores TIC que administran el servidor del centro.

## Temas sugeridos para GitHub

`rubric` `assessment` `peer-assessment` `self-assessment` `omr` `education` `php` `fpdf` `spanish`

## Créditos y licencia

Autor: David Martín Pascual (davidmartin@colegiopablovi.es).
Licencia: Creative Commons Reconocimiento-CompartirIgual 4.0 (CC BY-SA 4.0).
Incluye FPDF 1.9 (licencia permisiva de su autor, Olivier Plathey).

## Capturas recomendadas

1. Panel «Mis trabajos» con tarjetas en los tres estados.
2. Editor de rúbricas con una rúbrica de 4 niveles.
3. Hoja de respuestas adaptada (PDF).
4. Pantalla de revisión de una hoja con la imagen anotada.
5. Página de grupo del informe (diana y calibración).
6. Página de alumno del informe (rúbrica con los cuatro marcadores).
