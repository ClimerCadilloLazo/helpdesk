<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/User.php';

requireRole(['admin']);

$model = new User($pdo);

$errors = [];
$success = '';

$values = [
  'nombres' => '',
  'apellidos' => '',
  'email' => '',
  'role' => 'end_user',
  'is_active' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $values['nombres'] = (string)($_POST['nombres'] ?? '');
  $values['apellidos'] = (string)($_POST['apellidos'] ?? '');
  $values['email'] = (string)($_POST['email'] ?? '');
  $values['role'] = (string)($_POST['role'] ?? 'end_user');
  $values['is_active'] = isset($_POST['is_active']) ? 1 : 0;

  $password = (string)($_POST['password'] ?? '');

  $id = $model->create([
    'nombres' => $values['nombres'],
    'apellidos' => $values['apellidos'],
    'email' => $values['email'],
    'role' => $values['role'],
    'password' => $password,
    'is_active' => $values['is_active'],
  ]);

  if ($id > 0) {
    header('Location: ' . BASE_URL . '?route=admin-users');
    exit;
  } else {
    $errors[] = "No se pudo crear. Verifica campos, email válido y que no exista.";
  }
}

$title = "Nuevo Usuario";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_admin.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-person-plus"></i> Nuevo usuario</h1>
        <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-users">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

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
                <input class="form-control" name="nombres" required value="<?= htmlspecialchars($values['nombres']) ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Apellidos</label>
                <input class="form-control" name="apellidos" required value="<?= htmlspecialchars($values['apellidos']) ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label">Email</label>
                <input class="form-control" name="email" type="email" required value="<?= htmlspecialchars($values['email']) ?>">
              </div>

              <div class="col-12 col-md-3">
                <label class="form-label">Rol</label>
                <select class="form-select" name="role">
                  <?php foreach (['admin','agent','end_user'] as $r): ?>
                    <option value="<?= $r ?>" <?= $values['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-12 col-md-3">
                <label class="form-label">Contraseña</label>
                <input class="form-control" name="password" type="password" required>
              </div>

              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="is_active" id="is_active" <?= $values['is_active'] ? 'checked' : '' ?>>
                  <label class="form-check-label" for="is_active">Usuario activo</label>
                </div>
              </div>

              <div class="col-12">
                <button class="btn btn-primary" type="submit">
                  <i class="bi bi-save"></i> Crear usuario
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
