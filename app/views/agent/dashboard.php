<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['agent']);

$model = new Ticket($pdo);
$agentId = (int)$_SESSION['user']['id'];
$agentStatuses = ['new','open','in_progress','on_hold','resolved'];

// Tickets del agente
$myTickets = $model->getAll(['assigned_to' => $agentId, 'limit' => 1000]);

// KPIs por estado (solo tickets asignados al agente)
$statuses = ['new','open','in_progress','on_hold','resolved','closed'];
$kpi = array_fill_keys($statuses, 0);
foreach ($myTickets as $t) {
  $st = (string)($t['status'] ?? '');
  if (isset($kpi[$st])) $kpi[$st]++;
}
$totalAssigned = count($myTickets);
$totalQueue = count($model->getUnassigned([]));

// Tickets recientes (del agente)
$recent = array_slice($myTickets, 0, 8);
$recentIds = array_map(static fn(array $t): int => (int)($t['id'] ?? 0), $recent);
$reopenMapRecent = $model->getRejectedReopenMap($recentIds);
$reopenMapAll = $model->getRejectedReopenMap(array_map(static fn(array $t): int => (int)($t['id'] ?? 0), $myTickets));
$reopenedCount = count(array_filter($reopenMapAll, static fn(bool $v): bool => $v));

// Serie últimos 14 días (tickets creados asignados a este agente)
$labels = [];
$dataSeries = [];
for ($i = 13; $i >= 0; $i--) {
  $d = date('Y-m-d', strtotime("-$i days"));
  $labels[] = $d;
  $stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM tickets
    WHERE assigned_to = ?
      AND DATE(created_at) = ?
  ");
  $stmt->execute([$agentId, $d]);
  $dataSeries[] = (int)$stmt->fetchColumn();
}

// Donut por prioridad (asignados al agente)
$priorities = ['low','medium','high','critical'];
$prioData = [];
foreach ($priorities as $p) {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE assigned_to=? AND priority=?");
  $stmt->execute([$agentId, $p]);
  $prioData[] = (int)$stmt->fetchColumn();
}
$maxSeries = 0;
foreach ($dataSeries as $v) {
  if ($v > $maxSeries) $maxSeries = $v;
}
$prioTotal = array_sum($prioData);
$pLow = $prioTotal > 0 ? (100 * $prioData[0] / $prioTotal) : 0;
$pMedium = $prioTotal > 0 ? (100 * $prioData[1] / $prioTotal) : 0;
$pHigh = $prioTotal > 0 ? (100 * $prioData[2] / $prioTotal) : 0;
$pCritical = $prioTotal > 0 ? (100 * $prioData[3] / $prioTotal) : 0;
$cp1 = $pLow;
$cp2 = $cp1 + $pMedium;
$cp3 = $cp2 + $pHigh;
$cp4 = 100;

$seriesCount = count($dataSeries);
$chartW = 700;
$chartH = 210;
$padL = 18;
$padR = 18;
$padT = 16;
$padB = 32;
$plotW = $chartW - $padL - $padR;
$plotH = $chartH - $padT - $padB;
$linePoints = [];
$linePointMeta = [];
if ($seriesCount > 0) {
  $safeMax = max(1, $maxSeries);
  $steps = max(1, $seriesCount - 1);
  foreach ($dataSeries as $i => $v) {
    $x = $padL + ($i * ($plotW / $steps));
    $y = $padT + ($plotH - (($v / $safeMax) * $plotH));
    $linePoints[] = number_format((float)$x, 2, '.', '') . ',' . number_format((float)$y, 2, '.', '');
    $linePointMeta[] = [
      'x' => $x,
      'y' => $y,
      'v' => (int)$v,
      'label' => substr((string)$labels[$i], 5),
      'isToday' => ($i === $seriesCount - 1),
    ];
  }
}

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

