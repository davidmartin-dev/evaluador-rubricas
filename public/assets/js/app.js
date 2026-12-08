/**
 * @file app.js
 * @brief Evaluador de Rúbricas · comportamiento general de la interfaz.
 *
 * JavaScript sin dependencias ni marcos de trabajo. No hay manejadores en línea
 * (onclick=...) porque la política de seguridad de contenidos (CSP) los prohíbe:
 * todo se engancha aquí mediante atributos data-*.
 *
 * Comportamientos:
 *  - data-cerrar: cierra el aviso que lo contiene.
 *  - data-confirmar="texto": pide confirmación antes de enviar un formulario.
 *  - data-seleccionar-todo / data-seleccionable / data-requiere-seleccion: selección múltiple.
 *  - data-subir / data-procesar: subida de escaneos en dos pasos (fichero y páginas).
 *  - data-alterna-profesor / data-campos-alumno: oculta la identificación en hojas de profesorado.
 *  - data-informe / data-modo / data-peso / data-ocupado: formulario del informe.
 */
'use strict';

document.addEventListener('DOMContentLoaded', () => {
  document.addEventListener('click', (ev) => {
    const boton = ev.target.closest('[data-cerrar]');
    if (boton) boton.closest('.aviso')?.remove();
  });

  document.addEventListener('submit', (ev) => {
    const form = ev.target;
    const texto = form.dataset.confirmar;
    if (texto && !window.confirm(texto)) {
      ev.preventDefault();
      return;
    }
    const ocupado = form.querySelector('[data-ocupado]');
    if (ocupado) {
      // Se desactiva tras el envío para que el valor del botón no se pierda.
      setTimeout(() => {
        ocupado.disabled = true;
        ocupado.textContent = ocupado.dataset.ocupado;
      }, 0);
    }
  });

  iniciarSeleccion();
  iniciarSubida();
  iniciarProfesor();
  iniciarInforme();
});

/**
 * @brief Casilla «seleccionar todo» y botones que requieren alguna selección.
 */
function iniciarSeleccion() {
  const todo = document.querySelector('[data-seleccionar-todo]');
  const casillas = [...document.querySelectorAll('[data-seleccionable]')];
  const botones = [...document.querySelectorAll('[data-requiere-seleccion]')];
  if (!casillas.length) return;
  const actualizar = () => {
    const n = casillas.filter((c) => c.checked).length;
    botones.forEach((b) => { b.disabled = n === 0; });
    if (todo) {
      todo.checked = n === casillas.length;
      todo.indeterminate = n > 0 && n < casillas.length;
    }
  };
  todo?.addEventListener('change', () => {
    casillas.forEach((c) => { c.checked = todo.checked; });
    actualizar();
  });
  casillas.forEach((c) => c.addEventListener('change', actualizar));
  actualizar();
}

/**
 * @brief Envía una petición POST con las cabeceras de la aplicación y devuelve el JSON.
 * @param {string} url Destino.
 * @param {FormData} datos Cuerpo.
 * @param {string} csrf Token CSRF.
 * @return {Promise<Object>} Respuesta decodificada.
 * @throws {Error} Si la respuesta no es JSON válido.
 */
async function postJson(url, datos, csrf) {
  const resp = await fetch(url, {
    method: 'POST',
    body: datos,
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf },
  });
  const json = await resp.json().catch(() => null);
  if (!json) throw new Error(`respuesta no válida del servidor (HTTP ${resp.status})`);
  return json;
}

/**
 * @brief Subida de escaneos.
 *
 * Cada fichero se envía por separado (paso «subir»: se guarda y, si es PDF, se
 * divide en páginas). Después se pide la lectura de cada página una a una (paso
 * «procesar»), para no superar los límites de tiempo del servidor y poder mostrar
 * el progreso. Los ficheros se ordenan por nombre en orden natural.
 */
