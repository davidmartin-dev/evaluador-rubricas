/**
 * @file editor-rubrica.js
 * @brief Editor interactivo de rúbricas del Evaluador de Rúbricas.
 *
 * Construye la tabla de la rúbrica a partir del bloque JSON #datos-editor (que la
 * plantilla PHP rellena) y la envía al servidor como JSON:
 *   POST urlGuardar  {rubrica: {...}, accion: "borrador" | "confirmar"}
 *   ←               {ok, errores[], estado, aviso, ir}
 *
 * Funciones:
 *  - Título y nivel educativo.
 *  - Niveles (columnas): título y valor editables; añadir y quitar (límites del servidor).
 *  - Aspectos (filas): título, peso 1-10, descriptor por nivel; añadir, quitar y
 *    reordenar arrastrando el asa (o con las flechas del teclado sobre el asa).
 *  - Propuestas de niveles y de valores (recursos/niveles.json) y consejos.
 *  - Importación de rúbricas modelo (predefinidas o aprobadas).
 *
 * Sin dependencias. Sin manejadores en línea (CSP).
 */
'use strict';

(() => {
  /** @brief Letras de la hoja de respuestas asociadas a cada nivel. */
  const LETRAS = ['A', 'B', 'C', 'D', 'E'];

  /**
   * @brief Crea un elemento con atributos e hijos.
   * @param {string} etiqueta Nombre del elemento.
   * @param {Object} attrs Atributos (class, text, value, dataset, on...).
   * @param {...(Node|string)} hijos Hijos.
   * @return {HTMLElement}
   */
  function el(etiqueta, attrs = {}, ...hijos) {
    const n = document.createElement(etiqueta);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === undefined || v === null || v === false) continue;
      if (k === 'text') n.textContent = v;
      else if (k === 'class') n.className = v;
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else if (k === 'value') n.value = v;
      else n.setAttribute(k, v === true ? '' : v);
    }
    hijos.flat().forEach((h) => h !== null && h !== undefined && n.append(h));
    return n;
  }

  /**
   * @brief Formatea un valor numérico para un campo (coma decimal).
   * @param {number} v Valor.
   * @return {string}
   */
  const numTexto = (v) => String(Math.round(Number(v || 0) * 100) / 100).replace('.', ',');

  /**
   * @brief Convierte texto con coma o punto en número.
   * @param {string} t Texto.
   * @return {number}
   */
  const textoNum = (t) => {
    const v = parseFloat(String(t).replace(',', '.'));
    return Number.isFinite(v) ? v : 0;
  };

  document.addEventListener('DOMContentLoaded', () => {
    const raiz = document.getElementById('editor-rubrica');
    const bloque = document.getElementById('datos-editor');
    if (!raiz || !bloque) return;
    const datos = JSON.parse(bloque.textContent);
    const L = datos.limites;
    const csrf = raiz.dataset.csrf;

    /** @brief Estado de la rúbrica que se edita. */
    let r = copiar(datos.rubrica);
    normalizar(r);
    let cambios = false;
    let enviando = false;

    const $ = (id) => document.getElementById(id);
    const tabla = $('r-tabla');
    const estado = $('r-estado');
    const cajaErrores = $('r-errores');

    /**
     * @brief Copia profunda de un objeto JSON.
     * @param {Object} o Objeto.
     * @return {Object}
     */
    function copiar(o) {
      return JSON.parse(JSON.stringify(o));
    }

    /**
     * @brief Completa una rúbrica para que tenga la forma que espera el editor.
     * @param {Object} x Rúbrica (se modifica).
     */
    function normalizar(x) {
      x.titulo = x.titulo || '';
      x.nivel_educativo = L.nivelesEducativos.includes(x.nivel_educativo) ? x.nivel_educativo : L.nivelesEducativos[1] || L.nivelesEducativos[0];
      x.niveles = Array.isArray(x.niveles) ? x.niveles.slice(0, L.maxNiveles) : [];
      while (x.niveles.length < L.minNiveles) x.niveles.push({ titulo: '', valor: x.niveles.length + 1 });
      x.aspectos = Array.isArray(x.aspectos) ? x.aspectos.slice(0, L.maxAspectos) : [];
      while (x.aspectos.length < L.minAspectos) x.aspectos.push(aspectoVacio(x.niveles.length));
      x.aspectos.forEach((a) => {
        a.titulo = a.titulo || '';
        a.peso = Math.min(L.maxPeso, Math.max(L.minPeso, parseInt(a.peso, 10) || 1));
        a.descriptores = Array.isArray(a.descriptores) ? a.descriptores : [];
        while (a.descriptores.length < x.niveles.length) a.descriptores.push('');
        a.descriptores.length = x.niveles.length;
      });
    }

    /**
     * @brief Nuevo aspecto vacío.
     * @param {number} n Número de niveles.
     * @return {Object}
     */
    function aspectoVacio(n) {
      return { titulo: '', peso: 1, descriptores: Array(n).fill('') };
    }

    /** @brief Marca cambios sin guardar. */
    function tocar() {
      cambios = true;
      estado.textContent = 'Cambios sin guardar.';
    }

    // ------------------------------------------------------------------
    // Datos generales e importación
    // ------------------------------------------------------------------
    const titulo = $('r-titulo');
    const nivel = $('r-nivel');
    L.nivelesEducativos.forEach((n) => nivel.append(el('option', { text: n, value: n })));
    titulo.addEventListener('input', () => { r.titulo = titulo.value; tocar(); });
    nivel.addEventListener('change', () => { r.nivel_educativo = nivel.value; tocar(); });

    const selModelo = $('r-modelo');
    if (!datos.modelos.length) {
      selModelo.append(el('option', { text: 'No hay modelos disponibles', value: '' }));
      selModelo.disabled = true;
      $('r-importar').disabled = true;
    } else {
      const grupos = {};
      datos.modelos.forEach((m, i) => {
        const g = m.rubrica.nivel_educativo || 'Otros';
        grupos[g] = grupos[g] || el('optgroup', { label: g });
        const extra = m.origen === 'aprobado' ? ' (compartido)' : '';
        grupos[g].append(el('option', {
          value: String(i),
          text: `${m.rubrica.titulo}${extra} · ${m.rubrica.aspectos.length} aspectos, ${m.rubrica.niveles.length} niveles`,
        }));
      });
      Object.values(grupos).forEach((g) => selModelo.append(g));
    }
    $('r-importar').addEventListener('click', () => {
      const m = datos.modelos[Number(selModelo.value)];
      if (!m) return;
      if (!confirm('¿Sustituir la rúbrica actual por el modelo elegido?')) return;
      r = copiar(m.rubrica);
      normalizar(r);
      tocar();
      pintarTodo();
      estado.textContent = 'Modelo importado. Revíselo y guarde el borrador.';
    });

    // ------------------------------------------------------------------
    // Propuestas de niveles y valores
    // ------------------------------------------------------------------
    const selEscala = $('r-escala');
    const selValores = $('r-valores');

    /** @brief Rellena el desplegable de propuestas de niveles (agrupadas). */
    function pintarEscalas() {
      selEscala.replaceChildren(el('option', { value: '', text: '— Elegir una propuesta (opcional) —' }));
      const grupos = {};
      datos.escalas.forEach((e, i) => {
        const clave = `${e.niveles} niveles · ${e.grupo}`;
        grupos[clave] = grupos[clave] || el('optgroup', { label: clave });
        grupos[clave].append(el('option', { value: String(i), text: `${e.nombre}: ${e.titulos.join(' / ')}` }));
      });
      Object.values(grupos).forEach((g) => selEscala.append(g));
    }

    /** @brief Rellena el desplegable de valores con los esquemas válidos para el nº de niveles. */
    function pintarValores() {
      const n = String(r.niveles.length);
      selValores.replaceChildren(el('option', { value: '', text: '— Mantener los valores —' }));
      datos.valores.forEach((v, i) => {
        const lista = v.por_niveles[n];
        if (!lista) return;
        selValores.append(el('option', {
          value: String(i),
          text: `${v.nombre}${v.recomendado ? ' (recomendado)' : ''}: ${lista.map(numTexto).join(' - ')}`,
        }));
      });
    }

    selEscala.addEventListener('change', () => {
      const e = datos.escalas[Number(selEscala.value)];
      if (!e || selEscala.value === '') return;
      const n = Math.min(L.maxNiveles, Math.max(L.minNiveles, e.titulos.length));
      if (n < r.niveles.length && hayDescriptoresDesde(n)
          && !confirm(`La propuesta tiene ${n} niveles. Se perderán las descripciones de los niveles sobrantes. ¿Continuar?`)) {
        selEscala.value = '';
        return;
      }
      cambiarNumeroNiveles(n);
      e.titulos.slice(0, n).forEach((t, i) => { r.niveles[i].titulo = t; });
      // Valores recomendados para el nuevo número de niveles.
      const rec = datos.valores.find((v) => v.recomendado && v.por_niveles[String(n)]);
      if (rec) rec.por_niveles[String(n)].forEach((v, i) => { r.niveles[i].valor = v; });
      tocar();
      pintarTodo();
    });

    selValores.addEventListener('change', () => {
      const v = datos.valores[Number(selValores.value)];
      if (!v || selValores.value === '') return;
      (v.por_niveles[String(r.niveles.length)] || []).forEach((x, i) => { r.niveles[i].valor = x; });
      tocar();
      pintarTabla();
      selValores.value = '';
    });

    const consejos = $('r-consejos');
    (datos.consejos || []).forEach((c) => consejos.append(el('li', { text: c })));

    /**
     * @brief Indica si hay descripciones escritas en los niveles desde un índice.
     * @param {number} desde Primer índice de nivel.
     * @return {boolean}
     */
    function hayDescriptoresDesde(desde) {
      return r.aspectos.some((a) => a.descriptores.slice(desde).some((d) => d.trim() !== ''));
    }

    /**
     * @brief Cambia el número de niveles añadiendo o quitando columnas al final.
     * @param {number} n Nuevo número de niveles.
     */
    function cambiarNumeroNiveles(n) {
      while (r.niveles.length < n) {
        const ultimo = r.niveles[r.niveles.length - 1];
        r.niveles.push({ titulo: '', valor: ultimo ? Number(ultimo.valor) + 1 : 1 });
        r.aspectos.forEach((a) => a.descriptores.push(''));
      }
      if (r.niveles.length > n) {
        r.niveles.length = n;
        r.aspectos.forEach((a) => { a.descriptores.length = n; });
      }
    }

    // ------------------------------------------------------------------
    // Tabla de niveles y aspectos
    // ------------------------------------------------------------------

    /** @brief Dibuja la tabla completa (cabecera de niveles y filas de aspectos). */
    function pintarTabla() {
      const cab = el('tr', {},
        el('th', { scope: 'col' }, el('span', { class: 'visualmente-oculto', text: 'Orden' })),
        el('th', { scope: 'col', text: 'Aspecto y peso' }));
      r.niveles.forEach((nv, i) => {
        const quitar = r.niveles.length > L.minNiveles
          ? el('button', {
            type: 'button', class: 'boton boton--peligro boton--icono', title: 'Quitar este nivel', 'aria-label': `Quitar el nivel ${LETRAS[i]}`,
            text: '✕', onclick: () => quitarNivel(i),
          })
          : null;
        cab.append(el('th', { scope: 'col' },
          el('div', { class: 'nivel-cab' },
            el('div', { class: 'fila-valor' }, el('span', { class: 'letra', text: `Nivel ${LETRAS[i]}` }), quitar),
            el('input', {
              value: nv.titulo, maxlength: '40', placeholder: 'Título del nivel', 'aria-label': `Título del nivel ${LETRAS[i]}`,
              oninput: (ev) => { nv.titulo = ev.target.value; tocar(); },
            }),
            el('label', { class: 'fila-valor texto-pequeno' }, 'Valor',
              el('input', {
                value: numTexto(nv.valor), inputmode: 'decimal', size: '4', 'aria-label': `Valor del nivel ${LETRAS[i]}`,
                oninput: (ev) => { nv.valor = textoNum(ev.target.value); tocar(); },
              })))));
      });
      cab.append(el('th', { scope: 'col' }, el('span', { class: 'visualmente-oculto', text: 'Acciones' })));

      const cuerpo = el('tbody');
      r.aspectos.forEach((a, i) => cuerpo.append(filaAspecto(a, i)));
      tabla.replaceChildren(el('thead', {}, cab), cuerpo);

      $('r-cuenta-niveles').textContent = `(${r.niveles.length} de ${L.minNiveles} a ${L.maxNiveles})`;
      $('r-cuenta-aspectos').textContent = `(${r.aspectos.length} de ${L.minAspectos} a ${L.maxAspectos})`;
      $('r-mas-aspecto').disabled = r.aspectos.length >= L.maxAspectos;
      $('r-mas-nivel').disabled = r.niveles.length >= L.maxNiveles;
    }

    /**
     * @brief Construye la fila de un aspecto.
     * @param {Object} a Aspecto.
     * @param {number} i Posición.
     * @return {HTMLTableRowElement}
     */
    function filaAspecto(a, i) {
      const asa = el('span', {
        class: 'asa', text: '⠿', tabindex: '0', role: 'button', title: 'Arrastre para reordenar (o use las flechas)',
        'aria-label': `Mover el aspecto ${i + 1}. Use las flechas arriba y abajo.`,
      });
      const fila = el('tr', { dataset: { indice: String(i) } },
        el('td', {}, asa, el('div', { class: 'texto-pequeno', text: String(i + 1) })),
        el('td', {},
          el('div', { class: 'aspecto-cab' },
            el('input', {
              value: a.titulo, maxlength: '80', placeholder: `Aspecto ${i + 1}`, 'aria-label': `Título del aspecto ${i + 1}`,
              oninput: (ev) => { a.titulo = ev.target.value; tocar(); },
            }),
            el('label', { class: 'fila-valor texto-pequeno' }, 'Peso',
              el('input', {
                type: 'number', min: String(L.minPeso), max: String(L.maxPeso), value: String(a.peso), 'aria-label': `Peso del aspecto ${i + 1}`,
                oninput: (ev) => {
                  a.peso = Math.min(L.maxPeso, Math.max(L.minPeso, parseInt(ev.target.value, 10) || L.minPeso));
                  tocar();
                },
              })))));
      a.descriptores.forEach((d, j) => {
        fila.append(el('td', {}, el('textarea', {
          maxlength: '400', placeholder: `Descripción del nivel ${LETRAS[j]}`,
          'aria-label': `Aspecto ${i + 1}, nivel ${LETRAS[j]}`, value: d,
          oninput: (ev) => { a.descriptores[j] = ev.target.value; tocar(); },
        })));
      });
      fila.append(el('td', {}, r.aspectos.length > L.minAspectos
        ? el('button', {
          type: 'button', class: 'boton boton--peligro boton--icono', text: '✕', title: 'Quitar este aspecto',
          'aria-label': `Quitar el aspecto ${i + 1}`, onclick: () => quitarAspecto(i),
        })
        : null));

      // Arrastre: la fila solo es arrastrable mientras se sujeta el asa.
      asa.addEventListener('pointerdown', () => { fila.draggable = true; });
      asa.addEventListener('pointerup', () => { fila.draggable = false; });
      asa.addEventListener('keydown', (ev) => {
        if (ev.key === 'ArrowUp' && i > 0) { ev.preventDefault(); mover(i, i - 1, true); }
        if (ev.key === 'ArrowDown' && i < r.aspectos.length - 1) { ev.preventDefault(); mover(i, i + 1, true); }
      });
      fila.addEventListener('dragstart', (ev) => {
        ev.dataTransfer.effectAllowed = 'move';
        ev.dataTransfer.setData('text/plain', String(i));
        fila.classList.add('arrastrando');
      });
      fila.addEventListener('dragend', () => {
        fila.draggable = false;
        fila.classList.remove('arrastrando');
        tabla.querySelectorAll('.destino-arriba, .destino-abajo').forEach((f) => f.classList.remove('destino-arriba', 'destino-abajo'));
      });
      fila.addEventListener('dragover', (ev) => {
        ev.preventDefault();
        const caja = fila.getBoundingClientRect();
        const arriba = ev.clientY < caja.top + caja.height / 2;
        fila.classList.toggle('destino-arriba', arriba);
        fila.classList.toggle('destino-abajo', !arriba);
      });
      fila.addEventListener('dragleave', () => fila.classList.remove('destino-arriba', 'destino-abajo'));
      fila.addEventListener('drop', (ev) => {
        ev.preventDefault();
        const origen = Number(ev.dataTransfer.getData('text/plain'));
        const arriba = fila.classList.contains('destino-arriba');
        let destino = arriba ? i : i + 1;
        if (origen < destino) destino--;
        if (Number.isInteger(origen) && origen !== destino) mover(origen, destino, false);
      });
      return fila;
    }

    /**
     * @brief Mueve un aspecto a otra posición.
     * @param {number} desde Posición original.
     * @param {number} hasta Posición final.
     * @param {boolean} foco Devolver el foco al asa movida (teclado).
     */
    function mover(desde, hasta, foco) {
      const [a] = r.aspectos.splice(desde, 1);
      r.aspectos.splice(hasta, 0, a);
      tocar();
      pintarTabla();
      if (foco) tabla.querySelector(`tr[data-indice="${hasta}"] .asa`)?.focus();
    }

    /**
     * @brief Quita un nivel (columna), pidiendo confirmación si tiene descripciones.
     * @param {number} i Índice del nivel.
     */
    function quitarNivel(i) {
      if (r.niveles.length <= L.minNiveles) return;
      const conTexto = r.aspectos.some((a) => (a.descriptores[i] || '').trim() !== '');
      if (conTexto && !confirm(`¿Quitar el nivel ${LETRAS[i]} con sus descripciones?`)) return;
      r.niveles.splice(i, 1);
      r.aspectos.forEach((a) => a.descriptores.splice(i, 1));
      tocar();
      pintarTodo();
    }

    /**
     * @brief Quita un aspecto (fila), pidiendo confirmación si tiene contenido.
     * @param {number} i Índice del aspecto.
     */
    function quitarAspecto(i) {
      if (r.aspectos.length <= L.minAspectos) return;
      const a = r.aspectos[i];
      const conTexto = a.titulo.trim() !== '' || a.descriptores.some((d) => d.trim() !== '');
      if (conTexto && !confirm(`¿Quitar el aspecto «${a.titulo || i + 1}»?`)) return;
      r.aspectos.splice(i, 1);
      tocar();
      pintarTabla();
    }

    $('r-mas-aspecto').addEventListener('click', () => {
      if (r.aspectos.length >= L.maxAspectos) return;
      r.aspectos.push(aspectoVacio(r.niveles.length));
      tocar();
      pintarTabla();
      tabla.querySelector('tbody tr:last-child input')?.focus();
    });
    $('r-mas-nivel').addEventListener('click', () => {
      if (r.niveles.length >= L.maxNiveles) return;
      cambiarNumeroNiveles(r.niveles.length + 1);
      tocar();
      pintarTodo();
      tabla.querySelector('thead th:nth-last-child(2) input')?.focus();
    });

    /** @brief Vuelve a dibujar todo el editor desde el estado. */
    function pintarTodo() {
      titulo.value = r.titulo;
      nivel.value = r.nivel_educativo;
      pintarEscalas();
      pintarValores();
      pintarTabla();
    }

    // ------------------------------------------------------------------
    // Guardar y confirmar
    // ------------------------------------------------------------------

    /**
     * @brief Muestra (o limpia) la lista de errores.
     * @param {string[]} errores Mensajes.
     */
    function mostrarErrores(errores) {
      cajaErrores.replaceChildren();
      cajaErrores.hidden = !errores.length;
      if (!errores.length) return;
      cajaErrores.append(el('div', {},
        el('strong', { text: 'Revise la rúbrica:' }),
        el('ul', {}, errores.map((t) => el('li', { text: t })))));
      cajaErrores.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /**
     * @brief Envía la rúbrica al servidor.
     * @param {"borrador"|"confirmar"} accion Acción.
     */
    async function enviar(accion) {
      if (enviando) return;
      if (accion === 'confirmar') {
        const vacios = r.aspectos.reduce((n, a) => n + a.descriptores.filter((d) => d.trim() === '').length, 0);
        let texto = 'Al confirmar, la rúbrica queda como definitiva y se podrán generar las plantillas y subir escaneos.';
        if (vacios) texto += `\n\nAtención: hay ${vacios} descripción(es) de nivel vacía(s).`;
        if (!confirm(`${texto}\n\n¿Confirmar la rúbrica?`)) return;
      }
      enviando = true;
      $('r-guardar').disabled = true;
      $('r-confirmar').disabled = true;
      estado.textContent = 'Guardando…';
      try {
        const resp = await fetch(datos.urlGuardar, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ rubrica: r, accion }),
        });
        const json = await resp.json().catch(() => null);
        if (!json) throw new Error(`Respuesta no válida del servidor (HTTP ${resp.status}).`);
        if (json.error) throw new Error(json.error);
        mostrarErrores(json.errores || []);
        estado.textContent = json.aviso || '';
        if (json.ok || (json.errores || []).length && json.aviso) cambios = false;
        if (json.ok && json.ir) {
          window.location.href = json.ir;
          return;
        }
      } catch (err) {
        estado.textContent = '';
        mostrarErrores([err.message]);
      } finally {
        enviando = false;
        $('r-guardar').disabled = false;
        $('r-confirmar').disabled = false;
      }
    }

    $('r-guardar').addEventListener('click', () => enviar('borrador'));
    $('r-confirmar').addEventListener('click', () => enviar('confirmar'));
    window.addEventListener('beforeunload', (ev) => {
      if (cambios) {
        ev.preventDefault();
        ev.returnValue = '';
      }
    });
    document.addEventListener('keydown', (ev) => {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') {
        ev.preventDefault();
        enviar('borrador');
      }
    });

    pintarTodo();
  });
})();