$title = "Dashboard (Agente)";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_agent.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex justify-content-between align-items-center">
        <h1 class="mb-0"><i class="bi bi-speedometer2"></i> Dashboard (Agente)</h1>
        <div class="text-muted small"><?= date('Y-m-d H:i') ?></div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <!-- KPI CARDS -->
      <div class="row g-3">

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-tickets">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Mis Tickets</div>
                  <div class="fs-3 fw-bold"><?= (int)$totalAssigned ?></div>
                  <span class="badge bg-info">Asignados</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-person-check"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-queue">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Cola</div>
                  <div class="fs-3 fw-bold"><?= (int)$totalQueue ?></div>
                  <span class="badge bg-secondary">Sin asignar</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-inbox"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-tickets&status=new">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Nuevos</div>
                  <div class="fs-3 fw-bold"><?= (int)$kpi['new'] ?></div>
                  <span class="badge bg-primary">new</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-plus-circle"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-tickets&status=open">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Abiertos</div>
                  <div class="fs-3 fw-bold"><?= (int)$kpi['open'] ?></div>
                  <span class="badge bg-info">open</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-folder2-open"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-tickets&status=in_progress">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">En Proceso</div>
                  <div class="fs-3 fw-bold"><?= (int)$kpi['in_progress'] ?></div>
                  <span class="badge bg-warning text-dark">in_progress</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-gear"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=agent-tickets&status=resolved">
            <div class="card shadow-sm h-100">
              <div class="card-body d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Resueltos</div>
                  <div class="fs-3 fw-bold"><?= (int)$kpi['resolved'] ?></div>
                  <span class="badge bg-success">resolved</span>
                </div>
                <div class="fs-2 text-muted"><i class="bi bi-check2-circle"></i></div>
              </div>
            </div>
          </a>
        </div>

        <div class="col-12 col-md-4 col-xl-2">
          <a class="text-decoration-none" href="<?= BASE_URL ?>?route=agent-tickets&reopened=1">
          <div class="card shadow-sm h-100 border-danger-subtle">
            <div class="card-body d-flex justify-content-between">
              <div>
                <div class="text-muted small">Reabiertos por usuario</div>
                <div class="fs-3 fw-bold"><?= (int)$reopenedCount ?></div>
                <span class="badge bg-danger">acción requerida</span>
              </div>
              <div class="fs-2 text-danger"><i class="bi bi-exclamation-triangle"></i></div>
            </div>
          </div>
          </a>
        </div>

      </div>

      <!-- Visuales -->
      <div class="row g-3 mt-1">
        <div class="col-12 col-lg-8">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex align-items-center gap-2">
              <i class="bi bi-graph-up"></i>
              <div class="fw-semibold">Tickets creados (últimos 14 días) - asignados a mí</div>
            </div>
            <div class="card-body">
              <?php if ($maxSeries <= 0): ?>
                <div class="text-muted">Sin actividad en los últimos 14 días.</div>
              <?php else: ?>
                <div class="agent-linechart">
                  <svg viewBox="0 0 <?= (int)$chartW ?> <?= (int)$chartH ?>" preserveAspectRatio="none" class="w-100">
                    <line x1="<?= (int)$padL ?>" y1="<?= (int)($chartH - $padB) ?>" x2="<?= (int)($chartW - $padR) ?>" y2="<?= (int)($chartH - $padB) ?>" stroke="#dfe3ea" stroke-width="1" />
                    <polyline
                      fill="none"
                      stroke="#0d6efd"
                      stroke-width="3"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      points="<?= htmlspecialchars(implode(' ', $linePoints)) ?>" />
                    <?php foreach ($linePointMeta as $pt): ?>
                      <circle cx="<?= number_format((float)$pt['x'], 2, '.', '') ?>" cy="<?= number_format((float)$pt['y'], 2, '.', '') ?>" r="<?= $pt['isToday'] ? '5' : '4' ?>" fill="<?= $pt['isToday'] ? '#0d6efd' : '#22b8cf' ?>" />
                      <text x="<?= number_format((float)$pt['x'], 2, '.', '') ?>" y="<?= number_format((float)($pt['y'] - 10), 2, '.', '') ?>" text-anchor="middle" font-size="11" fill="#4b5563"><?= (int)$pt['v'] ?></text>
                    <?php endforeach; ?>
                    <?php foreach ($linePointMeta as $pt): ?>
                      <text x="<?= number_format((float)$pt['x'], 2, '.', '') ?>" y="<?= (int)($chartH - 10) ?>" text-anchor="middle" font-size="11" fill="#6b7280"><?= htmlspecialchars($pt['label']) ?></text>
                    <?php endforeach; ?>
                  </svg>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-4">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex align-items-center gap-2">
              <i class="bi bi-pie-chart"></i>
              <div class="fw-semibold">Tickets por prioridad</div>
            </div>
            <div class="card-body">
              <?php if ($prioTotal <= 0): ?>
                <div class="text-muted">Sin datos de prioridad.</div>
              <?php else: ?>
                <div class="row g-3 align-items-center">
                  <div class="col-12 col-sm-7">
                    <div class="small">
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge bg-success">Baja</span><span class="fw-semibold"><?= (int)$prioData[0] ?> (<?= (int)round($pLow) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge bg-warning text-dark">Media</span><span class="fw-semibold"><?= (int)$prioData[1] ?> (<?= (int)round($pMedium) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge text-bg-warning">Alta</span><span class="fw-semibold"><?= (int)$prioData[2] ?> (<?= (int)round($pHigh) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center"><span class="badge bg-danger">Crítica</span><span class="fw-semibold"><?= (int)$prioData[3] ?> (<?= (int)round($pCritical) ?>%)</span></div>
                    </div>
                  </div>
                  <div class="col-12 col-sm-5 d-flex justify-content-center">
                    <div style="
                      width: 172px;
                      aspect-ratio: 1 / 1;
                      border-radius: 50%;
                      background:
                        conic-gradient(
                          #198754 0% <?= number_format($cp1, 2, '.', '') ?>%,
                          #ffc107 <?= number_format($cp1, 2, '.', '') ?>% <?= number_format($cp2, 2, '.', '') ?>%,
                          #fd7e14 <?= number_format($cp2, 2, '.', '') ?>% <?= number_format($cp3, 2, '.', '') ?>%,
                          #dc3545 <?= number_format($cp3, 2, '.', '') ?>% <?= number_format($cp4, 2, '.', '') ?>%
                        );
                      position: relative;">
                      <div style="
                        position:absolute; inset:24%; border-radius:50%; background:#fff;
                        display:flex; align-items:center; justify-content:center; text-align:center;">
                        <div>
                          <div class="small text-muted">Total</div>
                          <div class="fw-bold fs-5"><?= (int)$prioTotal ?></div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endif; ?>
              <div class="text-muted small mt-2">La prioridad puede igualar la urgencia.</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Recent tickets -->
      <div class="row g-3 mt-1">
        <div class="col-12">
          <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
              <div class="fw-semibold"><i class="bi bi-clock-history"></i> Mis tickets recientes</div>
              <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>?route=agent-tickets">
                Ver todos
              </a>
            </div>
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
                  </tr>
                </thead>
                <tbody>
                  <?php if (!$recent): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No tienes tickets asignados.</td></tr>
                  <?php else: ?>
                    <?php foreach ($recent as $t): ?>
                      <tr>
                        <td>
                          <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                            <?= htmlspecialchars($t['code']) ?>
                          </a>
                        </td>
                        <td><?= htmlspecialchars($t['title']) ?></td>
                        <td><?= htmlspecialchars($t['req_nombres'].' '.$t['req_apellidos']) ?></td>
                        <td><?= htmlspecialchars(match ((string)$t['priority']) {
                          'low' => 'Baja',
                          'medium' => 'Media',
                          'high' => 'Alta',
                          'critical' => 'Crítica',
                          default => (string)$t['priority']
                        }) ?></td>
                        <td>
                          <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                            <?= htmlspecialchars(match ((string)$t['status']) {
                              'new' => 'Nuevo',
                              'open' => 'Abierto',
                              'in_progress' => 'En proceso',
                              'on_hold' => 'En espera',
                              'resolved' => 'Resuelto',
                              'closed' => 'Cerrado',
                              default => (string)$t['status']
                            }) ?>
                          </span>
                          <?php if (!empty($reopenMapRecent[(int)$t['id']])): ?>
                            <span class="badge bg-danger ms-1">Reabierto por usuario</span>
                          <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($t['created_at']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

