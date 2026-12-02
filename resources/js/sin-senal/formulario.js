/*
 * Formulario de la Visita de Calidad — Suspensiones para el modo sin señal.
 *
 * Replica FormularioVerificacionSuspension (PHP): mismas preguntas, mismas condiciones para mostrarlas
 * y mismos campos obligatorios. El servidor vuelve a validar todo al recibir el reporte
 * (ReglasVerificacionSuspension), así que si cambias el formulario web, cambia también este archivo.
 */

const esSonda = (metodo) => metodo === 'sonda_ips' || metodo === 'sonda_cts';

/** Condiciones que deciden qué preguntas se ven, a partir de las respuestas. */
export function condiciones(d, visita) {
    const verificado = d.predio_verificado === true;
    const noVerificado = d.predio_verificado === false;
    const suspendido = verificado && d.suspension_ejecutada === true;
    const noSuspendido = verificado && d.suspension_ejecutada === false;
    const alguienAtendio = verificado && !!d.quien_atiende && d.quien_atiende !== 'nadie';
    const tecnicoEjecuto = visita.tecnico_ejecuto;

    return {
        verificado,
        noVerificado,
        suspendido,
        noSuspendido,
        conSonda: suspendido && esSonda(d.metodo_suspension),
        conAcceso: verificado && d.acceso_medidor === true,
        alguienAtendio,
        hablo: alguienAtendio && d.hablo_con_usuario === true,
        noHablo: alguienAtendio && d.hablo_con_usuario === false,
        conHallazgo: noSuspendido && tecnicoEjecuto !== false,
        tecnicoNoEjecuto: verificado && tecnicoEjecuto === false,
        conFuga: verificado && d.hay_fuga_gas === true,
    };
}

function etiquetaFotoDelLugar(motivo) {
    return {
        no_ubico_direccion: 'Foto de la calle o del punto donde debería estar el predio',
        predio_cerrado: 'Foto de la fachada cerrada',
        usuario_impide: 'Foto de la fachada',
        riesgo_sitio: 'Foto del sitio',
    }[motivo] || 'Foto del lugar visitado';
}

const siempre = () => true;
const nunca = () => false;

/**
 * Secciones del formulario. Cada campo dice cuándo se ve y cuándo es obligatorio.
 * c = condiciones(...) de las respuestas actuales.
 */
