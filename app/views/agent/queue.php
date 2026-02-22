<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['agent']);

$model = new Ticket($pdo);

// Filtros (GET)
$filters = [
  'status'   => (string)($_GET['status'] ?? ''),
  'type'     => (string)($_GET['type'] ?? ''),
  'priority' => (string)($_GET['priority'] ?? ''),
];
$agentStatuses = ['new','open','in_progress','on_hold','resolved'];
if ($filters['status'] !== '' && !in_array($filters['status'], $agentStatuses, true)) {
  $filters['status'] = '';
}

// Mensaje flash por querystring (redirect del controller)
$flash = trim((string)($_GET['msg'] ?? ''));

// Traer tickets sin asignar
// Nota: tu modelo getUnassigned() NO acepta filtros, así que filtramos aquí (PHP).
$tickets = $model->getUnassigned();

if (!empty($tickets)) {
  $tickets = array_values(array_filter($tickets, function(array $t) use ($filters) {
    if (!in_array((string)($t['status'] ?? ''), ['new','open','in_progress','on_hold','resolved'], true)) return false;
    if ($filters['status'] !== '' && (string)($t['status'] ?? '') !== $filters['status']) return false;
    if ($filters['type'] !== '' && (string)($t['type'] ?? '') !== $filters['type']) return false;
    if ($filters['priority'] !== '' && (string)($t['priority'] ?? '') !== $filters['priority']) return false;
    return true;
  }));
}

$title = "Cola de Tickets (Sin asignar)";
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
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <h1 class="mb-0"><i class="bi bi-inbox"></i> Cola de Tickets (Sin asignar)</h1>
      <div class="text-muted small">Aquí aparecen los tickets que aún no han sido asignados.</div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($flash !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($flash) ?></div>
      <?php endif; ?>

      <!-- Filtros -->
      <form method="get" action="<?= BASE_URL ?>" class="card mb-3">
        <input type="hidden" name="route" value="agent-queue">
        <div class="card-body">
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
              <label class="form-label">Estado</label>
              <select class="form-select" name="status">
                <option value="">(todos)</option>
                <?php foreach ($agentStatuses as $s): ?>
                  <option value="<?= $s ?>" <?= ($filters['status'] === $s ? 'selected' : '') ?>>
                    <?= labelStatus($s) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-3">
              <label class="form-label">Tipo</label>
              <select class="form-select" name="type">
                <option value="">(todos)</option>
                <option value="incident" <?= ($filters['type'] === 'incident' ? 'selected' : '') ?>>Incidente</option>
                <option value="service_request"  <?= ($filters['type'] === 'service_request'  ? 'selected' : '') ?>>Solicitud</option>
              </select>
            </div>

            <div class="col-12 col-md-3">
              <label class="form-label">Prioridad</label>
              <select class="form-select" name="priority">
                <option value="">(todas)</option>
                <?php foreach (['low','medium','high','critical'] as $p): ?>
                  <option value="<?= $p ?>" <?= ($filters['priority'] === $p ? 'selected' : '') ?>>
                    <?= $p ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-3 d-flex gap-2">
              <button class="btn btn-primary w-100" type="submit">
                <i class="bi bi-funnel"></i> Filtrar
              </button>
              <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>?route=agent-queue">
                Limpiar
              </a>
            </div>
          </div>
        </div>
      </form>

      <!-- Tabla -->
      <div class="card">
        <div class="card-body table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Código</th>
                <th>Título</th>
                <th>Solicitante</th>
                <th>Prioridad</th>
                <th>Estado</th>
                <th>Creado</th>
                <th style="width:190px;">Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$tickets): ?>
                <tr>
                  <td colspan="7" class="text-center text-muted py-4">No hay tickets sin asignar.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($tickets as $t): ?>
                  <tr>
                    <td>
                      <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                        <?= htmlspecialchars((string)$t['code']) ?>
                      </a>
                    </td>
                    <td><?= htmlspecialchars((string)$t['title']) ?></td>
                    <td>
                      <?= htmlspecialchars(trim((string)($t['req_nombres'] ?? '') . ' ' . (string)($t['req_apellidos'] ?? ''))) ?>
                    </td>
                    <td><?= htmlspecialchars((string)$t['priority']) ?></td>
                    <td>
                      <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                        <?= htmlspecialchars(labelStatus((string)$t['status'])) ?>
                      </span>
                    </td>
                    <td><?= htmlspecialchars((string)$t['created_at']) ?></td>
                    <td class="d-flex gap-2">

                      <!-- ✅ Tomar ticket: va al ROUTE ticket-take -->
                      <form method="post" action="<?= BASE_URL ?>?route=ticket-take" class="d-inline">
                        <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">
                        <button class="btn btn-success btn-sm" type="submit">
                          <i class="bi bi-hand-index-thumb"></i> Tomar
                        </button>
                      </form>

                      <a class="btn btn-outline-primary btn-sm"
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
