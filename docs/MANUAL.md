# Manual de uso

Este manual explica cómo trabajar con Evaluador de Rúbricas, desde la creación de un trabajo hasta
la descarga del informe. Al final hay un apartado para la administración.

## Idea general

1. El docente crea un **trabajo** (una actividad en grupo de una clase) y diseña su **rúbrica**.
2. Imprime la **hoja de respuestas** y la reparte: cada alumno valora a todos los grupos (al suyo y a
   los demás) y el profesorado rellena su propia hoja marcando la casilla **P**.
3. Escanea las hojas y las **sube** a la aplicación, que lee las marcas al momento.
4. Revisa las pocas hojas que la aplicación marca como dudosas.
5. Genera y descarga el **informe** en PDF.

Cada trabajo pasa por tres estados, que se ven en el panel:

| Estado | Significa |
|--------|-----------|
| **Diseño rúbrica** | La rúbrica es un borrador. Todavía no se pueden subir escaneos. |
| **Cargando imágenes** | La rúbrica es definitiva y se pueden subir y revisar hojas. |
| **Informe finalizado** | El informe está generado, al día con los escaneos y se ha descargado al menos una vez. |

## Panel «Mis trabajos»

Muestra una tarjeta por trabajo con su estado, el tamaño de la rúbrica (aspectos × niveles), el número
de grupos, de alumnos identificados y de plantillas escaneadas, y si hay hojas por revisar. Desde aquí:

- **+ Nuevo trabajo**.
- **Plantilla genérica en blanco (PDF)**: la hoja con los 12 grupos, 10 aspectos y 5 niveles.
- **Abrir** un trabajo.

## 1. Crear un trabajo

Indique el **título**, una **descripción** opcional (aparece en la portada del informe) y el **número
de grupos** (de 1 a 12; por defecto 6). Todos los alumnos de un trabajo son del mismo curso, aunque
pueden ser de varias líneas (3º A, 3º B…). Los datos se pueden cambiar después con **Editar datos**.

## 2. Diseñar la rúbrica

Al crear el trabajo se abre el editor.

**Datos generales**: título de la rúbrica y nivel educativo (Primaria, ESO o Bachillerato/FP).

**Importar una rúbrica modelo**: despliegue el apartado, elija un modelo y pulse **Importar**. Se
sustituye la rúbrica actual; después puede modificarla libremente.

**Niveles de desempeño** (de 2 a 5 columnas):

- *Propuesta de niveles*: escalas ya preparadas (dicotómicas, básicas, la estándar Novel-Aprendiz-
  Avanzado-Experto, etc.). Al elegir una se cambia el número de niveles y sus títulos.
- *Valores*: esquemas de puntuación (1-2-3-4, desde 0, base 10, 1-4-7-10…).
- Cada nivel tiene título y valor editables. **El primer nivel corresponde a la letra A** de la hoja,
  el segundo a la B, etc. Los valores deben ser distintos y el mayor debe ser positivo.
- Los botones ✕ de la cabecera quitan un nivel y **+ Añadir nivel** añade otro al final.

**Aspectos** (de 3 a 10 filas): cada uno tiene título, **peso** de 1 a 10 y una descripción para cada
nivel. Para cambiar el orden arrastre la fila por el asa **⠿** (o sitúese en el asa y use las flechas
↑ ↓ del teclado). **+ Añadir aspecto** y el botón ✕ de cada fila añaden o quitan aspectos.

**Guardar borrador** (o Ctrl+S) guarda sin comprobar nada. **Confirmar rúbrica** comprueba que no
falte nada imprescindible, avisa si hay descripciones vacías y, si acepta, la marca como
**definitiva**. A partir de ese momento:

- se pueden descargar la **plantilla adaptada** y la **rúbrica en PDF** (apaisada, para repartirla);
- se pueden subir escaneos;
- puede pulsar **Proponer como modelo** para que la administración la publique para todo el centro.

Si necesita cambiar una rúbrica definitiva, abra **Ver rúbrica** y pulse **Volver a borrador**. Solo
es posible mientras no haya hojas escaneadas, porque cambiar aspectos o niveles alteraría la
interpretación de las hojas ya leídas; si las hay, elimínelas antes.

