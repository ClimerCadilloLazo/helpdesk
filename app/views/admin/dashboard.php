<?php
declare(strict_types=1);

require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['admin']);

$model = new Ticket($pdo);

/* =========================
 * KPIs por estado
 * ========================= */
$kpi = [
  'new'         => $model->countByStatus('new'),
  'open'        => $model->countByStatus('open'),
  'in_progress' => $model->countByStatus('in_progress'),
  'on_hold'     => $model->countByStatus('on_hold'),
  'resolved'    => $model->countByStatus('resolved'),
  'closed'      => $model->countByStatus('closed'),
];

/* =========================
 * Donut por prioridad
 * ========================= */
$priRows = $model->countGroupByPriority();
$priMap = ['low'=>0,'medium'=>0,'high'=>0,'critical'=>0];
foreach ($priRows as $r) {
  $p = (string)($r['priority'] ?? '');
  $t = (int)($r['total'] ?? 0);
  if ($p !== '' && array_key_exists($p, $priMap)) $priMap[$p] = $t;
}
$prioTotal = array_sum($priMap);
$pLow = $prioTotal > 0 ? (100 * $priMap['low'] / $prioTotal) : 0;
$pMedium = $prioTotal > 0 ? (100 * $priMap['medium'] / $prioTotal) : 0;
$pHigh = $prioTotal > 0 ? (100 * $priMap['high'] / $prioTotal) : 0;
$pCritical = $prioTotal > 0 ? (100 * $priMap['critical'] / $prioTotal) : 0;
$cp1 = $pLow;
$cp2 = $cp1 + $pMedium;
$cp3 = $cp2 + $pHigh;
$cp4 = 100;

/* =========================
 * Serie últimos 14 días
 * ========================= */
$days = 14;
$dailyRowsRaw = $model->ticketsCreatedLastDays($days);
$dailyRows = (isset($dailyRowsRaw['rows']) && is_array($dailyRowsRaw['rows']))
  ? $dailyRowsRaw['rows']
  : (is_array($dailyRowsRaw) ? $dailyRowsRaw : []);
$labels = [];
$data = [];
$start = new DateTime();
$start->modify('-'.($days-1).' days');
$mapDaily = [];
foreach ($dailyRows as $row) {
  $day = (string)($row['day'] ?? '');
  if ($day === '') continue;
  $mapDaily[$day] = (int)($row['total'] ?? 0);
}
for ($i=0; $i<$days; $i++) {
  $d = (clone $start)->modify("+{$i} days")->format('Y-m-d');
  $labels[] = $d;
  $data[] = (int)($mapDaily[$d] ?? 0);
}

