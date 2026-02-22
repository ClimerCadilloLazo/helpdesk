<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/User.php';

requireRole(['admin', 'agent', 'end_user']);

$model = new User($pdo);
$sessionUser = $_SESSION['user'] ?? [];
$userId = (int)($sessionUser['id'] ?? 0);
$role = (string)($sessionUser['role'] ?? '');

if ($userId <= 0) {
  header('Location: ' . BASE_URL . '?route=login');
  exit;
}

$dbUser = $model->getById($userId);
if (!$dbUser) {
  http_response_code(404);
  echo "Usuario no encontrado";
  exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $data = [
    'nombres' => (string)($_POST['nombres'] ?? ''),
    'apellidos' => (string)($_POST['apellidos'] ?? ''),
    'phone' => (string)($_POST['phone'] ?? ''),
    'language_code' => (string)($_POST['language_code'] ?? 'es'),
  ];

  $photoPath = (string)($dbUser['photo_path'] ?? '');
  if (!empty($_POST['remove_photo'])) {
    $photoPath = '';
  }

  if (!empty($_FILES['photo']['name'])) {
    $file = $_FILES['photo'];
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
      $errors[] = 'No se pudo subir la foto.';
    } else {
      $tmp = (string)$file['tmp_name'];
      $size = (int)($file['size'] ?? 0);
      $mime = mime_content_type($tmp) ?: '';
      $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
      ];
      if (!isset($allowed[$mime])) {
        $errors[] = 'Formato no permitido. Usa JPG, PNG o WEBP.';
      } elseif ($size <= 0 || $size > (2 * 1024 * 1024)) {
        $errors[] = 'La foto debe pesar máximo 2MB.';
      } else {
        $avatarDirFs = __DIR__ . '/../../../public/uploads/avatars';
        if (!is_dir($avatarDirFs)) {
          @mkdir($avatarDirFs, 0775, true);
        }
        if (!is_dir($avatarDirFs)) {
          $errors[] = 'No se pudo preparar la carpeta de fotos.';
        } else {
          $ext = $allowed[$mime];
          $fileName = 'u' . $userId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
          $destFs = $avatarDirFs . DIRECTORY_SEPARATOR . $fileName;
          if (!move_uploaded_file($tmp, $destFs)) {
            $errors[] = 'No se pudo guardar la foto.';
          } else {
            $photoPath = 'uploads/avatars/' . $fileName;
          }
        }
      }
    }
  }

  if (!$errors) {
    $data['photo_path'] = $photoPath;
    $ok = $model->updateOwnProfile($userId, $data);
    if ($ok) {
      $dbUser = $model->getById($userId) ?: $dbUser;
      $_SESSION['user']['nombres'] = (string)($dbUser['nombres'] ?? $_SESSION['user']['nombres']);
      $_SESSION['user']['apellidos'] = (string)($dbUser['apellidos'] ?? $_SESSION['user']['apellidos']);
      $_SESSION['user']['phone'] = (string)($dbUser['phone'] ?? '');
      $_SESSION['user']['language_code'] = (string)($dbUser['language_code'] ?? 'es');
      $_SESSION['user']['photo_path'] = (string)($dbUser['photo_path'] ?? '');
      $success = 'Perfil actualizado correctamente.';
    } else {
      $errors[] = 'No se pudo guardar el perfil. Verifica los datos.';
    }
  }
}

$title = 'Mi Perfil';
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
if ($role === 'agent') {
  require __DIR__ . '/../layouts/sidebar_agent.php';
} elseif ($role === 'admin') {
  require __DIR__ . '/../layouts/sidebar_admin.php';
} else {
  require __DIR__ . '/../layouts/sidebar_user.php';
}

$publicBase = rtrim(str_replace('\\', '/', dirname(BASE_URL)), '/');
if ($publicBase === '.' || $publicBase === '') {
  $publicBase = '';
}
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <h1 class="mb-0"><i class="bi bi-person-circle"></i> Mi perfil</h1>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">
      <?php if ($success !== ''): ?>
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
          <form method="post" enctype="multipart/form-data">
            <div class="row g-3">
              <div class="col-12 col-md-3">
                <label class="form-label">Foto de perfil</label>
                <div class="border rounded p-2 text-center">
                  <?php $photoPath = trim((string)($dbUser['photo_path'] ?? '')); ?>
                  <?php if ($photoPath !== ''): ?>
                    <img src="<?= htmlspecialchars($publicBase . '/' . ltrim($photoPath, '/')) ?>" alt="Foto perfil" class="img-fluid rounded" style="max-height:150px;">
                  <?php else: ?>
                    <div class="text-muted small py-5">Sin foto</div>
                  <?php endif; ?>
                </div>
                <input class="form-control mt-2" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                <div class="form-check mt-2">
                  <input class="form-check-input" type="checkbox" value="1" id="remove_photo" name="remove_photo">
                  <label class="form-check-label" for="remove_photo">Quitar foto actual</label>
                </div>
              </div>

              <div class="col-12 col-md-9">
                <div class="row g-3">
                  <div class="col-12 col-md-6">
                    <label class="form-label">Nombres</label>
                    <input class="form-control" name="nombres" required value="<?= htmlspecialchars((string)($dbUser['nombres'] ?? '')) ?>">
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label">Apellidos</label>
                    <input class="form-control" name="apellidos" required value="<?= htmlspecialchars((string)($dbUser['apellidos'] ?? '')) ?>">
                  </div>
                  <div class="col-12 col-md-6">
                    <label class="form-label">Usuario de acceso (email)</label>
                    <input class="form-control" readonly value="<?= htmlspecialchars((string)($dbUser['email'] ?? '')) ?>">
                    <div class="form-text">Este dato no se puede cambiar desde Mi perfil.</div>
                  </div>
                  <div class="col-12 col-md-3">
                    <label class="form-label">Teléfono</label>
                    <input class="form-control" name="phone" maxlength="30" value="<?= htmlspecialchars((string)($dbUser['phone'] ?? '')) ?>">
                  </div>
                  <div class="col-12 col-md-3">
                    <label class="form-label">Idioma</label>
                    <?php $lang = (string)($dbUser['language_code'] ?? 'es'); ?>
                    <select class="form-select" name="language_code">
                      <option value="es" <?= $lang === 'es' ? 'selected' : '' ?>>Español</option>
                      <option value="en" <?= $lang === 'en' ? 'selected' : '' ?>>English</option>
                      <option value="pt" <?= $lang === 'pt' ? 'selected' : '' ?>>Português</option>
                    </select>
                  </div>
                </div>
              </div>

              <div class="col-12">
                <button class="btn btn-primary" type="submit">
                  <i class="bi bi-save"></i> Guardar perfil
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
