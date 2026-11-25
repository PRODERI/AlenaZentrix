<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('backup:run --only-db')->daily()->at('20:00');

// Cada 10 minutos revisa si toca sincronizar (el intervalo real lo define SURVEY123_SYNC_CADA_MINUTOS).
Schedule::command('survey123:sincronizar-programado')->everyTenMinutes()->withoutOverlapping();

// Cada minuto revisa si a alguna empresa le toca el envío diario del Excel (hora, días y destinatarios de Configuración).
Schedule::command('survey123:enviar-excel-diario')->everyMinute()->withoutOverlapping();

// Cada madrugada borra las copias de los Excel enviados que ya pasaron el plazo de conservación (SURVEY123_ENVIOS_EXCEL_DIAS).
Schedule::command('survey123:limpiar-envios-excel')->dailyAt('03:00');

// Cada hora borra los ZIP de PDF de auditoría con más de 2 horas (el enlace de descarga dura 60 minutos).
Schedule::command('auditoria:limpiar-zips')->hourly();
