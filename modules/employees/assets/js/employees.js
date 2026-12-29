'use strict';

const EMPLOYEES_API = '/registros/modules/employees/apis/';
const EMPLOYEE_ENDPOINTS = {
    list: EMPLOYEES_API + 'get_employees.php',
    areas: EMPLOYEES_API + 'get_areas.php',
    shifts: EMPLOYEES_API + 'get_shifts.php',
    save: EMPLOYEES_API + 'save_employee.php',
    update: EMPLOYEES_API + 'update_employee.php',
    status: EMPLOYEES_API + 'set_employee_status.php',
    branches: EMPLOYEES_API + 'get_branches.php',
    saveBranch: EMPLOYEES_API + 'save_branch.php'
};

let employees = [];
let employeeBusy = false;
const employeeModal = document.getElementById('employeeModal');
const qrModal = document.getElementById('qrModal');
const employeeForm = document.getElementById('employeeForm');
const saveButton = document.getElementById('btnSaveEmployee');

async function getEmployees() {
    try {
        const response = await sendDataToServer(EMPLOYEE_ENDPOINTS.list, {}, 'GET');
        if (response.status !== 'success') throw new Error(response.message || 'No se pudieron obtener los empleados.');
        employees = response.data.employees;
        searchEmployees();
        renderStatistics();
        return true;
    } catch (error) {
        showMessage(error.message || 'No se pudo cargar el listado de empleados.');
        return false;
    }
}

function employeeAction(label, icon, css, callback) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn ' + css;
    const i = document.createElement('i');
    i.className = icon;
    i.setAttribute('aria-hidden', 'true');
    button.append(i, document.createTextNode(' ' + label));
    button.addEventListener('click', callback);
    return button;
}

function renderEmployees(list = employees) {
    const table = document.getElementById('employeesTable');
    table.replaceChildren();
    if (!list.length) {
        const cell = table.insertRow().insertCell();
        cell.colSpan = 7;
        cell.className = 'empty-table';
        cell.textContent = 'No se encontraron empleados';
        return;
    }
    for (const employee of list) {
        const row = table.insertRow();
        const active = Number(employee.activo) === 1;
        const key = document.createElement('span');
        key.className = 'emp-key';
        key.textContent = employee.clave;
        row.insertCell().append(key);
        const name = row.insertCell();
        name.className = 'emp-name';
        name.textContent = employee.nombre;
        row.insertCell().textContent = employee.area;
        row.insertCell().textContent = employee.sucursal || "Sin sucursal";
        const email = row.insertCell();
        email.className = employee.email ? '' : 'emp-muted';
        email.textContent = employee.email || 'Sin correo';
        const status = document.createElement('span');
        status.className = 'status-pill ' + (active ? 'is-active' : 'is-inactive');
        status.textContent = active ? 'Activo' : 'Inactivo';
        row.insertCell().append(status);

        const actions = document.createElement('div');
        actions.className = 'employee-row-actions';
        actions.append(
            employeeAction('Ver QR', 'fi fi-rr-qrcode', 'btn-ghost', () => {
                if (!employeeBusy) showEmployeeQR(employee.clave, employee.nombre);
            }),
            employeeAction('Descargar QR', 'fi fi-rr-download', 'btn-ghost', () => {
                if (!employeeBusy) downloadEmployeeQR(employee.clave, showMessage);
            }),
            employeeAction('Documentos y firma', 'fi fi-rr-folder-open', 'btn-ghost', () => {
                if (!employeeBusy && !employeeModal.open && !qrModal.open) openEmployeeDossier(employee);
            }),
            employeeAction('Editar', 'fi fi-rr-pencil', 'btn-ghost', () => openEmployeeModal(employee)),
            employeeAction(
                active ? 'Dar de baja' : 'Reactivar',
                active ? 'fi fi-rr-cross-circle' : 'fi fi-rr-check',
                active ? 'employee-deactivate' : 'employee-activate',
                () => changeEmployeeStatus(employee)
            )
        );
        row.insertCell().append(actions);
    }
}

async function getAreas() {
    const select = document.getElementById('id_area');
    select.replaceChildren(new Option('Selecciona un departamento', ''));
    const response = await sendDataToServer(EMPLOYEE_ENDPOINTS.areas, {}, 'GET');
    if (response.status !== 'success') throw new Error(response.message || 'No se pudieron cargar los departamentos.');
    const areas = response.data.areas;
    areas.forEach(area => select.add(new Option(area.nombre, area.id_area)));
    return areas.length > 0;
}