## 3. Imprimir y rellenar las hojas

Hay dos hojas posibles y **las dos se leen igual**:

- **Plantilla adaptada**: lleva el título del trabajo, solo los grupos, aspectos y niveles de la
  rúbrica (el resto aparece como «Sin uso») y una leyenda con los niveles y aspectos al pie.
- **Plantilla genérica**: hoja completa, útil para tener copias impresas de antemano.

Imprima siempre **al 100 %** (sin «Ajustar a la página»). Cada alumno:

1. Marca su **curso**, su **línea** (A-I), su **número de lista** (1-34) y su **grupo de trabajo**.
2. En cada bloque «Grupo N» marca, para cada aspecto (fila 1, 2, 3…), **un solo nivel** (A, B, C…).
   En el bloque de su propio grupo se está autoevaluando; en los demás, coevaluando.
3. Rellena el círculo entero con bolígrafo o lápiz oscuro. Si se equivoca, puede borrar: los borrones
   flojos no cuentan, y si queda duda la fila se enviará a revisión.

El profesorado usa la misma hoja, marca la casilla **Profesor (P)** y valora todos los grupos. No
necesita rellenar curso, línea, número ni grupo. Si varios docentes evalúan, cada uno rellena su hoja
y se hace la media.

## 4. Subir los escaneos

En la ficha del trabajo, apartado **Escaneos**, arrastre los ficheros o use **Elegir ficheros** o
**Elegir una carpeta**. Se aceptan JPG, PNG y PDF (de una o varias páginas). Las marcas se leen en
el momento: cada página aparece en el registro con el alumno identificado y el número de filas
dudosas. Al terminar pulse **Actualizar la lista**.

La tabla de documentos muestra, por cada fichero, las hojas leídas y su estado:
*revisada*, *N por revisar*, *ignorada* o *repetida* (si un alumno tiene dos hojas se usa la última y
se avisa). Para eliminar documentos márquelos y pulse **Eliminar seleccionados**: se borran el fichero
original, sus imágenes y sus lecturas.

**Alumnado sin hoja**: si un alumno no entregó su hoja pero formó parte de un grupo, añádalo (curso,
línea, número y grupo) para que reciba la nota de su grupo.

**Reinterpretar lecturas** vuelve a clasificar todas las hojas con los umbrales actuales de la
configuración, sin volver a leer las imágenes y conservando las correcciones manuales.

## 5. Revisar las hojas dudosas

Al abrir una hoja se ve la imagen enderezada y anotada:

- **verde**: marca aceptada;
- **magenta**: fila pendiente (marca dudosa, dos marcas o marca fuera de los niveles de la rúbrica);
- **azul**: identificación leída;
- velo blanco: bloques que el trabajo no usa.

A la derecha puede corregir la identificación (o marcar que es de profesorado) y la valoración de
cada fila: elija el nivel o «—» si debe quedar en blanco. Las filas pendientes aparecen resaltadas.
**Guardar e ir a la siguiente por revisar** recorre las pendientes una tras otra. También puede marcar
una hoja como **ignorada** para que no cuente (por ejemplo, una hoja de prueba).

Las filas que queden pendientes al generar el informe se tratan como no respondidas.

## 6. Generar el informe

Pulse **Generar informe** y elija:

1. **¿Quién evaluará?** Heteroevaluación, coevaluación y/o autoevaluación (una, dos o las tres).
2. **Peso** de cada parte: heteroevaluación de 1 a 10; autoevaluación y coevaluación de 0 a 10. Una
   parte con peso 0 aparece en el informe pero no cuenta para la nota.
3. **Calificación**: nota máxima (1-100, por defecto 10), decimales (0, 1 o 2) y, opcionalmente, un
   **umbral de riesgo** por debajo del cual el alumno aparece marcado.

Antes de generar se muestra un resumen de los datos (alumnos, hojas de profesorado, descartadas,
pendientes) y los avisos.

### Cómo se calcula la nota

