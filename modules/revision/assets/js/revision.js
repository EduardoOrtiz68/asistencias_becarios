(() => {
    'use strict';

    const API = {
        employees: '../apis/get_employees.php',
        review: '../apis/get_review.php',
        update: '../apis/update_attendance.php'
    };
    const el = id => document.getElementById(id);
    const set = (id, value) => { el(id).textContent = value; };
    const labels = {
        a_tiempo: 'A tiempo',
        retardo: 'Retardo',
        sin_evaluar: 'Sin evaluar',
        sin_registro: 'Sin registro',
        proximo: 'Próximo'
    };
    const weekday = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    let employees = [];
    let selected = null;
    let current = null;
    let request = 0;
    let controller = null;
    let editing = null;
    let savingAdjustment = false;

    const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const initials = name => name.trim().split(/\s+/).slice(0, 2).map(s => s.charAt(0)).join('').toUpperCase();
    const date = value => value ? value.slice(0, 10).split('-').reverse().join('/') : '—';
    const hour = value => value ? (value.includes(' ') ? value.split(' ')[1] : value).slice(0, 5) : '—';
    const range = p => date(p.inicio) + ' – ' + date(p.fin);
    function duration(seconds) {
        if (seconds === null || seconds === undefined) return '—';
        const minutes = Math.floor(Math.max(0, Number(seconds)) / 60);
        return Math.floor(minutes / 60) + ' h ' + String(minutes % 60).padStart(2, '0') + ' min';
    }

    function create(tag, className, value) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (value !== undefined) node.textContent = value;
        return node;
    }

    function badge(state) {
        return create('span', 'rv-badge rv-' + state, labels[state] || 'Sin evaluar');
    }

    async function getJSON(endpoint, params = {}, signal) {
        const url = new URL(endpoint, window.location.href);
        Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, String(value)));
        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error('La API devolvió una respuesta inválida (HTTP ' + response.status + ').');
        }
        if (!response.ok || result.status !== 'success') {
            throw new Error(result.message || 'No se pudo obtener la información.');
        }
        return result.data;
    }

    function renderEmployees() {
        const query = normalize(el('employeeSearch').value.trim());
        const list = el('employeeList');
        list.replaceChildren();
        const visible = employees.filter(e => [e.nombre, e.clave, e.departamento].some(v => normalize(v).includes(query)));
        set('employeeCount', visible.length + ' de ' + employees.length);
        if (!visible.length) {
            list.append(create('p', 'rv-muted', 'No se encontraron empleados.'));
            return;
        }
        for (const employee of visible) {
            const btn = create('button', 'rv-employee');
            btn.type = 'button';
            const active = String(employee.id_empleado) === String(selected);
            btn.classList.toggle('rv-selected', active);
            btn.setAttribute('aria-pressed', String(active));
            const icon = create('span', 'rv-employee-avatar', initials(employee.nombre));
            const info = create('span', 'rv-employee-info');
            info.append(create('strong', '', employee.nombre), create('small', '', employee.clave + ' · ' + employee.departamento));
            btn.append(icon, info);
            if (Number(employee.activo) !== 1) btn.append(create('span', 'rv-employee-inactive', 'Inactivo'));
            btn.addEventListener('click', () => selectEmployee(employee.id_empleado));
            list.append(btn);
        }
    }

    async function loadEmployees() {
        try {
            const data = await getJSON(API.employees);
            employees = data.empleados || [];
            renderEmployees();
        } catch (error) {
            el('employeeList').replaceChildren(create('p', 'rv-error', error.message));
        }
    }

    function selectEmployee(id) {
        selected = String(id);
        current = null;
        renderEmployees();
        el('reviewEmpty').hidden = true;
        el('reviewDetails').hidden = true;
        loadReview({ pagina: 1 });
    }

    function renderProfile(data) {
        const employee = data.empleado;
        set('profileInitials', initials(employee.nombre));
        set('profileName', employee.nombre);
        set('profileMetadata', employee.clave + ' · ' + employee.departamento);
        const active = Number(employee.activo) === 1;
        const status = el('profileStatus');
        status.className = 'rv-badge ' + (active ? 'rv-a_tiempo' : 'rv-sin_registro');
        status.textContent = active ? 'Activo' : 'Inactivo';
        const shift = data.turno;
        set('profileShift', shift ? 'Turno vigente: ' + shift.nombre + ' · ' +
            hour(shift.hora_entrada) + ' – ' + hour(shift.hora_salida) +
            (shift.hora_salida < shift.hora_entrada ? ' (+1 día)' : '') +
            ' · ' + shift.tolerancia + ' min de tolerancia' : 'Sin turno vigente');
        el('shiftWarning').hidden = !data.turnos_solapados;
    }

    function renderHours(data) {
        for (const [key, prefix] of [['semana', 'week'], ['quincena', 'fortnight'], ['mes', 'month']]) {
            set(prefix + 'Hours', duration(data.periodos[key].segundos));
            set(prefix + 'Range', range(data.periodos[key]));
        }
        const pending = Number(data.entradas_pendientes);
        set('pendingCount', pending + (pending === 1 ? ' entrada sin salida. ' : ' entradas sin salida. '));
        el('pendingWarning').hidden = pending === 0;
    }

    function renderWeek(data) {
        const counts = data.resumen;
        set('weeklyDates', range(data.periodos.semana));
        set('daysPresent', counts.dias_registrados);
        set('daysOnTime', counts.a_tiempo);
        set('daysLate', counts.retardo);
        set('daysUnknown', counts.sin_evaluar);
        const container = el('weeklyCards');
        container.replaceChildren();
        const maxHours = Math.max(1, ...data.semana.map(d => Number(d.segundos)));
        data.semana.forEach((day, index) => {
            const card = create('article', 'rv-day');
            const title = create('div', 'rv-day-title');
            title.append(create('strong', '', weekday[index]), create('span', '', day.fecha.slice(8, 10)));
            card.append(title, badge(day.estado));
            const arrival = create('span', 'rv-day-time', day.entrada ? 'E ' + hour(day.entrada) : 'E —');
            const out = create('span', 'rv-day-time', day.pendientes > 0 ? 'S Pendiente' :
                day.salida ? 'S ' + hour(day.salida) + (day.salida.slice(0, 10) !== day.fecha ? ' (+)' : '') : 'S —');
            card.append(arrival, out);
            const track = create('div', 'rv-day-track');
            const fill = create('div', 'rv-day-fill');
            fill.style.width = (100 * Number(day.segundos) / maxHours) + '%';
            track.append(fill);
            card.append(track, create('strong', 'rv-day-hours', duration(day.segundos)));
            container.append(card);
        });
    }

    function renderHistory(data) {
        const pages = data.paginacion;
        el('dateFrom').value = pages.desde;
        el('dateTo').value = pages.hasta;
        set('historyCount', pages.total + ' registros');
        const table = el('historyTable');
        table.replaceChildren();
        if (!data.historial.length) {
            const row = table.insertRow();
            const td = row.insertCell();
            td.colSpan = 7;
            td.className = 'rv-muted rv-no-rows';
            td.textContent = 'No hay llegadas en el intervalo seleccionado.';
        }
        for (const record of data.historial) {
            const row = table.insertRow();
            const output = record.salida === null ? 'Pendiente' :
                hour(record.salida) + (record.salida.slice(0, 10) !== record.entrada.slice(0, 10) ? ' · ' + date(record.salida) : '');
            for (const text of [date(record.entrada), hour(record.entrada), output, record.turno || 'Sin turno', duration(record.segundos)]) {
                row.insertCell().textContent = text;
            }
            row.insertCell().append(badge(record.estado));
            const edit = create('button', 'rv-button rv-secondary rv-edit-button', 'Editar');
            edit.type = 'button';
            edit.addEventListener('click', () => openAdjustment(record));
            row.insertCell().append(edit);
        }
        set('pageText', 'Página ' + pages.pagina + ' de ' + pages.paginas);
        el('prevPage').disabled = pages.pagina <= 1;
        el('nextPage').disabled = pages.pagina >= pages.paginas;
    }

    function render(data) {
        current = data;
        renderProfile(data);
        renderHours(data);
        renderWeek(data);
        renderHistory(data);
        el('reviewDetails').hidden = false;
        el('reviewEmpty').hidden = true;
    }

    async function loadReview(params) {
        if (selected === null) return;
        const serial = ++request;
        controller?.abort();
        controller = new AbortController();
        set('reviewStatus', 'Cargando información...');
        el('reviewStatus').classList.remove('rv-error');
        el('reviewDetails').setAttribute('aria-busy', 'true');
        try {
            const data = await getJSON(API.review, { id_empleado: selected, ...params }, controller.signal);
            if (serial !== request) return false;
            render(data);
            set('reviewStatus', '');
            return true;
        } catch (error) {
            if (serial !== request || error.name === 'AbortError') return false;
            set('reviewStatus', error.message || 'No fue posible cargar la revisión.');
            el('reviewStatus').classList.add('rv-error');
            return false;
        } finally {
            if (serial === request) el('reviewDetails').setAttribute('aria-busy', 'false');
        }
    }

    function filters(page = 1) {
        const from = el('dateFrom').value;
        const to = el('dateTo').value;
        if (!from || !to || from > to) {
            set('reviewStatus', 'Selecciona un intervalo de fechas válido.');
            el('reviewStatus').classList.add('rv-error');
            return;
        }
        loadReview({ desde: from, hasta: to, pagina: page });
    }

    function openAdjustment(record) {
        if (savingAdjustment || !current || el('reviewDetails').getAttribute('aria-busy') === 'true') return;
        editing = {
            id: record.id_llegada,
            employee: current.empleado.id_empleado,
            entry: record.entrada,
            exit: record.salida,
            range: {
                desde: current.paginacion.desde,
                hasta: current.paginacion.hasta,
                pagina: current.paginacion.pagina
            }
        };
        el('adjustForm').reset();
        set('adjustEmployee', current.empleado.nombre + ' · Registro #' + record.id_llegada);
        el('adjustEntry').value = record.entrada.replace(' ', 'T');
        el('adjustExit').value = record.salida ? record.salida.replace(' ', 'T') : '';
        set('adjustMessage', '');
        el('attendanceModal').showModal();
    }

    function closeAdjustment() {
        if (!savingAdjustment) el('attendanceModal').close();
    }

    async function saveAdjustment(event) {
        event.preventDefault();
        if (!editing || savingAdjustment) return;
        const reason = el('adjustReason').value.trim();
        const entry = el('adjustEntry').value;
        const exit = el('adjustExit').value || null;
        if (!reason) {
            set('adjustMessage', 'Debes escribir el motivo del ajuste.');
            return;
        }
        if (exit && exit < entry) {
            set('adjustMessage', 'La salida no puede ser anterior a la entrada.');
            return;
        }
        const original = editing;
        savingAdjustment = true;
        el('saveAdjustment').disabled = true;
        el('cancelAdjustment').disabled = true;
        el('closeAdjustment').disabled = true;
        set('adjustMessage', '');
        let committed = false;
        try {
            const token = el('adjustForm').querySelector('[name="csrf_token"]').value;
            const response = await fetch(API.update, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    csrf_token: token,
                    id_llegada: original.id,
                    id_empleado: original.employee,
                    entrada: entry,
                    salida: exit,
                    entrada_original: original.entry,
                    salida_original: original.exit,
                    motivo: reason
                })
            });
            let result;
            try { result = await response.json(); }
            catch (error) { throw new Error('Respuesta inválida del servidor (HTTP ' + response.status + ').'); }
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.message || 'No se pudo guardar el ajuste.');
            }
            committed = true;
            el('attendanceModal').close();
            if (String(selected) === String(original.employee)) {
                const refreshed = await loadReview(original.range);
                if (String(selected) === String(original.employee)) {
                    if (refreshed) {
                        set('reviewStatus', result.message);
                    } else if (el('reviewStatus').classList.contains('rv-error')) {
                        set('reviewStatus', 'El ajuste se guardó. No se pudo actualizar la vista; consulta de nuevo el historial.');
                    }
                }
            }
        } catch (error) {
            if (committed) {
                set('reviewStatus', 'El ajuste se guardó. Actualiza el historial.');
            } else {
                set('adjustMessage', error.message || 'No se pudo confirmar la operación.');
            }
        } finally {
            savingAdjustment = false;
            el('saveAdjustment').disabled = false;
            el('cancelAdjustment').disabled = false;
            el('closeAdjustment').disabled = false;
            if (!el('attendanceModal').open) editing = null;
        }
    }

    el('adjustForm').addEventListener('submit', saveAdjustment);
    el('closeAdjustment').addEventListener('click', closeAdjustment);
    el('cancelAdjustment').addEventListener('click', closeAdjustment);
    el('attendanceModal').addEventListener('cancel', event => {
        if (savingAdjustment) event.preventDefault();
    });

    el('employeeSearch').addEventListener('input', renderEmployees);
    el('historyFilter').addEventListener('submit', e => { e.preventDefault(); filters(); });
    el('resetDates').addEventListener('click', () => loadReview({ pagina: 1 }));
    el('refreshReview').addEventListener('click', () => filters(current?.paginacion.pagina || 1));
    el('prevPage').addEventListener('click', () => { if (current && current.paginacion.pagina > 1) filters(current.paginacion.pagina - 1); });
    el('nextPage').addEventListener('click', () => { if (current && current.paginacion.pagina < current.paginacion.paginas) filters(current.paginacion.pagina + 1); });
    loadEmployees();
})();
