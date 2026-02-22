<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../layouts/head.php';
require_once __DIR__ . '/../layouts/navbar.php';
require_once __DIR__ . '/../layouts/sidebar_admin.php';

$msg = $_GET['msg'] ?? '';

$type = (string)($_GET['type'] ?? 'incident');
if (!in_array($type, ['incident','request'], true)) $type = 'incident';

$policyName = (string)($policy['name'] ?? 'Sin policy');
$autoCloseMinutes = (int)($autoCloseMinutes ?? 0);
$autoCloseValue = $autoCloseMinutes;
$autoCloseUnit = 'minutes';
if ($autoCloseMinutes > 0 && $autoCloseMinutes % 1440 === 0) {
  $autoCloseValue = (int)($autoCloseMinutes / 1440);
  $autoCloseUnit = 'days';
} elseif ($autoCloseMinutes > 0 && $autoCloseMinutes % 60 === 0) {
  $autoCloseValue = (int)($autoCloseMinutes / 60);
  $autoCloseUnit = 'hours';
}

function sel(string $a, string $b): string { return $a === $b ? 'selected' : ''; }
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-alarm"></i> Configuración de SLA</h1>
        <div class="text-muted small"><?= date('Y-m-d H:i') ?></div>
      </div>

      <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <div class="text-muted small">
          Policy activa: <b><?= htmlspecialchars($policyName) ?></b>
        </div>

        <form method="get" action="<?= BASE_URL ?>" class="ms-auto">
          <input type="hidden" name="route" value="admin-sla">
          <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="incident" <?= sel($type,'incident') ?>>Incidencias</option>
            <option value="request" <?= sel($type,'request') ?>>Solicitudes / Requerimientos</option>
          </select>
        </form>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($msg): ?>
        <div class="alert alert-info"><?= htmlspecialchars((string)$msg) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= BASE_URL ?>?route=admin-sla-save" class="card shadow-sm">
        <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">

        <div class="card-header">
          <h3 class="card-title mb-0"><i class="bi bi-sliders"></i> Reglas por urgencia</h3>
          <div class="small text-muted mt-1">
            Configura tiempos para: <b><?= $type === 'incident' ? 'Incidencias' : 'Solicitudes / Requerimientos' ?></b>
          </div>
        </div>

        <div class="card-body border-bottom">
          <h4 class="h6 mb-3"><i class="bi bi-clock-history"></i> Cierre automático de tickets resueltos</h4>
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
              <label class="form-label">Tiempo</label>
              <input type="number" min="0" class="form-control" name="auto_close_value" value="<?= $autoCloseValue ?>">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label">Unidad</label>
              <select class="form-select" name="auto_close_unit">
                <option value="minutes" <?= sel($autoCloseUnit, 'minutes') ?>>minutos</option>
                <option value="hours" <?= sel($autoCloseUnit, 'hours') ?>>horas</option>
                <option value="days" <?= sel($autoCloseUnit, 'days') ?>>días</option>
              </select>
            </div>
            <div class="col-12 col-md-6">
              <div class="form-text">
                0 desactiva el autocierre. Ejemplos: 8 horas, 24 horas, 2 días.
              </div>
            </div>
          </div>
        </div>

        <div class="card-body table-responsive">
          <table class="table table-bordered align-middle">
            <thead>
              <tr>
                <th>Urgencia</th>
                <th style="width:320px;">Respuesta</th>
                <th style="width:320px;">Solución</th>
                <th style="width:120px;">Activo</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (['low','medium','high','critical'] as $u): ?>
                <?php
                  $r = $rules[$u] ?? null;

                  $respValue = (int)($r['response_value'] ?? ($u==='low'?8:($u==='medium'?4:($u==='high'?2:1))));
                  $respUnit  = (string)($r['response_unit'] ?? 'hours');

                  $resvValue = (int)($r['resolve_value'] ?? ($u==='low'?2:($u==='medium'?1:($u==='high'?8:4))));
                  $resvUnit  = (string)($r['resolve_unit'] ?? ($u==='low'||$u==='medium'?'days':'hours'));

                  $act = (int)($r['is_active'] ?? 1);
                ?>
                <tr>
                  <td><b><?= htmlspecialchars($u) ?></b></td>

                  <td>
                    <div class="d-flex gap-2">
                      <input type="number" min="1" class="form-control"
                        name="resp_value_<?= $u ?>" value="<?= $respValue ?>" required>
                      <select class="form-select" name="resp_unit_<?= $u ?>">
                        <option value="minutes" <?= sel($respUnit,'minutes') ?>>min</option>
                        <option value="hours"   <?= sel($respUnit,'hours') ?>>horas</option>
                        <option value="days"    <?= sel($respUnit,'days') ?>>días</option>
                      </select>
                    </div>
                  </td>

                  <td>
                    <div class="d-flex gap-2">
                      <input type="number" min="1" class="form-control"
                        name="resv_value_<?= $u ?>" value="<?= $resvValue ?>" required>
                      <select class="form-select" name="resv_unit_<?= $u ?>">
                        <option value="minutes" <?= sel($resvUnit,'minutes') ?>>min</option>
                        <option value="hours"   <?= sel($resvUnit,'hours') ?>>horas</option>
                        <option value="days"    <?= sel($resvUnit,'days') ?>>días</option>
                      </select>
                    </div>
                  </td>

                  <td class="text-center">
                    <div class="form-check form-switch d-inline-block">
                      <input class="form-check-input" type="checkbox" name="act_<?= $u ?>" <?= $act ? 'checked' : '' ?>>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <div class="alert alert-warning mb-0">
            <b>Nota:</b> El sistema guarda internamente en minutos para cálculos de Dashboard y SLA.
          </div>
        </div>

        <div class="card-footer d-flex gap-2">
          <button class="btn btn-primary">
            <i class="bi bi-save"></i> Guardar SLA
          </button>
          <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>?route=admin-dashboard">
            Volver al Dashboard
          </a>
        </div>
      </form>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
