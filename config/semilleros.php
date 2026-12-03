<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rol Docente/Tutor
    |--------------------------------------------------------------------------
    |
    | Por ahora la universidad no usa el rol de docente: cada semillero lo
    | lidera su coordinador. Con este interruptor apagado el rol no se ofrece
    | en ninguna parte (crear usuarios, filtros, anuncios, responsable y
    | miembros de semilleros, jurados). Nada se borra: para volver a usarlo
    | basta con poner DOCENTES_ACTIVOS=true en el .env y ejecutar
    | «php artisan optimize».
    |
    */

    'docentes_activos' => (bool) env('DOCENTES_ACTIVOS', false),

];
