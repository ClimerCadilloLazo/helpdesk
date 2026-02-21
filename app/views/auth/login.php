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

  $stmt = $pdo->prepare("SELECT id, role, nombres, apellidos, email, password_hash, is_active
                         FROM users WHERE email = ? LIMIT 1");
  $stmt->execute([$email]);
  $u = $stmt->fetch();

  if (!$u || (int)$u['is_active'] !== 1 || !password_verify($pass, $u['password_hash'])) {
    $error = "Credenciales incorrectas. Verifica correo y contraseña.";
  } else {
    $_SESSION['user'] = [
      'id' => (int)$u['id'],
      'role' => $u['role'],
      'nombres' => $u['nombres'],
      'apellidos' => $u['apellidos'],
      'email' => $u['email'],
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
  <div class="card hd-login-card">
    <div class="card-body p-4 p-md-5">

      <div class="text-center mb-4">
        <div class="d-flex justify-content-center mb-3">
          <div class="hd-login-icon">
            <i class="bi bi-life-preserver text-white" style="font-size:34px;"></i>
          </div>
        </div>

        <h1 class="hd-login-title">Mesa de Ayuda TI</h1>
        <p class="hd-login-subtitle">Sistema de Gestión de Tickets - ITIL</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= BASE_URL ?>?route=login" autocomplete="off" class="mb-3">
        <div class="mb-3">
          <label class="form-label">Correo Electrónico</label>
          <div class="hd-input-icon">
            <i class="bi bi-envelope"></i>
            <input class="form-control" type="email" name="email" placeholder="tu.correo@empresa.com" required>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Contraseña</label>
          <div class="hd-input-icon">
            <i class="bi bi-lock"></i>
            <input class="form-control" type="password" name="password" placeholder="••••••••" required>
          </div>
        </div>

        <button class="btn hd-btn-danger w-100 py-2">
          Iniciar Sesión
        </button>
      </form>

      <div class="p-3 rounded border" style="background:#eff6ff;border-color:#bfdbfe;">
        <div class="d-flex gap-2">
          <i class="bi bi-info-circle text-primary"></i>
          <div style="font-size:13px;color:#1e40af;">
            <div class="fw-semibold mb-2">Usuarios de prueba:</div>
            <div class="d-flex justify-content-between"><span class="fw-semibold">Administrador:</span><span>admin@demo.com</span></div>
            <div class="d-flex justify-content-between"><span class="fw-semibold">Agente:</span><span>agent@demo.com</span></div>
            <div class="d-flex justify-content-between"><span class="fw-semibold">Usuario:</span><span>user@demo.com</span></div>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

