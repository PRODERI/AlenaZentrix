/*
 * Sincronización del modo sin señal con el servidor: descarga las visitas asignadas, guarda la página
 * para abrirla sin internet y envía los reportes pendientes (primero las fotos, después el reporte).
 *
 * Cada envío se guarda con su propio id (envio_id) y el id de la orden en "orden": así una orden de Vigilancia
 * puede tener varios turnos por enviar. Sus fotos se guardan con "orden" = id del envío.
 */
import * as almacen from './almacen.js';

const BASE = '/tecnico/sin-senal';
export const PAGINA = BASE;
export const CACHE_PAGINA = 'alena-sin-senal-pagina';
const CLAVE_USUARIO = 'alena-sin-senal-usuario';

/** Estados de un reporte por enviar. */
export const PENDIENTE = 'pendiente';
export const RECHAZADO = 'rechazado';

export class SinSesion extends Error {}

/** Usuario que usó la app por última vez en este celular (sirve para filtrar cuando no hay señal). */
export function usuarioDelCelular() {
    return localStorage.getItem(CLAVE_USUARIO);
}

export function recordarUsuario(usuario) {
    if (usuario) {
        localStorage.setItem(CLAVE_USUARIO, String(usuario));
    }
}

/** Pide JSON al servidor. Si la sesión venció, el servidor redirige al inicio de sesión: eso se reporta como SinSesion. */
async function pedir(url, opciones = {}) {
    const respuesta = await fetch(url, {
        credentials: 'same-origin',
        ...opciones,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(opciones.headers || {}) },
    });

    const esJson = (respuesta.headers.get('content-type') || '').includes('application/json');

    if (respuesta.status === 401 || respuesta.status === 419 || respuesta.redirected || (respuesta.ok && !esJson)) {
        throw new SinSesion('Inicia sesión para enviar.');
    }

    const cuerpo = esJson ? await respuesta.json().catch(() => ({})) : {};

    return { estado: respuesta.status, ok: respuesta.ok, cuerpo };
}

export async function sesionActual() {
    const { ok, cuerpo } = await pedir(`${BASE}/sesion`);

    if (!ok) {
        throw new SinSesion('Inicia sesión para enviar.');
    }

    recordarUsuario(cuerpo.usuario);

    return cuerpo;
}

/** Descarga las visitas asignadas y quita del celular las que ya no están asignadas y no tienen trabajo guardado. */
export async function descargarVisitas() {
    const { ok, cuerpo } = await pedir(`${BASE}/visitas`);

    if (!ok) {
        throw new Error('No se pudieron descargar las visitas.');
    }

    const usuario = String(cuerpo.usuario);
    recordarUsuario(usuario);

    const ids = new Set(cuerpo.visitas.map((visita) => visita.id));
    const [locales, borradores, envios] = await Promise.all([almacen.todos(almacen.VISITAS), almacen.todos(almacen.BORRADORES), almacen.todos(almacen.ENVIOS)]);
    const conTrabajo = new Set([...borradores.map((borrador) => borrador.id), ...envios.map(almacen.ordenDelEnvio)]);

    await Promise.all(
        locales
            .filter((visita) => visita.usuario === usuario && !ids.has(visita.id) && !conTrabajo.has(visita.id))
            .map((visita) => almacen.borrarOrden(visita.id)),
    );

    await Promise.all(cuerpo.visitas.map((visita) => almacen.guardar(almacen.VISITAS, { ...visita, usuario })));
    await almacen.guardarMeta(`catalogos:${usuario}`, cuerpo.catalogos);
    await almacen.guardarMeta(`actualizado:${usuario}`, cuerpo.actualizado);

    return cuerpo.visitas.length;
}

/** Guarda la página y sus archivos (CSS/JS) para poder abrirla sin internet. */
export async function guardarPaginaSinSenal() {
    if (!('caches' in window)) {
        return;
    }

    const respuesta = await fetch(PAGINA, { credentials: 'same-origin' });

    if (!respuesta.ok || respuesta.redirected) {
        return;
    }

    const html = await respuesta.clone().text();
    const archivos = [...new Set([...html.matchAll(/(?:src|href)="([^"]*\/build\/assets\/[^"]+)"/g)].map((coincidencia) => new URL(coincidencia[1], location.origin).pathname))];
    const cache = await caches.open(CACHE_PAGINA);

    await cache.addAll(archivos);
    await cache.put(PAGINA, respuesta);
}

