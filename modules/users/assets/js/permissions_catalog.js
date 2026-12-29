(() => {

    'use strict';

    const API = '../apis/permissions_catalog.php';

    const el = id => document.getElementById(id);


    // ==========================================
    // PETICIONES AL BACKEND
    // ==========================================

    async function requestCatalog(method = 'GET', data = null) {

        const options = {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json'
            }
        };

        if (data !== null) {

            options.headers['Content-Type'] = 'application/json';

            options.body = JSON.stringify(data);

        }

        const response = await fetch(API, options);

        const result = await response.json();

        if (!response.ok || result.status !== 'success') {

            throw new Error(
                result.message || 'No se pudo obtener la información.'
            );

        }

        return result.data;

    }


    // ==========================================
    // CREAR ELEMENTOS HTML
    // ==========================================

    function create(tag, className = '', text = '') {

        const element = document.createElement(tag);

        if (className) {

            element.className = className;

        }

        element.textContent = text;

        return element;

    }


    // ==========================================
    // CARGAR CATÁLOGO
    // ==========================================

    async function loadPermissionCatalog() {

        try {

            const data = await requestCatalog();

            const permissions = data.permisos || [];

            const missing = data.faltantes || [];

            el('totalPermissions').textContent = permissions.length;

            el('reservedPermissions').textContent = permissions.filter(
                permission => Number(permission.reservado) === 1
            ).length;

            el('missingPermissions').textContent = missing.length;

            renderPermissionCatalog(permissions, missing);

            el('catalogMessage').textContent = missing.length
                ? `Hay ${missing.length} permisos pendientes de sincronizar.`
                : 'El catálogo oficial de permisos está completo.';

        } catch (error) {

            el('catalogMessage').textContent = error.message;

        }

    }


    // ==========================================
    // RENDERIZAR CATÁLOGO
    // ==========================================

    function renderPermissionCatalog(permissions, missing) {

        const container = el('permissionCatalog');

        container.replaceChildren();

        const groups = new Map();

        const all = [
            ...permissions.map(permission => ({
                ...permission,
                missing: false
            })),
            ...missing.map(permission => ({
                ...permission,
                missing: true
            }))
        ];


        // AGRUPAR PERMISOS

        all.forEach(permission => {

            if (!groups.has(permission.grupo)) {

                groups.set(permission.grupo, []);

            }

            groups.get(permission.grupo).push(permission);

        });


        // CREAR GRUPOS

        for (const [group, items] of groups) {

            const details = create(
                'details',
                'acl-catalog-group'
            );

            const summary = create(
                'summary',
                '',
                `${group} (${items.length})`
            );

            details.append(summary);


            // CREAR PERMISOS DEL GRUPO

            items.forEach(permission => {

                const row = create(
                    'div',
                    'acl-catalog-permission'
                );

                const info = create('div');

                info.append(

                    create(
                        'strong',
                        '',
                        permission.nombre
                    ),

                    create(
                        'small',
                        '',
                        permission.codigo
                    )

                );

                row.append(info);


                // PERMISO FALTANTE

                if (permission.missing) {

                    row.append(
                        create(
                            'span',
                            'acl-catalog-missing',
                            'Faltante'
                        )
                    );

                } else if (Number(permission.reservado) === 1) {

                    row.append(
                        create(
                            'span',
                            'acl-catalog-reserved',
                            'Reservado'
                        )
                    );

                }

                details.append(row);

            });

            container.append(details);

        }

    }


    // ==========================================
    // SINCRONIZAR PERMISOS
    // ==========================================

    async function syncPermissions() {

        const button = el('syncPermissions');

        if (!button) return;

        button.disabled = true;

        button.textContent = 'Sincronizando...';

        try {

            const data = await requestCatalog('POST', {

                csrf_token: el('aclCsrf').value

            });

            await loadPermissionCatalog();

            el('catalogMessage').textContent =
                `Creados: ${data.total_creados}. ` +
                `Actualizados: ${data.total_actualizados}. ` +
                `Sin cambios: ${data.total_sin_cambios}. ` +
                `Recarga la página para actualizar los formularios de permisos.`;

        } catch (error) {

            el('catalogMessage').textContent = error.message;

        } finally {

            button.disabled = false;

            button.textContent = 'Sincronizar permisos';

        }

    }


    // ==========================================
    // EVENTOS
    // ==========================================

    el('syncPermissions')?.addEventListener(
        'click',
        syncPermissions
    );

    loadPermissionCatalog();

})();