export function secciones(visita, catalogos) {
    let numero = 0;
    const titulo = (texto) => `${++numero}. ${texto}`;
    const tieneActividades = (visita.actividades || []).length > 0;

    const lista = [
        {
            id: 'general',
            titulo: titulo('Información General'),
            visible: siempre,
            info: true,
            campos: [
                { campo: 'categoria_campo', tipo: 'select', etiqueta: 'Categoría', opciones: catalogos.categorias, visible: siempre, requerido: siempre },
            ],
        },
    ];

    if (tieneActividades) {
        lista.push({
            id: 'actividades',
            titulo: titulo('Actividades asignadas'),
            visible: siempre,
            campos: [{ campo: 'actividades', tipo: 'actividades', etiqueta: 'Actividades a realizar', visible: siempre, requerido: siempre }],
        });
    }

    lista.push(
        {
            id: 'predio',
            titulo: titulo('Verificación del predio'),
            visible: siempre,
            campos: [
                { campo: 'predio_verificado', tipo: 'sino', etiqueta: '¿Pudiste verificar el predio?', ayuda: 'Responde No si no llegaste, estaba cerrado o no pudiste revisar.', visible: siempre, requerido: siempre },
                { campo: 'motivo_no_verificado', tipo: 'select', etiqueta: '¿Por qué no se pudo verificar?', opciones: catalogos.motivos_no_verificado, visible: (c) => c.noVerificado, requerido: (c) => c.noVerificado },
                { campo: 'detalle_no_verificado', tipo: 'area', etiqueta: 'Explica qué pasó', visible: (c) => c.noVerificado, requerido: (c) => c.noVerificado },
            ],
        },
        {
            id: 'servicio',
            titulo: titulo('Estado del servicio'),
            visible: (c) => c.verificado,
            campos: [
                { campo: 'suspension_ejecutada', tipo: 'sino', etiqueta: '¿El servicio está suspendido al momento de la visita?', colores: { si: 'verde', no: 'rojo' }, visible: (c) => c.verificado, requerido: (c) => c.verificado },
                { campo: 'metodo_suspension', tipo: 'select', etiqueta: 'Método de suspensión que encontraste', opciones: catalogos.metodos, visible: (c) => c.suspendido, requerido: (c) => c.suspendido },
                { campo: 'serie_sonda', tipo: 'numero', etiqueta: 'Serie de la sonda', ayuda: 'Opcional: solo el técnico de suspensión manipula la sonda.', visible: (c) => c.conSonda, requerido: nunca },
                { campo: 'serie_caps', tipo: 'numero', etiqueta: 'Serie del CAPS', ayuda: 'Opcional: el CAPS suele estar enterrado en el medidor.', visible: (c) => c.conSonda, requerido: nunca },
                { campo: 'hallazgo_no_suspendido', tipo: 'select', etiqueta: '¿Qué encontraste?', opciones: catalogos.hallazgos_no_suspendido, visible: (c) => c.conHallazgo, requerido: (c) => c.conHallazgo },
                { campo: 'detalle_hallazgo', tipo: 'area', etiqueta: 'Describe lo que encontraste', visible: (c) => c.conHallazgo, requerido: (c) => c.conHallazgo },
                { campo: 'era_posible_ejecutar', tipo: 'sino', etiqueta: '¿Era posible ejecutar la suspensión?', ayuda: 'Compara con lo que reportó el técnico: ¿la causa que dio es real?', visible: (c) => c.tecnicoNoEjecuto, requerido: (c) => c.tecnicoNoEjecuto },
                { campo: 'detalle_posible_ejecutar', tipo: 'area', etiqueta: 'Explica lo que encontraste', visible: (c) => c.tecnicoNoEjecuto, requerido: (c) => c.tecnicoNoEjecuto },
                { campo: 'hay_fuga_gas', tipo: 'sino', etiqueta: '¿Detectaste fuga de gas?', ayuda: 'Revisa con el detector alrededor del punto de suspensión y del medidor.', colores: { si: 'rojo', no: 'verde' }, visible: (c) => c.verificado, requerido: (c) => c.verificado },
                { campo: 'medicion_fuga', tipo: 'texto', etiqueta: 'Medición de la fuga (ppm o % LEL)', maximo: 100, visible: (c) => c.conFuga, requerido: nunca },
            ],
        },
        {
            id: 'medidor',
            titulo: titulo('Medidor'),
            visible: (c) => c.verificado,
            campos: [
                { campo: 'acceso_medidor', tipo: 'sino', etiqueta: '¿Tuviste acceso al medidor?', visible: (c) => c.verificado, requerido: (c) => c.verificado },
                { campo: 'serie_medidor', tipo: 'numero', etiqueta: 'Serie del medidor encontrado', visible: (c) => c.conAcceso, requerido: (c) => c.conAcceso && visita.exige_serie_medidor },
                { campo: 'lectura_medidor', tipo: 'decimal', etiqueta: 'Lectura del medidor', ayuda: 'Registra la lectura exacta que observas en el medidor', visible: (c) => c.conAcceso, requerido: (c) => c.conAcceso },
                { campo: 'estado_sellos', tipo: 'select', etiqueta: 'Estado de los sellos', opciones: catalogos.estados_sellos, visible: (c) => c.conAcceso, requerido: (c) => c.conAcceso },
                { campo: 'condicion_sellos', tipo: 'area', etiqueta: 'Detalle de los sellos', filas: 2, visible: (c) => c.conAcceso, requerido: nunca },
                { campo: 'anomalias_medidor', tipo: 'multiple', etiqueta: 'Anomalías identificadas', ayuda: 'Selecciona las anomalías del catálogo. Déjalo vacío si no hay', opciones: Object.fromEntries((catalogos.anomalias || []).map((a) => [a.id, a.nombre])), visible: (c) => c.conAcceso, requerido: nunca },
                { campo: 'elementos_rotos', tipo: 'area', etiqueta: 'Elementos o componentes rotos', filas: 2, visible: (c) => c.conAcceso, requerido: nunca },
            ],
        },
        {
            id: 'contacto',
            titulo: titulo('Contacto con el usuario'),
            descripcion: 'Si el usuario es conflictivo, no insistas: la verificación no depende de hablar con él.',
            visible: (c) => c.verificado,
            campos: [
                { campo: 'quien_atiende', tipo: 'select', etiqueta: '¿Quién atendió?', opciones: catalogos.quien_atiende, visible: (c) => c.verificado, requerido: (c) => c.verificado },
                { campo: 'hablo_con_usuario', tipo: 'sino', etiqueta: '¿Fue posible hablar con el usuario?', visible: (c) => c.alguienAtendio, requerido: (c) => c.alguienAtendio },
                { campo: 'confirma_visita_tecnico', tipo: 'select', etiqueta: '¿Confirma que el técnico vino?', opciones: catalogos.si_no_no_sabe, visible: (c) => c.hablo, requerido: nunca },
                { campo: 'dejaron_aviso', tipo: 'select', etiqueta: '¿Le dejaron aviso de suspensión?', opciones: catalogos.si_no_no_sabe, visible: (c) => c.hablo, requerido: nunca },
                { campo: 'motivo_sin_entrevista', tipo: 'select', etiqueta: '¿Por qué no fue posible?', opciones: catalogos.motivos_sin_entrevista, visible: (c) => c.noHablo, requerido: (c) => c.noHablo },
            ],
        },
        {
            id: 'observaciones',
            titulo: titulo('Observaciones del auditor'),
            visible: siempre,
            campos: [
                { campo: 'observaciones', tipo: 'area', etiqueta: 'Observaciones', placeholder: 'Lo que consideres importante de la visita...', filas: 4, visible: siempre, requerido: nunca },
            ],
        },
        {
            id: 'fotos',
            titulo: titulo('Soporte Fotográfico'),
            visible: siempre,
            campos: [
                {
                    campo: 'fotos_fachada',
                    tipo: 'fotos',
                    etiqueta: (c, d) => (c.noVerificado ? etiquetaFotoDelLugar(d.motivo_no_verificado) : 'Fotos de la fachada'),
                    ayuda: (c, d) => (c.noVerificado && d.motivo_no_verificado === 'riesgo_sitio' ? 'Tómala desde un punto seguro.' : ''),
                    visible: siempre,
                    requerido: siempre,
                },
                { campo: 'fotos_lectura', tipo: 'fotos', etiqueta: 'Foto de la lectura del medidor', ayuda: 'Primer plano en el que se lean bien los números.', visible: (c) => c.conAcceso, requerido: (c) => c.conAcceso },
                { campo: 'fotos_dispositivo', tipo: 'fotos', etiqueta: 'Fotos de la sonda y del CAPS', ayuda: 'Opcional. Si las tomas, que se lea la serie de cada uno.', visible: (c) => c.conSonda, requerido: nunca },
                { campo: 'fotos_suspension', tipo: 'fotos', etiqueta: 'Fotos de la suspensión encontrada', visible: (c) => c.suspendido, requerido: (c) => c.suspendido },
                { campo: 'fotos_medidor', tipo: 'fotos', etiqueta: 'Fotos de los sellos y del estado del medidor', visible: (c) => c.conAcceso, requerido: (c) => c.conAcceso },
                { campo: 'fotos_no_ejecucion', tipo: 'fotos', etiqueta: 'Evidencia fotográfica de lo encontrado', visible: (c) => c.noSuspendido, requerido: (c) => c.noSuspendido },
            ],
        },
    );

    return lista;
}

