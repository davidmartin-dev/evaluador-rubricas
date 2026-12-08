<?php
/**
 * @file index.php
 * @brief Redirección a la carpeta pública.
 *
 * Si el servidor publica la carpeta raíz del proyecto (instalación rápida en
 * XAMPP/WAMP/Laragon) se redirige a public/. Lo recomendable es que el
 * DocumentRoot apunte directamente a public/.
 */
header('Location: public/', true, 302);
