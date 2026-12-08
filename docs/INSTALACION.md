# Instalación

Evaluador de Rúbricas está pensado para un servidor local del centro: un PC o un pequeño servidor en
la red del colegio. No necesita base de datos ni conexión a Internet.

## Requisitos

| Componente | ¿Necesario? | Notas |
|------------|-------------|-------|
| PHP 8.3 o superior | Sí | Extensiones **gd** (con JPEG y PNG), **mbstring** y **json**. Recomendadas: **zlib** (PDF más pequeños) y **exif**. |
| Servidor web | Sí | Apache 2.4, Nginx o IIS. Para probar basta el servidor integrado de PHP. |
| ImageMagick 6/7 | Recomendado | Carga las imágenes más rápido y, con Ghostscript, también lee PDF. |
| GraphicsMagick | Opcional | Alternativa a ImageMagick. |
| Poppler (`pdftoppm`) | Para subir PDF | O ImageMagick con Ghostscript. Sin ninguno de los dos solo se pueden subir imágenes JPG/PNG. |

Con solo PHP y GD la aplicación funciona entera: ImageMagick y Poppler aceleran la carga y permiten
subir los PDF del escáner.

Ajustes aconsejables en `php.ini`:

```ini
upload_max_filesize = 40M
post_max_size = 45M
memory_limit = 256M
max_execution_time = 120
```

La página **Diagnóstico** (menú de administración y primera pantalla del instalador) comprueba todo
esto en el propio servidor y marca en rojo lo imprescindible y en naranja lo mejorable.

## Instalación paso a paso

### Linux (Debian/Ubuntu con Apache)

```bash
sudo apt install apache2 libapache2-mod-php8.3 php8.3 php8.3-gd php8.3-mbstring imagemagick poppler-utils
sudo mkdir -p /var/www/evaluador-rubricas
sudo cp -r evaluador-rubricas/. /var/www/evaluador-rubricas/
sudo chown -R www-data:www-data /var/www/evaluador-rubricas/storage
```

Publique **solo la carpeta `public`**, por ejemplo en `/etc/apache2/sites-available/evaluador.conf`:

```apache
<VirtualHost *:80>
    ServerName evaluador.colegio.local
    DocumentRoot /var/www/evaluador-rubricas/public
    <Directory /var/www/evaluador-rubricas/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

o, como subcarpeta de un servidor existente:

```apache
Alias /evaluador /var/www/evaluador-rubricas/public
<Directory /var/www/evaluador-rubricas/public>
    AllowOverride All
    Require all granted
</Directory>
```

```bash
sudo a2ensite evaluador && sudo systemctl reload apache2
```

Con **Nginx + PHP-FPM**, apunte `root` a `.../public`, deje `index index.php;` y el bloque habitual
`location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.3-fpm.sock; ... }`.
Ajuste `client_max_body_size 45m;` para permitir PDF grandes.

### Windows (XAMPP)

1. Instale [XAMPP](https://www.apachefriends.org/) con PHP 8.3 o superior.
2. Copie la carpeta `evaluador-rubricas` en `C:\xampp\htdocs\`.
3. Abra `http://localhost/evaluador-rubricas/`. El `index.php` de la raíz redirige a `public/` y el
   `.htaccess` de la raíz bloquea el resto de carpetas. Para más seguridad, cree un `Alias` como en
   el ejemplo de Linux apuntando a `C:/xampp/htdocs/evaluador-rubricas/public` y guarde los datos
   fuera de `htdocs` (ver más abajo).
4. En `C:\xampp\php\php.ini` compruebe que están activas `extension=gd` y `extension=mbstring` y
   ajuste los tamaños de subida. Reinicie Apache desde el panel de XAMPP.
5. Opcional pero recomendado:
   - **ImageMagick** para Windows (versión «Q16 x64 dll»). Durante la instalación marque «Add
     application directory to your system path».
   - **Poppler** para Windows: descomprímalo, por ejemplo, en `C:\Program Files\poppler-24.08.0`.
   - El servidor web no siempre ve el PATH del usuario. La aplicación busca también en
     `C:\Program Files\ImageMagick-*`, `GraphicsMagick-*` y `poppler-*`. Si aun así no los encuentra,
     indique la ruta completa en **Configuración → Tratamiento de imágenes**
     (p. ej. `C:\Program Files\ImageMagick-7.1.1-Q16-HDRI\magick.exe`).
   - En Windows nunca se usa `convert.exe`, que es una utilidad del sistema para convertir discos.

