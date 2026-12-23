<style>
/* BOTONES DEL ENCABEZADO */

.page-header-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}


/* MODAL DE DEPARTAMENTOS */

.areas-modal {
    width: min(620px, calc(100% - 32px));
    max-width: 620px;
    max-height: 85vh;
    overflow-y: auto;
}

.areas-toolbar {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    padding: 16px 32px;
}

.areas-modal .table-container {
    max-height: 380px;
    overflow: auto;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
}

.areas-modal .data-table {
    width: 100%;
    border-collapse: collapse;
}

.areas-modal .data-table th {
    background: #f3f4f6;
    color: #4b5563;
    font-size: 12px;
    text-transform: uppercase;
    font-weight: 600;
    padding: 14px 16px;
    position: sticky;
    top: 0;
}

.areas-modal .data-table td {
    padding: 14px 16px;
    border-bottom: 1px solid #e5e7eb;
}

.areas-modal .data-table tr:last-child td {
    border-bottom: none;
}

.areas-modal .data-table tbody tr:hover {
    background: #f9fafb;
}

.areas-modal .data-table th:last-child {
    text-align: right;
}

.area-name {
    color: #1f2937;
    font-size: 14px;
    font-weight: 500;
}


/* ACCIONES */

.area-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
}


/* BOTONES EDITAR Y ELIMINAR */

.btn-area-edit,
.btn-area-delete {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border: 1px solid transparent;
    border-radius: 7px;
    font-size: 14px;
    cursor: pointer;
    transition: background 0.2s, border-color 0.2s;
}

.btn-area-edit {
    background: #f3f4f6;
    color: #374151;
}

.btn-area-edit:hover {
    background: #e5e7eb;
    border-color: #d1d5db;
}

.btn-area-delete {
    background: #fef2f2;
    color: #dc2626;
}

.btn-area-delete:hover {
    background: #fee2e2;
    border-color: #fecaca;
}

.btn-area-edit:focus-visible,
.btn-area-delete:focus-visible {
    outline: 2px solid #b91c1c;
    outline-offset: 2px;
}


/* FORMULARIO */

#areaFormModal {
    width: min(440px, calc(100% - 32px));
    max-width: 440px;
}

#areasMessage:empty,
#areaFormMessage:empty {
    display: none;
}

#areasMessage {
    margin-bottom: 14px;
    font-size: 13px;
}


/* RESPONSIVE */

@media (max-width: 600px) {

    .page-header-actions {
        width: 100%;
        gap: 8px;
    }

    .page-header-actions .btn {
        flex: 1;
        justify-content: center;
    }

    .areas-toolbar .btn {
        width: 100%;
        justify-content: center;
    }

}    
</style>


<!-- MODAL DEPARTAMENTOS -->
<dialog id="areasModal" class="modal areas-modal">

    <div class="modal-header">

        <h2>Departamentos</h2>

        <button
            type="button"
            id="btnCloseAreas"
            class="icon-button"
            aria-label="Cerrar departamentos"
        >
            <i class="fi fi-rr-cross"></i>
        </button>

    </div>

    <div class="areas-toolbar">

        <button
            type="button"
            id="btnNewArea"
            class="btn btn-primary"
        >
            <i class="fi fi-rr-plus"></i>
            Nuevo departamento
        </button>

    </div>

    <p id="areasMessage" class="status-message" role="status"></p>

    <div class="table-container">

        <table class="data-table">

            <thead>
                <tr>
                    <th>Departamento</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody id="areasTable">
                <!-- JavaScript renderiza los departamentos -->
            </tbody>

        </table>

    </div>

</dialog>


<!-- MODAL CREAR / EDITAR DEPARTAMENTO -->

