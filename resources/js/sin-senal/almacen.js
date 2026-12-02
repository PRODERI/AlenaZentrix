/*
 * Almacén del modo sin señal: guarda en el celular (IndexedDB) las visitas descargadas, los borradores,
 * las fotos y los reportes por enviar. Cada registro lleva el usuario dueño para no mezclar cuentas.
 */
const BASE = 'alena-sin-senal';
const VERSION = 1;

export const VISITAS = 'visitas';
export const BORRADORES = 'borradores';
export const FOTOS = 'fotos';
export const ENVIOS = 'envios';
export const META = 'meta';

let conexion = null;

function promesa(peticion) {
    return new Promise((resolver, rechazar) => {
        peticion.onsuccess = () => resolver(peticion.result);
        peticion.onerror = () => rechazar(peticion.error);
    });
}

export function abrir() {
    if (conexion) {
        return conexion;
    }

    conexion = new Promise((resolver, rechazar) => {
        const peticion = indexedDB.open(BASE, VERSION);

        peticion.onupgradeneeded = () => {
            const db = peticion.result;
            db.createObjectStore(VISITAS, { keyPath: 'id' });
            db.createObjectStore(BORRADORES, { keyPath: 'id' });
            db.createObjectStore(ENVIOS, { keyPath: 'id' });
            db.createObjectStore(META, { keyPath: 'clave' });
            db.createObjectStore(FOTOS, { keyPath: 'id' }).createIndex('orden', 'orden');
        };
        peticion.onsuccess = () => resolver(peticion.result);
        peticion.onerror = () => {
            conexion = null;
            rechazar(peticion.error);
        };
    });

    return conexion;
}

async function almacen(nombre, modo = 'readonly') {
    const db = await abrir();

    return db.transaction(nombre, modo).objectStore(nombre);
}

export async function obtener(nombre, clave) {
    return promesa((await almacen(nombre)).get(clave));
}

export async function todos(nombre) {
    return promesa((await almacen(nombre)).getAll());
}

export async function guardar(nombre, valor) {
    return promesa((await almacen(nombre, 'readwrite')).put(valor));
}

export async function borrar(nombre, clave) {
    return promesa((await almacen(nombre, 'readwrite')).delete(clave));
}

export async function fotosDeLaOrden(orden) {
    const fotos = await promesa((await almacen(FOTOS)).index('orden').getAll(orden));

    return fotos.sort((a, b) => a.creada - b.creada);
}

/** Borra todo lo de una orden: se usa al enviarla con éxito o al descartarla. */
export async function borrarOrden(orden) {
    const fotos = await fotosDeLaOrden(orden);

    await Promise.all([
        borrar(VISITAS, orden),
        borrar(BORRADORES, orden),
        borrar(ENVIOS, orden),
        ...fotos.map((foto) => borrar(FOTOS, foto.id)),
    ]);
}

/** Fotos y archivos de un borrador o de un envío (se agrupan por el campo "orden"). */
export const archivosDe = fotosDeLaOrden;

/** Pasa los archivos de un grupo a otro: del borrador al envío y de vuelta al corregir. */
export async function moverArchivos(de, a) {
    if (de === a) {
        return;
    }

    const archivos = await fotosDeLaOrden(de);

    await Promise.all(archivos.map((archivo) => guardar(FOTOS, { ...archivo, orden: a })));
}

/** Borra un envío y sus archivos. Si la orden admite un solo reporte, borra también la visita. */
export async function borrarEnvio(envio) {
    const archivos = await fotosDeLaOrden(envio.id);

    await Promise.all([borrar(ENVIOS, envio.id), ...archivos.map((archivo) => borrar(FOTOS, archivo.id))]);

    if (!envio.varios_reportes) {
        await borrarOrden(ordenDelEnvio(envio));
    }
}

/** Los envíos guardados por la primera versión usaban el id de la orden como su propio id. */
export const ordenDelEnvio = (envio) => envio.orden ?? envio.id;

export async function leerMeta(clave) {
    return (await obtener(META, clave))?.valor ?? null;
}

export async function guardarMeta(clave, valor) {
    return guardar(META, { clave, valor });
}

/** Pide al navegador que no borre estos datos cuando le falte espacio. */
export function pedirAlmacenamientoPersistente() {
    if (navigator.storage && navigator.storage.persist) {
        navigator.storage.persist().catch(() => {});
    }
}

export function nuevoId() {
    if (crypto.randomUUID) {
        return crypto.randomUUID();
    }

    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
        (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
    );
}
