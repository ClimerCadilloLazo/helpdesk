<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../core/flash.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['end_user']);

$user = $_SESSION['user'];

$model = new Ticket($pdo);
$tickets = $model->getByUser((int)$user['id']);
$total = count($tickets);

$last = $tickets[0] ?? null;

$title = "Dashboard (Usuario)";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_user.php';

$flash = flash_get('user_dashboard');
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex justify-content-between align-items-center">
        <h1 class="mb-0"><i class="bi bi-speedometer2"></i> Dashboard (Usuario)</h1>
        <div class="text-muted small">
          <?= date('Y-m-d H:i') ?>
        </div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
      <?php endif; ?>

      <div class="row g-3">
        <div class="col-12 col-lg-4">
          <div class="card shadow-sm">
            <div class="card-body">
              <div class="d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Mis tickets</div>
                  <div class="fs-3 fw-bold"><?= (int)$total ?></div>
                </div>
                <div class="display-6 text-muted">
                  <i class="bi bi-ticket-perforated"></i>
                </div>
              </div>

              <div class="mt-3 d-flex gap-2">
                <a class="btn btn-primary w-100" href="<?= BASE_URL ?>?route=user-ticket-new">
                  <i class="bi bi-plus-circle"></i> Crear ticket
                </a>
                <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>?route=user-tickets">
                  <i class="bi bi-list-ul"></i> Ver mis tickets
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-8">
          <div class="card shadow-sm">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-person-circle"></i> Mi perfil</h3>
            </div>
            <div class="card-body">
              <div class="row g-2">
                <div class="col-12 col-md-6">
                  <div class="text-muted small">Nombres</div>
                  <div class="fw-semibold"><?= htmlspecialchars($user['nombres']) ?></div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="text-muted small">Apellidos</div>
                  <div class="fw-semibold"><?= htmlspecialchars($user['apellidos']) ?></div>
                </div>
                <div class="col-12">
                  <div class="text-muted small">Correo</div>
                  <div class="fw-semibold"><?= htmlspecialchars($user['email']) ?></div>
                </div>

                <div class="col-12 mt-3">
                  <div class="alert alert-light border mb-0">
                    <div class="fw-semibold mb-1">Último ticket</div>
                    <?php if (!$last): ?>
                      <div class="text-muted">Aún no registras tickets.</div>
                    <?php else: ?>
                      <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div>
                          <div class="small text-muted"><?= htmlspecialchars($last['code']) ?></div>
                          <div class="fw-semibold"><?= htmlspecialchars($last['title']) ?></div>
                        </div>
                        <div>
                          <a class="btn btn-sm btn-outline-primary"
                             href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$last['id'] ?>">
                            Ver detalle
                          </a>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>

              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

