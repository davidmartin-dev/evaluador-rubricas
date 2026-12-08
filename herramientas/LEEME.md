# Herramientas de desarrollo

Sirven para medir la precisión del lector de marcas sin necesidad de hojas reales. No forman parte de
la aplicación web y no deben publicarse en el servidor. Necesitan GD, ImageMagick y `pdftoppm`
(o ImageMagick con Ghostscript).

## generar_banco.php

Simula una clase completa: rasteriza la plantilla (adaptada o genérica), crea alumnos de 3º A y 3º B
repartidos en grupos y una o varias hojas de profesorado, dibuja las valoraciones (cada grupo tiene
una «calidad real»; el alumnado valora a su grupo con un ligero sesgo al alza y al resto con más
ruido), mezcla marcas normales, en blanco, dobles, borradas y parciales con bolígrafo, lápiz y lápiz
flojo, y aplica defectos de escaneo.

```bash
php herramientas/generar_banco.php --salida=/tmp/banco [--grupos=6] [--aspectos=6] [--niveles=4] \
    [--por-grupo=4] [--profesores=1] [--plantilla=adaptada|generica] \
    [--nivel=limpio|facil|normal|dificil] [--semilla=1] [--pdf]
```

Genera `hoja_NNN.jpg`, `verdad.json` con lo que se marcó en cada hoja y, con `--pdf`, `escaneos.pdf`
con todas las hojas (sirve para probar la subida de PDF en la aplicación con una rúbrica del mismo
tamaño).

## evaluar.php

```bash
php herramientas/evaluar.php --dir=/tmp/banco [--json=resultado.json]
```

Lee todas las hojas del banco y compara con `verdad.json`: filas correctas, a revisar y **errores
silenciosos** (lectura distinta sin aviso, lo único que falsearía una nota), identificación y marcas
fantasma en filas sin uso, desglosado por tipo de marca y útil de escritura.

## Sinteticas.php

Clase auxiliar (de Corrector de Test v3) que dibuja las marcas y aplica las degradaciones del
escaneo: giro, escala, desplazamiento, perspectiva, estiramiento del alimentador, sombra, brillo,
contraste, desenfoque, ruido, resolución, compresión JPEG y hojas del revés.
