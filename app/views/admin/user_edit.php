<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/User.php';

requireRole(['admin']);

$model = new User($pdo);
$departments = $model->getDepartments(false);
$roleProfiles = $model->getRoleProfiles(false);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user = $id > 0 ? $model->getById($id) : null;

if (!$user) {
  http_response_code(404);
  echo "Usuario no encontrado";
  exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $data = [
    'nombres' => $_POST['nombres'] ?? '',
    'apellidos' => $_POST['apellidos'] ?? '',
    'email' => $_POST['email'] ?? '',
    'role_id' => (int)($_POST['role_id'] ?? 0),
    'department_id' => (int)($_POST['department_id'] ?? 0),
  ];

  // password opcional
  if (!empty($_POST['password'])) {
    $data['password'] = (string)$_POST['password'];
  }

  // is_active opcional
  if (array_key_exists('is_active', $user)) {
    $data['is_active'] = isset($_POST['is_active']) ? 1 : 0;
  }

  $ok = $model->update($id, $data);
  if ($ok) {
    $success = "Usuario actualizado correctamente.";
    $user = $model->getById($id); // recargar
  } else {
    $errors[] = "No se pudo actualizar. Verifica email duplicado o campos vacíos.";
  }
}

$title = "Editar Usuario";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_admin.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-person-gear"></i> Editar usuario</h1>
        <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-users">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <?php foreach ($errors as $e): ?>
            <div><?= htmlspecialchars($e) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="card shadow-sm">
        <div class="card-body">
          <form method="post">
            <div class="row g-3">
              <div class="col-12 col-md-6">
                <label class="form-label">Nombres</label>
                <input class="form-control" name="nombres" required
                       value="<?= htmlspecialchars((string)$user['nombres']) ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Apellidos</label>
                <input class="form-control" name="apellidos" required
                       value="<?= htmlspecialchars((string)$user['apellidos']) ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Email</label>
                <input class="form-control" name="email" type="email" required
                       value="<?= htmlspecialchars((string)$user['email']) ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Perfil (rol configurable)</label>
                <select class="form-select" name="role_id" id="role_id" required>
                  <option value="">Selecciona un perfil</option>
                  <?php
                    $curRoleProfile = (string)($user['role_id'] ?? '');
                    foreach ($roleProfiles as $rp):
                      $rid = (string)($rp['id'] ?? '');
                  ?>
                    <option value="<?= (int)$rp['id'] ?>" data-system-role="<?= htmlspecialchars((string)($rp['system_role'] ?? 'end_user')) ?>" <?= ($curRoleProfile !== '' && $curRoleProfile === $rid) ? 'selected' : '' ?>>
                      <?= htmlspecialchars((string)$rp['name']) ?><?= ((int)($rp['is_active'] ?? 1) === 0) ? ' (inactivo)' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">El tipo de cuenta se define automáticamente según el perfil.</div>
              </div>

              <div class="col-12 col-md-3">
                <label class="form-label">Departamento</label>
                <select class="form-select" name="department_id" id="department_id">
                  <option value="">Sin departamento</option>
                  <?php
                    $curDept = (string)($user['department_id'] ?? '');
                    foreach ($departments as $d):
                      $did = (string)($d['id'] ?? '');
                  ?>
                    <option value="<?= (int)$d['id'] ?>" <?= ($curDept !== '' && $curDept === $did) ? 'selected' : '' ?>>
                      <?= htmlspecialchars((string)$d['name']) ?><?= ((int)($d['is_active'] ?? 1) === 0) ? ' (inactivo)' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">Obligatorio para Agente y Usuario final.</div>
              </div>

              <div class="col-12 col-md-3">
                <label class="form-label">Nueva contraseña (opcional)</label>
                <input class="form-control" name="password" type="password" placeholder="Dejar vacío para no cambiar">
              </div>

              <?php if (array_key_exists('is_active', $user)): ?>
                <div class="col-12">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active"
                           <?= ((int)$user['is_active'] === 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is_active">Usuario activo</label>
                  </div>
                </div>
              <?php endif; ?>

              <div class="col-12">
                <button class="btn btn-primary" type="submit">
                  <i class="bi bi-save"></i> Guardar cambios
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>

    </div>
  </div>
</main>

<script>
  (function () {
    const roleProfile = document.getElementById('role_id');
    const dept = document.getElementById('department_id');
    if (!roleProfile || !dept) return;

    const getSystemRole = () => {
      const selected = roleProfile.options[roleProfile.selectedIndex];
      if (!selected) return '';
      return (selected.getAttribute('data-system-role') || '').toLowerCase();
    };

    const syncDeptRequired = () => {
      const systemRole = getSystemRole();
      const required = systemRole === 'agent' || systemRole === 'end_user';
      dept.required = required;
      if (!required) {
        dept.setCustomValidity('');
        return;
      }
      if (dept.value === '') dept.setCustomValidity('Selecciona un departamento para este rol.');
      else dept.setCustomValidity('');
    };

    dept.addEventListener('change', () => dept.setCustomValidity(''));
    roleProfile.addEventListener('change', syncDeptRequired);
    syncDeptRequired();
  })();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
