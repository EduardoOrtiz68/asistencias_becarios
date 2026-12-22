const EMPLOYEES_API = '/registros/modules/employees/apis/';

const EMPLOYEE_ENDPOINTS = {
    list: EMPLOYEES_API + 'get_employees.php',
    areas: EMPLOYEES_API + 'get_areas.php',
    save: EMPLOYEES_API + 'save_employee.php',
    shifts: EMPLOYEES_API + 'get_shifts.php',
};

let employees = [];
const employeeModal = document.getElementById('employeeModal');
const qrModal = document.getElementById('qrModal');
const employeeForm = document.getElementById('employeeForm');
const saveButton = document.getElementById('btnSaveEmployee');

async function getEmployees() {

    const response = await sendDataToServer(
        EMPLOYEE_ENDPOINTS.list,
        {},
        'GET'
    );

    if (response.status !== 'success') {
        showMessage(response.message);
        return;
    }

    employees = response.data.employees;

    renderEmployees();
    renderStatistics();
}

function renderEmployees(list = employees) {
    const table = document.getElementById('employeesTable');
    table.replaceChildren();

    if (list.length === 0) {
        const row = table.insertRow();
        const cell = row.insertCell();
        cell.colSpan = 6;
        cell.className = 'empty-table';
        cell.textContent = 'No se encontraron empleados';
        return;
    }

    list.forEach(employee => {
        const row = table.insertRow();
        const isActive = Number(employee.activo) === 1;

        const keyCell = row.insertCell();
        const keyBadge = document.createElement('span');
        keyBadge.className = 'emp-key';
        keyBadge.textContent = employee.clave;
        keyCell.appendChild(keyBadge);

        const nameCell = row.insertCell();
        nameCell.className = 'emp-name';
        nameCell.textContent = employee.nombre;

        const areaCell = row.insertCell();
        areaCell.textContent = employee.area;

        const emailCell = row.insertCell();
        emailCell.className = employee.email ? '' : 'emp-muted';
        emailCell.textContent = employee.email || 'Sin correo';

        const statusCell = row.insertCell();
        const statusPill = document.createElement('span');
        statusPill.className = `status-pill ${isActive ? 'is-active' : 'is-inactive'}`;
        statusPill.textContent = isActive ? 'Activo' : 'Inactivo';
        statusCell.appendChild(statusPill);

        const actionsCell = row.insertCell();
        const qrButton = document.createElement('button');
        qrButton.type = 'button';
        qrButton.className = 'btn btn-ghost';
        qrButton.innerHTML = '<i class="fi fi-rr-qrcode"></i> Ver QR';
        qrButton.addEventListener('click', () => {
            showEmployeeQR(employee.clave, employee.nombre);
        });
        actionsCell.appendChild(qrButton);
    });
}



async function getAreas() {

    const select = document.getElementById('id_area');

    select.replaceChildren(
        new Option('Selecciona un departamento', '')
    );

    const response = await sendDataToServer(
        EMPLOYEE_ENDPOINTS.areas,
        {},
        'GET'
    );

    if (response.status !== 'success') {

        throw new Error(response.message);

    }

    const areas = response.data.areas;

    areas.forEach(area => {

        select.add(
            new Option(area.nombre, area.id_area)
        );

    });

    return areas.length > 0;
}

async function saveEmployee(event) {

    event.preventDefault();

    if (saveButton.disabled) return;

    saveButton.disabled = true;

    showFormMessage('');

    try {

        const response = await sendFormToServer(
            'employeeForm',
            EMPLOYEE_ENDPOINTS.save,
            'POST'
        );

        if (response.status !== 'success') {

            showFormMessage(response.message);

            return;
        }

        const employee = response.data;

        employeeForm.reset();

        employeeModal.close();

        showMessage(response.message);

        // Generar automáticamente su QR.
        showEmployeeQR(
            employee.qr_content,
            employee.nombre
        );

        // Actualizar la lista sin recargar la página.
        await getEmployees();

    } finally {

        saveButton.disabled = false;

    }
}

function searchEmployees() {

    const search = document
        .getElementById('searchEmployee')
        .value
        .trim()
        .toLowerCase();

    const filteredEmployees = employees.filter(employee => {

        const name = employee.nombre.toLowerCase();
        const key = employee.clave.toLowerCase();
        const area = employee.area.toLowerCase();

        return (
            name.includes(search) ||
            key.includes(search) ||
            area.includes(search)
        );

    });

    renderEmployees(filteredEmployees);
}

function renderStatistics() {

    const total = employees.length;

    const active = employees.filter(
        employee => Number(employee.activo) === 1
    ).length;

    const inactive = total - active;

    document.getElementById('totalEmployees')
        .textContent = total;

    document.getElementById('activeEmployees')
        .textContent = active;

    document.getElementById('inactiveEmployees')
        .textContent = inactive;
}

function showMessage(message) {

    document.getElementById('statusMessage')
        .textContent = message;
}

function showFormMessage(message) {

    document.getElementById('employeeFormMessage')
        .textContent = message;
}

async function openEmployeeModal() {

    employeeForm.reset();

    showFormMessage('');

    saveButton.disabled = true;

    employeeModal.showModal();

    try {

        const hasAreas = await getAreas();

        const hasShifts = await getShifts();

        if (!hasAreas) {

            showFormMessage(
                'Primero debes registrar un departamento.'
            );

            return;
        }

        if (!hasShifts) {

            showFormMessage(
                'Primero debes registrar un horario.'
            );

            return;
        }

        saveButton.disabled = false;

    } catch (error) {

        showFormMessage(
            error.message || 'No se pudo cargar el formulario.'
        );

    }
}

function showEmployeeQR(clave, nombre) {

    const container = document.getElementById('employeeQRCode');

    if (typeof QRCode !== 'function') {
        showMessage('No se pudo cargar el generador QR');
        return;
    }

    // Eliminar el QR anterior.
    container.replaceChildren();

    document.getElementById('qrEmployeeName')
        .textContent = nombre;

    document.getElementById('qrEmployeeKey')
        .textContent = clave;

    // Generar un nuevo código QR.
    new QRCode(container, {
        text: String(clave),
        width: 220,
        height: 220,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });

    qrModal.showModal();
}


document
    .getElementById('btnNewEmployee')
    .addEventListener('click', openEmployeeModal);

document
    .getElementById('btnCancelEmployee')
    .addEventListener('click', () => {
        employeeModal.close();
    });

document
    .getElementById('btnCloseQR')
    .addEventListener('click', () => {
        qrModal.close();
    });

document
    .getElementById('searchEmployee')
    .addEventListener('input', searchEmployees);

employeeForm.addEventListener('submit', saveEmployee);




async function getShifts() {

    const select = document.getElementById('id_turno');

    select.replaceChildren(
        new Option('Selecciona un horario', '')
    );

    const response = await sendDataToServer(
        EMPLOYEE_ENDPOINTS.shifts,
        {},
        'GET'
    );

    if (response.status !== 'success') {

        throw new Error(response.message);

    }

    const shifts = response.data.shifts;

    shifts.forEach(shift => {

        const entrada = shift.hora_entrada.slice(0, 5);
        const salida = shift.hora_salida.slice(0, 5);

        const nombre = `${shift.nombre} (${entrada} - ${salida})`;

        select.add(
            new Option(nombre, shift.id_turno)
        );

    });

    return shifts.length > 0;
}


// Cargar empleados cuando se inicialice el módulo.
getEmployees();