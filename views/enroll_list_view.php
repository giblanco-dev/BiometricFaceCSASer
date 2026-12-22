<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/Session.php';

Api\Session::start();
if (!Api\Session::isSupervisor()) {
    header('Location: login_supervisor.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrolamiento Facial - SER</title>
    <link rel="shortcut icon" href="../static/img/favicon.png" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        .bg-institucional { background-color: #12495c; }
        .text-institucional { color: #12495c; }
        .table-hover tbody tr:hover { background-color: #f8f9fa; }
        thead.bg-institucional th {
            background-color: #12495c !important;
            color: #ffffff !important;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .table-responsive {
            max-height: calc(100vh - 200px);
            overflow-y: auto;
        }
        .table {
            font-size: 12px;
        }
    </style>
</head>
<body class="bg-light">
    <div class="container-fluid mt-4 px-4">
        <div class="row mb-3 align-items-center">
            <div class="col-md-6">
                <h4 class="mb-0 text-institucional">Enrolamiento facial de colaboradores</h4>
                <form action="logout.php" method="post" class="small text-muted">
                    <?= htmlspecialchars(Api\Session::supervisorName()) ?>
                    <button type="submit" name="supervisor" value="1" class="btn btn-link btn-sm p-0 ms-2 align-baseline">Cerrar sesión</button>
                </form>
            </div>
            <div class="col-md-6 text-end">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" id="searchInput" class="form-control" placeholder="Buscar por nombre, puesto o ID...">
                    <button class="btn btn-outline-secondary" type="button" id="btnClear" style="display: none;" title="Limpiar búsqueda">
                        <i class="bi bi-x-lg"></i>
                    </button>
                    <button class="btn btn-primary" type="button" id="btnSearch" style="background-color: #12495c; border-color: #12495c;">Buscar</button>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body p-0 table-responsive">
                <table class="table table-striped table-hover mb-0 align-middle">
                    <thead class="bg-institucional text-white">
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Puesto</th>
                            <th>Huella</th>
                            <th>Registro Facial</th>
                            <th>Estado</th>
                            <th class="text-center">Opciones</th>
                        </tr>
                    </thead>
                    <tbody id="userTableBody">
                        <tr><td colspan="7" class="text-center py-4">Cargando datos...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const tbody = document.getElementById('userTableBody');
            const searchInput = document.getElementById('searchInput');
            const btnSearch = document.getElementById('btnSearch');
            const btnClear = document.getElementById('btnClear');
 
            const escapeHtml = (text) => String(text ?? '').replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);

            const fetchUsers = async (query = '') => {
                try {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4">Cargando datos...</td></tr>';
                    const response = await fetch(`../api/get_users_enroll.php?search=${encodeURIComponent(query)}`);
                    const json = await response.json();
                    
                    if (json.sessionExpired) {
                        window.location.href = 'login_supervisor.php';
                        return;
                    }
                    if (!json.success) {
                        throw new Error(json.error || 'Error desconocido');
                    }
 
                    renderTable(json.data);

                    if (query !== '') {
                        btnClear.style.display = 'inline-block';
                    } else {
                        btnClear.style.display = 'none';
                    }
                } catch (error) {
                    tbody.innerHTML = `<tr><td colspan="7" class="text-center text-danger py-4"><i class="bi bi-exclamation-triangle"></i> Error: ${escapeHtml(error.message)}</td></tr>`;
                }
            };

            const renderTable = (users) => {
                if (users.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No se encontraron colaboradores.</td></tr>';
                    return;
                }

                let html = '';
                users.forEach(user => {
                    const active = Boolean(Number(user.activo));
                    const hasFace = Boolean(Number(user.rostro));
                    const name = escapeHtml(user.nombre);

                    const badgeHuella = Number(user.huella)
                        ? '<span class="badge bg-info text-dark">Registrada</span>'
                        : '<span class="badge bg-secondary">Sin registro</span>';
                    const badgeFacial = hasFace
                        ? `<span class="badge bg-info text-dark">Registrado ${escapeHtml(user.rostro_fecha)}</span>`
                        : '<span class="badge bg-secondary">Sin registro</span>';
                    const badgeEstado = active
                        ? '<span class="badge bg-success">Activo</span>'
                        : '<span class="badge bg-danger">Baja</span>';

                    const btnText = hasFace ? 'Actualizar Rostro' : 'Enrolar Rostro';
                    const actionUrl = `enroll_view.php?userId=${encodeURIComponent(user.id)}&userName=${encodeURIComponent(user.nombre ?? '')}&hasFace=${hasFace ? '1' : '0'}`;

                    const eliminarItem = hasFace
                        ? `<li>
                               <button type="button" class="dropdown-item text-danger btn-delete-face" data-user="${user.id}" data-name="${name}">
                                   <i class="bi bi-trash"></i> Eliminar Registro Facial
                               </button>
                           </li>`
                        : '';

                    html += `
                        <tr>
                            <td><strong>${user.id}</strong></td>
                            <td>${name}</td>
                            <td>${escapeHtml(user.puesto || '-')}</td>
                            <td>${badgeHuella}</td>
                            <td>${badgeFacial}</td>
                            <td>${badgeEstado}</td>
                            <td class="text-center">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-gear"></i> Opciones
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a class="dropdown-item ${active ? '' : 'disabled'}" href="${actionUrl}" ${active ? '' : 'tabindex="-1" aria-disabled="true"'}>
                                                <i class="bi bi-person-bounding-box"></i> ${btnText}
                                            </a>
                                        </li>
                                        ${eliminarItem}
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    `;
                });

                tbody.innerHTML = html;
            };

            tbody.addEventListener('click', async (e) => {
                const btn = e.target.closest('.btn-delete-face');
                if (!btn) return;

                const userId = btn.dataset.user;
                const userName = btn.dataset.name;

                const result = await Swal.fire({
                    title: '¿Eliminar registro facial?',
                    text: `Se eliminará el registro facial de ${userName}. El usuario deberá enrolarse de nuevo.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                });

                if (!result.isConfirmed) return;

                try {
                    const response = await fetch('../api/reset_face.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ userId })
                    });
                    const json = await response.json();

                    if (!json.success) {
                        throw new Error(json.error || 'Error desconocido');
                    }

                    await Swal.fire({
                        title: 'Eliminado',
                        text: 'Registro facial eliminado correctamente',
                        icon: 'success',
                        confirmButtonColor: '#12495c'
                    });

                    fetchUsers(searchInput.value.trim());
                } catch (error) {
                    await Swal.fire({
                        title: 'Error',
                        text: error.message,
                        icon: 'error',
                        confirmButtonColor: '#12495c'
                    });
                }
            });

            btnSearch.addEventListener('click', () => {
                fetchUsers(searchInput.value.trim());
            });
 
            btnClear.addEventListener('click', () => {
                searchInput.value = '';
                fetchUsers('');
            });
 
            searchInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    fetchUsers(searchInput.value.trim());
                }
            });

            searchInput.addEventListener('input', () => {
                if (searchInput.value.trim() === '') {
                    btnClear.style.display = 'none';
                } else {
                    btnClear.style.display = 'inline-block';
                }
            });

            // Initial fetch
            fetchUsers();
        });
    </script>
</body>
</html>