<dialog id="areaFormModal" class="modal">

    <div class="modal-header">

        <h2 id="areaFormTitle">Nuevo departamento</h2>

        <button
            type="button"
            id="btnCloseAreaForm"
            class="icon-button"
            aria-label="Cerrar formulario"
        >
            <i class="fi fi-rr-cross"></i>
        </button>

    </div>

    <form id="areaForm">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrfToken()) ?>"
        >

        <input
            type="hidden"
            name="id_area"
            id="areaFormId"
            value=""
        >

        <div class="form-group">

            <label for="areaName">
                Nombre del departamento
            </label>

            <input
                type="text"
                id="areaName"
                name="nombre"
                placeholder="Ej. Recursos Humanos"
                maxlength="60"
                required
                autofocus
            >

        </div>

        <p
            id="areaFormMessage"
            class="form-error"
            role="alert"
        ></p>

        <div class="modal-footer">

            <button
                type="submit"
                id="btnSaveArea"
                class="btn btn-primary"
            >
                <i class="fi fi-rr-check"></i>
                <span id="areaSaveLabel">
                    Registrar departamento
                </span>
            </button>

        </div>

    </form>

</dialog>


<script>
    const DEPARTAMENT_API = '/registros/modules/employees/apis/';
    const AREA_ENDPOINTS = {
    list: DEPARTAMENT_API + 'get_areas.php',
    save: DEPARTAMENT_API + 'save_area.php',
    delete: DEPARTAMENT_API + 'delete_area.php'
};

const areasModal = document.getElementById('areasModal');
const areaFormModal = document.getElementById('areaFormModal');
const areaForm = document.getElementById('areaForm');
const saveAreaButton = document.getElementById('btnSaveArea');

let departments = [];
let areaRequestInProgress = false;


// OBTENER DEPARTAMENTOS

async function loadDepartments() {

    showAreasMessage('');

    const table = document.getElementById('areasTable');

    table.replaceChildren();

    const row = table.insertRow();
    const cell = row.insertCell();

    cell.colSpan = 2;
    cell.className = 'empty-table';
    cell.textContent = 'Cargando departamentos...';

    try {

        const response = await sendDataToServer(
            AREA_ENDPOINTS.list,
            {},
            'GET'
        );

        if (response.status !== 'success') {

            departments = [];

            renderDepartments();
            showAreasMessage(response.message);

            return false;
        }

        departments = response.data.areas;

        renderDepartments();

        return true;

    } catch (error) {

        departments = [];

        renderDepartments();

        showAreasMessage(
            'No se pudieron cargar los departamentos.'
        );

        return false;
    }
}


// RENDERIZAR TABLA

function renderDepartments() {

    const table = document.getElementById('areasTable');

    table.replaceChildren();

    if (departments.length === 0) {

        const row = table.insertRow();
        const cell = row.insertCell();

        cell.colSpan = 2;
        cell.className = 'empty-table';
        cell.textContent = 'No hay departamentos disponibles';

        return;
    }

    departments.forEach(area => {

        const row = table.insertRow();

        // Nombre del departamento.

        const nameCell = row.insertCell();

        nameCell.className = 'area-name';
        nameCell.textContent = area.nombre;

        // Acciones.

        const actionsCell = row.insertCell();

        const actions = document.createElement('div');

        actions.className = 'area-actions';

        // Botón editar.

        const editButton = document.createElement('button');

        editButton.type = 'button';
        editButton.className = 'btn-area-edit';
        editButton.title = 'Editar departamento';
        editButton.setAttribute('aria-label', 'Editar departamento');

        editButton.innerHTML = `
            <i class="fi fi-rr-pencil"></i>
        `;

        editButton.addEventListener('click', () => {
            openAreaForm(area);
        });

        // Botón eliminar.

        const deleteButton = document.createElement('button');

        deleteButton.type = 'button';
        deleteButton.className = 'btn-area-delete';
        deleteButton.title = 'Eliminar departamento';
        deleteButton.setAttribute('aria-label', 'Eliminar departamento');

        deleteButton.innerHTML = `
            <i class="fi fi-rr-trash"></i>
        `;

        deleteButton.addEventListener('click', () => {
            deleteDepartment(area);
        });

        actions.append(editButton, deleteButton);

        actionsCell.appendChild(actions);

    });
}


// ABRIR MODAL DE DEPARTAMENTOS

async function openAreasModal() {

    if (areaRequestInProgress) return;

    areasModal.showModal();

    await loadDepartments();
}


// ABRIR FORMULARIO CREAR / EDITAR

