<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireLogin();

$model = new Ticket($pdo);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
  http_response_code(400);
  echo "Ticket inválido";
  exit;
}

$ticket = $model->getById($id);
if (!$ticket) {
  http_response_code(404);
  echo "Ticket no encontrado";
  exit;
}

// Solo admin/agent pueden cambiar estado
$role = (string)($_SESSION['user']['role'] ?? '');
$canManage = in_array($role, ['admin','agent'], true);

// Datos relacionados (si existen tablas)
$replies = $model->getReplies($id);
$activities = $model->getActivities($id);

$msg = trim((string)($_GET['msg'] ?? ''));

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
  return match($s) {
    'new' => 'Nuevo',
    'open' => 'Abierto',
    'in_progress' => 'En Proceso',
    'on_hold' => 'En Espera',
    'resolved' => 'Resuelto',
    'closed' => 'Cerrado',
    default => $s
  };
}

$title = "Ticket " . ($ticket['code'] ?? '');
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';

// Sidebar según rol
if ($role === 'admin') {
  require __DIR__ . '/../layouts/sidebar_admin.php';
} elseif ($role === 'agent') {
  require __DIR__ . '/../layouts/sidebar_agent.php';
} else {
  require __DIR__ . '/../layouts/sidebar_user.php';
}
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0">
          <i class="bi bi-ticket-perforated"></i>
          <?= htmlspecialchars((string)($ticket['code'] ?? 'TICKET')) ?>
        </h1>
        <div class="text-muted small"><?= date('Y-m-d H:i') ?></div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($msg !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <!-- Detalle Ticket -->
      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start">
            <div>
              <h4 class="mb-1"><?= htmlspecialchars((string)($ticket['title'] ?? '')) ?></h4>
              <div class="text-muted small">
                Creado: <?= htmlspecialchars((string)($ticket['created_at'] ?? '')) ?>
              </div>
            </div>

            <div class="text-end">
              <div class="mb-2">
                <span class="badge bg-<?= badgeStatus((string)($ticket['status'] ?? 'new')) ?>">
                  <?= htmlspecialchars(labelStatus((string)($ticket['status'] ?? 'new'))) ?>
                </span>
                <span class="badge bg-secondary">
                  <?= htmlspecialchars((string)($ticket['priority'] ?? 'low')) ?>
                </span>
                <span class="badge bg-light text-dark border">
                  <?= htmlspecialchars((string)($ticket['type'] ?? 'incident')) ?>
                </span>
              </div>

              <?php if ($canManage): ?>
                <form method="post" action="<?= BASE_URL ?>?route=ticket-status" class="d-flex gap-2 justify-content-end">
                  <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                  <select name="status" class="form-select form-select-sm" style="max-width: 180px;">
                    <?php foreach (['new','open','in_progress','on_hold','resolved','closed'] as $s): ?>
                      <option value="<?= $s ?>" <?= ((string)$ticket['status'] === $s ? 'selected' : '') ?>>
                        <?= labelStatus($s) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-primary" type="submit">
                    <i class="bi bi-arrow-repeat"></i> Cambiar
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>

          <hr>

          <div class="row g-3">
            <div class="col-12 col-lg-6">
              <div class="small text-muted mb-1">Solicitante</div>
              <div class="fw-semibold">
                <?= htmlspecialchars(trim((string)($ticket['req_nombres'] ?? '') . ' ' . (string)($ticket['req_apellidos'] ?? ''))) ?>
              </div>
              <div class="text-muted small"><?= htmlspecialchars((string)($ticket['req_email'] ?? '')) ?></div>
            </div>

            <div class="col-12 col-lg-6">
              <div class="small text-muted mb-1">Asignado a</div>
              <?php if (!empty($ticket['ag_nombres']) || !empty($ticket['ag_apellidos'])): ?>
                <div class="fw-semibold">
                  <?= htmlspecialchars(trim((string)($ticket['ag_nombres'] ?? '') . ' ' . (string)($ticket['ag_apellidos'] ?? ''))) ?>
                </div>
                <div class="text-muted small"><?= htmlspecialchars((string)($ticket['ag_email'] ?? '')) ?></div>
              <?php else: ?>
                <div class="text-muted">Sin asignar</div>
              <?php endif; ?>
            </div>

            <div class="col-12">
              <div class="small text-muted mb-1">Descripción</div>
              <div class="border rounded p-3 bg-light">
                <?= nl2br(htmlspecialchars((string)($ticket['description'] ?? ''))) ?>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Respuestas -->
      <div class="card shadow-sm mb-3">
        <div class="card-header">
          <h3 class="card-title mb-0"><i class="bi bi-chat-left-text"></i> Conversación</h3>
        </div>

        <div class="card-body">
          <?php if (!$replies): ?>
            <div class="text-muted">Aún no hay respuestas.</div>
          <?php else: ?>
            <div class="d-flex flex-column gap-3">
              <?php foreach ($replies as $r): ?>
                <div class="border rounded p-3">
                  <div class="d-flex justify-content-between">
                    <div class="fw-semibold">
                      <?= htmlspecialchars(trim((string)($r['nombres'] ?? '') . ' ' . (string)($r['apellidos'] ?? ''))) ?>
                      <span class="badge bg-light text-dark border ms-2"><?= htmlspecialchars((string)($r['role'] ?? '')) ?></span>
                    </div>
                    <div class="text-muted small"><?= htmlspecialchars((string)($r['created_at'] ?? '')) ?></div>
                  </div>
                  <div class="mt-2">
                    <?= nl2br(htmlspecialchars((string)($r['message'] ?? ''))) ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <hr>

          <!-- ✅ Formulario Responder (va por route ticket-reply) -->
          <form method="post" action="<?= BASE_URL ?>?route=ticket-reply">
            <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
            <div class="mb-2">
              <label class="form-label">Responder</label>
              <textarea name="message" class="form-control" rows="3" required></textarea>
            </div>
            <button class="btn btn-primary">
              <i class="bi bi-send"></i> Enviar
            </button>
          </form>
        </div>
      </div>

      <!-- Actividades -->
      <div class="card shadow-sm">
        <div class="card-header">
          <h3 class="card-title mb-0"><i class="bi bi-clock-history"></i> Actividad</h3>
        </div>
        <div class="card-body">
          <?php if (!$activities): ?>
            <div class="text-muted">Sin actividad registrada.</div>
          <?php else: ?>
            <ul class="list-group">
              <?php foreach ($activities as $a): ?>
                <li class="list-group-item d-flex justify-content-between align-items-start">
                  <div>
                    <div class="fw-semibold">
                      <?= htmlspecialchars((string)($a['action'] ?? 'Acción')) ?>
                    </div>
                    <div class="small text-muted">
                      <?= htmlspecialchars(trim((string)($a['nombres'] ?? '') . ' ' . (string)($a['apellidos'] ?? ''))) ?>
                      <?php if (!empty($a['from_status']) || !empty($a['to_status'])): ?>
                        • <?= htmlspecialchars((string)($a['from_status'] ?? '')) ?> → <?= htmlspecialchars((string)($a['to_status'] ?? '')) ?>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="text-muted small"><?= htmlspecialchars((string)($a['created_at'] ?? '')) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
