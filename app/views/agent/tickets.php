<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['agent']);

$model = new Ticket($pdo);

$filters = [
  'status' => $_GET['status'] ?? '',
  'type' => $_GET['type'] ?? '',
  'priority' => $_GET['priority'] ?? '',
  'assigned_to' => (int)$_SESSION['user']['id'], // SOLO mis tickets
];
$onlyReopened = (string)($_GET['reopened'] ?? '') === '1';
$agentStatuses = ['new','open','in_progress','on_hold','resolved'];
if ($filters['status'] !== '' && !in_array($filters['status'], $agentStatuses, true)) {
  $filters['status'] = '';
}

$tickets = $model->getAll($filters);
$tickets = array_values(array_filter($tickets, static function(array $t): bool {
  return in_array((string)($t['status'] ?? ''), ['new','open','in_progress','on_hold','resolved'], true);
}));
$ticketIds = array_map(static fn(array $t): int => (int)($t['id'] ?? 0), $tickets);
$reopenMap = $model->getRejectedReopenMap($ticketIds);
$reopenedCount = count(array_filter($reopenMap, static fn(bool $v): bool => $v));
if ($onlyReopened) {
  $tickets = array_values(array_filter($tickets, static fn(array $t): bool => !empty($reopenMap[(int)($t['id'] ?? 0)])));
}

$title = "Mis Tickets (Agente)";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_agent.php';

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

function labelType(string $t): string {
  return match ($t) {
    'incident' => 'Incidente',
    'service_request', 'request' => 'Solicitud',
    default => $t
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
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-inboxes"></i> Mis Tickets Asignados</h1>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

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
                <div class="text-muted small">En trabajo</div>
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
                <div class="text-muted small">Resueltos</div>
                <div class="fs-4 fw-bold">
                  <?= count(array_filter($tickets, static fn(array $t): bool => (string)($t['status'] ?? '') === 'resolved')) ?>
                </div>
              </div>
              <i class="bi bi-check2-circle fs-2 text-muted"></i>
            </div>
          </div>
        </div>
      </div>

      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <?php if ($reopenedCount > 0): ?>
            <div class="alert alert-warning d-flex align-items-center justify-content-between py-2">
              <div>
                <i class="bi bi-exclamation-triangle"></i>
                Tienes <b><?= (int)$reopenedCount ?></b> ticket(s) reabierto(s) por rechazo del usuario final.
              </div>
            </div>
          <?php endif; ?>

          <form class="row g-2" method="get" action="<?= BASE_URL ?>">
            <input type="hidden" name="route" value="agent-tickets">
            <?php if ($onlyReopened): ?>
              <input type="hidden" name="reopened" value="1">
            <?php endif; ?>

            <div class="col-12 col-md-3">
              <select name="status" class="form-select">
                <option value="">Estado (todos)</option>
                <?php foreach ($agentStatuses as $s): ?>
                  <option value="<?= $s ?>" <?= ($filters['status']===$s?'selected':'') ?>><?= labelStatus($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-3">
              <select name="type" class="form-select">
                <option value="">Tipo (todos)</option>
                <option value="incident" <?= ($filters['type']==='incident'?'selected':'') ?>>Incidente</option>
                <option value="service_request" <?= ($filters['type']==='service_request'?'selected':'') ?>>Solicitud</option>
              </select>
            </div>

            <div class="col-12 col-md-3">
              <select name="priority" class="form-select">
                <option value="">Prioridad (todas)</option>
                <?php foreach (['low','medium','high','critical'] as $p): ?>
                  <option value="<?= $p ?>" <?= ($filters['priority']===$p?'selected':'') ?>><?= $p ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-3 d-flex gap-2">
              <button class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filtrar</button>
              <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>?route=agent-tickets">Limpiar</a>
            </div>
            <?php if ($onlyReopened): ?>
              <div class="col-12">
                <span class="badge bg-danger">Mostrando solo reabiertos por usuario</span>
              </div>
            <?php endif; ?>
          </form>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-body table-responsive">
          <table class="table table-hover table-bordered align-middle">
            <thead>
              <tr>
                <th>Código</th>
                <th>Título</th>
                <th>Solicitante</th>
                <th>Agente asignado</th>
                <th>Urgencia</th>
                <th>Estado</th>
                <th>Creado</th>
                <th>Resuelto</th>
                <th>Cerrado</th>
                <th style="width:90px;">Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($tickets as $t): ?>
                <tr class="ticket-row" data-href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                  <td>
                    <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                      <?= htmlspecialchars($t['code']) ?>
                    </a>
                  </td>
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars($t['title']) ?></div>
                    <div class="small text-muted"><?= htmlspecialchars(labelType((string)($t['type'] ?? 'incident'))) ?></div>
                  </td>
                  <td><?= htmlspecialchars($t['req_nombres'].' '.$t['req_apellidos']) ?></td>
                  <td>
                    <?php if (!empty($t['ag_nombres']) || !empty($t['ag_apellidos'])): ?>
                      <?= htmlspecialchars(trim(((string)$t['ag_nombres']) . ' ' . ((string)$t['ag_apellidos']))) ?>
                    <?php else: ?>
                      <span class="text-muted">Sin asignar</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="badge bg-<?= badgeUrgency((string)($t['urgency'] ?? 'low')) ?>">
                      <?= htmlspecialchars((string)($t['urgency'] ?? 'low')) ?>
                    </span>
                  </td>
                  <td>
                    <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                      <?= htmlspecialchars(labelStatus((string)$t['status'])) ?>
                    </span>
                    <?php if (!empty($reopenMap[(int)$t['id']])): ?>
                      <span class="badge bg-danger ms-1">Reabierto por usuario</span>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars($t['created_at']) ?></td>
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

              <?php if (!$tickets): ?>
                <tr><td colspan="10" class="text-center text-muted">No tienes tickets asignados.</td></tr>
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