async function getShifts() {
    const select = document.getElementById('id_turno');
    select.replaceChildren(new Option('Selecciona un horario', ''));
    const response = await sendDataToServer(EMPLOYEE_ENDPOINTS.shifts, {}, 'GET');
    if (response.status !== 'success') throw new Error(response.message || 'No se pudieron cargar los horarios.');
    const shifts = response.data.shifts;
    shifts.forEach(shift => select.add(new Option(
        shift.nombre,
        shift.id_turno
    )));
    return shifts.length > 0;
}

async function openEmployeeModal(employee = null) {
    if (employeeBusy || employeeModal.open || qrModal.open) return;
    employeeBusy = true;
    const editing = employee !== null;
    employeeForm.reset();
    showFormMessage('');
    saveButton.disabled = true;
    document.getElementById('employeeId').value = editing ? employee.id_empleado : '';
    document.getElementById('employeeModalTitle').textContent = editing ? 'Editar empleado' : 'Nuevo empleado';
    document.getElementById('employeeSaveLabel').textContent = editing ? 'Guardar cambios' : 'Registrar empleado';
    document.getElementById('employeeShiftGroup').hidden = editing;
    document.getElementById('employeeShiftHelp').hidden = !editing;
    document.getElementById('employeeKeyHelp').hidden = !editing;
    const shiftSelect = document.getElementById('id_turno');
    shiftSelect.disabled = editing;
    shiftSelect.required = !editing;
    if (editing) {
        document.getElementById('clave').value = employee.clave;
        document.getElementById('nombre').value = employee.nombre;
        document.getElementById('email').value = employee.email || '';
        for (const field of ['fecha_ingreso', 'fecha_termina', 'horas_requeridas', 'institucion', 'escolaridad', 'observaciones']) {
            document.getElementById(field).value = employee[field] ?? '';
        }
        for (const field of ['expediente_entregado', 'seguro_medico_entregado', 'carta_escolar_entregada']) {
            document.getElementById(field).value = String(Number(employee[field]) === 1 ? 1 : 0);
        }
    }
    document.getElementById('id_sucursal').required = !editing || employee.id_sucursal != null;
    // No deshabilitar el select completo: debe seguir enviando el valor 1.
    for (const [field, count] of [['expediente_entregado','archivos_expediente'],
        ['seguro_medico_entregado','archivos_seguro'],['carta_escolar_entregada','archivos_carta']]) {
        const select = document.getElementById(field);
        const locked = editing && Number(employee[count]) > 0;
        select.options[0].disabled = Boolean(locked);
        if (locked) select.value = '1';
        document.getElementById(field + '_lock').hidden = !locked;
    }
    employeeModal.showModal();
    try {
        if (!await getAreas()) {
            showFormMessage('Primero debes registrar un departamento.');
            return;
        }
        if (!await loadEmployeeBranches(employee)) {
            showFormMessage('Primero registra una sucursal activa.');
            return;
        }
        if (editing) {
            const area = document.getElementById('id_area');
            area.value = employee.id_area;
            if (!area.value) {
                showFormMessage('Selecciona un departamento válido antes de guardar.');
                // Aun puede elegir un departamento existente.
            }
        } else if (!await getShifts()) {
            showFormMessage('Primero debes registrar un horario.');
            return;
        }
        saveButton.disabled = false;
    } catch (error) {
        showFormMessage(error.message || 'No se pudo cargar el formulario.');
    } finally {
        employeeBusy = false;
    }
}

async function saveEmployee(event) {
    event.preventDefault();
    if (employeeBusy || saveButton.disabled) return;
    const start = document.getElementById('fecha_ingreso').value;
    const end = document.getElementById('fecha_termina').value;
    if (start && end && end < start) {
        showFormMessage('La fecha de término no puede ser anterior a la fecha de ingreso.');
        return;
    }
    const editing = document.getElementById('employeeId').value !== '';
    const endpoint = editing ? EMPLOYEE_ENDPOINTS.update : EMPLOYEE_ENDPOINTS.save;
    employeeBusy = true;
    saveButton.disabled = true;
    showFormMessage('');
    try {
        const response = await sendFormToServer('employeeForm', endpoint, 'POST');
        if (response.status !== 'success') {
            showFormMessage(response.message || 'No se pudo guardar el empleado.');
            return;
        }
        const employee = response.data;
        employeeForm.reset();
        employeeModal.close();
        const loaded = await getEmployees();
        if (loaded) showMessage(response.message);
        if (!editing || employee.clave_modificada) {
            showEmployeeQR(employee.qr_content, employee.nombre);
        }
    } catch (error) {
        if (employeeModal.open) showFormMessage(error.message || 'No se pudo confirmar la operación.');
        else showMessage('Revisa el listado para comprobar si el empleado se guardó.');
    } finally {
        employeeBusy = false;
        saveButton.disabled = false;
    }
}

