<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/User.php';

requireRole(['admin']);

$model = new User($pdo);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user = $id > 0 ? $model->getById($id) : null;

if (!$user) {
  http_response_code(404);
  echo "Usuario no encontrado";
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $model->delete($id);
  header('Location: ' . BASE_URL . '?route=admin-users');
  exit;
}

$title = "Eliminar Usuario";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_admin.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-trash"></i> Eliminar usuario</h1>
        <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-users">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <div class="alert alert-warning">
        ¿Seguro que deseas eliminar a <b><?= htmlspecialchars($user['nombres'].' '.$user['apellidos']) ?></b>
        (<?= htmlspecialchars($user['email']) ?>)?
      </div>

      <form method="post">
        <button class="btn btn-danger" type="submit">
          <i class="bi bi-trash"></i> Sí, eliminar
        </button>
        <a class="btn btn-secondary" href="<?= BASE_URL ?>?route=admin-users">Cancelar</a>
      </form>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
