/*
 * Página "Visitas sin señal". Funciona sin internet: lee las visitas, los borradores y las fotos del
 * celular, y cuando vuelve la señal envía los reportes solos.
 *
 * Rutas internas: #/ (lista) y #/visita/<id> (formulario).
 */
import * as almacen from './almacen.js';
import { armarFormulario, camposDeArchivosVisibles, esArchivo, maximoDeArchivos, respuestasVisibles, validar } from './formularios.js';
import { descargarVisitas, enviarPendientes, PENDIENTE, RECHAZADO, sesionActual, SinSesion, usuarioDelCelular } from './sincronizacion.js';

const raiz = document.getElementById('sin-senal');
let usuario = usuarioDelCelular();
let aviso = null;
let sinSesion = false;
const urlsDeFotos = new Set();

// ─── Utilidades de interfaz ───────────────────────────────────────────

function el(etiqueta, atributos = {}, ...hijos) {
    const nodo = document.createElement(etiqueta);

    for (const [clave, valor] of Object.entries(atributos)) {
        if (valor === undefined || valor === null || valor === false) {
            continue;
        }

        if (clave.startsWith('on')) {
            nodo.addEventListener(clave.slice(2), valor);
        } else if (clave === 'class') {
            nodo.className = valor;
        } else if (clave === 'dataset') {
            Object.assign(nodo.dataset, valor);
        } else {
            nodo.setAttribute(clave, valor === true ? '' : valor);
        }
    }

    for (const hijo of hijos.flat()) {
        if (hijo !== null && hijo !== undefined && hijo !== false) {
            nodo.append(hijo instanceof Node ? hijo : document.createTextNode(String(hijo)));
        }
    }

    return nodo;
}

