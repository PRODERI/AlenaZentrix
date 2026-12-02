/*
 * Formularios del modo sin señal.
 *
 * Suspensiones tiene su formulario propio (formulario.js). Los demás tipos de orden llegan del servidor como
 * datos (FormularioSinSenal.php): secciones y campos con su tipo, cuándo se ven y cuándo son obligatorios.
 * Aquí se convierten a la misma forma que usa la página: cada campo con visible(c) y requerido(c).
 */
import * as suspensiones from './formulario.js';

export const MAXIMO_ARCHIVOS = 10;

/** Tipos de campo cuyos valores son archivos guardados en el celular (no van en las respuestas). */
export const esArchivo = (tipo) => tipo === 'fotos' || tipo === 'archivos';

export const maximoDeArchivos = (campo) => (campo.unico ? 1 : campo.maximo || MAXIMO_ARCHIVOS);

const vacio = (valor) => valor === undefined || valor === null || valor === '' || (Array.isArray(valor) && valor.length === 0);
const esUrl = (valor) => /^https?:\/\/\S+$/i.test(String(valor).trim());

/** Una condición del servidor es un mapa campo => valor; se cumple cuando todas las respuestas coinciden. */
function condicion(definicion, predeterminado) {
    if (definicion === undefined || definicion === null) {
        return () => predeterminado;
    }

    if (typeof definicion === 'boolean') {
        return () => definicion;
    }

    return (d) => Object.entries(definicion).every(([campo, esperado]) => d[campo] === esperado);
}

/**
 * Formulario de la visita: { secciones, condiciones(d) }. Devuelve null si el celular no tiene la definición
 * (por ejemplo, si las visitas se descargaron con una versión anterior de la página).
 */
export function armarFormulario(visita, catalogos) {
    if (!visita.formulario || visita.formulario === 'suspensiones') {
        return {
            secciones: suspensiones.secciones(visita, catalogos),
            condiciones: (d) => suspensiones.condiciones(d, visita),
        };
    }

    const definicion = catalogos?.formularios?.[visita.formulario];

    if (!definicion) {
        return null;
    }

    const tieneActividades = (visita.actividades || []).length > 0;

    const secciones = definicion.secciones
        .map((seccion, indice) => ({
            id: `s${indice}`,
            titulo: seccion.titulo,
            visible: condicion(seccion.visible, true),
            campos: seccion.campos
                .filter((campo) => campo.tipo !== 'actividades' || tieneActividades)
                .map((campo) => ({
                    ...campo,
                    predeterminado: campo.tipo === 'sino' ? false : undefined,
                    visible: condicion(campo.visible, true),
                    requerido: campo.tipo === 'actividades' || campo.aceptado ? () => true : condicion(campo.requerido, false),
                })),
        }))
        .filter((seccion) => seccion.campos.length > 0);

    return {
        secciones: [{ id: 'info', titulo: 'Datos de la orden', visible: () => true, info: true, campos: [] }, ...secciones],
        condiciones: (d) => d,
    };
}

/**
 * Revisa lo obligatorio antes de enviar.
 * @returns {Object<string, string>} mensaje por campo; vacío si todo está bien
 */
export function validar(formulario, d, visita, cantidadDeArchivos) {
    const c = formulario.condiciones(d);
    const errores = {};

    for (const seccion of formulario.secciones) {
        if (!seccion.visible(c)) {
            continue;
        }

        for (const campo of seccion.campos) {
            if (!campo.visible(c)) {
                continue;
            }

            const nombre = campo.campo;
            const requerido = campo.requerido(c);

            if (esArchivo(campo.tipo)) {
                const cantidad = cantidadDeArchivos[nombre] || 0;
                const maximo = maximoDeArchivos(campo);

                if (requerido && cantidad === 0) {
                    errores[nombre] = campo.tipo === 'fotos' ? 'Toma al menos una foto.' : 'Agrega al menos un archivo.';
                } else if (cantidad > maximo) {
                    errores[nombre] = `Máximo ${maximo} ${maximo === 1 ? 'archivo' : 'archivos'}.`;
                }

                continue;
            }

            if (campo.tipo === 'actividades') {
                const faltantes = (visita.actividades || []).some((_, indice) => vacio((d.actividades || [])[indice]?.actividades?.trim?.()));

                if (faltantes) {
                    errores[nombre] = 'Escribe lo que hiciste o encontraste en cada actividad.';
                }

                continue;
            }

            if (campo.aceptado) {
                if (d[nombre] !== true) {
                    errores[nombre] = campo.mensaje || 'Debes aceptar para continuar.';
                }

                continue;
            }

            const valor = typeof d[nombre] === 'string' ? d[nombre].trim() : d[nombre];

            if (requerido && vacio(valor)) {
                errores[nombre] = 'Este campo es obligatorio.';
            } else if (vacio(valor)) {
                continue;
            } else if (campo.tipo === 'numero' && !/^\d+$/.test(valor)) {
                errores[nombre] = 'Escribe solo números.';
            } else if (campo.tipo === 'decimal' && !/^-?\d+([.,]\d+)?$/.test(valor)) {
                errores[nombre] = 'Escribe un número válido.';
            } else if (campo.tipo === 'url' && !esUrl(valor)) {
                errores[nombre] = 'Escribe un link válido (que empiece por https://).';
            } else if (campo.tipo === 'urls' && valor.some((url) => !esUrl(url))) {
                errores[nombre] = 'Cada link debe empezar por https:// (uno por línea).';
            } else if (campo.maximo && typeof valor === 'string' && valor.length > campo.maximo) {
                errores[nombre] = `Máximo ${campo.maximo} caracteres.`;
            }
        }
    }

    return errores;
}

/** Nombres de los campos de archivos que se ven: solo esos se suben al enviar. */
export function camposDeArchivosVisibles(formulario, d) {
    const c = formulario.condiciones(d);

    return formulario.secciones
        .filter((seccion) => seccion.visible(c))
        .flatMap((seccion) => seccion.campos)
        .filter((campo) => esArchivo(campo.tipo) && campo.visible(c))
        .map((campo) => campo.campo);
}

/** Solo las respuestas de las preguntas que se ven, como hace el formulario web al guardar. */
export function respuestasVisibles(formulario, d) {
    const c = formulario.condiciones(d);
    const respuestas = {};

    for (const seccion of formulario.secciones) {
        if (!seccion.visible(c)) {
            continue;
        }

        for (const campo of seccion.campos) {
            if (esArchivo(campo.tipo) || !campo.visible(c)) {
                continue;
            }

            let valor = d[campo.campo];

            if (vacio(valor) && campo.predeterminado !== undefined) {
                valor = campo.predeterminado;
            }

            if (vacio(valor)) {
                continue;
            }

            if (campo.tipo === 'decimal' && typeof valor === 'string') {
                valor = valor.trim().replace(',', '.');
            } else if (campo.tipo === 'urls' && Array.isArray(valor)) {
                valor = valor.map((url) => url.trim()).filter(Boolean);
            } else if (typeof valor === 'string') {
                valor = valor.trim();
            }

            respuestas[campo.campo] = valor;
        }
    }

    return respuestas;
}
