// Editor de planificaciones.
//
// El entrenador define las LÍNEAS de la sesión (huecos). Cada línea puede ser:
//   - ejercicios: una lista del catálogo que va rotando por las sesiones (sesión k → ejercicio k; al acabarse, vuelve a empezar)
//   - texto:      el mismo texto libre en todas las sesiones
//   - blanco:     una línea vacía en todas las sesiones
//
// El estado vive en este script y, al enviar el formulario, viaja al servidor como JSON en el campo oculto "huecos".
// El servidor vuelve a validarlo todo (PlanificacionRequest): lo que se comprueba aquí es solo por comodidad.

// Los datos llegan en un bloque <script type="application/json"> de la página (catálogo, huecos guardados y límites)
const datos = JSON.parse(document.getElementById('datos-editor')?.textContent ?? 'null');
const formulario = document.getElementById('editor');

if (datos && formulario) {
    iniciar();
}

function iniciar() {
    const $ = (selector, raiz = document) => raiz.querySelector(selector);
    const $$ = (selector, raiz = document) => [...raiz.querySelectorAll(selector)];

    // Texto sin tildes ni mayúsculas, para que "rotacion toracica" encuentre "Rotación torácica"
    const normalizar = (texto) => texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    const escapar = (texto) => String(texto).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Los desactivados solo sirven para mostrar el nombre en las líneas que ya los tenían: el buscador usa ACTIVOS
    const CATALOGO = datos.catalogo.map((e) => ({ id: e.id, nombre: e.nombre, activo: e.activo, clave: normalizar(e.nombre) }));
    const ACTIVOS = CATALOGO.filter((e) => e.activo);
    const POR_ID = new Map(CATALOGO.map((e) => [e.id, e]));
    const LIMITE_LINEAS = datos.lineasPorSesion;
    const MAX_SUGERENCIAS = 8;
    const PARTES = { activacion: 'la activación', principal: 'la parte principal' };

    // Fondo de la cabecera de cada sesión en el resultado: color de la marca, negro y blanco (y dos grises si hay 4 o 5)
    const COLORES_SESION = ['text-bg-primary', 'text-bg-dark', 'bg-white text-dark', 'text-bg-secondary', 'text-bg-light'];

    let siguienteId = 1;
    let parteActiva = 'activacion';
    let hayCambios = false;

    // ---------- Estado ----------
    const itemVacio = () => ({ ejercicio_id: null, nombre: '', detalle: '', negrita: false });

    const estado = { activacion: [], principal: [] };
    for (const parte of Object.keys(estado)) {
        estado[parte] = (datos.huecos?.[parte] ?? []).map((hueco) => ({
            id: siguienteId++,
            tipo: hueco.tipo,
            texto: hueco.texto ?? '',
            negrita: Boolean(hueco.negrita),
            items: (hueco.ejercicios ?? []).map((e) => ({
                ejercicio_id: POR_ID.has(Number(e.ejercicio_id)) ? Number(e.ejercicio_id) : null,
                nombre: POR_ID.get(Number(e.ejercicio_id))?.nombre ?? '',
                detalle: e.detalle ?? '',
                negrita: Boolean(e.negrita),
            })),
        }));
    }

    const itemsEscritos = (hueco) => hueco.items.filter((item) => item.nombre.trim() !== '');

    // ---------- Datos generales ----------
    const entero = (id, porDefecto = 1) => Math.max(1, parseInt($(id).value, 10) || porDefecto);
    const numSesiones = () => entero('#num_semanas') * entero('#sesiones_por_semana');

    function pintarResumen() {
        const inicio = entero('#semana_inicio');
        const fin = inicio + entero('#num_semanas') - 1;
        const resumen = $('#resumen');
        const sePasa = fin > datos.ultimaSemana;

        resumen.classList.toggle('alert-info', ! sePasa);
        resumen.classList.toggle('alert-danger', sePasa);
        resumen.innerHTML = sePasa
            ? `Acabaría en la semana <strong>${fin}</strong>, pero el Excel llega hasta la <strong>${datos.ultimaSemana}</strong>.`
            : `Semanas <strong>${inicio}</strong> a <strong>${fin}</strong> · <strong>${numSesiones()}</strong> sesiones · `
                + `la siguiente planificación se marcará en la semana <strong>${fin}</strong>`;
    }

    // ---------- Editor de líneas ----------
    function pintarEditor() {
        const contenedor = $('#huecos');
        const lista = estado[parteActiva];

        contenedor.innerHTML = '';
        lista.forEach((hueco, indice) => contenedor.appendChild(crearHueco(hueco, indice, lista.length)));
        if (lista.length === 0) {
            contenedor.innerHTML = '<p class="text-body-secondary fst-italic">Aún no hay líneas. Añade la primera con los botones de abajo.</p>';
        }

        const lleno = lista.length >= LIMITE_LINEAS;
        $$('#botones-anadir button').forEach((boton) => { boton.disabled = lleno; });
        $('#aviso-limite').hidden = ! lleno;

        for (const parte of Object.keys(estado)) {
            const n = estado[parte].length;
            $(`[data-contador="${parte}"]`).textContent = `${n} ${n === 1 ? 'línea' : 'líneas'}`;
        }
    }

    function crearHueco(hueco, indice, total) {
        const div = document.createElement('div');
        div.className = 'card hueco mb-2';
        div.dataset.tipo = hueco.tipo;
        div.dataset.id = hueco.id;

        const titulo = { ejercicios: 'Ejercicios', texto: 'Texto fijo (igual en todas las sesiones)', blanco: 'Línea en blanco' }[hueco.tipo];
        div.innerHTML = `
            <div class="card-body py-2">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <strong class="me-auto">Línea ${indice + 1} · ${titulo} <span class="text-body-secondary fw-normal small" data-info></span></strong>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-icono" data-mover="-1" title="Subir" aria-label="Subir la línea" ${indice === 0 ? 'disabled' : ''}>↑</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-icono" data-mover="1" title="Bajar" aria-label="Bajar la línea" ${indice === total - 1 ? 'disabled' : ''}>↓</button>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-icono" data-borrar-hueco title="Quitar la línea" aria-label="Quitar la línea">✕</button>
                </div>
                <div data-cuerpo></div>
            </div>`;

        const cuerpo = $('[data-cuerpo]', div);
        if (hueco.tipo === 'ejercicios') {
            asegurarFilaVacia(hueco);
            hueco.items.forEach((item, i) => cuerpo.appendChild(crearFila(hueco, item, i)));
        } else if (hueco.tipo === 'texto') {
            cuerpo.innerHTML = `
                <div class="d-flex gap-2">
                    <input type="text" class="form-control" data-texto maxlength="500" placeholder="Ej.: CIRCUITO: todos los ejercicios seguidos" value="${escapar(hueco.texto)}" aria-label="Texto fijo">
                    <input type="checkbox" class="btn-check" id="negrita-${hueco.id}" data-negrita-texto ${hueco.negrita ? 'checked' : ''} autocomplete="off">
                    <label class="btn btn-outline-dark btn-negrita" for="negrita-${hueco.id}" title="Negrita">N</label>
                </div>`;
        } else {
            cuerpo.innerHTML = '<div class="small text-body-secondary">Deja esta línea vacía en todas las sesiones (parejas, tríos, separar un circuito…).</div>';
        }

        actualizarInfo(div, hueco);
        return div;
    }

    // Como en el Excel: siempre queda una fila vacía al final para seguir escribiendo
    function asegurarFilaVacia(hueco) {
        if (hueco.items.length === 0 || hueco.items[hueco.items.length - 1].nombre.trim() !== '') {
            hueco.items.push(itemVacio());
            return true;
        }
        return false;
    }

    function crearFila(hueco, item, i) {
        const fila = document.createElement('div');
        fila.className = 'fila-ejercicio d-flex align-items-start gap-2 mb-2';
        fila.dataset.i = i;
        fila.innerHTML = `
            <span class="num-fila pt-2">${i + 1}</span>
            <div class="position-relative flex-grow-1 campo-ejercicio">
                <input type="text" class="form-control" data-ejercicio autocomplete="off" placeholder="Escribe para buscar en el catálogo" value="${escapar(item.nombre)}" aria-label="Ejercicio" role="combobox" aria-expanded="false" aria-autocomplete="list">
                <div class="sugerencias list-group shadow" role="listbox" hidden></div>
                <div class="invalid-feedback d-block small" data-error hidden>No está en el catálogo: elige uno de la lista.</div>
                <div class="form-text" data-desactivado hidden><span class="badge text-bg-secondary">Desactivado</span> en el catálogo: se mantiene en esta planificación.</div>
            </div>
            <input type="text" class="form-control flex-grow-1 campo-detalle" data-detalle maxlength="500" placeholder="Series, repeticiones e indicaciones" value="${escapar(item.detalle)}" aria-label="Series, repeticiones e indicaciones">
            <input type="checkbox" class="btn-check" id="negrita-${hueco.id}-${i}" data-negrita ${item.negrita ? 'checked' : ''} autocomplete="off">
            <label class="btn btn-outline-dark btn-negrita" for="negrita-${hueco.id}-${i}" title="Negrita">N</label>
            <button type="button" class="btn btn-outline-danger btn-icono" data-borrar-fila title="Quitar el ejercicio" aria-label="Quitar el ejercicio">✕</button>`;
        marcarValidez(fila, item);
        return fila;
    }

    function marcarValidez(fila, item) {
        const fuera = item.nombre.trim() !== '' && item.ejercicio_id === null;
        $('[data-ejercicio]', fila).classList.toggle('is-invalid', fuera);
        $('[data-error]', fila).hidden = ! fuera;
        $('[data-desactivado]', fila).hidden = POR_ID.get(item.ejercicio_id)?.activo !== false;
    }

    function actualizarInfo(div, hueco) {
        if (hueco.tipo !== 'ejercicios') {
            return;
        }
        const n = itemsEscritos(hueco).length;
        $('[data-info]', div).textContent = n === 0 ? '' : n === 1 ? '· el mismo en todas las sesiones' : `· rotan ${n} ejercicios`;
    }

    // Hueco, fila y ejercicio a los que pertenece un elemento del editor
    function contexto(elemento) {
        const div = elemento.closest('.hueco');
        const hueco = estado[parteActiva].find((h) => h.id === Number(div.dataset.id));
        const fila = elemento.closest('.fila-ejercicio');
        const item = fila ? hueco.items[Number(fila.dataset.i)] : null;
        return { div, hueco, fila, item };
    }

    function cambio() {
        hayCambios = true;
        $('#aviso-envio').hidden = true;
        pintarResultado();
    }

    // ---------- Buscador del catálogo (sin tildes) ----------
    function buscar(texto) {
        const palabras = normalizar(texto).split(/\s+/).filter(Boolean);
        if (palabras.length === 0) {
            return [];
        }
        const clave = palabras.join(' ');
        const coinciden = ACTIVOS.filter((e) => palabras.every((p) => e.clave.includes(p)));
        // Primero los que empiezan por lo escrito
        return [...coinciden.filter((e) => e.clave.startsWith(clave)), ...coinciden.filter((e) => ! e.clave.startsWith(clave))]
            .slice(0, MAX_SUGERENCIAS);
    }

    function mostrarSugerencias(input) {
        const caja = $('.sugerencias', input.parentElement);
        const resultados = buscar(input.value);

        caja.innerHTML = resultados.length
            ? resultados.map((e, i) => `<button type="button" class="list-group-item list-group-item-action ${i === 0 ? 'active' : ''}" role="option" data-sugerencia="${e.id}">${escapar(e.nombre)}</button>`).join('')
            : '<div class="list-group-item text-body-secondary small">Ningún ejercicio del catálogo coincide.</div>';
        caja.hidden = input.value.trim() === '';
        input.setAttribute('aria-expanded', String(! caja.hidden));
    }

    function ocultarSugerencias(input) {
        $('.sugerencias', input.parentElement).hidden = true;
        input.setAttribute('aria-expanded', 'false');
    }

    function elegir(input, id) {
        const { div, hueco, fila, item } = contexto(input);
        const ejercicio = POR_ID.get(id);

        item.ejercicio_id = ejercicio.id;
        item.nombre = ejercicio.nombre;
        input.value = ejercicio.nombre;   // el nombre exacto del catálogo, con sus tildes
        ocultarSugerencias(input);
        marcarValidez(fila, item);
        anadirFilaSiHaceFalta(div, hueco);
        actualizarInfo(div, hueco);
        cambio();
    }

    function anadirFilaSiHaceFalta(div, hueco) {
        if (asegurarFilaVacia(hueco)) {
            const i = hueco.items.length - 1;
            $('[data-cuerpo]', div).appendChild(crearFila(hueco, hueco.items[i], i));
        }
    }

    const huecos = $('#huecos');

    huecos.addEventListener('input', (e) => {
        const { div, hueco, fila, item } = contexto(e.target);

        if (e.target.matches('[data-texto]')) {
            hueco.texto = e.target.value;
        } else if (e.target.matches('[data-ejercicio]')) {
            item.nombre = e.target.value;
            // Si lo escrito coincide con un ejercicio (sin contar tildes ni mayúsculas), ya vale sin elegirlo de la lista
            item.ejercicio_id = ACTIVOS.find((c) => c.clave === normalizar(e.target.value))?.id ?? null;
            $('[data-ejercicio]', fila).classList.remove('is-invalid');
            $('[data-error]', fila).hidden = true;
            mostrarSugerencias(e.target);
            anadirFilaSiHaceFalta(div, hueco);
            actualizarInfo(div, hueco);
        } else if (e.target.matches('[data-detalle]')) {
            item.detalle = e.target.value;
        } else if (e.target.matches('[data-negrita]')) {
            item.negrita = e.target.checked;
        } else if (e.target.matches('[data-negrita-texto]')) {
            hueco.negrita = e.target.checked;
        }
        cambio();
    });

    huecos.addEventListener('keydown', (e) => {
        if (e.target.matches('[data-ejercicio]')) {
            const caja = $('.sugerencias', e.target.parentElement);
            const opciones = $$('[data-sugerencia]', caja);
            const activa = opciones.findIndex((o) => o.classList.contains('active'));

            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && ! caja.hidden && opciones.length) {
                e.preventDefault();
                const nueva = (activa + (e.key === 'ArrowDown' ? 1 : -1) + opciones.length) % opciones.length;
                opciones.forEach((o, i) => o.classList.toggle('active', i === nueva));
                opciones[nueva].scrollIntoView({ block: 'nearest' });
                return;
            }
            if (e.key === 'Escape') {
                ocultarSugerencias(e.target);
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();   // Enter no envía el formulario: elige la sugerencia y pasa al campo siguiente
                if (! caja.hidden && activa >= 0) {
                    elegir(e.target, Number(opciones[activa].dataset.sugerencia));
                }
                $('[data-detalle]', e.target.closest('.fila-ejercicio')).focus();
            }
        } else if (e.target.matches('[data-detalle], [data-texto]') && e.key === 'Enter') {
            e.preventDefault();
            const siguiente = e.target.closest('.fila-ejercicio')?.nextElementSibling;
            if (siguiente) {
                $('[data-ejercicio]', siguiente).focus();
            }
        }
    });

    // mousedown (y no click) para elegir antes de que el campo pierda el foco y se cierre la lista
    huecos.addEventListener('mousedown', (e) => {
        const opcion = e.target.closest('[data-sugerencia]');
        if (opcion) {
            e.preventDefault();
            elegir($('[data-ejercicio]', opcion.closest('.campo-ejercicio')), Number(opcion.dataset.sugerencia));
        }
    });

    huecos.addEventListener('focusin', (e) => {
        if (e.target.matches('[data-ejercicio]') && e.target.value.trim() !== '' && contexto(e.target).item.ejercicio_id === null) {
            mostrarSugerencias(e.target);
        }
    });

    huecos.addEventListener('focusout', (e) => {
        if (! e.target.matches('[data-ejercicio]')) {
            return;
        }
        const { fila, item } = contexto(e.target);
        ocultarSugerencias(e.target);
        if (item.ejercicio_id !== null) {
            // Se deja escrito el nombre exacto del catálogo (p. ej. si se tecleó sin tildes)
            item.nombre = POR_ID.get(item.ejercicio_id).nombre;
            e.target.value = item.nombre;
            pintarResultado();
        }
        marcarValidez(fila, item);
    });

    huecos.addEventListener('click', (e) => {
        const boton = e.target.closest('button[data-mover], button[data-borrar-hueco], button[data-borrar-fila]');
        if (! boton) {
            return;
        }
        const { hueco, fila } = contexto(boton);
        const lista = estado[parteActiva];
        const indice = lista.indexOf(hueco);

        if (boton.matches('[data-mover]')) {
            const destino = indice + Number(boton.dataset.mover);
            [lista[indice], lista[destino]] = [lista[destino], lista[indice]];
        } else if (boton.matches('[data-borrar-hueco]')) {
            lista.splice(indice, 1);
        } else {
            hueco.items.splice(Number(fila.dataset.i), 1);
        }
        pintarEditor();
        cambio();
    });

    $$('[data-anadir]').forEach((boton) => boton.addEventListener('click', () => {
        if (estado[parteActiva].length >= LIMITE_LINEAS) {
            return;
        }
        const tipo = boton.dataset.anadir;
        const hueco = { id: siguienteId++, tipo, texto: '', negrita: false, items: [] };
        estado[parteActiva].push(hueco);
        pintarEditor();
        cambio();
        $(`.hueco[data-id="${hueco.id}"] input[type="text"]`)?.focus();
    }));

    // ---------- Pestañas ----------
    $$('[data-parte]').forEach((pestana) => pestana.addEventListener('click', () => {
        $$('[data-parte]').forEach((p) => p.classList.toggle('active', p === pestana));
        const esResultado = pestana.dataset.parte === 'resultado';
        $('#panel-editor').classList.toggle('d-none', esResultado);
        $('#panel-resultado-movil').classList.toggle('d-none', ! esResultado);
        if (! esResultado) {
            parteActiva = pestana.dataset.parte;
            pintarEditor();
        }
    }));

    // ---------- Reparto en sesiones (la misma regla que RepartoPlanificacion en el servidor) ----------
    function textoCelda(item) {
        const nombre = item.nombre.trim().replace(/\.+$/, '');
        const detalle = item.detalle.trim();
        return detalle ? `${nombre}. ${detalle}` : nombre;
    }

    function lineaDeSesion(hueco, k) {
        if (hueco.tipo === 'texto') {
            return { texto: hueco.texto.trim(), negrita: hueco.negrita };
        }
        const escritos = hueco.tipo === 'ejercicios' ? itemsEscritos(hueco) : [];
        if (escritos.length === 0) {
            return { texto: '', negrita: false };
        }
        const item = escritos[k % escritos.length];
        return { texto: textoCelda(item), negrita: item.negrita };
    }

    function htmlParte(parte, k) {
        const lineas = estado[parte].map((hueco) => lineaDeSesion(hueco, k));
        if (lineas.length === 0) {
            return '<div class="small text-body-secondary fst-italic">(vacía)</div>';
        }
        return '<ul class="list-unstyled mb-0">' + lineas.map((l) => `<li class="${l.negrita ? 'fw-bold' : ''}">${l.texto === '' ? '&nbsp;' : escapar(l.texto)}</li>`).join('') + '</ul>';
    }

    function pintarResultado() {
        pintarResumen();
        const inicio = entero('#semana_inicio');
        const porSemana = entero('#sesiones_por_semana');
        const total = Math.min(numSesiones(), datos.ultimaSemana * porSemana);   // tope por si se escribe un número enorme
        let html = '';

        for (let k = 0; k < total; k++) {
            const sesion = (k % porSemana) + 1;
            html += `
                <div class="card mb-2 sesion">
                    <div class="card-header py-1 ${COLORES_SESION[sesion - 1]}"><strong>Semana ${inicio + Math.floor(k / porSemana)} · Sesión ${sesion}</strong></div>
                    <div class="card-body py-2">
                        <div class="row g-2">
                            <div class="col-md-6"><div class="small fw-semibold text-body-secondary mb-1">Activación</div>${htmlParte('activacion', k)}</div>
                            <div class="col-md-6"><div class="small fw-semibold text-body-secondary mb-1">Parte principal</div>${htmlParte('principal', k)}</div>
                        </div>
                    </div>
                </div>`;
        }
        $('#panel-resultado').innerHTML = html;
        $('#panel-resultado-movil').innerHTML = html;
    }

    ['#num_semanas', '#sesiones_por_semana', '#semana_inicio'].forEach((id) => $(id).addEventListener('input', cambio));

    // ---------- Envío ----------
    function problemas() {
        const lista = [];
        for (const [parte, nombreParte] of Object.entries(PARTES)) {
            const fuera = estado[parte].flatMap((h) => (h.tipo === 'ejercicios' ? itemsEscritos(h).filter((i) => i.ejercicio_id === null) : []));
            if (fuera.length) {
                lista.push(`En ${nombreParte} hay ${fuera.length === 1 ? 'un ejercicio que no está' : `${fuera.length} ejercicios que no están`} en el catálogo (en rojo).`);
            }
            if (estado[parte].some((h) => h.tipo === 'ejercicios' && itemsEscritos(h).length === 0)) {
                lista.push(`En ${nombreParte} hay una línea de ejercicios vacía: añade algún ejercicio o quítala.`);
            }
            if (estado[parte].some((h) => h.tipo === 'texto' && h.texto.trim() === '')) {
                lista.push(`En ${nombreParte} hay un texto fijo vacío: escribe el texto o quita la línea.`);
            }
        }
        if (estado.activacion.length + estado.principal.length === 0) {
            lista.push('Añade al menos una línea a la activación o a la parte principal.');
        }
        return lista;
    }

    function paraEnviar() {
        const convertir = (hueco) => ({
            tipo: hueco.tipo,
            texto: hueco.tipo === 'texto' ? hueco.texto : null,
            negrita: hueco.tipo === 'texto' && hueco.negrita,
            ejercicios: hueco.tipo === 'ejercicios'
                ? itemsEscritos(hueco).map((i) => ({ ejercicio_id: i.ejercicio_id, detalle: i.detalle, negrita: i.negrita }))
                : [],
        });
        return { activacion: estado.activacion.map(convertir), principal: estado.principal.map(convertir) };
    }

    formulario.addEventListener('submit', (e) => {
        const lista = problemas();
        if (lista.length) {
            e.preventDefault();
            const aviso = $('#aviso-envio');
            aviso.innerHTML = lista.map(escapar).join('<br>');
            aviso.hidden = false;
            aviso.scrollIntoView({ block: 'center', behavior: 'smooth' });
            return;
        }

        $('#campo-huecos').value = JSON.stringify(paraEnviar());
        // e.submitter es el botón pulsado: "Guardar borrador" o "Guardar y ver vista previa"
        $('#campo-despues').value = e.submitter?.value ?? '';
        hayCambios = false;
        $$('button[type="submit"]', formulario).forEach((boton) => { boton.disabled = true; });
        if (e.submitter) {
            e.submitter.textContent = 'Guardando...';
        }
    });

    // Aviso del navegador al salir de la página con cambios sin guardar
    window.addEventListener('beforeunload', (e) => {
        if (hayCambios) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    pintarEditor();
    pintarResultado();
}
