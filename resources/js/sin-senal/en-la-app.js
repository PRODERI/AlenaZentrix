/*
 * Modo sin señal dentro de la app normal. Solo corre para usuarios que reportan visitas
 * (la etiqueta <meta name="alena-sin-senal"> trae su id). Mientras hay señal:
 *   - descarga sus visitas de Suspensiones y guarda la página "Visitas sin señal" para abrirla sin internet;
 *   - envía los reportes que quedaron pendientes.
 */
import {
    descargarVisitas,
    enviarPendientes,
    guardarPaginaSinSenal,
    limpiarAlCerrarSesion,
    pendientesPorEnviar,
    recordarUsuario,
    SinSesion,
} from './sincronizacion.js';

const ESPERA_ENTRE_DESCARGAS = 2 * 60 * 1000;
const ESPERA_ENTRE_GUARDADOS_DE_PAGINA = 6 * 60 * 60 * 1000;

let ultimaDescarga = 0;

function usuarioConModoSinSenal() {
    return document.querySelector('meta[name="alena-sin-senal"]')?.content || null;
}

async function sincronizar(usuario, forzar = false) {
    if (!navigator.onLine || !('indexedDB' in window)) {
        return;
    }

    try {
        await enviarPendientes();
    } catch (error) {
        if (!(error instanceof SinSesion)) {
            console.warn('[sin-senal] No se pudieron enviar los pendientes', error);
        }
    }

    if (forzar || Date.now() - ultimaDescarga > ESPERA_ENTRE_DESCARGAS) {
        ultimaDescarga = Date.now();

        try {
            await descargarVisitas();
        } catch (error) {
            console.warn('[sin-senal] No se pudieron descargar las visitas', error);
        }
    }

    const ultimoGuardado = Number(localStorage.getItem('alena-sin-senal-pagina-guardada') || 0);
    const version = document.querySelector('script[src*="/build/assets/"]')?.getAttribute('src') || '';

    if (forzar || Date.now() - ultimoGuardado > ESPERA_ENTRE_GUARDADOS_DE_PAGINA || localStorage.getItem('alena-sin-senal-version') !== version) {
        try {
            await guardarPaginaSinSenal();
            localStorage.setItem('alena-sin-senal-pagina-guardada', String(Date.now()));
            localStorage.setItem('alena-sin-senal-version', version);
        } catch (error) {
            console.warn('[sin-senal] No se pudo guardar la página para usarla sin señal', error);
        }
    }

    mostrarPendientes(usuario);
}

async function mostrarPendientes(usuario) {
    const cantidad = await pendientesPorEnviar(usuario).catch(() => 0);

    document.querySelectorAll('[data-test="enlace-sin-senal"]').forEach((enlace) => {
        let insignia = enlace.querySelector('[data-sin-senal-pendientes]');

        if (!insignia) {
            insignia = document.createElement('span');
            insignia.dataset.sinSenalPendientes = '';
            insignia.className = 'ms-1 rounded-full bg-amber-500 px-1.5 text-xs font-semibold text-white';
            enlace.querySelector('[data-content]')?.append(insignia) ?? enlace.append(insignia);
        }

        insignia.textContent = String(cantidad);
        insignia.title = `${cantidad} por enviar`;
        insignia.hidden = cantidad === 0;
    });
}

export function iniciarModoSinSenal() {
    const usuario = usuarioConModoSinSenal();

    if (!usuario) {
        return;
    }

    recordarUsuario(usuario);

    sincronizar(usuario, true);
    window.addEventListener('online', () => sincronizar(usuario, true));
    document.addEventListener('livewire:navigated', () => sincronizar(usuario));

    // Al cerrar sesión: quitar las visitas descargadas sin trabajo antes de salir.
    document.addEventListener('submit', (evento) => {
        const formulario = evento.target;

        if (!(formulario instanceof HTMLFormElement) || !formulario.action.endsWith('/logout') || formulario.dataset.sinSenalLimpio) {
            return;
        }

        evento.preventDefault();
        formulario.dataset.sinSenalLimpio = '1';

        Promise.race([limpiarAlCerrarSesion(usuario), new Promise((resolver) => setTimeout(resolver, 1500))])
            .catch(() => {})
            .finally(() => formulario.submit());
    }, true);
}