/** Cantidad de reportes de este usuario que aún no llegan al servidor. */
export async function pendientesPorEnviar(usuario) {
    return (await almacen.todos(almacen.ENVIOS)).filter((envio) => envio.usuario === usuario).length;
}

let enviando = null;

/**
 * Envía los reportes pendientes del usuario con sesión. Devuelve cuántos se enviaron.
 * Se detiene sin perder nada si se cae la señal o la sesión venció.
 */
export function enviarPendientes(alAvanzar = () => {}) {
    if (!enviando) {
        enviando = enviarTodo(alAvanzar).finally(() => {
            enviando = null;
        });
    }

    return enviando;
}

async function enviarTodo(alAvanzar) {
    if (!navigator.onLine) {
        return { enviados: 0, sinSenal: true };
    }

    const sesion = await sesionActual();
    const envios = (await almacen.todos(almacen.ENVIOS)).filter((envio) => envio.usuario === String(sesion.usuario) && envio.estado === PENDIENTE);
    let enviados = 0;

    for (const envio of envios) {
        alAvanzar({ envio, etapa: 'fotos' });

        const resultado = await enviarUno(envio, sesion.csrf);

        if (resultado === 'enviado') {
            enviados++;
        }

        alAvanzar({ envio, etapa: resultado });
    }

    return { enviados };
}

async function enviarUno(envio, csrf) {
    const orden = almacen.ordenDelEnvio(envio);
    const fotos = await almacen.archivosDe(envio.id);

    for (const foto of fotos) {
        if (foto.path) {
            continue;
        }

        const formulario = new FormData();
        formulario.append('archivo', foto.blob, foto.nombre || `${foto.id}.jpg`);

        const { ok, estado, cuerpo } = await pedir(`${BASE}/visitas/${orden}/fotos`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            body: formulario,
        });

        if (!ok) {
            return rechazar(envio, estado, cuerpo, 'No se pudo subir una foto.');
        }

        await almacen.guardar(almacen.FOTOS, { ...foto, path: cuerpo.path });
        foto.path = cuerpo.path;
    }

    const datos = { ...envio.datos };

    for (const foto of fotos) {
        datos[foto.campo] = [...(datos[foto.campo] || []), foto.path];
    }

    const { ok, estado, cuerpo } = await pedir(`${BASE}/visitas/${orden}/reporte`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json' },
        body: JSON.stringify({ envio_id: envio.envio_id, datos, latitud: envio.latitud, longitud: envio.longitud }),
    });

    if (!ok) {
        return rechazar(envio, estado, cuerpo, 'No se pudo enviar el reporte.');
    }

    await almacen.borrarEnvio(envio);

    return 'enviado';
}

/** Errores del servidor que necesitan que el auditor corrija o descarte; los de red o del servidor se reintentan. */
async function rechazar(envio, estado, cuerpo, mensaje) {
    if (![403, 404, 409, 422].includes(estado)) {
        await almacen.guardar(almacen.ENVIOS, { ...envio, intentos: (envio.intentos || 0) + 1, ultimoError: cuerpo.message || mensaje });

        return 'reintentar';
    }

    await almacen.guardar(almacen.ENVIOS, {
        ...envio,
        estado: RECHAZADO,
        corregible: estado === 422,
        mensaje: estado === 403 || estado === 404 ? 'Esta orden ya no está asignada a ti.' : cuerpo.message || mensaje,
        errores: cuerpo.errors || {},
    });

    return 'rechazado';
}

/** Al cerrar sesión se quitan las visitas descargadas que no tienen trabajo; lo llenado y sin enviar se conserva. */
export async function limpiarAlCerrarSesion(usuario) {
    const [visitas, borradores, envios] = await Promise.all([almacen.todos(almacen.VISITAS), almacen.todos(almacen.BORRADORES), almacen.todos(almacen.ENVIOS)]);
    const conTrabajo = new Set([...borradores.map((borrador) => borrador.id), ...envios.map(almacen.ordenDelEnvio)]);

    await Promise.all(
        visitas
            .filter((visita) => visita.usuario === usuario && !conTrabajo.has(visita.id))
            .map((visita) => almacen.borrarOrden(visita.id)),
    );
}