export const MAXIMO_FOTOS = 10;

const vacio = (valor) => valor === undefined || valor === null || valor === '' || (Array.isArray(valor) && valor.length === 0);

/**
 * Revisa lo obligatorio antes de enviar.
 * @returns {Object<string, string>} mensaje por campo; vacío si todo está bien
 */
export function validar(lista, d, visita, cantidadDeFotos) {
    const c = condiciones(d, visita);
    const errores = {};

    for (const seccion of lista) {
        if (!seccion.visible(c)) {
            continue;
        }

        for (const campo of seccion.campos) {
            if (!campo.visible(c)) {
                continue;
            }

            const requerido = campo.requerido(c);

            if (campo.tipo === 'fotos') {
                const cantidad = cantidadDeFotos[campo.campo] || 0;

                if (requerido && cantidad === 0) {
                    errores[campo.campo] = 'Toma al menos una foto.';
                } else if (cantidad > MAXIMO_FOTOS) {
                    errores[campo.campo] = `Máximo ${MAXIMO_FOTOS} fotos.`;
                }

                continue;
            }

            if (campo.tipo === 'actividades') {
                const faltantes = (visita.actividades || []).some((_, indice) => vacio((d.actividades || [])[indice]?.actividades?.trim?.()));

                if (faltantes) {
                    errores[campo.campo] = 'Escribe lo que hiciste o encontraste en cada actividad.';
                }

                continue;
            }

            const valor = typeof d[campo.campo] === 'string' ? d[campo.campo].trim() : d[campo.campo];

            if (requerido && vacio(valor)) {
                errores[campo.campo] = 'Este campo es obligatorio.';
            } else if (!vacio(valor) && campo.tipo === 'numero' && !/^\d+$/.test(valor)) {
                errores[campo.campo] = 'Escribe solo números.';
            } else if (!vacio(valor) && campo.tipo === 'decimal' && !/^-?\d+([.,]\d+)?$/.test(valor)) {
                errores[campo.campo] = 'Escribe un número válido.';
            }
        }
    }

    return errores;
}

/** Solo las respuestas de las preguntas que se ven, como hace el formulario web al guardar. */
export function respuestasVisibles(lista, d, visita) {
    const c = condiciones(d, visita);
    const respuestas = {};

    for (const seccion of lista) {
        if (!seccion.visible(c)) {
            continue;
        }

        for (const campo of seccion.campos) {
            if (campo.tipo === 'fotos' || !campo.visible(c) || vacio(d[campo.campo])) {
                continue;
            }

            let valor = d[campo.campo];

            if (campo.tipo === 'decimal' && typeof valor === 'string') {
                valor = valor.trim().replace(',', '.');
            } else if (typeof valor === 'string') {
                valor = valor.trim();
            }

            respuestas[campo.campo] = valor;
        }
    }

    return respuestas;
}
