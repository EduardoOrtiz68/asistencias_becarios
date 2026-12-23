(() => {
  'use strict';
  const root = document.getElementById('importApp');
  if (!root) return;
  const el = id => root.querySelector('#' + id);
  let csrf = '';
  let previewReady = false;
  const msg = (text, error = false) => {
    const box = el('message');
    box.textContent = text;
    box.classList.toggle('error', error);
    box.hidden = false;
  };
  const request = async (action, data) => {
    const url = 'importacion_api.php?action=' + encodeURIComponent(action);
    const options = data ? {method:'POST',body:data,credentials:'same-origin'} : {credentials:'same-origin'};
    const response = await fetch(url, options);
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'Error en el servidor.');
    return result;
  };
  const renderTable = (table, headers, rows) => {
    const thead = table.querySelector('thead');
    const tbody = table.querySelector('tbody');
    thead.replaceChildren(); tbody.replaceChildren();
    const headRow = document.createElement('tr');
    headers.forEach(header => {
      const th = document.createElement('th'); th.textContent = String(header); headRow.append(th);
    });
    thead.append(headRow);
    if (!rows.length) {
      const tr = document.createElement('tr'); const td = document.createElement('td');
      td.colSpan = Math.max(1, headers.length); td.textContent = 'Sin resultados'; tr.append(td); tbody.append(tr); return;
    }
    rows.forEach(row => {
      const tr = document.createElement('tr');
      headers.forEach((header, index) => {
        const td = document.createElement('td');
        const value = Array.isArray(row) ? row[index] : row[header];
        td.textContent = value == null ? '—' : String(value);
        td.title = td.textContent;
        tr.append(td);
      });
      tbody.append(tr);
    });
  };
  const withBusy = async (button, task) => {
    button.disabled = true;
    try { await task(); } catch (error) { msg(error.message, true); }
    finally { button.disabled = false; }
  };
  el('archivo').addEventListener('change', () => {
    el('fileName').textContent = el('archivo').files[0]?.name || 'Ningún archivo seleccionado';
    previewReady = false; el('previewSection').hidden = true;
  });
  el('uploadForm').addEventListener('submit', event => {
    event.preventDefault();
    withBusy(el('previewBtn'), async () => {
      const file = el('archivo').files[0];
      if (!file || !/\.xls$/i.test(file.name)) throw new Error('Selecciona un archivo .xls.');
      const data = new FormData(); data.append('csrf', csrf); data.append('archivo', file);
      const result = await request('preview', data);
      renderTable(el('previewTable'), result.headers, result.rows);
      el('previewInfo').textContent = `Mostrando ${result.rows.length} de ${result.count} registros. El CSV se generó temporalmente.`;
      previewReady = true; el('previewSection').hidden = false;
      msg('Vista previa preparada. Revisa los datos antes de guardarlos.');
    });
  });
  el('importBtn').addEventListener('click', () => {
    withBusy(el('importBtn'), async () => {
      if (!previewReady) throw new Error('Primero genera una vista previa.');
      const data = new FormData(); data.append('csrf', csrf);
      const result = await request('import', data);
      previewReady = false; el('previewSection').hidden = true;
      msg(result.message + ' Lote: ' + result.lote);
    });
  });
  const runQuery = () => withBusy(el('queryBtn'), async () => {
    const data = new FormData(); data.append('csrf', csrf); data.append('sql', el('sqlQuery').value.trim());
    const result = await request('query', data);
    renderTable(el('resultTable'), result.columns, result.rows);
    el('queryCount').textContent = result.rows.length + ' resultados';
    el('queryResult').hidden = false; msg('Consulta ejecutada correctamente.');
  });
  el('queryForm').addEventListener('submit', event => { event.preventDefault(); runQuery(); });
  el('pendingBtn').addEventListener('click', () => {
    el('sqlQuery').value = 'SELECT Id_Registro, Nombre, Horas_Pendientes, Expediente_Completo FROM Importacion_Registros WHERE Expediente_Completo = 0 LIMIT 20';
    runQuery();
  });
  request('token').then(result => { csrf = result.csrf; }).catch(error => msg(error.message, true));
})();