$maxSeries = 0;
foreach ($data as $v) {
  if ($v > $maxSeries) $maxSeries = (int)$v;
}
$seriesCount = count($data);
$chartW = 760;
$chartH = 240;
$padL = 20;
$padR = 20;
$padT = 18;
$padB = 38;
$plotW = $chartW - $padL - $padR;
$plotH = $chartH - $padT - $padB;
$linePoints = [];
$linePointMeta = [];
if ($seriesCount > 0) {
  $safeMax = max(1, $maxSeries);
  $steps = max(1, $seriesCount - 1);
  foreach ($data as $i => $v) {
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

/* =========================
 * Tabla tickets recientes
 * ========================= */
$latest = $model->getRecentTickets(10);

/* =========================
 * SLA Snapshot
 * ========================= */
$sla = $model->slaSnapshot();
$deptRows = [];
$deptTotal = 0;
$catRows = [];
$catTotal = 0;

try {
  $stmtDept = $pdo->query("
    SELECT COALESCE(d.name, 'Sin departamento') AS dept_name, COUNT(*) AS total
    FROM tickets t
    JOIN users u ON u.id = t.requester_id
    LEFT JOIN departments d ON d.id = u.department_id
    GROUP BY dept_name
    ORDER BY total DESC, dept_name ASC
    LIMIT 8
  ");
  $deptRows = $stmtDept->fetchAll(PDO::FETCH_ASSOC) ?: [];
  foreach ($deptRows as $r) $deptTotal += (int)($r['total'] ?? 0);
} catch (Throwable) {
  $deptRows = [];
  $deptTotal = 0;
}

try {
  $stmtCat = $pdo->query("
    SELECT COALESCE(c.name, 'Sin categoría') AS cat_name, COUNT(*) AS total
    FROM tickets t
    LEFT JOIN categories c ON c.id = t.category_id
    GROUP BY cat_name
    ORDER BY total DESC, cat_name ASC
    LIMIT 8
  ");
  $catRows = $stmtCat->fetchAll(PDO::FETCH_ASSOC) ?: [];
  foreach ($catRows as $r) $catTotal += (int)($r['total'] ?? 0);
} catch (Throwable) {
  $catRows = [];
  $catTotal = 0;
}

function rateOk(array $bucket): int {
  $ok = (int)($bucket['ok'] ?? 0);
  $risk = (int)($bucket['risk'] ?? 0);
  $over = (int)($bucket['overdue'] ?? 0);
  $breach = (int)($bucket['breach'] ?? 0);
  $total = $ok + $risk + $over + $breach;
  if ($total <= 0) return 0;
  return (int)round(($ok / $total) * 100);
}

$brandingCfg = require __DIR__ . '/../../config/branding.php';
$brand = static function(string $key, string $default = '') use ($brandingCfg): string {
  $value = $brandingCfg[$key] ?? $default;
  return is_scalar($value) ? (string)$value : $default;
};

$title = $brand('admin_dashboard_title', 'Dashboard (Admin)');
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_admin.php';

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
    'new' => 'Nuevos',
    'open' => 'Abiertos',
    'in_progress' => 'En Proceso',
    'on_hold' => 'En Espera',
    'resolved' => 'Resueltos',
    'closed' => 'Cerrados',
    default => $s
  };
}
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <h1 class="mb-0"><i class="bi bi-speedometer2"></i> <?= htmlspecialchars($brand('admin_dashboard_title', 'Dashboard (Admin)')) ?></h1>
          <div class="text-muted small"><?= htmlspecialchars($brand('admin_welcome', 'Bienvenido, Administrador')) ?></div>
        </div>
        <div class="text-muted small"><?= date('Y-m-d H:i') ?></div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <div class="row g-3 mb-3">
        <?php
          $cards = [
            ['k'=>'new', 'title'=>'Tickets Nuevos', 'icon'=>'bi-plus-circle'],
            ['k'=>'open', 'title'=>'Abiertos', 'icon'=>'bi-inbox'],
            ['k'=>'in_progress', 'title'=>'En Proceso', 'icon'=>'bi-gear'],
            ['k'=>'on_hold', 'title'=>'En Espera', 'icon'=>'bi-pause-circle'],
            ['k'=>'resolved', 'title'=>'Resueltos', 'icon'=>'bi-check-circle'],
            ['k'=>'closed', 'title'=>'Cerrados', 'icon'=>'bi-lock'],
          ];
          foreach ($cards as $c):
            $k = $c['k'];
            $val = (int)($kpi[$k] ?? 0);
        ?>
          <div class="col-12 col-sm-6 col-lg-4 col-xxl-2">
            <a class="text-decoration-none text-reset d-block h-100 hd-kpi-link" href="<?= BASE_URL ?>?route=admin-tickets&status=<?= urlencode($k) ?>">
              <div class="card shadow-sm h-100">
                <div class="card-body">
                  <div class="d-flex justify-content-between align-items-center">
                    <div>
                      <div class="text-muted small"><?= htmlspecialchars($c['title']) ?></div>
                      <div class="fs-3 fw-bold"><?= $val ?></div>
                    </div>
                    <div class="fs-2 text-muted">
                      <i class="bi <?= htmlspecialchars($c['icon']) ?>"></i>
                    </div>
                  </div>
                  <div class="mt-2 d-flex justify-content-between align-items-center">
                    <span class="badge bg-<?= badgeStatus($k) ?>"><?= labelStatus($k) ?></span>
                    <span class="small text-primary-emphasis">Ver</span>
                  </div>
                </div>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="row g-3">
        <div class="col-12 col-lg-8">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
              <h3 class="card-title mb-0"><i class="bi bi-graph-up"></i> Tickets creados (últimos <?= (int)$days ?> días)</h3>
              <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>?route=admin-tickets">Ver tickets</a>
            </div>
            <div class="card-body">
              <?php if ($maxSeries <= 0): ?>
                <div class="text-muted">Sin tickets creados en los últimos <?= (int)$days ?> días.</div>
              <?php else: ?>
                <div class="admin-linechart">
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
                      <text x="<?= number_format((float)$pt['x'], 2, '.', '') ?>" y="<?= (int)($chartH - 12) ?>" text-anchor="middle" font-size="11" fill="#6b7280"><?= htmlspecialchars($pt['label']) ?></text>
                    <?php endforeach; ?>
                  </svg>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-4">
          <div class="card shadow-sm h-100">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-pie-chart"></i> Tickets por prioridad</h3>
            </div>
            <div class="card-body">
              <?php if ($prioTotal <= 0): ?>
                <div class="text-muted">Sin datos de prioridad.</div>
              <?php else: ?>
                <div class="row g-3 align-items-center">
                  <div class="col-12 col-sm-6">
                    <div class="small">
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge bg-success">Baja</span><span class="fw-semibold"><?= (int)$priMap['low'] ?> (<?= (int)round($pLow) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge bg-warning text-dark">Media</span><span class="fw-semibold"><?= (int)$priMap['medium'] ?> (<?= (int)round($pMedium) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge text-bg-warning">Alta</span><span class="fw-semibold"><?= (int)$priMap['high'] ?> (<?= (int)round($pHigh) ?>%)</span></div>
                      <div class="d-flex justify-content-between align-items-center"><span class="badge bg-danger">Crítica</span><span class="fw-semibold"><?= (int)$priMap['critical'] ?> (<?= (int)round($pCritical) ?>%)</span></div>
                    </div>
                  </div>
                  <div class="col-12 col-sm-6 d-flex justify-content-center">
                    <div style="
                      width: 186px;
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
              <div class="mt-3 small text-muted">* En MVP la prioridad puede igualar la urgencia.</div>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-6">
          <div class="card shadow-sm h-100">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-alarm"></i> Cumplimiento SLA</h3>
            </div>
            <div class="card-body">
              <?php
                $resp = $sla['response'] ?? ['ok'=>0,'risk'=>0,'overdue'=>0,'breach'=>0];
                $resv = $sla['solution'] ?? ($sla['resolve'] ?? ['ok'=>0,'risk'=>0,'overdue'=>0,'breach'=>0]);
                $rateRespOk = rateOk($resp);
                $rateResvOk = rateOk($resv);
                $respOver = (int)($resp['overdue'] ?? 0) + (int)($resp['breach'] ?? 0);
                $resvOver = (int)($resv['overdue'] ?? 0) + (int)($resv['breach'] ?? 0);
              ?>

              <div class="row g-3">
                <div class="col-12 col-md-6">
                  <div class="p-3 border rounded h-100">
                    <div class="d-flex justify-content-between align-items-center">
                      <div class="fw-semibold">SLA de Respuesta</div>
                      <span class="badge bg-<?= $rateRespOk >= 90 ? 'success' : ($rateRespOk >= 70 ? 'warning' : 'danger') ?>"><?= (int)$rateRespOk ?>%</span>
                    </div>
                    <div class="small text-muted mt-1">
                      OK: <?= (int)($resp['ok'] ?? 0) ?> |
                      Riesgo: <?= (int)($resp['risk'] ?? 0) ?> |
                      Vencido: <?= (int)$respOver ?>
                    </div>
                    <div class="progress mt-2" style="height:8px;">
                      <div class="progress-bar bg-<?= $rateRespOk >= 90 ? 'success' : ($rateRespOk >= 70 ? 'warning' : 'danger') ?>" style="width: <?= (int)$rateRespOk ?>%;"></div>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6">
                  <div class="p-3 border rounded h-100">
                    <div class="d-flex justify-content-between align-items-center">
                      <div class="fw-semibold">SLA de Solución</div>
                      <span class="badge bg-<?= $rateResvOk >= 90 ? 'success' : ($rateResvOk >= 70 ? 'warning' : 'danger') ?>"><?= (int)$rateResvOk ?>%</span>
                    </div>
                    <div class="small text-muted mt-1">
                      OK: <?= (int)($resv['ok'] ?? 0) ?> |
                      Riesgo: <?= (int)($resv['risk'] ?? 0) ?> |
                      Vencido: <?= (int)$resvOver ?>
                    </div>
                    <div class="progress mt-2" style="height:8px;">
                      <div class="progress-bar bg-<?= $rateResvOk >= 90 ? 'success' : ($rateResvOk >= 70 ? 'warning' : 'danger') ?>" style="width: <?= (int)$rateResvOk ?>%;"></div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="alert alert-info mt-3 mb-0"><b>Resumen:</b> cumplimiento actual de SLA en tiempo real según estado de cada ticket.</div>

              <div class="row g-3 mt-1">
                <div class="col-12">
                  <div class="border rounded p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                      <div class="fw-semibold"><i class="bi bi-diagram-3"></i> Tickets por departamento</div>
                      <span class="badge bg-primary"><?= (int)$deptTotal ?></span>
                    </div>
                    <?php if (!$deptRows): ?>
                      <div class="text-muted small">No hay datos de departamentos.</div>
                    <?php else: ?>
                      <div class="d-flex flex-column gap-2">
                        <?php foreach ($deptRows as $r): ?>
                          <?php
                            $count = (int)($r['total'] ?? 0);
                            $pct = $deptTotal > 0 ? (int)round(($count / $deptTotal) * 100) : 0;
                          ?>
                          <div>
                            <div class="d-flex justify-content-between small">
                              <span><?= htmlspecialchars((string)($r['dept_name'] ?? 'Sin departamento')) ?></span>
                              <span class="fw-semibold"><?= $count ?> (<?= $pct ?>%)</span>
                            </div>
                            <div class="progress" style="height:7px;">
                              <div class="progress-bar bg-info" style="width: <?= $pct ?>%;"></div>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="col-12">
                  <div class="border rounded p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                      <div class="fw-semibold"><i class="bi bi-tags"></i> Tickets por categoría</div>
                      <span class="badge bg-primary"><?= (int)$catTotal ?></span>
                    </div>
                    <?php if (!$catRows): ?>
                      <div class="text-muted small">No hay datos de categorías.</div>
                    <?php else: ?>
                      <div class="d-flex flex-column gap-2">
                        <?php foreach ($catRows as $r): ?>
                          <?php
                            $count = (int)($r['total'] ?? 0);
                            $pct = $catTotal > 0 ? (int)round(($count / $catTotal) * 100) : 0;
                          ?>
                          <div>
                            <div class="d-flex justify-content-between small">
                              <span><?= htmlspecialchars((string)($r['cat_name'] ?? 'Sin categoría')) ?></span>
                              <span class="fw-semibold"><?= $count ?> (<?= $pct ?>%)</span>
                            </div>
                            <div class="progress" style="height:7px;">
                              <div class="progress-bar bg-warning" style="width: <?= $pct ?>%;"></div>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-6">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
              <h3 class="card-title mb-0"><i class="bi bi-clock-history"></i> Tickets recientes</h3>
              <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>?route=admin-tickets">Ver todos</a>
            </div>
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
                  </tr>
                </thead>
                <tbody>
                  <?php if (!$latest): ?>
                    <tr><td colspan="6" class="text-center text-muted">No hay tickets recientes.</td></tr>
                  <?php else: ?>
                    <?php foreach ($latest as $t): ?>
                      <tr>
                        <td>
                          <a href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">
                            <?= htmlspecialchars((string)$t['code']) ?>
                          </a>
                        </td>
                        <td><?= htmlspecialchars((string)$t['title']) ?></td>
                        <td><?= htmlspecialchars((string)($t['requester_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)$t['priority']) ?></td>
                        <td><span class="badge bg-<?= badgeStatus((string)$t['status']) ?>"><?= htmlspecialchars(labelStatus((string)$t['status'])) ?></span></td>
                        <td class="small text-muted"><?= htmlspecialchars((string)$t['created_at']) ?></td>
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
