<?php

return [
    /*
     * Secreto que comparten apirest y el sitio (secciones) para firmar el permiso de registrar llaves de
     * acceso. El sitio lo firma con la sesión del profesor; la API lo verifica. Mínimo 32 caracteres.
     * Debe ser el mismo valor en el .env de apirest y en el servidor del sitio (SIAWEB_SECRETO_LLAVES).
     */
    'secreto_llaves' => env('SIAWEB_SECRETO_LLAVES'),

    /*
     * Carpeta pública donde quedan los reportes (PDF, Excel) que generan las APIs. Cada servidor pone la suya
     * en su .env, así el mismo código se sube igual a pruebas y a producción:
     *   pruebas:    SIAWEB_REPORTES_URL=https://reportes.pruebas.siaweb.com.mx/storage/app/public/
     *   producción: SIAWEB_REPORTES_URL=https://reportes.siaweb.com.mx/storage/app/public/
     * Siempre termina en "/". No tiene valor por omisión a propósito: si falta, AppServiceProvider lo avisa
     * en el log en lugar de mandar a producción ligas del servidor de pruebas.
     */
    'reportes_url' => env('SIAWEB_REPORTES_URL') ? rtrim(env('SIAWEB_REPORTES_URL'), '/').'/' : null,

    /*
     * Carpeta del sitio con las imágenes de los logotipos del acta (grupos.logoSep) que no se han subido al
     * catálogo de la API. El acta y el pase de lista las leen de aquí, igual que la pantalla de oferta.
     * Las imágenes son las mismas en pruebas y producción, por eso tiene valor por omisión.
     */
    'logos_url' => env('SIAWEB_LOGOS_URL', 'https://siaweb.com.mx/secciones/img/logos/'),
];
