<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../core/flash.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['end_user']);

$model = new Ticket($pdo);
$tickets = $model->getByUser((int)$_SESSION['user']['id']);

$title = "Mis Tickets";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_user.php';

$flash = flash_get('user_tickets');

function badgeStatus(string $s): string {
  return match ($s) {
    'new' => 'primary',
    'open' => 'info',
    'in_progress' => 'warning',
    'on_hold' => 'secondary',
    'resolved' => 'success',
    'closed' => 'dark',
    default => 'secondary'
  };
}
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex justify-content-between align-items-center">
        <h1 class="mb-0"><i class="bi bi-list-ul"></i> Mis Tickets</h1>
        <a class="btn btn-primary" href="<?= BASE_URL ?>?route=user-ticket-new">
          <i class="bi bi-plus-circle"></i> Nuevo ticket
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
      <?php endif; ?>

      <div class="card shadow-sm">
        <div class="card-body table-responsive">

          <table class="table table-bordered table-hover align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:160px;">Código</th>
                <th>Título</th>
                <th style="width:120px;">Urgencia</th>
                <th style="width:140px;">Estado</th>
                <th style="width:180px;">Creado</th>
                <th style="width:110px;">Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$tickets): ?>
                <tr>
                  <td colspan="6" class="text-center text-muted py-4">
                    Aún no tienes tickets. Crea uno con “Nuevo ticket”.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($tickets as $t): ?>
                  <tr>
                    <td>
                      <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                        <?= htmlspecialchars($t['code']) ?>
                      </a>
                    </td>
                    <td><?= htmlspecialchars($t['title']) ?></td>
                    <td><?= htmlspecialchars($t['urgency']) ?></td>
                    <td>
                      <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                        <?= htmlspecialchars($t['status']) ?>
                      </span>
                    </td>
                    <td><?= htmlspecialchars($t['created_at']) ?></td>
                    <td>
                      <a class="btn btn-sm btn-outline-primary"
                         href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                        Ver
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