const hora = (fecha) => (fecha ? new Date(fecha).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '');
const fechaHora = (fecha) => (fecha ? new Date(fecha).toLocaleString('es-CO', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '');

function liberarFotos() {
    urlsDeFotos.forEach((url) => URL.revokeObjectURL(url));
    urlsDeFotos.clear();
}

function urlDeFoto(blob) {
    const url = URL.createObjectURL(blob);
    urlsDeFotos.add(url);

    return url;
}

function mostrarAviso(texto, tipo = 'ok') {
    aviso = { texto, tipo };
}

function pintarEstadoDeConexion() {
    const pastilla = document.getElementById('estado-conexion');

    if (!pastilla) {
        return;
    }

    const enLinea = navigator.onLine;
    pastilla.textContent = enLinea ? 'Con señal' : 'Sin señal';
    pastilla.className = `rounded-full px-3 py-1 text-xs font-semibold ${enLinea ? 'bg-green-500 text-white' : 'bg-amber-400 text-zinc-900'}`;
}

function encabezado(titulo, volver = null) {
    return el('header', { class: 'sticky top-0 z-10 bg-[#17222e] px-4 py-3 text-white shadow' },
        el('div', { class: 'mx-auto flex max-w-3xl items-center gap-3' },
            volver
                ? el('a', { href: volver, class: 'rounded-lg px-2 py-1 text-sm font-semibold hover:bg-white/10', 'aria-label': 'Volver' }, '← Volver')
                : el('a', { href: '/tecnico/mis-ordenes', class: 'rounded-lg px-2 py-1 text-sm font-semibold hover:bg-white/10', 'data-test': 'volver-a-la-app' }, '← App'),
            el('h1', { class: 'min-w-0 flex-1 truncate text-base font-semibold' }, titulo),
            el('span', { id: 'estado-conexion' }),
        ),
    );
}

function tarjeta(...hijos) {
    return el('section', { class: 'rounded-xl border border-zinc-200 bg-white p-4 shadow-sm' }, ...hijos);
}

function boton(texto, alHacerClic, estilo = 'primario', extra = {}) {
    const estilos = {
        primario: 'bg-amber-500 text-white hover:bg-amber-600',
        secundario: 'border border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-50',
        peligro: 'border border-red-300 bg-white text-red-700 hover:bg-red-50',
    };

    return el('button', { type: 'button', class: `rounded-lg px-4 py-3 text-sm font-semibold transition disabled:opacity-50 ${estilos[estilo]}`, onclick: alHacerClic, ...extra }, texto);
}

// ─── Lista de visitas ───────────────────────────────────────────

async function vistaLista() {
    liberarFotos();

    const [visitas, borradores, envios] = await Promise.all([almacen.todos(almacen.VISITAS), almacen.todos(almacen.BORRADORES), almacen.todos(almacen.ENVIOS)]);
    const mias = (lista) => lista.filter((registro) => registro.usuario === usuario);
    const misEnvios = mias(envios);
    const idsEnviando = new Set(misEnvios.map(almacen.ordenDelEnvio));
    const misBorradores = new Map(mias(borradores).map((borrador) => [borrador.id, borrador]));
    const visitasPorId = new Map(mias(visitas).map((visita) => [visita.id, visita]));
    // Vigilancia admite varios turnos: sigue en la lista aunque tenga uno por enviar.
    const porLlenar = mias(visitas).filter((visita) => visita.varios_reportes || !idsEnviando.has(visita.id));
    const actualizado = usuario ? await almacen.leerMeta(`actualizado:${usuario}`) : null;

    const contenido = el('main', { class: 'mx-auto max-w-3xl space-y-4 p-4' });

    if (!navigator.onLine) {
        contenido.append(el('p', { class: 'rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900' },
            'Estás sin señal. Puedes llenar tus visitas y tomar las fotos: todo se guarda en este celular y se envía solo cuando vuelva la señal.'));
    }

    if (sinSesion) {
        contenido.append(el('p', { class: 'rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900' },
            'Tu sesión venció. ', el('a', { href: '/login', class: 'font-semibold underline' }, 'Inicia sesión'), ' para enviar lo pendiente; no se pierde nada.'));
    }

    if (aviso) {
        contenido.append(el('p', { class: `rounded-lg p-3 text-sm font-medium ${aviso.tipo === 'error' ? 'bg-red-50 text-red-900' : 'bg-green-50 text-green-900'}`, 'data-test': 'aviso' }, aviso.texto));
        aviso = null;
    }

    if (misEnvios.length > 0) {
        contenido.append(tarjeta(
            el('h2', { class: 'mb-3 text-sm font-semibold text-zinc-900' }, `Por enviar (${misEnvios.length})`),
            el('ul', { class: 'space-y-3' }, misEnvios.map((envio) => filaEnvio(envio, visitasPorId.get(almacen.ordenDelEnvio(envio))))),
            navigator.onLine && !sinSesion && misEnvios.some((envio) => envio.estado === PENDIENTE)
                ? el('div', { class: 'mt-3' }, boton('Enviar ahora', () => sincronizar(true), 'primario', { class: 'w-full rounded-lg bg-amber-500 px-4 py-3 text-sm font-semibold text-white' }))
                : null,
        ));
    }

    contenido.append(tarjeta(
        el('h2', { class: 'mb-3 text-sm font-semibold text-zinc-900' }, `Visitas guardadas en este celular (${porLlenar.length})`),
        porLlenar.length === 0
            ? el('p', { class: 'text-sm text-zinc-600' }, 'No hay visitas por llenar. Abre la app con señal para descargar las visitas que te asignen.')
            : el('ul', { class: 'space-y-3' }, porLlenar.map((visita) => filaVisita(visita, misBorradores.get(visita.id)))),
    ));

    contenido.append(el('div', { class: 'flex flex-wrap items-center justify-between gap-3 text-xs text-zinc-500' },
        el('span', {}, actualizado ? `Visitas descargadas: ${fechaHora(actualizado)}` : 'Aún no se han descargado visitas en este celular.'),
        navigator.onLine ? boton('Actualizar visitas', () => sincronizar(true), 'secundario') : null,
    ));

    raiz.replaceChildren(encabezado('Visitas sin señal'), contenido);
    pintarEstadoDeConexion();
}

function filaVisita(visita, borrador) {
    return el('li', {},
        el('a', { href: `#/visita/${visita.id}`, class: 'block rounded-lg border border-zinc-200 p-3 hover:border-amber-400', 'data-test': 'visita' },
            el('div', { class: 'flex flex-wrap items-center gap-2' },
                el('span', { class: 'rounded-md bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-200' }, visita.numero_orden),
                el('span', { class: 'rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700' }, visita.subtipo || visita.tipo || 'Visita'),
                borrador ? el('span', { class: 'rounded-md bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700' }, `Borrador ${hora(borrador.actualizado)}`) : null,
                visita.fecha_limite ? el('span', { class: 'text-xs text-zinc-500' }, `Vence ${visita.fecha_limite}`) : null,
            ),
            el('p', { class: 'mt-1 font-semibold text-zinc-900' }, visita.cliente || `Contrato ${visita.contrato || '—'}`),
            visita.direccion ? el('p', { class: 'text-sm text-zinc-600' }, visita.direccion) : null,
        ),
    );
}

function filaEnvio(envio, visita) {
    const nombre = visita ? `${visita.numero_orden} · ${visita.cliente || visita.contrato || ''}` : envio.numero_orden || 'Visita';
    const rechazado = envio.estado === RECHAZADO;

    return el('li', { class: `rounded-lg border p-3 ${rechazado ? 'border-red-200 bg-red-50' : 'border-zinc-200'}`, 'data-test': 'envio' },
        el('p', { class: 'font-semibold text-zinc-900' }, nombre),
        el('p', { class: `text-sm ${rechazado ? 'text-red-800' : 'text-zinc-600'}` },
            rechazado ? envio.mensaje : envio.ultimoError ? `Se reintentará: ${envio.ultimoError}` : `Guardado ${fechaHora(envio.creado)}. Se enviará cuando haya señal.`),
        rechazado && envio.errores
            ? el('ul', { class: 'mt-1 list-disc ps-5 text-xs text-red-800' }, Object.values(envio.errores).flat().map((error) => el('li', {}, error)))
            : null,
        el('div', { class: 'mt-2 flex flex-wrap gap-2' },
            (!rechazado || envio.corregible) && visita ? boton(rechazado ? 'Corregir' : 'Editar', () => volverABorrador(envio), 'secundario') : null,
            rechazado ? boton('Quitar del celular', () => quitar(envio), 'peligro') : null,
        ),
    );
}

async function volverABorrador(envio) {
    const orden = almacen.ordenDelEnvio(envio);

    if (orden !== envio.id && (await almacen.obtener(almacen.BORRADORES, orden))) {
        window.alert('Esta orden ya tiene otro reporte a medio llenar. Envíalo o descártalo antes de corregir este.');

        return;
    }

    await almacen.guardar(almacen.BORRADORES, { id: orden, usuario: envio.usuario, datos: envio.datos, envio_id: envio.envio_id, latitud: envio.latitud, longitud: envio.longitud, actualizado: Date.now(), errores: envio.errores || {} });
    await almacen.borrar(almacen.ENVIOS, envio.id);
    await almacen.moverArchivos(envio.id, orden);
    location.hash = `#/visita/${orden}`;
}

async function quitar(envio) {
    if (!window.confirm('Se borrarán de este celular las respuestas y las fotos de este reporte. ¿Continuar?')) {
        return;
    }

    await almacen.borrarEnvio(envio);
    mostrarAviso('Se quitó el reporte del celular.');
    vistaLista();
}

// ─── Formulario ───────────────────────────────────────────

async function vistaFormulario(id) {
    liberarFotos();

    const visita = await almacen.obtener(almacen.VISITAS, id);
    const catalogos = usuario ? await almacen.leerMeta(`catalogos:${usuario}`) : null;

    if (!visita || visita.usuario !== usuario || !catalogos) {
        mostrarAviso('Esta visita no está guardada en este celular.', 'error');
        location.hash = '#/';

        return;
    }

    const enviando = (await almacen.todos(almacen.ENVIOS)).some((envio) => almacen.ordenDelEnvio(envio) === id);

    if (enviando && !visita.varios_reportes) {
        location.hash = '#/';

        return;
    }

    const formularioDeLaVisita = armarFormulario(visita, catalogos);

    if (!formularioDeLaVisita) {
        mostrarAviso('Falta descargar el formulario de esta visita. Abre la página con señal y toca "Actualizar visitas".', 'error');
        location.hash = '#/';

        return;
    }

    const borrador = (await almacen.obtener(almacen.BORRADORES, id)) || { id, usuario, datos: {}, actualizado: null };
    const datos = borrador.datos || {};
    const lista = formularioDeLaVisita.secciones;
    let errores = borrador.errores || {};

    // Los Sí/No empiezan en "No", como en el formulario web.
    for (const campo of lista.flatMap((seccion) => seccion.campos)) {
        if (campo.predeterminado !== undefined && datos[campo.campo] === undefined) {
            datos[campo.campo] = campo.predeterminado;
        }
    }
    let temporizador = null;

    const indicador = el('span', { class: 'text-xs text-zinc-500', 'data-test': 'guardado' }, borrador.actualizado ? `Guardado en el celular ${hora(borrador.actualizado)}` : '');

    const guardarBorrador = () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(async () => {
            borrador.datos = datos;
            borrador.actualizado = Date.now();
            borrador.errores = {};
            await almacen.guardar(almacen.BORRADORES, borrador);
            indicador.textContent = `Guardado en el celular ${hora(borrador.actualizado)}`;
        }, 400);
    };

    capturarUbicacion(borrador);

    const contenedores = {};
    const formulario = el('div', { class: 'space-y-4' });

    for (const seccion of lista) {
        const cuerpo = el('div', { class: 'space-y-5' });
        const nodo = tarjeta(
            el('h2', { class: 'text-base font-semibold text-zinc-900' }, seccion.titulo),
            seccion.descripcion ? el('p', { class: 'mt-1 text-sm text-zinc-600' }, seccion.descripcion) : null,
            el('div', { class: 'mt-4' }, cuerpo),
        );

        if (seccion.info) {
            cuerpo.append(infoDeLaVisita(visita));
        }

        for (const campo of seccion.campos) {
            const contenedor = el('div', { 'data-campo': campo.campo });
            contenedores[campo.campo] = { contenedor, campo };
            cuerpo.append(contenedor);
        }

        contenedores[`seccion:${seccion.id}`] = { contenedor: nodo, seccion };
        formulario.append(nodo);
    }

    const cantidadDeFotos = {};
    const condiciones = formularioDeLaVisita.condiciones;

    const pintarCampo = async ({ contenedor, campo }) => {
        const c = condiciones(datos);
        const etiqueta = typeof campo.etiqueta === 'function' ? campo.etiqueta(c, datos) : campo.etiqueta;
        const ayuda = typeof campo.ayuda === 'function' ? campo.ayuda(c, datos) : campo.ayuda;
        const requerido = campo.requerido(c);
        const titulo = el('label', { class: 'mb-1 block text-sm font-medium text-zinc-900' }, etiqueta, requerido ? el('span', { class: 'text-red-600' }, ' *') : null);
        const control = await controlDelCampo(campo, datos, visita, id, cantidadDeFotos, () => {
            if (errores[campo.campo]) {
                delete errores[campo.campo];
                contenedor.querySelector('[data-test="error"]')?.remove();
            }

            guardarBorrador();
            actualizar(campo.campo);
        });

        // replaceChildren escribe "null" como texto: solo se pasan los elementos que existen.
        contenedor.replaceChildren(...[
            titulo,
            control,
            ayuda ? el('p', { class: 'mt-1 text-xs text-zinc-500' }, ayuda) : null,
            errores[campo.campo] ? el('p', { class: 'mt-1 text-sm font-medium text-red-600', 'data-test': 'error' }, [errores[campo.campo]].flat()[0]) : null,
        ].filter(Boolean));
    };

    /** Muestra u oculta secciones y preguntas; repinta las que cambian de etiqueta u obligatoriedad. */
    const actualizar = async (cambiado = null) => {
        const c = condiciones(datos);

        for (const seccion of lista) {
            contenedores[`seccion:${seccion.id}`].contenedor.hidden = !seccion.visible(c);

            for (const campo of seccion.campos) {
                const { contenedor } = contenedores[campo.campo];
                const visible = campo.visible(c);
                const firma = `${visible}|${campo.requerido(c)}|${typeof campo.etiqueta === 'function' ? campo.etiqueta(c, datos) : ''}|${typeof campo.ayuda === 'function' ? campo.ayuda(c, datos) : ''}`;

                contenedor.hidden = !visible;

                // Los botones Sí/No y las fotos se repintan al cambiar; los textos no, para no perder el cursor.
                const repintarPorCambio = cambiado === campo.campo && (esArchivo(campo.tipo) || campo.tipo === 'sino');

                if (visible && (contenedor.dataset.firma !== firma || repintarPorCambio)) {
                    contenedor.dataset.firma = firma;
                    await pintarCampo(contenedores[campo.campo]);
                }
            }
        }
    };

    const enviar = boton('Guardar y enviar', async () => {
        clearTimeout(temporizador);
        errores = validar(formularioDeLaVisita, datos, visita, cantidadDeFotos);

        if (Object.keys(errores).length > 0) {
            for (const nombre of Object.keys(contenedores)) {
                if (contenedores[nombre].campo) {
                    contenedores[nombre].contenedor.dataset.firma = '';
                }
            }
            await actualizar();
            formulario.querySelector('[data-test="error"]')?.closest('[data-campo]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });

            return;
        }

        enviar.disabled = true;
        enviar.textContent = 'Guardando…';

        await capturarUbicacion(borrador, 8000);

        // Las fotos de preguntas que quedaron ocultas no se suben.
        const camposVisibles = new Set(camposDeArchivosVisibles(formularioDeLaVisita, datos));

        for (const archivo of await almacen.archivosDe(id)) {
            if (!camposVisibles.has(archivo.campo)) {
                await almacen.borrar(almacen.FOTOS, archivo.id);
            }
        }

        const envioId = borrador.envio_id || almacen.nuevoId();

        await almacen.guardar(almacen.ENVIOS, {
            id: envioId,
            orden: id,
            usuario,
            numero_orden: visita.numero_orden,
            varios_reportes: !!visita.varios_reportes,
            envio_id: envioId,
            datos: respuestasVisibles(formularioDeLaVisita, datos),
            latitud: borrador.latitud ?? null,
            longitud: borrador.longitud ?? null,
            estado: PENDIENTE,
            creado: Date.now(),
        });
        await almacen.moverArchivos(id, envioId);
        await almacen.borrar(almacen.BORRADORES, id);

        mostrarAviso(navigator.onLine ? 'Reporte guardado. Enviando…' : 'Reporte guardado en el celular. Se enviará solo cuando vuelva la señal.');
        location.hash = '#/';

        if (navigator.onLine) {
            sincronizar();
        }
    }, 'primario', { class: 'w-full rounded-lg bg-amber-500 px-4 py-4 text-base font-semibold text-white disabled:opacity-50', 'data-test': 'enviar' });

    raiz.replaceChildren(
        encabezado(visita.numero_orden, '#/'),
        el('main', { class: 'mx-auto max-w-3xl space-y-4 p-4 pb-24' },
            Object.keys(errores).length > 0 ? el('p', { class: 'rounded-lg bg-red-50 p-3 text-sm text-red-900' }, 'El servidor encontró datos por corregir. Revisa los campos marcados en rojo.') : null,
            formulario,
            el('div', { class: 'space-y-2' }, enviar, el('div', { class: 'text-center' }, indicador)),
        ),
    );
    pintarEstadoDeConexion();

    // Primer pintado: todas las preguntas visibles.
    for (const nombre of Object.keys(contenedores)) {
        if (contenedores[nombre].campo) {
            contenedores[nombre].contenedor.dataset.firma = '';
        }
    }
    await actualizar();
}

function infoDeLaVisita(visita) {
    const dato = (titulo, valor, clase = '') => el('div', {},
        el('dt', { class: 'text-xs font-medium uppercase tracking-wide text-zinc-500' }, titulo),
        el('dd', { class: `mt-0.5 text-sm font-medium text-zinc-900 ${clase}` }, valor || '—'),
    );

    return el('div', { class: 'space-y-3' },
        el('div', { class: 'flex flex-wrap gap-2' },
            el('span', { class: 'rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-200' }, visita.subtipo),
            visita.ot_original ? el('span', { class: 'rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-700' }, 'OT original ', el('span', { class: 'font-mono font-semibold' }, visita.ot_original)) : null,
        ),
        el('dl', { class: 'grid grid-cols-1 gap-3 rounded-lg border border-zinc-200 p-3 sm:grid-cols-3' },
            dato('Contrato', visita.contrato, 'font-mono'),
            dato('Nombre del técnico', visita.tecnico),
            visita.cliente !== null ? dato('Nombre del usuario', visita.cliente) : null,
            visita.direccion !== null ? dato('Dirección', visita.direccion) : null,
            visita.barrio !== null ? dato('Barrio / Municipio', visita.barrio) : null,
            visita.tipo_gestion_legal ? dato('Tipo de Gestión Legal', visita.tipo_gestion_legal) : null,
        ),
        visita.comentario_usuario ? nota('Observaciones / indicaciones del coordinador', visita.comentario_usuario, 'amber') : null,
        visita.comentario_tecnico ? nota('Comentario técnico', visita.comentario_tecnico, 'zinc') : null,
        visita.reporte_del_tecnico ? nota('Lo que reportó el técnico', visita.reporte_del_tecnico, 'red') : null,
    );
}

function nota(titulo, texto, color) {
    const colores = {
        amber: 'border-amber-400 bg-amber-50 text-amber-900',
        zinc: 'border-zinc-300 bg-zinc-50 text-zinc-800',
        red: 'border-red-400 bg-red-50 text-red-900',
    };

    return el('div', { class: `rounded-lg border-l-4 px-3 py-2 ${colores[color]}` },
        el('p', { class: 'text-xs font-semibold uppercase tracking-wide' }, titulo),
        el('p', { class: 'mt-1 whitespace-pre-line text-sm' }, texto),
    );
}

const claseEntrada = 'block w-full rounded-lg border border-zinc-300 bg-white px-3 py-3 text-base text-zinc-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-200';

async function controlDelCampo(campo, datos, visita, orden, cantidadDeFotos, alCambiar) {
    const nombre = campo.campo;

    switch (campo.tipo) {
        case 'select':
            return el('select', { class: claseEntrada, name: nombre, onchange: (evento) => { datos[nombre] = evento.target.value || null; alCambiar(); } },
                el('option', { value: '' }, campo.vacio || 'Seleccionar'),
                paresDeOpciones(campo).map(([valor, texto]) => el('option', { value: valor, selected: datos[nombre] === valor }, texto)),
            );

        case 'tel':
        case 'url':
            return el('input', {
                class: claseEntrada,
                name: nombre,
                type: campo.tipo,
                inputmode: campo.tipo === 'tel' ? 'tel' : 'url',
                maxlength: campo.maximo || (campo.tipo === 'url' ? 500 : 20),
                placeholder: campo.tipo === 'url' ? 'https://' : campo.placeholder,
                value: datos[nombre] ?? '',
                oninput: (evento) => { datos[nombre] = evento.target.value; alCambiar(); },
            });

        case 'fecha':
        case 'hora':
        case 'fecha_hora':
            return el('input', {
                class: claseEntrada,
                name: nombre,
                type: { fecha: 'date', hora: 'time', fecha_hora: 'datetime-local' }[campo.tipo],
                value: datos[nombre] ?? '',
                onchange: (evento) => { datos[nombre] = evento.target.value || null; alCambiar(); },
            });

        case 'urls':
            return (() => {
                const area = el('textarea', {
                    class: claseEntrada,
                    name: nombre,
                    rows: 3,
                    placeholder: 'https://...',
                    oninput: (evento) => { datos[nombre] = evento.target.value.split('\n').map((linea) => linea.trim()).filter(Boolean); alCambiar(); },
                });
                area.value = (datos[nombre] || []).join('\n');

                return area;
            })();

        case 'firma':
            return controlDeFirma(campo, datos, alCambiar);

        case 'sino': {
            const colores = campo.colores || { si: 'verde', no: 'rojo' };
            const activo = (color) => (color === 'verde' ? 'border-green-600 bg-green-600 text-white' : 'border-red-600 bg-red-600 text-white');
            const opcion = (valor, texto, color) => el('button', {
                type: 'button',
                'aria-pressed': datos[nombre] === valor ? 'true' : 'false',
                class: `flex-1 rounded-lg border px-4 py-3 text-base font-semibold ${datos[nombre] === valor ? activo(color) : 'border-zinc-300 bg-white text-zinc-700'}`,
                onclick: () => { datos[nombre] = valor; alCambiar(); },
            }, texto);

            return el('div', { class: 'flex gap-2', role: 'group' }, opcion(true, 'Sí', colores.si), opcion(false, 'No', colores.no));
        }

        case 'numero':
        case 'decimal':
        case 'texto':
            return el('input', {
                class: claseEntrada,
                name: nombre,
                type: 'text',
                inputmode: campo.tipo === 'numero' ? 'numeric' : campo.tipo === 'decimal' ? 'decimal' : 'text',
                maxlength: campo.maximo || (campo.tipo === 'texto' ? 255 : 50),
                placeholder: campo.placeholder,
                value: datos[nombre] ?? '',
                oninput: (evento) => { datos[nombre] = evento.target.value; alCambiar(); },
            });

        case 'area':
            return (() => {
                const area = el('textarea', { class: claseEntrada, name: nombre, rows: campo.filas || 3, placeholder: campo.placeholder, oninput: (evento) => { datos[nombre] = evento.target.value; alCambiar(); } });
                area.value = datos[nombre] ?? '';

                return area;
            })();

        case 'multiple': {
            const seleccion = new Set(datos[nombre] || []);
            const lista = el('div', { class: 'max-h-64 space-y-1 overflow-y-auto rounded-lg border border-zinc-300 p-2' },
                paresDeOpciones(campo).map(([valor, texto]) => el('label', { class: 'flex items-center gap-3 rounded-md px-2 py-2 text-sm hover:bg-zinc-50' },
                    el('input', {
                        type: 'checkbox',
                        class: 'size-5',
                        checked: seleccion.has(valor),
                        onchange: (evento) => {
                            evento.target.checked ? seleccion.add(valor) : seleccion.delete(valor);
                            datos[nombre] = [...seleccion];
                            alCambiar();
                        },
                    }),
                    texto,
                )),
            );

            return lista;
        }

        case 'actividades':
            return el('div', { class: 'space-y-3' }, (visita.actividades || []).map((descripcion, indice) => {
                datos.actividades = datos.actividades || [];
                datos.actividades[indice] = datos.actividades[indice] || { actividades: '' };
                const area = el('textarea', {
                    class: claseEntrada,
                    rows: 2,
                    oninput: (evento) => { datos.actividades[indice] = { actividades: evento.target.value }; alCambiar(); },
                });
                area.value = datos.actividades[indice].actividades || '';

                return el('div', { class: 'rounded-lg border border-zinc-200 p-3' },
                    el('p', { class: 'text-xs font-medium uppercase tracking-wide text-zinc-500' }, 'Actividad asignada'),
                    el('p', { class: 'mb-2 text-sm text-zinc-900' }, descripcion || '—'),
                    el('p', { class: 'mb-1 text-sm font-medium text-zinc-900' }, campo.respuesta || 'Lo que hiciste o encontraste'),
                    area,
                );
            }));

        case 'fotos':
        case 'archivos':
            return controlDeArchivos(campo, orden, cantidadDeFotos, alCambiar);

        default:
            return el('span');
    }
}

/** Opciones de una lista: el servidor las manda como [[valor, texto], ...] (en orden); Suspensiones, como objeto. */
function paresDeOpciones(campo) {
    return Array.isArray(campo.opciones) ? campo.opciones : Object.entries(campo.opciones || {});
}

const DOCUMENTOS = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx';

async function controlDeArchivos(campo, orden, cantidadDeFotos, alCambiar) {
    const archivosGuardados = (await almacen.archivosDe(orden)).filter((archivo) => archivo.campo === campo.campo);
    const maximo = maximoDeArchivos(campo);
    const conDocumentos = campo.acepta === 'documentos';
    const unidad = conDocumentos ? (maximo === 1 ? 'archivo' : 'archivos') : (maximo === 1 ? 'foto' : 'fotos');
    cantidadDeFotos[campo.campo] = archivosGuardados.length;

    const agregar = async (evento) => {
        const elegidos = [...(evento.target.files || [])];
        evento.target.value = '';

        const libres = maximo - archivosGuardados.length;

        for (const archivo of elegidos.slice(0, Math.max(libres, 0))) {
            const blob = archivo.type.startsWith('image/') ? await comprimir(archivo) : archivo;
            const nombreOriginal = archivo.name || 'foto';

            await almacen.guardar(almacen.FOTOS, {
                id: almacen.nuevoId(),
                orden,
                usuario,
                campo: campo.campo,
                blob,
                nombre: blob !== archivo ? `${nombreOriginal.replace(/\.[^.]+$/, '')}.jpg` : nombreOriginal,
                path: null,
                creada: Date.now(),
            });
        }

        if (elegidos.length > libres) {
            window.alert(`Solo se permiten ${maximo} ${unidad} en este campo.`);
        }

        alCambiar();
    };

    const entrada = (texto, conCamara) => el('label', { class: 'flex flex-1 cursor-pointer items-center justify-center rounded-lg border border-dashed border-zinc-400 px-3 py-3 text-center text-sm font-semibold text-zinc-700 hover:border-amber-500' },
        texto,
        el('input', {
            type: 'file',
            accept: conCamara ? 'image/*' : DOCUMENTOS,
            class: 'sr-only',
            multiple: !conCamara && maximo > 1,
            capture: conCamara ? 'environment' : null,
            onchange: agregar,
        }),
    );

    const miniatura = (archivo) => (archivo.blob?.type?.startsWith('image/')
        ? el('img', { src: urlDeFoto(archivo.blob), alt: '', class: 'aspect-square w-full rounded-lg object-cover' })
        : el('div', { class: 'flex aspect-square w-full items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 p-2 text-center text-xs break-all text-zinc-700' }, `📄 ${archivo.nombre}`));

    return el('div', { class: 'space-y-2' },
        archivosGuardados.length > 0
            ? el('div', { class: 'grid grid-cols-3 gap-2 sm:grid-cols-4' }, archivosGuardados.map((archivo) => el('div', { class: 'relative' },
                miniatura(archivo),
                el('button', {
                    type: 'button',
                    class: 'absolute end-1 top-1 rounded-full bg-black/70 px-2 py-0.5 text-sm font-bold text-white',
                    'aria-label': 'Quitar archivo',
                    onclick: async () => { await almacen.borrar(almacen.FOTOS, archivo.id); alCambiar(); },
                }, '×'),
            )))
            : null,
        // Como en el formulario web, las fotos se toman con la cámara (no desde la galería).
        // Donde la web acepta documentos, se pueden adjuntar PDF, Word, Excel o PowerPoint.
        archivosGuardados.length < maximo
            ? el('div', { class: 'flex gap-2' }, entrada('📷 Tomar foto', true), conDocumentos ? entrada('📄 Adjuntar documento', false) : null)
            : null,
        el('p', { class: 'text-xs text-zinc-500' }, archivosGuardados.length === 0
            ? `Máximo ${maximo} ${unidad}.`
            : `Llevas ${archivosGuardados.length}. Máximo ${maximo}.`),
    );
}

/** Firma con el dedo. Se guarda como imagen PNG, igual que el campo de firma del formulario web. */
function controlDeFirma(campo, datos, alCambiar) {
    const nombre = campo.campo;
    const lienzo = el('canvas', { width: 600, height: 220, class: 'block h-44 w-full touch-none rounded-lg border border-zinc-300 bg-white', 'data-test': `firma-${nombre}` });
    const contexto = lienzo.getContext('2d');
    let dibujando = false;

    const punto = (evento) => {
        const caja = lienzo.getBoundingClientRect();

        return [(evento.clientX - caja.left) * (lienzo.width / caja.width), (evento.clientY - caja.top) * (lienzo.height / caja.height)];
    };

    contexto.lineWidth = 2.5;
    contexto.lineCap = 'round';
    contexto.lineJoin = 'round';
    contexto.strokeStyle = '#111827';

    if (datos[nombre]) {
        const imagen = new Image();
        imagen.onload = () => contexto.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
        imagen.src = datos[nombre];
    }

    lienzo.addEventListener('pointerdown', (evento) => {
        dibujando = true;
        lienzo.setPointerCapture(evento.pointerId);
        contexto.beginPath();
        contexto.moveTo(...punto(evento));
    });
    lienzo.addEventListener('pointermove', (evento) => {
        if (!dibujando) {
            return;
        }

        contexto.lineTo(...punto(evento));
        contexto.stroke();
    });
    const terminar = () => {
        if (!dibujando) {
            return;
        }

        dibujando = false;
        datos[nombre] = lienzo.toDataURL('image/png');
        alCambiar();
    };
    lienzo.addEventListener('pointerup', terminar);
    lienzo.addEventListener('pointercancel', terminar);

    return el('div', { class: 'space-y-2' },
        lienzo,
        boton('Borrar firma', () => {
            contexto.clearRect(0, 0, lienzo.width, lienzo.height);
            datos[nombre] = null;
            alCambiar();
        }, 'secundario'),
    );
}

/** Reduce la foto a 1600 px por lado como máximo para que ocupe poco en el celular y suba rápido. */
async function comprimir(archivo, lado = 1600, calidad = 0.82) {
    try {
        const imagen = await createImageBitmap(archivo);
        const escala = Math.min(1, lado / Math.max(imagen.width, imagen.height));
        const lienzo = document.createElement('canvas');
        lienzo.width = Math.round(imagen.width * escala);
        lienzo.height = Math.round(imagen.height * escala);
        lienzo.getContext('2d').drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
        imagen.close?.();

        const blob = await new Promise((resolver) => lienzo.toBlob(resolver, 'image/jpeg', calidad));

        return blob && blob.size < archivo.size ? blob : archivo;
    } catch {
        return archivo;
    }
}

/** El GPS funciona sin internet; se guarda la última ubicación conocida en el borrador. */
function capturarUbicacion(borrador, espera = 15000) {
    if (!navigator.geolocation) {
        return Promise.resolve();
    }

    return new Promise((resolver) => {
        navigator.geolocation.getCurrentPosition(
            (posicion) => {
                borrador.latitud = String(posicion.coords.latitude);
                borrador.longitud = String(posicion.coords.longitude);
                resolver();
            },
            () => resolver(),
            { enableHighAccuracy: true, timeout: espera, maximumAge: 5 * 60 * 1000 },
        );
    });
}

// ─── Sincronización y navegación ───────────────────────────────────────────

async function sincronizar(descargar = false) {
    if (!navigator.onLine) {
        return;
    }

    try {
        const sesion = await sesionActual();
        usuario = String(sesion.usuario);
        sinSesion = false;

        const { enviados } = await enviarPendientes();

        if (enviados > 0) {
            mostrarAviso(enviados === 1 ? 'Se envió 1 visita.' : `Se enviaron ${enviados} visitas.`);
        }

        if (descargar) {
            await descargarVisitas();
        }
    } catch (error) {
        if (error instanceof SinSesion) {
            sinSesion = true;
        } else {
            console.warn('[sin-senal] Error al sincronizar', error);
        }
    }

    if (!location.hash.startsWith('#/visita/')) {
        vistaLista();
    }
}

function navegar() {
    const coincidencia = location.hash.match(/^#\/visita\/(.+)$/);

    if (coincidencia) {
        vistaFormulario(decodeURIComponent(coincidencia[1]));
    } else {
        vistaLista();
    }
}

async function iniciar() {
    if (!('indexedDB' in window)) {
        raiz.textContent = 'Este navegador no permite guardar visitas en el celular.';

        return;
    }

    almacen.pedirAlmacenamientoPersistente();
    window.addEventListener('hashchange', navegar);
    window.addEventListener('online', () => {
        pintarEstadoDeConexion();
        sincronizar(true);
    });
    window.addEventListener('offline', pintarEstadoDeConexion);

    navegar();
    await sincronizar(true);
    setInterval(() => sincronizar(), 60 * 1000);
}

iniciar();