async function changeEmployeeStatus(employee) {
    if (employeeBusy || employeeModal.open || qrModal.open) return;
    const active = Number(employee.activo) === 1 ? 0 : 1;
    const confirmed = window.confirm(active === 0
        ? '¿Dar de baja a ' + employee.nombre + '? Se conservarán sus horarios y asistencias.'
        : '¿Reactivar a ' + employee.nombre + '? Volverá a poder registrar asistencias.');
    if (!confirmed) return;
    employeeBusy = true;
    showMessage('');
    try {
        const response = await sendDataToServer(EMPLOYEE_ENDPOINTS.status, {
            id_empleado: employee.id_empleado,
            activo: active,
            csrf_token: employeeForm.querySelector('[name="csrf_token"]').value
        }, 'POST');
        if (response.status !== 'success') {
            showMessage(response.message || 'No se pudo cambiar el estado.');
            return;
        }
        if (await getEmployees()) showMessage(response.message);
    } catch (error) {
        showMessage(error.message || 'No se pudo confirmar el cambio de estado.');
    } finally {
        employeeBusy = false;
    }
}

function searchEmployees() {
    const query = document.getElementById('searchEmployee').value.trim().toLowerCase();
    const filter = document.getElementById('filterEmployeeStatus').value;
    renderEmployees(employees.filter(employee =>
        (filter === 'all' || String(Number(employee.activo)) === filter) &&
        [employee.nombre, employee.clave, employee.area, employee.sucursal, employee.email].some(value =>
            String(value ?? '').toLowerCase().includes(query)
        )
    ));
}

function renderStatistics() {
    const total = employees.length;
    const active = employees.filter(employee => Number(employee.activo) === 1).length;
    document.getElementById('totalEmployees').textContent = total;
    document.getElementById('activeEmployees').textContent = active;
    document.getElementById('inactiveEmployees').textContent = total - active;
}

function showMessage(message) {
    document.getElementById('statusMessage').textContent = message;
}

function showFormMessage(message) {
    document.getElementById('employeeFormMessage').textContent = message;
}

