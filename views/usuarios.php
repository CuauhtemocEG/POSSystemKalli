<?php
require_once 'conexion.php';

$pdo = conexion();

// Obtener usuarios con sus roles
$usuarios = $pdo->query("
    SELECT u.*, r.nombre as rol_nombre 
    FROM usuarios u 
    JOIN roles r ON u.rol_id = r.id 
    ORDER BY u.creado_en DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Obtener roles para el formulario
$roles = $pdo->query("SELECT * FROM roles ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="max-w-6xl mx-auto py-6 px-4">
    <?php
    renderPageActions([
        'actions' => '<button onclick="showCreateUserModal()" class="app-header-action"><i class="bi bi-person-plus"></i><span>Nuevo usuario</span></button>'
    ]);
    ?>

    <!-- Estadísticas -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-gradient-to-br from-blue-500/10 to-blue-600/5 backdrop-blur-sm rounded-xl border border-blue-500/20 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-blue-400 text-xs font-medium mb-1">Total usuarios</p>
                    <h3 class="text-2xl font-bold text-white"><?= count($usuarios) ?></h3>
                </div>
                <div class="w-10 h-10 bg-blue-500/20 rounded-lg flex items-center justify-center">
                    <i class="bi bi-people text-blue-400"></i>
                </div>
            </div>
        </div>
        <div class="bg-gradient-to-br from-green-500/10 to-green-600/5 backdrop-blur-sm rounded-xl border border-green-500/20 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-green-400 text-xs font-medium mb-1">Activos</p>
                    <h3 class="text-2xl font-bold text-white">
                        <?= count(array_filter($usuarios, fn($u) => $u['activo'])) ?>
                    </h3>
                </div>
                <div class="w-10 h-10 bg-green-500/20 rounded-lg flex items-center justify-center">
                    <i class="bi bi-check-circle text-green-400"></i>
                </div>
            </div>
        </div>
        <div class="bg-gradient-to-br from-yellow-500/10 to-yellow-600/5 backdrop-blur-sm rounded-xl border border-yellow-500/20 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-yellow-400 text-xs font-medium mb-1">Meseros</p>
                    <h3 class="text-2xl font-bold text-white">
                        <?= count(array_filter($usuarios, fn($u) => $u['rol_nombre'] === 'mesero')) ?>
                    </h3>
                </div>
                <div class="w-10 h-10 bg-yellow-500/20 rounded-lg flex items-center justify-center">
                    <i class="bi bi-person-badge text-yellow-400"></i>
                </div>
            </div>
        </div>
        <div class="bg-gradient-to-br from-purple-500/10 to-purple-600/5 backdrop-blur-sm rounded-xl border border-purple-500/20 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-purple-400 text-xs font-medium mb-1">Administradores</p>
                    <h3 class="text-2xl font-bold text-white">
                        <?= count(array_filter($usuarios, fn($u) => $u['rol_nombre'] === 'administrador')) ?>
                    </h3>
                </div>
                <div class="w-10 h-10 bg-purple-500/20 rounded-lg flex items-center justify-center">
                    <i class="bi bi-shield-check text-purple-400"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla de usuarios -->
    <div class="bg-dark-700/30 backdrop-blur-xl rounded-2xl border border-dark-600/50 shadow-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-dark-600/50">
                <thead class="bg-dark-800/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Usuario
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Email
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Rol
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Estado
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Último Login
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">
                            Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-dark-600/40">
                    <?php foreach ($usuarios as $usuario): ?>
                    <tr class="hover:bg-dark-600/20 transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="w-10 h-10 bg-dark-600/60 rounded-full flex items-center justify-center">
                                    <i class="bi bi-person text-gray-300"></i>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-white">
                                        <?= htmlspecialchars($usuario['nombre_completo']) ?>
                                    </div>
                                    <div class="text-sm text-gray-400">
                                        @<?= htmlspecialchars($usuario['username']) ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-300"><?= htmlspecialchars($usuario['email']) ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                <?php
                                switch($usuario['rol_nombre']) {
                                    case 'administrador': echo 'bg-purple-500/15 text-purple-300 border border-purple-500/25'; break;
                                    case 'mesero': echo 'bg-blue-500/15 text-blue-300 border border-blue-500/25'; break;
                                    case 'cocinero': echo 'bg-orange-500/15 text-orange-300 border border-orange-500/25'; break;
                                    case 'bartender': echo 'bg-cyan-500/15 text-cyan-300 border border-cyan-500/25'; break;
                                    case 'cajero': echo 'bg-green-500/15 text-green-300 border border-green-500/25'; break;
                                    default: echo 'bg-gray-500/15 text-gray-300 border border-gray-500/25';
                                }
                                ?>">
                                <?= ucfirst($usuario['rol_nombre']) ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $usuario['activo'] ? 'bg-green-500/15 text-green-300 border border-green-500/25' : 'bg-red-500/15 text-red-300 border border-red-500/25' ?>">
                                <i class="bi bi-<?= $usuario['activo'] ? 'check-circle' : 'x-circle' ?> mr-1"></i>
                                <?= $usuario['activo'] ? 'Activo' : 'Inactivo' ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-400">
                            <?= $usuario['ultimo_login'] ? date('d/m/Y H:i', strtotime($usuario['ultimo_login'])) : 'Nunca' ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <div class="flex space-x-3">
                                <button onclick="editUser(<?= $usuario['id'] ?>)" 
                                        class="text-blue-400 hover:text-blue-300" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <button onclick="toggleUserStatus(<?= $usuario['id'] ?>)" 
                                        class="text-<?= $usuario['activo'] ? 'red' : 'green' ?>-400 hover:text-<?= $usuario['activo'] ? 'red' : 'green' ?>-300" title="<?= $usuario['activo'] ? 'Desactivar' : 'Activar' ?>">
                                    <i class="bi bi-<?= $usuario['activo'] ? 'lock' : 'unlock' ?>"></i>
                                </button>
                                <button onclick="resetPassword(<?= $usuario['id'] ?>)" 
                                        class="text-yellow-400 hover:text-yellow-300" title="Restablecer contraseña">
                                    <i class="bi bi-key"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal para crear/editar usuario -->
<div id="userModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden z-50">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="bg-dark-800 border border-dark-600/60 rounded-2xl shadow-2xl w-full max-w-md">
            <div class="px-6 py-4 border-b border-dark-600/50">
                <h3 class="text-lg font-semibold text-white" id="modalTitle">Nuevo Usuario</h3>
            </div>
            <form id="userForm" class="px-6 py-4 space-y-4">
                <input type="hidden" id="userId" name="user_id">
                
                <div>
                    <label class="block text-sm font-medium text-gray-300">Nombre Completo</label>
                    <input type="text" id="nombreCompleto" name="nombre_completo" required
                           class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-300">Usuario</label>
                    <input type="text" id="username" name="username" required
                           class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-300">Email</label>
                    <input type="email" id="email" name="email" required
                           class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-300">Rol</label>
                    <select id="rolId" name="rol_id" required
                            class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Seleccionar rol...</option>
                        <?php foreach ($roles as $rol): ?>
                        <option value="<?= $rol['id'] ?>"><?= ucfirst($rol['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div id="passwordFields">
                    <div>
                        <label class="block text-sm font-medium text-gray-300">Contraseña</label>
                        <input type="password" id="password" name="password"
                               class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-300">Confirmar Contraseña</label>
                        <input type="password" id="confirmPassword" name="confirm_password"
                               class="mt-1 block w-full bg-dark-700/60 border border-dark-600/60 rounded-md px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                
                <div class="flex items-center justify-end space-x-3 pt-4">
                    <button type="button" onclick="closeUserModal()" 
                            class="px-4 py-2 border border-dark-600/60 rounded-md text-gray-300 hover:bg-dark-700/60">
                        Cancelar
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function showCreateUserModal() {
    document.getElementById('modalTitle').textContent = 'Nuevo Usuario';
    document.getElementById('userForm').reset();
    document.getElementById('userId').value = '';
    document.getElementById('password').required = true;
    document.getElementById('confirmPassword').required = true;
    document.getElementById('userModal').classList.remove('hidden');
}

function editUser(userId) {
    // Implementar edición de usuario
    Swal.fire('Info', 'Funcionalidad de edición en desarrollo', 'info');
}

function toggleUserStatus(userId) {
    Swal.fire({
        title: '¿Estás seguro?',
        text: 'Esto cambiará el estado del usuario',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, cambiar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            // Implementar cambio de estado
            Swal.fire('Info', 'Funcionalidad en desarrollo', 'info');
        }
    });
}

function resetPassword(userId) {
    Swal.fire({
        title: '¿Resetear contraseña?',
        text: 'Se generará una nueva contraseña temporal',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, resetear',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            // Implementar reset de password
            Swal.fire('Info', 'Funcionalidad en desarrollo', 'info');
        }
    });
}

function closeUserModal() {
    document.getElementById('userModal').classList.add('hidden');
}

// Manejar envío del formulario
document.getElementById('userForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    
    if (password && password !== confirmPassword) {
        Swal.fire('Error', 'Las contraseñas no coinciden', 'error');
        return;
    }
    
    // Implementar envío del formulario
    Swal.fire('Info', 'Funcionalidad de guardado en desarrollo', 'info');
});

// Cerrar modal al hacer clic fuera
document.getElementById('userModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeUserModal();
    }
});
</script>
