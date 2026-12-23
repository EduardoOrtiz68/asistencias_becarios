(() => {
    'use strict';

    const API = '/registros/modules/schedules/apis/';
    const ENDPOINTS = {
        list: API + 'get_schedules.php',
        shift: API + 'save_shift.php',
        assignment: API + 'save_assignment.php'
    };

    const el = id => document.getElementById(id);
    const shiftModal = el('shiftModal');
    const assignmentModal = el('assignmentModal');
    let model = { turnos: [], empleados: [], asignaciones: [], hoy: '' };
    let busy = false;
    let loaded = false;

    const message = (id, text) => { el(id).textContent = text; };

    function state(a) {
        if (a.fecha_inicio > model.hoy) return 'future';
        if (a.fecha_fin && a.fecha_fin < model.hoy) return 'ended';
        return 'current';
    }

    function empty(table, columns, text) {
        const cell = table.insertRow().insertCell();
        cell.colSpan = columns;
        cell.className = 'empty-table';
        cell.textContent = text;
    }

    function cell(row, value) {
        const td = row.insertCell();
        td.textContent = value;
        return td;
    }

    function badge(row, value, kind) {
        const td = row.insertCell();
        const span = document.createElement('span');
        span.className = 'schedule-badge schedule-' + kind;
        span.textContent = value;
        td.appendChild(span);
    }

    function action(row, fn, employeeId = null) {
        const td = row.insertCell();
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-ghost';
        b.innerHTML = '<i class="fi fi-rr-pencil"></i> Editar';
        b.addEventListener('click', fn);
        td.appendChild(b);
        if (employeeId !== null) {
            const review = document.createElement('a');
            review.className = 'btn btn-ghost';
            review.textContent = 'Revisar asistencias';
            review.href = '/registros/modules/revision/views/index.php?id_empleado=' +
                encodeURIComponent(String(employeeId));
            td.appendChild(review);
        }
    }

    function time(value) {
        return value.endsWith(':00') ? value.slice(0, 5) : value;
    }

    function renderShifts() {
        const table = el('shiftsTable');
        table.replaceChildren();
        if (!model.turnos.length) return empty(table, 6, 'No hay turnos registrados.');
        model.turnos.forEach(s => {
            const row = table.insertRow();
            cell(row, s.nombre);
            cell(row, time(s.hora_entrada));
            cell(row, time(s.hora_salida) + (s.hora_salida < s.hora_entrada ? ' (+1 día)' : ''));
            cell(row, s.tolerancia + ' min');
            const active = Number(s.activo) === 1;
            badge(row, active ? 'Activo' : 'Inactivo', active ? 'current' : 'ended');
            action(row, () => openShift(s));
        });
    }

    function renderAssignments() {
        const table = el('assignmentsTable');
        table.replaceChildren();
        const search = el('searchSchedule').value.trim().toLowerCase();
        const filter = el('filterSchedule').value;
        const list = model.asignaciones.filter(a =>
            (filter === 'all' || state(a) === filter) &&
            [a.empleado, a.clave, a.turno].some(v => String(v).toLowerCase().includes(search))
        );
        if (!list.length) return empty(table, 7, 'No se encontraron asignaciones.');
        const labels = { current: 'Vigente', future: 'Próximo', ended: 'Finalizado' };
        list.forEach(a => {
            const row = table.insertRow();
            cell(row, a.empleado + ' · ' + a.clave);
            cell(row, a.turno);
            cell(row, time(a.hora_entrada) + ' – ' + time(a.hora_salida) +
                (a.hora_salida < a.hora_entrada ? ' (+1 día)' : ''));
            cell(row, a.fecha_inicio);
            cell(row, a.fecha_fin || 'Sin fecha fin');
            badge(row, labels[state(a)], state(a));
            action(row, () => openAssignment(a), a.id_empleado);
        });
    }

    function renderStats() {
        const employees = model.empleados.filter(e => Number(e.activo) === 1);
        const current = model.asignaciones.filter(a => state(a) === 'current');
        const assigned = new Set(current.map(a => String(a.id_empleado)));
        el('shiftCount').textContent = model.turnos.filter(s => Number(s.activo) === 1).length;
        el('currentCount').textContent = current.length;
        el('unassignedCount').textContent = employees.filter(e => !assigned.has(String(e.id_empleado))).length;
    }

    async function load() {
        message('scheduleMessage', 'Cargando horarios...');
        try {
            const response = await sendDataToServer(ENDPOINTS.list, {}, 'GET');
            if (response.status !== 'success') throw new Error(response.message || 'No se pudo cargar.');
            model = response.data;
            loaded = true;
            renderShifts();
            renderAssignments();
            renderStats();
            message('scheduleMessage', '');
            return true;
        } catch (error) {
            message('scheduleMessage', error.message || 'Error al cargar los horarios.');
            return false;
        }
    }

    function openShift(s = null) {
        if (busy) return;
        el('shiftForm').reset();
        el('shiftId').value = s ? s.id_turno : '';
        el('shiftTitle').textContent = s ? 'Editar turno' : 'Nuevo turno';
        el('shiftName').value = s ? s.nombre : '';
        el('shiftStart').value = s ? s.hora_entrada : '08:00';
        el('shiftEnd').value = s ? s.hora_salida : '17:00';
        el('shiftTolerance').value = s ? s.tolerancia : 10;
        el('shiftActive').value = s ? s.activo : '1';
        message('shiftMessage', '');
        shiftModal.showModal();
    }

    function openAssignment(a = null) {
        if (busy || !loaded) return;
        const employee = el('assignmentEmployee');
        const shift = el('assignmentShift');
        el('assignmentForm').reset();
        employee.replaceChildren(new Option('Selecciona un empleado', ''));
        shift.replaceChildren(new Option('Selecciona un turno', ''));
        model.empleados.filter(e => Number(e.activo) === 1 ||
            (a && String(e.id_empleado) === String(a.id_empleado)))
            .forEach(e => employee.add(new Option(e.nombre + ' · ' + e.clave, e.id_empleado)));
        model.turnos.filter(s => Number(s.activo) === 1 ||
            (a && String(s.id_turno) === String(a.id_turno)))
            .forEach(s => shift.add(new Option(s.nombre + ' (' + time(s.hora_entrada) + ' – ' + time(s.hora_salida) + ')', s.id_turno)));
        el('assignmentTitle').textContent = a ? 'Editar horario asignado' : 'Asignar horario';
        el('assignmentId').value = a ? a.id_asignacion : '';
        employee.value = a ? a.id_empleado : '';
        employee.disabled = Boolean(a);
        el('assignmentEmployeeId').value = employee.value;
        shift.value = a ? a.id_turno : '';
        el('assignmentStart').value = a ? a.fecha_inicio : model.hoy;
        el('assignmentEnd').value = a && a.fecha_fin ? a.fecha_fin : '';
        message('assignmentMessage', '');
        assignmentModal.showModal();
    }

    async function save(event, config) {
        event.preventDefault();
        if (busy) return;
        busy = true;
        const button = el(config.button);
        button.disabled = true;
        message(config.message, '');
        try {
            const response = await sendFormToServer(config.form, config.endpoint, 'POST');
            if (response.status !== 'success') {
                message(config.message, response.message || 'No se pudo guardar.');
                return;
            }
            config.modal.close();
            if (await load()) message('scheduleMessage', response.message);
        } catch (error) {
            message(config.modal.open ? config.message : 'scheduleMessage',
                error.message || 'No se pudo confirmar el registro.');
        } finally {
            busy = false;
            button.disabled = false;
        }
    }

    el('btnNewShift').addEventListener('click', () => openShift());
    el('btnNewAssignment').addEventListener('click', () => openAssignment());
    el('btnCloseShift').addEventListener('click', () => { if (!busy) shiftModal.close(); });
    el('btnCloseAssignment').addEventListener('click', () => { if (!busy) assignmentModal.close(); });
    [shiftModal, assignmentModal].forEach(m => m.addEventListener('cancel', e => { if (busy) e.preventDefault(); }));
    el('searchSchedule').addEventListener('input', renderAssignments);
    el('filterSchedule').addEventListener('change', renderAssignments);
    el('assignmentEmployee').addEventListener('change', e => {
        el('assignmentEmployeeId').value = e.currentTarget.value;
    });
    el('shiftForm').addEventListener('submit', e => save(e, {
        form: 'shiftForm', endpoint: ENDPOINTS.shift, button: 'btnSaveShift',
        message: 'shiftMessage', modal: shiftModal
    }));
    el('assignmentForm').addEventListener('submit', e => save(e, {
        form: 'assignmentForm', endpoint: ENDPOINTS.assignment, button: 'btnSaveAssignment',
        message: 'assignmentMessage', modal: assignmentModal
    }));
    load();
})();