### IIS (Windows Server)

1. Instale PHP 8.3 para IIS (FastCGI) con GD y mbstring.
2. Cree un sitio o una aplicación cuya ruta física sea la carpeta `public`. El `web.config` incluido
   fija `index.php` como documento predeterminado y permite subidas de hasta 45 MB.
3. Dé permiso de **modificación** sobre la carpeta de datos (`storage` o la que configure) al usuario
   del grupo de aplicaciones (`IIS_IUSRS` o `IIS AppPool\<nombre>`).
4. Si publica la carpeta raíz en lugar de `public`, el `web.config` de la raíz oculta las carpetas
   internas (`src`, `storage`, `plantillas`, etc.).

### Prueba rápida sin servidor web

```bash
cd evaluador-rubricas
php -d upload_max_filesize=40M -d post_max_size=45M -S localhost:8000 -t public
```

Abra `http://localhost:8000`. Sirve para probar; no lo use para el servicio diario.

## Primer arranque

Al abrir la aplicación por primera vez aparece el **instalador**:

1. Revise la tabla de diagnóstico.
2. Indique el nombre del centro (aparece en el pie de página y en los informes) y cree la cuenta del
   primer administrador. La contraseña debe tener al menos 8 caracteres, con letras y números.
3. Entre con esa cuenta y, en **Usuarios**, cree una cuenta para cada docente.

## Carpeta de datos fuera de la web (recomendado)

Copie `config.local.php.ejemplo` como `config.local.php` y descomente `almacen`:

```php
return [
    'almacen' => '/var/lib/evaluador-rubricas',   // Windows: 'D:/datos/evaluador-rubricas'
];
```

Cree la carpeta y dé permiso de escritura al usuario del servidor web. Si ya había datos, mueva el
contenido de `storage/` a la nueva carpeta.

## Configuración desde la aplicación

En **Configuración** (administración):

- Nombre del centro.
- Motor de imagen: automático, ImageMagick, GraphicsMagick o solo GD, y rutas manuales de los programas.
- Umbrales de marca y de duda del lector (solo si las hojas reales lo requieren; los valores por
  defecto están ajustados con un banco de pruebas).
- Tamaño máximo por fichero y cuota de espacio por docente (0 = sin límite).

## Copias de seguridad y actualización

- Toda la información está en la carpeta de datos (`storage/` o la configurada): basta con copiarla.
- Para actualizar, sustituya todo excepto la carpeta de datos y `config.local.php`.
- Las rúbricas modelo predefinidas están en `modelos/`. Se pueden añadir más copiando un fichero JSON
  con el mismo formato (`{"rubrica": {...}}`).

## Comprobar que funciona

```bash
php tests/ejecutar.php
```

Ejecuta 26 pruebas automáticas: lector de marcas sobre hojas dibujadas con GD (recta, girada, a baja
resolución, con borrones), cálculo de notas con casos resueltos a mano, interpretación de hojas,
rúbricas, usuarios, almacenamiento y generación de PDF. Solo necesita PHP con GD.

## Problemas frecuentes

| Síntoma | Causa probable |
|---------|----------------|
| «No se encuentran las marcas de referencia…» | La hoja está cortada en el escaneo, no es la plantilla de esta aplicación o se imprimió con «Ajustar a la página». Imprima siempre al 100 %. |
| Los PDF no se aceptan | Falta `pdftoppm` o ImageMagick con Ghostscript. Véalo en Diagnóstico. |
| «El fichero supera el tamaño máximo» | Aumente `upload_max_filesize` y `post_max_size` en `php.ini` (y `client_max_body_size` en Nginx). |
| La subida de un PDF largo se corta | Aumente `max_execution_time`. Cada página se procesa en una petición distinta, pero dividir el PDF en páginas lleva unos segundos. |
| Página en blanco o error 500 | Revise el registro de errores de PHP; temporalmente puede poner `'depurar' => true` en `config.local.php`. |
| No se puede escribir | El usuario del servidor web necesita permiso de escritura en la carpeta de datos. |