- Cada marca vale el valor del nivel elegido (A = valor del primer nivel, etc.).
- **Nota de una parte** = Σ (peso del aspecto × valor medio recibido) ÷ Σ (peso × valor máximo) ×
  nota máxima. Los aspectos sin ninguna valoración no cuentan.
- **Heteroevaluación**: hojas con la casilla P (media si hay varias).
- **Autoevaluación**: media de las hojas de los miembros del grupo sobre su propio grupo. La
  autoevaluación personal de cada alumno se muestra solo como comparación.
- **Coevaluación**: media de todas las hojas recibidas de alumnos de otros grupos. Si alguien no
  entrega su hoja, no perjudica a nadie.
- **Nota final** = (peso docente × nota docente + peso coevaluación × nota coevaluación + peso
  autoevaluación × nota autoevaluación) ÷ suma de los pesos de las partes que tienen datos.
- Todos los miembros de un grupo reciben la misma nota final.

### Contenido del informe

- **Portada**: datos del trabajo, quién evalúa y con qué peso, resultados de la clase (media,
  desviación, mínima, máxima, aprobados, en riesgo), explicación del cálculo y avisos.
- **Rúbrica** completa (página apaisada).
- **Resumen por grupos** con tabla y gráfica de barras por parte.
- **Una página por grupo**: nota final con el detalle del cálculo, diana (radar) que compara
  profesorado, autoevaluación y coevaluación, puntuación por criterio (valor medio y nivel más
  cercano), estadísticas de las evaluaciones recibidas, **calibración** (cuánto se aleja la
  autoevaluación y la coevaluación de la valoración docente, y el acuerdo entre compañeros) y
  comparación entre docentes si hay varios.
- **Tabla global** de todo el alumnado (en rojo, quien está por debajo del umbral).
- **Una página por alumno**: notas, comparación de su autoevaluación con el profesorado y con su grupo,
  ficha por criterio y la rúbrica con marcadores de colores en cada fila: ● profesorado,
  ■ el propio alumno, ▲ su grupo (autoevaluación) y ◆ otros grupos (coevaluación).

El PDF se guarda en el trabajo. Se puede **descargar** o **ver en el navegador** y **regenerar** con
otros pesos tantas veces como se quiera. Si después se suben o borran hojas, la ficha avisa de que el
informe está desactualizado.

### Liberar espacio

Una vez descargado el informe aparece **Eliminar escaneos y liberar espacio**: borra los ficheros
originales y las imágenes de revisión, pero conserva las lecturas, de modo que el informe se puede
regenerar (ya no se pueden revisar las imágenes).

## Mi cuenta

En **Mi cuenta** (su nombre, arriba a la derecha) puede cambiar la contraseña.

## Administración

El menú de administración tiene:

- **Usuarios**: alta, edición (nombre, perfil y nueva contraseña) y baja. La tabla muestra para cada
  usuario el perfil, el número de trabajos, las imágenes cargadas, el espacio ocupado, el número de
  accesos y el último acceso. Al borrar un usuario se borran también sus trabajos. No se puede
  eliminar el último administrador.
- **Modelos**: propuestas pendientes del profesorado (con un aviso numérico en el menú) y modelos
  importables. Al revisar una propuesta se puede corregir su título y nivel educativo y **aprobarla**
  (pasa a estar disponible para todo el centro) o eliminarla. Los modelos predefinidos están en la
  carpeta `modelos/` del servidor.
- **Configuración**: nombre del centro, motor de imagen y rutas de ImageMagick, GraphicsMagick y
  `pdftoppm`, umbrales del lector, tamaño máximo por fichero y cuota por docente.
- **Diagnóstico**: comprobación de PHP, extensiones, límites, programas externos, lectura de PDF,
  carpeta de datos, espacio en disco y modelos.

## Consejos

- Haga una prueba con 3 o 4 hojas antes de usarlo con toda la clase.
- Escanee en escala de grises o color a 150-200 ppp. El alimentador automático funciona bien; las
  hojas pueden entrar torcidas o del revés.
- Pida al alumnado que no escriba ni dibuje dentro de los bloques de valoración.
- Una rúbrica de 4 niveles evita la tendencia a elegir el valor central.
