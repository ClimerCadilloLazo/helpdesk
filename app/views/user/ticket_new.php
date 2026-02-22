<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['end_user']);

$user = $_SESSION['user'] ?? [];

$model = new Ticket($pdo);
$categories = $model->getCategories();
$observerOptions = $model->getPotentialObserversForRequester((int)($user['id'] ?? 0));

// Mensaje desde redirect (?msg=...)
$msg = (string)($_GET['msg'] ?? '');
$msgType = 'info';
if ($msg !== '') {
  $m = mb_strtolower($msg);
  if (str_contains($m, 'correct')) $msgType = 'success';
  elseif (str_contains($m, 'no se pudo') || str_contains($m, 'inválid') || str_contains($m, 'completa')) $msgType = 'danger';
  elseif (str_contains($m, 'pero')) $msgType = 'warning';
}

// Sticky values (si vuelve por GET o si la vista se recarga)
$old = [
  'type' => (string)($_POST['type'] ?? $_GET['type'] ?? 'incident'),
  'urgency' => (string)($_POST['urgency'] ?? $_GET['urgency'] ?? 'low'),
  'priority' => (string)($_POST['priority'] ?? $_GET['priority'] ?? ''), // opcional (en MVP = urgency)
  'category_id' => (string)($_POST['category_id'] ?? $_GET['category_id'] ?? ''),
  'observer_id' => (string)($_POST['observer_id'] ?? $_GET['observer_id'] ?? ''),
  'title' => (string)($_POST['title'] ?? $_GET['title'] ?? ''),
  'description' => (string)($_POST['description'] ?? $_GET['description'] ?? ''),
];

$title = "Crear Ticket";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_user.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex justify-content-between align-items-center">
        <h1 class="mb-0"><i class="bi bi-plus-circle"></i> Crear Ticket</h1>
        <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>?route=user-tickets">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($msg !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($msgType) ?>"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <div class="row g-3">
        <div class="col-12 col-lg-8">
          <div class="card shadow-sm">
            <div class="card-body">

              <!-- ✅ IMPORTANTE: ahora apunta a la ruta del controller -->
              <form method="post"
                    action="<?= BASE_URL ?>?route=user-ticket-create"
                    enctype="multipart/form-data"
                    autocomplete="off">

                <div class="row g-3">

                  <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold">Tipo</label>
                    <select class="form-select" name="type" required>
                      <option value="incident" <?= ($old['type']==='incident'?'selected':'') ?>>Incidente</option>
                      <option value="request" <?= ($old['type']==='request'?'selected':'') ?>>Solicitud</option>
                    </select>
                    <div class="form-text">Incidente = falla / Solicitud = requerimiento.</div>
                  </div>

                  <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold">Urgencia</label>
                    <select class="form-select" name="urgency" required>
                      <option value="low" <?= ($old['urgency']==='low'?'selected':'') ?>>Baja</option>
                      <option value="medium" <?= ($old['urgency']==='medium'?'selected':'') ?>>Media</option>
                      <option value="high" <?= ($old['urgency']==='high'?'selected':'') ?>>Alta</option>
                      <option value="critical" <?= ($old['urgency']==='critical'?'selected':'') ?>>Crítica</option>
                    </select>
                    <div class="form-text">En MVP: prioridad = urgencia.</div>
                  </div>

                  <div class="col-12">
                    <label class="form-label fw-semibold">Categoría</label>
                    <select class="form-select" name="category_id" required>
                      <option value="">-- Selecciona una categoría --</option>
                      <?php foreach ($categories as $c): ?>
                        <?php $cid = (string)($c['id'] ?? ''); ?>
                        <option value="<?= (int)$c['id'] ?>" <?= ($old['category_id']!=='' && $old['category_id']===$cid ? 'selected' : '') ?>>
                          <?= htmlspecialchars((string)$c['name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <div class="form-text">Selecciona el tipo de atención (ITIL: categorización).</div>
                  </div>

                  <div class="col-12">
                    <label class="form-label fw-semibold">Título</label>
                    <input class="form-control" type="text" name="title"
                           value="<?= htmlspecialchars($old['title']) ?>"
                           placeholder="Ej: No tengo acceso a correo" required>
                  </div>

                  <div class="col-12">
                    <label class="form-label fw-semibold">Descripción</label>
                    <textarea class="form-control" name="description" rows="6"
                              placeholder="Detalla el problema: qué sucede, desde cuándo, qué equipo, mensajes de error..." required><?= htmlspecialchars($old['description']) ?></textarea>
                  </div>

                  <!-- ✅ UI MVP: adjuntos aún no se guardan (no rompe nada) -->
                  <div class="col-12">
                    <label class="form-label fw-semibold">Adjuntar evidencias (MVP)</label>
                    <input class="form-control" type="file" name="attachments[]" multiple
                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <div class="form-text">
                      Formatos permitidos: PDF, JPG, PNG. Máx 10MB por archivo.
                      <br><b>Nota:</b> En esta fase MVP, los adjuntos aún no se almacenan en BD (se implementa en el módulo de adjuntos).
                    </div>
                  </div>

                  <div class="col-12 d-flex gap-2">
                    <button class="btn btn-primary px-4" type="submit">
                      <i class="bi bi-check2-circle"></i> Registrar ticket
                    </button>
                    <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>?route=user-dashboard">
                      <i class="bi bi-x-circle"></i> Cancelar
                    </a>
                  </div>

                </div>

              </form>

            </div>
          </div>
        </div>

        <div class="col-12 col-lg-4">
          <div class="card shadow-sm">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-info-circle"></i> Tips</h3>
            </div>
            <div class="card-body">
              <ul class="mb-0">
                <li>Adjunta capturas o PDF de evidencia.</li>
                <li>Coloca mensajes exactos de error.</li>
                <li>Indica local / sede / equipo si aplica.</li>
              </ul>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
