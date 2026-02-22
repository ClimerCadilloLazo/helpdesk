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

$sla = $model->slaStatus($ticket);

// Solo admin/agent pueden cambiar estado
$role = (string)($_SESSION['user']['role'] ?? '');
$canManage = in_array($role, ['admin','agent'], true);
$isAdmin = ($role === 'admin');
$canReassign = in_array($role, ['admin','agent'], true);
$statusOptions = ($role === 'agent')
  ? ['new','open','in_progress','on_hold','resolved']
  : ['new','open','in_progress','on_hold','resolved','closed'];
$agents = $canReassign ? $model->getAgents() : [];

// Datos relacionados (si existen tablas)
$replies = $model->getReplies($id);
$activities = $model->getActivities($id);
$watchers = $model->getWatchers($id);
$attachments = $model->getAttachments($id);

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

function labelType(string $t): string {
  return match ($t) {
    'incident' => 'Incidente',
    'service_request', 'request' => 'Solicitud',
    default => $t
  };
}

function slaText(string $s): string {
  return match ($s) {
    'ok' => 'OK',
    'risk' => 'Riesgo',
    'overdue' => 'Vencido',
    default => 'N/A'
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
      <div class="card shadow-sm mb-3 hd-ticket-panel">
        <div class="card-body">
          <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start pb-2 border-bottom">
            <div>
              <h4 class="mb-1 fw-semibold"><?= htmlspecialchars((string)($ticket['title'] ?? '')) ?></h4>
              <div class="text-muted small">
                Creado: <?= htmlspecialchars((string)($ticket['created_at'] ?? '')) ?>
              </div>
            </div>

            <div class="text-end">
              <div class="mb-2 d-flex flex-wrap justify-content-end gap-1">
                <span class="badge bg-<?= badgeStatus((string)($ticket['status'] ?? 'new')) ?>">
                  <?= htmlspecialchars(labelStatus((string)($ticket['status'] ?? 'new'))) ?>
                </span>
                <span class="badge bg-secondary">
                  <?= htmlspecialchars((string)($ticket['priority'] ?? 'low')) ?>
                </span>
                <span class="badge bg-light text-dark border">
                  <?= htmlspecialchars(labelType((string)($ticket['type'] ?? 'incident'))) ?>
                </span>
              </div>

              <?php if ($canManage): ?>
                <form method="post" action="<?= BASE_URL ?>?route=ticket-status" class="d-flex gap-2 justify-content-end">
                  <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                  <select name="status" class="form-select form-select-sm" style="max-width: 180px;">
                    <?php foreach ($statusOptions as $s): ?>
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

              <?php if ($role === 'end_user' && (string)($ticket['status'] ?? '') === 'resolved'): ?>
                <div class="mt-2">
                  <div class="alert alert-warning py-2 px-3 mb-2 small text-start">
                    Este ticket está resuelto. Puedes aceptar la solución o rechazarla para reabrirlo.
                    Si no haces nada, se cerrará automáticamente según el tiempo de autocierre configurado.
                  </div>
                  <div class="d-flex flex-wrap gap-2 justify-content-end">
                    <form method="post" action="<?= BASE_URL ?>?route=ticket-resolve-decision" class="d-inline">
                      <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                      <input type="hidden" name="decision" value="accept">
                      <button class="btn btn-sm btn-success" type="submit">
                        <i class="bi bi-check2-circle"></i> Aceptar solución
                      </button>
                    </form>
                  </div>

                  <form method="post" action="<?= BASE_URL ?>?route=ticket-resolve-decision" class="mt-2">
                    <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                    <input type="hidden" name="decision" value="reject">
                    <div class="input-group input-group-sm">
                      <input type="text"
                             class="form-control"
                             name="reject_reason"
                             required
                             maxlength="500"
                             placeholder="Motivo para rechazar la solución (obligatorio)">
                      <button class="btn btn-outline-danger" type="submit">
                        <i class="bi bi-x-circle"></i> Rechazar solución
                      </button>
                    </div>
                  </form>

                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="row g-3">
            <div class="col-12 col-lg-6">
              <div class="hd-ticket-label">Solicitante</div>
              <div class="fw-semibold">
                <?= htmlspecialchars(trim((string)($ticket['req_nombres'] ?? '') . ' ' . (string)($ticket['req_apellidos'] ?? ''))) ?>
              </div>
              <div class="text-muted small"><?= htmlspecialchars((string)($ticket['req_email'] ?? '')) ?></div>
            </div>

            <div class="col-12 col-lg-6">
              <div class="hd-ticket-label">Asignado a</div>
              <?php if (!empty($ticket['ag_nombres']) || !empty($ticket['ag_apellidos'])): ?>
                <div class="fw-semibold">
                  <?= htmlspecialchars(trim((string)($ticket['ag_nombres'] ?? '') . ' ' . (string)($ticket['ag_apellidos'] ?? ''))) ?>
                </div>
                <div class="text-muted small"><?= htmlspecialchars((string)($ticket['ag_email'] ?? '')) ?></div>
              <?php else: ?>
                <div class="text-muted">Sin asignar</div>
              <?php endif; ?>

              <?php if ($canReassign): ?>
                <form method="post" action="<?= BASE_URL ?>?route=ticket-assign" class="d-flex gap-2 mt-2">
                  <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                  <select class="form-select form-select-sm" name="agent_id" required style="max-width: 260px;">
                    <?php if ($isAdmin): ?>
                      <option value="0" <?= empty($ticket['assigned_to']) ? 'selected' : '' ?>>Sin asignar</option>
                    <?php endif; ?>
                    <?php foreach ($agents as $ag): ?>
                      <?php $aid = (int)($ag['id'] ?? 0); ?>
                      <option value="<?= $aid ?>" <?= ((int)($ticket['assigned_to'] ?? 0) === $aid ? 'selected' : '') ?>>
                        <?= htmlspecialchars(trim((string)($ag['nombres'] ?? '') . ' ' . (string)($ag['apellidos'] ?? ''))) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-sm btn-outline-primary" type="submit">
                    <i class="bi bi-person-check"></i> <?= $isAdmin ? 'Asignar/Reasignar' : 'Reasignar' ?>
                  </button>
                </form>
              <?php endif; ?>
            </div>

            <div class="col-12 col-lg-6">
              <div class="hd-ticket-label">Observador(es)</div>
              <?php if (!$watchers): ?>
                <div class="text-muted">Sin observadores</div>
              <?php else: ?>
                <div class="d-flex flex-column gap-1">
                  <?php foreach ($watchers as $w): ?>
                    <div>
                      <span class="fw-semibold">
                        <?= htmlspecialchars(trim((string)($w['nombres'] ?? '') . ' ' . (string)($w['apellidos'] ?? ''))) ?>
                      </span>
                      <span class="badge bg-light text-dark border ms-1"><?= htmlspecialchars((string)($w['role'] ?? '')) ?></span>
                      <div class="text-muted small"><?= htmlspecialchars((string)($w['email'] ?? '')) ?></div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="col-12">
              <div class="hd-ticket-label">Descripción</div>
              <div class="hd-ticket-section p-3">
                <?= nl2br(htmlspecialchars((string)($ticket['description'] ?? ''))) ?>
              </div>
            </div>

            <div class="col-12">
              <div class="hd-ticket-label">Adjuntos</div>
              <div class="hd-ticket-section p-3">
                <?php if (!$attachments): ?>
                  <div class="text-muted">Sin adjuntos</div>
                <?php else: ?>
                  <div class="d-flex flex-column gap-2">
                    <?php foreach ($attachments as $a): ?>
                      <div class="d-flex align-items-center justify-content-between border rounded p-2">
                        <div>
                          <div class="fw-semibold"><?= htmlspecialchars((string)($a['file_name'] ?? 'archivo')) ?></div>
                          <div class="small text-muted">
                            <?= htmlspecialchars((string)($a['mime_type'] ?? 'application/octet-stream')) ?> •
                            <?= number_format(((int)($a['file_size'] ?? 0)) / 1024, 1) ?> KB
                          </div>
                        </div>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= BASE_URL ?>?route=ticket-attachment-download&id=<?= (int)$a['id'] ?>">
                          <i class="bi bi-download"></i> Descargar
                        </a>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <?php if ($role === 'end_user'): ?>
                  <hr>
                  <?php if (in_array((string)($ticket['status'] ?? ''), ['resolved', 'closed'], true)): ?>
                    <div class="alert alert-secondary mb-0 py-2">
                      No se pueden adjuntar archivos cuando el ticket está resuelto o cerrado.
                    </div>
                  <?php else: ?>
                    <form method="post" action="<?= BASE_URL ?>?route=ticket-attachment-upload" enctype="multipart/form-data">
                      <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
                      <label class="form-label fw-semibold">Agregar adjuntos</label>
                      <input class="form-control form-control-sm" type="file" name="attachments[]" multiple
                             accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                      <div class="form-text">Formatos permitidos: PDF, JPG, PNG. Máx 10MB por archivo.</div>
                      <button class="btn btn-sm btn-outline-primary mt-2" type="submit">
                        <i class="bi bi-paperclip"></i> Subir adjunto(s)
                      </button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </div>

            <div class="col-12">
              <div class="hd-ticket-label">SLA</div>
              <div class="hd-ticket-section p-3">
                <div class="row g-3">
                  <div class="col-12 col-lg-6">
                    <div class="small text-muted">Primera respuesta</div>
                    <div class="fw-semibold">
                      Límite: <?= htmlspecialchars((string)($ticket['due_response_at'] ?? ($sla['response_deadline'] ?? 'N/A'))) ?>
                    </div>
                    <span class="badge bg-<?= htmlspecialchars($model->slaBadge((string)($sla['response'] ?? 'ok'))) ?>">
                      <?= htmlspecialchars(slaText((string)($sla['response'] ?? 'ok'))) ?>
                    </span>
                  </div>

                  <div class="col-12 col-lg-6">
                    <div class="small text-muted">Resolución</div>
                    <div class="fw-semibold">
                      Límite: <?= htmlspecialchars((string)($ticket['due_resolve_at'] ?? ($sla['resolve_deadline'] ?? 'N/A'))) ?>
                    </div>
                    <span class="badge bg-<?= htmlspecialchars($model->slaBadge((string)($sla['resolve'] ?? 'ok'))) ?>">
                      <?= htmlspecialchars(slaText((string)($sla['resolve'] ?? 'ok'))) ?>
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Respuestas -->
      <div class="card shadow-sm mb-3 hd-ticket-panel">
        <div class="card-header">
          <h3 class="card-title mb-0"><i class="bi bi-chat-left-text"></i> Conversación</h3>
        </div>

        <div class="card-body">
          <?php if (!$replies): ?>
            <div class="text-muted">Aún no hay respuestas.</div>
          <?php else: ?>
            <div class="d-flex flex-column gap-3">
              <?php foreach ($replies as $r): ?>
                <div class="hd-ticket-conv p-3">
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
          <?php if ((string)($ticket['status'] ?? '') === 'closed'): ?>
            <div class="alert alert-secondary mb-0">
              Este ticket está cerrado. No se permiten nuevas respuestas.
            </div>
          <?php else: ?>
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
          <?php endif; ?>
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
