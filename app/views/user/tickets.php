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

function labelStatus(string $s): string {
  return match ($s) {
    'new' => 'Nuevo',
    'open' => 'Abierto',
    'in_progress' => 'En proceso',
    'on_hold' => 'En espera',
    'resolved' => 'Resuelto',
    'closed' => 'Cerrado',
    default => $s
  };
}

function badgeUrgency(string $u): string {
  return match ($u) {
    'low' => 'success',
    'medium' => 'warning',
    'high' => 'danger',
    'critical' => 'dark',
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

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
          <div class="card shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
              <div>
                <div class="text-muted small">Total</div>
                <div class="fs-4 fw-bold"><?= count($tickets) ?></div>
              </div>
              <i class="bi bi-ticket-perforated fs-2 text-muted"></i>
            </div>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <div class="card shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
              <div>
                <div class="text-muted small">Abiertos/En proceso</div>
                <div class="fs-4 fw-bold">
                  <?=
                    count(array_filter($tickets, static fn(array $t): bool =>
                      in_array((string)($t['status'] ?? ''), ['open','in_progress','on_hold'], true)
                    ))
                  ?>
                </div>
              </div>
              <i class="bi bi-hourglass-split fs-2 text-muted"></i>
            </div>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <div class="card shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
              <div>
                <div class="text-muted small">Cerrados</div>
                <div class="fs-4 fw-bold">
                  <?= count(array_filter($tickets, static fn(array $t): bool => (string)($t['status'] ?? '') === 'closed')) ?>
                </div>
              </div>
              <i class="bi bi-check2-circle fs-2 text-muted"></i>
            </div>
          </div>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-body table-responsive">

          <table class="table table-bordered table-hover align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:160px;">Código</th>
                <th>Título</th>
                <th style="width:160px;">Solicitante</th>
                <th style="width:160px;">Agente asignado</th>
                <th style="width:120px;">Urgencia</th>
                <th style="width:140px;">Estado</th>
                <th style="width:170px;">Creado</th>
                <th style="width:170px;">Resuelto</th>
                <th style="width:170px;">Cerrado</th>
                <th style="width:110px;">Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$tickets): ?>
                <tr>
                  <td colspan="10" class="text-center text-muted py-4">
                    Aún no tienes tickets. Crea uno con “Nuevo ticket”.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($tickets as $t): ?>
                  <tr class="ticket-row" data-href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                    <td>
                      <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                        <?= htmlspecialchars($t['code']) ?>
                      </a>
                    </td>
                    <td>
                      <div class="fw-semibold"><?= htmlspecialchars((string)$t['title']) ?></div>
                      <div class="small text-muted"><?= htmlspecialchars((string)($t['type'] ?? 'incident')) ?></div>
                      <?php if ((int)($t['is_observer'] ?? 0) === 1): ?>
                        <span class="badge bg-info mt-1">Observador</span>
                      <?php else: ?>
                        <span class="badge bg-secondary mt-1">Solicitante</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?= htmlspecialchars(trim(((string)($t['req_nombres'] ?? '')) . ' ' . ((string)($t['req_apellidos'] ?? '')))) ?>
                    </td>
                    <td>
                      <?php if (!empty($t['ag_nombres']) || !empty($t['ag_apellidos'])): ?>
                        <?= htmlspecialchars(trim(((string)($t['ag_nombres'] ?? '')) . ' ' . ((string)($t['ag_apellidos'] ?? '')))) ?>
                      <?php else: ?>
                        <span class="text-muted">Sin asignar</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="badge bg-<?= badgeUrgency((string)$t['urgency']) ?>">
                        <?= htmlspecialchars((string)$t['urgency']) ?>
                      </span>
                    </td>
                    <td>
                      <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                        <?= htmlspecialchars(labelStatus((string)$t['status'])) ?>
                      </span>
                    </td>
                    <td><?= htmlspecialchars((string)($t['created_at'] ?? '')) ?></td>
                    <td>
                      <?php if (!empty($t['resolved_at'])): ?>
                        <?= htmlspecialchars((string)$t['resolved_at']) ?>
                      <?php else: ?>
                        <span class="text-muted">-</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (!empty($t['closed_at'])): ?>
                        <?= htmlspecialchars((string)$t['closed_at']) ?>
                      <?php else: ?>
                        <span class="text-muted">-</span>
                      <?php endif; ?>
                    </td>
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

<script>
  document.querySelectorAll('.ticket-row[data-href]').forEach((row) => {
    row.style.cursor = 'pointer';
    row.addEventListener('click', (e) => {
      const target = e.target;
      if (target.closest('a, button, input, select, textarea')) return;
      window.location.href = row.dataset.href;
    });
  });
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

