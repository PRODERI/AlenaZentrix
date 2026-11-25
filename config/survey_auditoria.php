<?php

/*
|--------------------------------------------------------------------------
| Auditoría de registros de Survey123 (suspensiones)
|--------------------------------------------------------------------------
| Reglas que se aplican a cada registro y sus umbrales. Cada regla se puede apagar
| poniendo su valor en false.
*/

return [

    /**
     * Zona horaria en la que se escriben las fechas del Excel. Coincide con la de la aplicación (Colombia);
     * se deja aparte para que el Excel salga siempre en hora de Colombia aunque la aplicación cambie de zona.
     */
    'zona_horaria_excel' => 'America/Bogota',

    /** Máximo de PDF que se pueden pedir de una vez en un ZIP (descarga masiva de la lista). */
    'pdf_zip_maximo' => (int) env('SURVEY_PDF_ZIP_MAXIMO', 200),

    'reglas' => [
        'tecnico' => true,
        'contrato' => true,
        'orden_trabajo' => true,
        'categoria' => true,
        'serie_medidor' => true,
        'lectura' => true,
        'fecha' => true,
        'actividad' => true,
        'suspension' => true,
        'serie_sonda_caps' => true,
        'justificacion' => true,
        'fotos_minimas' => true,
        'fotos_actividad' => true,
        'fotos_repetidas' => true,
        'ubicacion' => true,
        'punto_repetido' => true,
        'fotos_parecidas' => true,
        'ubicacion_contrato' => true,
    ],

    /**
     * Qué tan grave es cada regla mientras la empresa no lo configure (Configuración → Reglas de la auditoría).
     * Las que no aparecen son «según el caso»: cada hallazgo conserva la gravedad con que se programó (error o alerta).
     *  - bloqueante: cuenta como error y propone «No se aprueba».
     *  - corregible: cuenta como alerta y propone «Se aprueba solicitando correcciones».
     *  - no_aplicar: la regla no se aplica.
     * Por defecto lo que se puede corregir sin repetir la visita (fotos, justificación, series de sonda y caps) es corregible.
     */
    'pesos_sugeridos' => [
        'fotos_actividad' => 'corregible',
        'fotos_repetidas' => 'corregible',
        'justificacion' => 'corregible',
        'serie_sonda_caps' => 'corregible',
    ],

    'parametros' => [
        // Dígitos esperados en la orden de trabajo y en el contrato.
        'ot_digitos' => 9,
        'contrato_digitos_min' => 4,
        'contrato_digitos_max' => 10,

        // Longitud razonable de la serie del medidor.
        'serie_medidor_min' => 5,
        'serie_medidor_max' => 12,

        // Lectura a partir de la cual se considera excesiva.
        'lectura_maxima' => 100000,

        // Horas máximas entre el registro de la visita y su envío.
        'horas_max_entre_registro_y_envio' => 24,

        // Fotos mínimas fijas (nombre de la pregunta en la encuesta => cantidad). La del medidor solo si se ejecutó.
        'fotos_minimas' => [
            'foto_fachada' => 1,
            'foto_medidor' => 1,
        ],

        // Desde esta fecha (UTC) la encuesta pide foto del IVT y tres de la actividad (antes, durante y después).
        // Es la última modificación del formulario; los registros anteriores traen una sola foto de actividad.
        'formulario_nuevo_desde' => '2026-11-17 13:21:00',

        // Desde esta fecha (UTC) la encuesta pide foto de la sonda y del Caps cuando el método de suspensión es con sonda.
        // Los registros anteriores solo se evalúan así si ya traen alguna de esas fotos. null = no exigirlas por fecha.
        'fotos_sonda_caps_desde' => '2026-11-24 14:00:00',

        // Fotos de actividad exigidas a los registros del formulario anterior.
        'foto_actividad_anterior_minimo' => 1,

        // Distancia (m) por debajo de la cual dos contratos distintos se consideran en el mismo punto.
        'distancia_punto_repetido_m' => 30,

        // La visita debe estar cerca del punto que el GIS de Surtigas tiene para el contrato: más lejos que el primer valor (m) es alerta y
        // más lejos que el segundo es error. Cada empresa puede cambiar la gravedad en Configuración → Reglas de la auditoría.
        'distancia_contrato_max_m' => 200,
        'distancia_contrato_error_m' => 1000,

        // Distancia máxima (m) entre el punto del técnico y el del auditor para considerarlos el mismo sitio.
        'distancia_auditor_max_m' => 200,

        // Motivos por los que el auditor no pudo verificar la suspensión en sitio.
        'motivos_no_verificables' => ['no_ubico_direccion', 'predio_cerrado', 'usuario_impide', 'riesgo_sitio', 'redes_terraza'],

        // Límites de Colombia para descartar coordenadas imposibles.
        'limites' => ['lat_min' => -4.3, 'lat_max' => 13.5, 'lon_min' => -79.1, 'lon_max' => -66.8],

        // Fotos muy parecidas: se comparan las huellas visuales (64 bits). Con esta cantidad de bits distintos o menos son casi idénticas;
        // con hasta la segunda cantidad también, pero solo si se tomaron con pocos segundos de diferencia (la hora sale del nombre del archivo).
        'huella' => [
            'distancia_maxima' => 6,
            'distancia_maxima_cercanas' => 12,
            'segundos_cercanas' => 30,
        ],

        // Fotos que se envían a la IA: lado mayor máximo en píxeles. Las fotos de las que hay que leer números (medidor e IVT)
        // van con más resolución y siempre con detalle alto.
        'ia' => [
            'lado_maximo' => 1024,
            'lado_maximo_lectura' => 2048,
            'campos_de_lectura' => ['foto_medidor', 'foto_ivt', 'foto_sonda_suspension', 'foto_caps_suspension'],
        ],
    ],

];
