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

$tickets = $model->getAll($filters);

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

      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <form class="row g-2" method="get" action="<?= BASE_URL ?>">
            <input type="hidden" name="route" value="agent-tickets">

            <div class="col-12 col-md-3">
              <select name="status" class="form-select">
                <option value="">Estado (todos)</option>
                <?php foreach (['new','open','in_progress','on_hold','resolved','closed'] as $s): ?>
                  <option value="<?= $s ?>" <?= ($filters['status']===$s?'selected':'') ?>><?= $s ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-3">
              <select name="type" class="form-select">
                <option value="">Tipo (todos)</option>
                <option value="incident" <?= ($filters['type']==='incident'?'selected':'') ?>>incident</option>
                <option value="service_request" <?= ($filters['type']==='service_request'?'selected':'') ?>>service_request</option>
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
                <th>Prioridad</th>
                <th>Estado</th>
                <th>Creado</th>
                <th style="width:90px;">Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($tickets as $t): ?>
                <tr>
                  <td>
                    <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                      <?= htmlspecialchars($t['code']) ?>
                    </a>
                  </td>
                  <td><?= htmlspecialchars($t['title']) ?></td>
                  <td><?= htmlspecialchars($t['req_nombres'].' '.$t['req_apellidos']) ?></td>
                  <td><?= htmlspecialchars($t['priority']) ?></td>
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

              <?php if (!$tickets): ?>
                <tr><td colspan="7" class="text-center text-muted">No tienes tickets asignados.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

