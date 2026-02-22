<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/User.php';

requireRole(['admin']);

$model = new User($pdo);

// acciones rápidas
$action = $_GET['action'] ?? '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($action === 'toggle' && $id > 0) {
  $model->toggle($id);
  header('Location: ' . BASE_URL . '?route=admin-users');
  exit;
}

if ($action === 'delete' && $id > 0) {
  // para borrar directo (sin confirmación) -> mejor usar user_delete.php
  $model->delete($id);
  header('Location: ' . BASE_URL . '?route=admin-users');
  exit;
}

// listado
$q = trim((string)($_GET['q'] ?? ''));
$roleFilter = trim((string)($_GET['role'] ?? ''));
if (!in_array($roleFilter, ['admin', 'agent', 'end_user'], true)) {
  $roleFilter = '';
}
$users = $model->getAll(500, $q, $roleFilter);

$title = "Usuarios (Admin)";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_admin.php';

$hasActive = isset($users[0]) && array_key_exists('is_active', $users[0]);
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-people"></i> Usuarios</h1>
        <a class="btn btn-primary" href="<?= BASE_URL ?>?route=admin-user-new">
          <i class="bi bi-person-plus"></i> Nuevo usuario
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <form class="row g-2 mb-3" method="get" action="<?= BASE_URL ?>">
        <input type="hidden" name="route" value="admin-users">
        <div class="col-12 col-md-5">
          <input class="form-control" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar por nombre, email, rol, departamento...">
        </div>
        <div class="col-12 col-md-3">
          <select class="form-select" name="role">
            <option value="">Todos los roles</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
            <option value="agent" <?= $roleFilter === 'agent' ? 'selected' : '' ?>>Agente</option>
            <option value="end_user" <?= $roleFilter === 'end_user' ? 'selected' : '' ?>>Usuario</option>
          </select>
        </div>
        <div class="col-12 col-md-auto d-flex gap-2">
          <button class="btn btn-outline-secondary" type="submit">
            <i class="bi bi-search"></i> Buscar
          </button>
          <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-users">
            Limpiar
          </a>
        </div>
      </form>

      <div class="card shadow-sm">
        <div class="card-body table-responsive">
          <table class="table table-hover table-bordered align-middle">
            <thead>
              <tr>
                <th>ID</th>
                <th>Nombres</th>
                <th>Apellidos</th>
                <th>Email</th>
                <th>Rol sistema</th>
                <th>Perfil</th>
                <th>Departamento</th>
                <th>Estado</th>
                <th style="width:220px;">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$users): ?>
                <tr>
                  <td colspan="9" class="text-center text-muted">No hay usuarios.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($users as $u): ?>
                  <?php
                    $uid = (int)$u['id'];
                    $active = (int)($u['is_active'] ?? 1);
                  ?>
                  <tr>
                    <td><?= $uid ?></td>
                    <td><?= htmlspecialchars((string)$u['nombres']) ?></td>
                    <td><?= htmlspecialchars((string)$u['apellidos']) ?></td>
                    <td><?= htmlspecialchars((string)$u['email']) ?></td>
                    <td><span class="badge bg-dark"><?= htmlspecialchars((string)$u['role']) ?></span></td>
                    <td>
                      <?php if (!empty($u['role_profile_name'])): ?>
                        <?= htmlspecialchars((string)$u['role_profile_name']) ?>
                        <?php if (array_key_exists('role_profile_active', $u) && (int)$u['role_profile_active'] === 0): ?>
                          <span class="badge bg-secondary ms-1">inactivo</span>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="text-muted">Sin perfil</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (!empty($u['department_name'])): ?>
                        <?= htmlspecialchars((string)$u['department_name']) ?>
                        <?php if (array_key_exists('department_active', $u) && (int)$u['department_active'] === 0): ?>
                          <span class="badge bg-secondary ms-1">inactivo</span>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="text-muted">Sin departamento</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (array_key_exists('is_active', $u)): ?>
                        <span class="badge bg-<?= $active ? 'success' : 'secondary' ?>">
                          <?= $active ? 'Activo' : 'Inactivo' ?>
                        </span>
                      <?php else: ?>
                        <span class="text-muted small">N/A</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <a class="btn btn-sm btn-outline-primary"
                         href="<?= BASE_URL ?>?route=admin-user-edit&id=<?= $uid ?>">
                        <i class="bi bi-pencil"></i> Editar
                      </a>

                      <?php if (array_key_exists('is_active', $u)): ?>
                        <a class="btn btn-sm btn-outline-warning"
                           href="<?= BASE_URL ?>?route=admin-users&action=toggle&id=<?= $uid ?>">
                          <i class="bi bi-toggle2-on"></i> Toggle
                        </a>
                      <?php endif; ?>

                      <a class="btn btn-sm btn-outline-danger"
                         href="<?= BASE_URL ?>?route=admin-user-delete&id=<?= $uid ?>">
                        <i class="bi bi-trash"></i>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
