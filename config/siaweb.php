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
];