function showEmployeeQR(clave, nombre) {
    if (typeof QRCode !== 'function') {
        showMessage('No se pudo cargar el generador QR.');
        return;
    }
    document.getElementById('qrDownloadMessage').textContent = '';
    const container = document.getElementById('employeeQRCode');
    container.replaceChildren();
    document.getElementById('qrEmployeeName').textContent = nombre;
    document.getElementById('qrEmployeeKey').textContent = clave;
    new QRCode(container, {
        text: String(clave), width: 220, height: 220,
        colorDark: '#000000', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
    if (!qrModal.open) qrModal.showModal();
}

// Generar el mismo contenido QR original con un tamaño mayor y margen blanco
// de seguridad. No se envía la clave a otro servicio.
function downloadEmployeeQR(clave, feedback) {
    try {
        if (typeof QRCode !== 'function') throw new Error('No se pudo cargar el generador QR.');
        const holder = document.createElement('div');
        new QRCode(holder, {
            text: String(clave), width: 512, height: 512,
            colorDark: '#000000', colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
        const original = holder.querySelector('canvas');
        if (!original || !original.width || !original.height) {
            throw new Error('Este navegador no pudo generar la imagen PNG.');
        }
        const margin = 100;
        const canvas = document.createElement('canvas');
        canvas.width = original.width + margin * 2;
        canvas.height = original.height + margin * 2;
        const ctx = canvas.getContext('2d');
        if (!ctx) throw new Error('No se pudo preparar la imagen PNG.');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(original, margin, margin);
        const safeKey = String(clave).replace(/[^a-zA-Z0-9_-]/g, '_') || 'empleado';
        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = 'QR_' + safeKey + '.png';
        document.body.appendChild(link);
        link.click();
        link.remove();
        feedback('Imagen QR preparada para descargar.');
    } catch (error) {
        feedback(error.message || 'No se pudo descargar el código QR.');
    }
}

document.getElementById('btnDownloadQR').addEventListener('click', () => {
    downloadEmployeeQR(document.getElementById('qrEmployeeKey').textContent,
        message => { document.getElementById('qrDownloadMessage').textContent = message; });
});

document.getElementById('btnNewEmployee').addEventListener('click', () => openEmployeeModal());
document.getElementById('btnCancelEmployee').addEventListener('click', () => {
    if (!employeeBusy) employeeModal.close();
});
employeeModal.addEventListener('cancel', event => {
    if (employeeBusy) event.preventDefault();
});
document.getElementById('btnCloseQR').addEventListener('click', () => qrModal.close());
document.getElementById('searchEmployee').addEventListener('input', searchEmployees);
document.getElementById('filterEmployeeStatus').addEventListener('change', searchEmployees);
employeeForm.addEventListener('submit', saveEmployee);
getEmployees();

const branchEl = id => document.getElementById(id);
const branchesModal = branchEl('branchesModal');
const branchFormModal = branchEl('branchFormModal');
let branchesBusy = false;
async function fetchBranches() {
    const response = await sendDataToServer(EMPLOYEE_ENDPOINTS.branches, {}, 'GET');
    if (response.status !== 'success') throw new Error(response.message || 'No se pudieron cargar las sucursales.');
    return response.data.branches;
}
async function loadEmployeeBranches(employee) {
    const select = branchEl('id_sucursal');
    select.replaceChildren(new Option(employee && employee.id_sucursal == null ? 'Sin sucursal' : 'Selecciona una sucursal', ''));
    const rows = await fetchBranches();
    rows.filter(b => Number(b.activo) === 1 ||
        (employee && String(b.id_sucursal) === String(employee.id_sucursal)))
        .forEach(b => select.add(new Option(b.nombre + (Number(b.activo) === 1 ? '' : ' (inactiva)'), b.id_sucursal)));
    select.value = employee && employee.id_sucursal ? String(employee.id_sucursal) : '';
    return select.options.length > 1 || Boolean(employee && employee.id_sucursal == null);
}
async function renderBranches() {
    const table = branchEl('branchesTable');
    table.replaceChildren();
    branchEl('branchesMessage').textContent = 'Cargando...';
    try {
        const rows = await fetchBranches();
        for (const branch of rows) {
            const row = table.insertRow();
            row.insertCell().textContent = branch.nombre;
            row.insertCell().textContent = Number(branch.activo) === 1 ? 'Activa' : 'Inactiva';
            row.insertCell().append(employeeAction('Editar', 'fi fi-rr-pencil', 'btn-ghost', () => openBranchForm(branch)));
        }
        if (!rows.length) {
            const cell = table.insertRow().insertCell();
            cell.colSpan = 3;
            cell.textContent = 'No hay sucursales registradas.';
        }
        branchEl('branchesMessage').textContent = '';
    } catch (error) {
        branchEl('branchesMessage').textContent = error.message || 'No se pudieron cargar las sucursales.';
    }
}
function openBranchForm(branch = null) {

    if (branchesBusy || branchFormModal.open) return;

    branchEl('branchForm').reset();

    branchEl('branchId').value =
        branch ? branch.id_sucursal : '';

    branchEl('branchTitle').textContent =
        branch ? 'Editar sucursal' : 'Nueva sucursal';

    branchEl('branchName').value =
        branch ? branch.nombre : '';

    branchEl('branchActive').value =
        branch ? String(branch.activo) : '1';


    // CARGAR ZONA HORARIA

    branchEl('branchTimezone').value =
        branch
            ? (branch.zona_horaria || 'America/Mexico_City')
            : 'America/Mexico_City';


    branchEl('branchFormMessage').textContent = '';

    branchFormModal.showModal();

}
branchEl('btnManageBranches').addEventListener('click', async () => {
    if (employeeBusy || branchesBusy || branchesModal.open) return;
    branchesModal.showModal();
    branchesBusy = true;
    try { await renderBranches(); } finally { branchesBusy = false; }
});
branchEl('btnCloseBranches').addEventListener('click', () => { if (!branchesBusy) branchesModal.close(); });
branchEl('btnNewBranch').addEventListener('click', () => openBranchForm());
branchEl('btnCloseBranchForm').addEventListener('click', () => { if (!branchesBusy) branchFormModal.close(); });
[branchesModal, branchFormModal].forEach(m => m.addEventListener('cancel', e => { if (branchesBusy) e.preventDefault(); }));
branchEl('branchForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (branchesBusy) return;
    branchesBusy = true;
    branchEl('btnSaveBranch').disabled = true;
    branchEl('branchFormMessage').textContent = '';
    try {
        const response = await sendFormToServer('branchForm', EMPLOYEE_ENDPOINTS.saveBranch, 'POST');
        if (response.status !== 'success') throw new Error(response.message || 'No se pudo guardar.');
        branchFormModal.close();
        await renderBranches();
        await getEmployees();
    } catch (error) {
        branchEl(branchFormModal.open ? 'branchFormMessage' : 'branchesMessage').textContent = error.message;
    } finally {
        branchesBusy = false;
        branchEl('btnSaveBranch').disabled = false;
    }
});