function iniciarSubida() {
  const caja = document.querySelector('[data-subir]');
  if (!caja) return;
  const zona = caja.querySelector('[data-zona]');
  const registro = caja.querySelector('[data-registro]');
  const progreso = caja.querySelector('[data-progreso]');
  const barra = progreso.querySelector('progress');
  const textoProgreso = caja.querySelector('[data-progreso-texto]');
  const recargar = caja.querySelector('[data-recargar]');
  const maximo = Number(caja.dataset.max) || 0;
  const csrf = caja.dataset.csrf;
  const valido = /\.(jpe?g|png|pdf)$/i;
  let ocupado = false;

  const linea = (texto, clase) => {
    const li = document.createElement('li');
    li.className = clase;
    li.textContent = texto;
    registro.append(li);
    li.scrollIntoView({ block: 'nearest' });
    return li;
  };

  const enviar = async (lista) => {
    if (ocupado) return;
    const ficheros = [...lista]
      .filter((f) => valido.test(f.name))
      .sort((a, b) => (a.webkitRelativePath || a.name).localeCompare(b.webkitRelativePath || b.name, 'es', { numeric: true }));
    if (!ficheros.length) {
      linea('No se ha seleccionado ninguna imagen JPG/PNG ni PDF.', 'error');
      return;
    }
    ocupado = true;
    progreso.hidden = false;
    // El total se amplía cuando un PDF revela su número de páginas.
    let total = ficheros.length;
    let hechas = 0;
    let leidas = 0;
    let errores = 0;
    barra.max = total;
    barra.value = 0;
    const avanzar = () => { hechas++; barra.max = total; barra.value = hechas; };

    for (const [i, f] of ficheros.entries()) {
      textoProgreso.textContent = `Fichero ${i + 1} de ${ficheros.length}: ${f.name}`;
      const li = linea(`${f.name}: subiendo…`, 'esperando');
      if (maximo && f.size > maximo) {
        li.className = 'error';
        li.textContent = `${f.name}: demasiado grande (${(f.size / 1048576).toFixed(1)} MB).`;
        errores++;
        avanzar();
        continue;
      }
      let doc;
      try {
        const datos = new FormData();
        datos.append('fichero', f, f.name);
        doc = await postJson(caja.dataset.subir, datos, csrf);
        if (!doc.ok) throw new Error(doc.error || 'no se pudo guardar');
      } catch (err) {
        li.className = 'error';
        li.textContent = `${f.name}: ${err.message}`;
        errores++;
        avanzar();
        if (/sesión|caducad|cuota/i.test(err.message)) break;
        continue;
      }
      const paginas = Math.max(1, Number(doc.paginas) || 1);
      total += paginas - 1;
      li.remove();
      for (let p = 1; p <= paginas; p++) {
        const nombre = paginas > 1 ? `${f.name} · pág. ${p}/${paginas}` : f.name;
        textoProgreso.textContent = `Leyendo ${nombre}`;
        const lp = linea(`${nombre}: leyendo marcas…`, 'esperando');
        try {
          const datos = new FormData();
          datos.append('d', doc.documento);
          datos.append('p', String(p));
          const r = await postJson(caja.dataset.procesar, datos, csrf);
          lp.className = r.ok ? 'ok' : 'error';
          lp.textContent = `${nombre}: ${r.mensaje || r.error || ''}`;
          r.ok ? leidas++ : errores++;
        } catch (err) {
          lp.className = 'error';
          lp.textContent = `${nombre}: ${err.message}`;
          errores++;
        }
        avanzar();
      }
    }
    textoProgreso.textContent = `Terminado: ${leidas} hoja(s) leída(s)` + (errores ? `, ${errores} con error.` : '.');
    recargar.hidden = false;
    ocupado = false;
  };

  caja.querySelectorAll('[data-ficheros]').forEach((input) => {
    input.addEventListener('change', () => {
      enviar(input.files);
      input.value = '';
    });
  });

  ['dragenter', 'dragover'].forEach((t) => zona.addEventListener(t, (ev) => {
    ev.preventDefault();
    zona.classList.add('activa');
  }));
  ['dragleave', 'drop'].forEach((t) => zona.addEventListener(t, (ev) => {
    ev.preventDefault();
    zona.classList.remove('activa');
  }));
  zona.addEventListener('drop', (ev) => enviar(ev.dataTransfer.files));
  // El enlace apunta a la misma página con un ancla: sin recarga explícita el
  // navegador solo se desplazaría y la lista de documentos no se actualizaría.
  recargar.querySelector('a')?.addEventListener('click', (ev) => {
    ev.preventDefault();
    window.location.hash = 'escaneos';
    window.location.reload();
  });
  zona.addEventListener('keydown', (ev) => {
    if (ev.key === 'Enter' || ev.key === ' ') {
      ev.preventDefault();
      caja.querySelector('[data-ficheros]')?.click();
    }
  });
}

/**
 * @brief En la revisión de una hoja, oculta los campos de identificación si es de profesorado.
 */
function iniciarProfesor() {
  const casilla = document.querySelector('[data-alterna-profesor]');
  const campos = document.querySelector('[data-campos-alumno]');
  if (!casilla || !campos) return;
  const aplicar = () => { campos.hidden = casilla.checked; };
  casilla.addEventListener('change', aplicar);
  aplicar();
}

/**
 * @brief Formulario del informe: activa el peso solo de las evaluaciones elegidas.
 */
function iniciarInforme() {
  const form = document.querySelector('[data-informe]');
  if (!form) return;
  const modos = [...form.querySelectorAll('[data-modo]')];
  const actualizar = () => {
    modos.forEach((m) => {
      const peso = form.querySelector(`[data-peso="${m.dataset.modo}"]`);
      if (!peso) return;
      const input = peso.querySelector('input');
      input.disabled = !m.checked;
      peso.setAttribute('aria-disabled', m.checked ? 'false' : 'true');
    });
    const ninguno = !modos.some((m) => m.checked);
    modos[0]?.setCustomValidity(ninguno ? 'Elija al menos una evaluación.' : '');
  };
  modos.forEach((m) => m.addEventListener('change', actualizar));
  actualizar();
}