function openAreaForm(area = null) {

    if (areaRequestInProgress) return;

    areaForm.reset();

    showAreaFormMessage('');

    const idInput = document.getElementById('areaFormId');
    const nameInput = document.getElementById('areaName');
    const title = document.getElementById('areaFormTitle');
    const label = document.getElementById('areaSaveLabel');

    if (area !== null) {

        // Modo edición.

        idInput.value = area.id_area;
        nameInput.value = area.nombre;

        title.textContent = 'Editar departamento';
        label.textContent = 'Guardar cambios';

    } else {

        // Modo registro.

        idInput.value = '';
        nameInput.value = '';

        title.textContent = 'Nuevo departamento';
        label.textContent = 'Registrar departamento';

    }

    areaFormModal.showModal();

    nameInput.focus();
}


// REGISTRAR O ACTUALIZAR DEPARTAMENTO

async function saveDepartment(event) {

    event.preventDefault();

    if (areaRequestInProgress) return;

    areaRequestInProgress = true;
    saveAreaButton.disabled = true;

    showAreaFormMessage('');

    try {

        const response = await sendFormToServer(
            'areaForm',
            AREA_ENDPOINTS.save,
            'POST'
        );

        if (response.status !== 'success') {

            showAreaFormMessage(response.message);

            return;
        }

        areaForm.reset();

        areaFormModal.close();

        const updated = await loadDepartments();

        if (updated) {
            showAreasMessage(response.message);
        }

        // Actualizar también la tabla de empleados,
        // por si cambió el nombre de un departamento.

        await getEmployees();

        searchEmployees();

    } catch (error) {

        const message = 'No se pudo completar la operación. Actualiza el listado para comprobar los cambios.';

        if (areaFormModal.open) {
            showAreaFormMessage(message);
        } else {
            showAreasMessage(message);
        }

    } finally {

        areaRequestInProgress = false;
        saveAreaButton.disabled = false;

    }
}


// ELIMINAR DEPARTAMENTO

async function deleteDepartment(area) {

    if (areaRequestInProgress) return;

    const confirmed = window.confirm(
        `¿Deseas eliminar el departamento "${area.nombre}"?`
    );

    if (!confirmed) return;

    areaRequestInProgress = true;

    showAreasMessage('');

    try {

        const token = areaForm.querySelector(
            '[name="csrf_token"]'
        ).value;

        const response = await sendDataToServer(
            AREA_ENDPOINTS.delete,
            {
                id_area: area.id_area,
                csrf_token: token
            },
            'POST'
        );

        if (response.status !== 'success') {

            showAreasMessage(response.message);

            return;
        }

        const updated = await loadDepartments();

        if (updated) {
            showAreasMessage(response.message);
        }

        await getEmployees();

        searchEmployees();

    } catch (error) {

        showAreasMessage(
            'No se pudo completar la eliminación. Vuelve a abrir el listado para comprobar los cambios.'
        );

    } finally {

        areaRequestInProgress = false;

    }
}


// MENSAJES

function showAreasMessage(message) {

    document.getElementById('areasMessage')
        .textContent = message;
}

function showAreaFormMessage(message) {

    document.getElementById('areaFormMessage')
        .textContent = message;
}


// EVENTOS

document
    .getElementById('btnManageAreas')
    .addEventListener('click', openAreasModal);

document
    .getElementById('btnCloseAreas')
    .addEventListener('click', () => {

        if (!areaRequestInProgress) {
            areasModal.close();
        }

    });

document
    .getElementById('btnNewArea')
    .addEventListener('click', () => {
        openAreaForm();
    });

document
    .getElementById('btnCloseAreaForm')
    .addEventListener('click', () => {

        if (!areaRequestInProgress) {
            areaFormModal.close();
        }

    });

areaForm.addEventListener(
    'submit',
    saveDepartment
);


// Evitar cerrar los modales con ESC mientras
// se está registrando, editando o eliminando.

[areasModal, areaFormModal].forEach(modal => {

    modal.addEventListener('cancel', event => {

        if (areaRequestInProgress) {
            event.preventDefault();
        }

    });

});
</script>