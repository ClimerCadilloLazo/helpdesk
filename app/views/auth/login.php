<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../core/auth.php';

if (isLoggedIn()) {
  redirectByRole($_SESSION['user']['role']);
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';

  try {
    $stmt = $pdo->prepare("
      SELECT u.id, COALESCE(NULLIF(r.system_role, ''), u.role) AS role, u.role_id, u.nombres, u.apellidos, u.email, u.phone, u.language_code, u.photo_path, u.password_hash, u.is_active,
             r.name AS role_profile_name, r.permissions_json
      FROM users u
      LEFT JOIN roles r ON r.id = u.role_id
      WHERE u.email = ?
      LIMIT 1
    ");
    $stmt->execute([$email]);
    $u = $stmt->fetch();
  } catch (Throwable $e) {
    $stmt = $pdo->prepare("
      SELECT id, role, nombres, apellidos, email, password_hash, is_active
      FROM users
      WHERE email = ?
      LIMIT 1
    ");
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if ($u) {
      $u['role_id'] = 0;
      $u['role_profile_name'] = '';
      $u['permissions_json'] = null;
      $u['phone'] = '';
      $u['language_code'] = 'es';
      $u['photo_path'] = '';
    }
  }

  if (!$u || (int)$u['is_active'] !== 1 || !password_verify($pass, $u['password_hash'])) {
    $error = "Credenciales incorrectas. Verifica correo y contraseña.";
  } else {
    $permissions = [];
    if (!empty($u['permissions_json'])) {
      $decoded = json_decode((string)$u['permissions_json'], true);
      if (is_array($decoded)) {
        foreach ($decoded as $p) {
          $perm = trim((string)$p);
          if ($perm !== '') $permissions[] = $perm;
        }
        $permissions = array_values(array_unique($permissions));
      }
    }

    $_SESSION['user'] = [
      'id' => (int)$u['id'],
      'role' => $u['role'],
      'role_id' => (int)($u['role_id'] ?? 0),
      'role_profile_name' => (string)($u['role_profile_name'] ?? ''),
      'permissions' => $permissions,
      'nombres' => $u['nombres'],
      'apellidos' => $u['apellidos'],
      'email' => $u['email'],
      'phone' => (string)($u['phone'] ?? ''),
      'language_code' => (string)($u['language_code'] ?? 'es'),
      'photo_path' => (string)($u['photo_path'] ?? ''),
    ];
    redirectByRole($u['role']);
  }
}

/**
 * ✅ Activa modo LOGIN: head/footer no imprimen app-wrapper
 */
define('LAYOUT_LOGIN', true);

$title = "Iniciar sesión";
require __DIR__ . '/../layouts/head.php';
?>

<div class="hd-login-bg">
  <div class="hd-login-centered">
    <div class="hd-login-brand text-center mb-3">
      <div class="hd-login-brand-logo">
        <?php $loginLogo = trim(brand('login_logo_path', '')); ?>
        <?php if ($loginLogo !== ''): ?>
          <?php
            $relLogo = ltrim($loginLogo, '/');
            $absLogo = dirname(__DIR__, 3) . '/public/' . $relLogo;
            $logoVersion = is_file($absLogo) ? (string)filemtime($absLogo) : (string)time();
          ?>
          <img src="<?= htmlspecialchars($BASE_PATH . '/' . $relLogo . '?v=' . $logoVersion) ?>" alt="Logo">
        <?php else: ?>
          <i class="bi bi-life-preserver"></i>
        <?php endif; ?>
      </div>
      <h1 class="hd-login-title"><?= htmlspecialchars(brand('login_title', brand('app_name', 'Mesa de Ayuda TI'))) ?></h1>
      <p class="hd-login-subtitle"><?= htmlspecialchars(brand('login_subtitle', 'Bienvenido al sistema de atención y soporte')) ?></p>
    </div>

    <div class="hd-login-card">
      <div class="card-body p-4 p-md-5">
        <div class="text-center mb-4">
          <h2 class="hd-login-form-title">Inicia sesión con tu cuenta</h2>
          <p class="hd-login-form-subtitle">Usa tu correo y contraseña para acceder</p>
        </div>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="hd-login-form-wrap">
            <form method="post" action="<?= BASE_URL ?>?route=login" autocomplete="off" class="mb-3">
              <div class="mb-3">
                <label class="form-label">Usuario (correo)</label>
                <div class="hd-input-icon">
                  <i class="bi bi-envelope"></i>
                  <input class="form-control" type="email" name="email" placeholder="tu.correo@empresa.com" required>
                </div>
              </div>

              <div class="mb-3">
                <div class="d-flex justify-content-between">
                  <label class="form-label">Contraseña</label>
                  <span class="small text-muted">¿Olvidó su contraseña?</span>
                </div>
                <div class="hd-input-icon">
                  <i class="bi bi-lock"></i>
                  <input class="form-control" type="password" name="password" placeholder="••••••••" required>
                </div>
              </div>

              <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="remember_login">
                <label class="form-check-label text-muted" for="remember_login">Recuérdame</label>
              </div>

              <button class="btn hd-btn-danger w-100 py-2">
                <i class="bi bi-box-arrow-in-right me-1"></i> Iniciar sesión
              </button>
            </form>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

