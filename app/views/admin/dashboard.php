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
$priRows = $model->countGroupByPriority(); // [{priority,total}, ...]
$priMap = ['low'=>0,'medium'=>0,'high'=>0,'critical'=>0];
foreach ($priRows as $r) {
  $p = (string)($r['priority'] ?? '');
  $t = (int)($r['total'] ?? 0);
  if ($p !== '' && array_key_exists($p, $priMap)) $priMap[$p] = $t;
}

/* =========================
 * Línea últimos 14 días
 * ========================= */
$days = 14;

// ✅ IMPORTANTE: esto debe devolver filas con day/total (Ticket::ticketsCreatedLastDays)
$dailyRows = $model->ticketsCreatedLastDays($days); // [{day,total}, ...]

$labels = [];
$data = [];

// Para que SIEMPRE salgan los 14 días aunque no haya tickets
$start = new DateTime();
$start->modify('-'.($days-1).' days');

$mapDaily = [];
foreach ($dailyRows as $row) {
  // ✅ Defensivo: por si viene algo raro, no rompe
  $day = (string)($row['day'] ?? '');
  if ($day === '') continue;
  $mapDaily[$day] = (int)($row['total'] ?? 0);
}

for ($i=0; $i<$days; $i++) {
  $d = (clone $start)->modify("+{$i} days")->format('Y-m-d');
  $labels[] = $d;
  $data[] = (int)($mapDaily[$d] ?? 0);
}

$daily = ['labels' => $labels, 'data' => $data];

/* =========================
 * Tabla tickets recientes
 * ========================= */
$latest = $model->getRecentTickets(10);

/* =========================
 * SLA Snapshot
 * ========================= */
$sla = $model->slaSnapshot();

// ✅ rateOk robusto: soporta overdue o breach (según tu Ticket.php)
function rateOk(array $bucket): int {
  $ok = (int)($bucket['ok'] ?? 0);
  $risk = (int)($bucket['risk'] ?? 0);

  // puede venir como overdue o breach
  $over = (int)($bucket['overdue'] ?? 0);
  $breach = (int)($bucket['breach'] ?? 0);

  $total = $ok + $risk + $over + $breach;
  if ($total <= 0) return 0;
  return (int)round(($ok / $total) * 100);
}

$title = "Dashboard (Admin)";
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
        <h1 class="mb-0">
          <i class="bi bi-speedometer2"></i> Dashboard (Admin)
        </h1>
        <div class="text-muted small">
          <?= date('Y-m-d H:i') ?>
        </div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <!-- KPIs -->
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
            <div class="card shadow-sm">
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
                <div class="mt-2">
                  <span class="badge bg-<?= badgeStatus($k) ?>">
                    <?= labelStatus($k) ?>
                  </span>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="row g-3">
        <!-- Chart: Tickets creados últimos 14 días -->
        <div class="col-12 col-lg-8">
          <div class="card shadow-sm h-100">
            <div class="card-header">
              <h3 class="card-title mb-0">
                <i class="bi bi-graph-up"></i> Tickets creados (últimos <?= (int)$days ?> días)
              </h3>
            </div>
            <div class="card-body">
              <canvas id="chartDaily" height="110"></canvas>
            </div>
          </div>
        </div>

        <!-- Donut: Por prioridad -->
        <div class="col-12 col-lg-4">
          <div class="card shadow-sm h-100">
            <div class="card-header">
              <h3 class="card-title mb-0">
                <i class="bi bi-pie-chart"></i> Tickets por prioridad
              </h3>
            </div>
            <div class="card-body">
              <canvas id="chartPriority" height="180"></canvas>
              <div class="mt-3 small text-muted">
                * En MVP la prioridad puede igualar la urgencia.
              </div>
            </div>
          </div>
        </div>

        <!-- SLA -->
        <div class="col-12 col-lg-6">
          <div class="card shadow-sm">
            <div class="card-header">
              <h3 class="card-title mb-0">
                <i class="bi bi-alarm"></i> Cumplimiento SLA
              </h3>
            </div>
            <div class="card-body">
              <?php
                // ✅ soporta response/solution o response/resolve (según tu Ticket.php)
                $resp = $sla['response'] ?? ['ok'=>0,'risk'=>0,'overdue'=>0,'breach'=>0];
                $resv = $sla['solution'] ?? ($sla['resolve'] ?? ['ok'=>0,'risk'=>0,'overdue'=>0,'breach'=>0]);

                $rateRespOk = rateOk($resp);
                $rateResvOk = rateOk($resv);

                $respOver = (int)($resp['overdue'] ?? 0) + (int)($resp['breach'] ?? 0);
                $resvOver = (int)($resv['overdue'] ?? 0) + (int)($resv['breach'] ?? 0);
              ?>

              <div class="row g-3">
                <div class="col-12 col-md-6">
                  <div class="p-3 border rounded">
                    <div class="d-flex justify-content-between align-items-center">
                      <div class="fw-semibold">SLA de Respuesta</div>
                      <span class="badge bg-<?= $rateRespOk >= 90 ? 'success' : ($rateRespOk >= 70 ? 'warning' : 'danger') ?>">
                        <?= (int)$rateRespOk ?>%
                      </span>
                    </div>
                    <div class="small text-muted mt-1">
                      OK: <?= (int)($resp['ok'] ?? 0) ?> |
                      Riesgo: <?= (int)($resp['risk'] ?? 0) ?> |
                      Vencido: <?= (int)$respOver ?>
                    </div>
                  </div>
                </div>

                <div class="col-12 col-md-6">
                  <div class="p-3 border rounded">
                    <div class="d-flex justify-content-between align-items-center">
                      <div class="fw-semibold">SLA de Solución</div>
                      <span class="badge bg-<?= $rateResvOk >= 90 ? 'success' : ($rateResvOk >= 70 ? 'warning' : 'danger') ?>">
                        <?= (int)$rateResvOk ?>%
                      </span>
                    </div>
                    <div class="small text-muted mt-1">
                      OK: <?= (int)($resv['ok'] ?? 0) ?> |
                      Riesgo: <?= (int)($resv['risk'] ?? 0) ?> |
                      Vencido: <?= (int)$resvOver ?>
                    </div>
                  </div>
                </div>
              </div>

              <div class="alert alert-info mt-3 mb-0">
                <b>Nota:</b> SLA está en modo MVP (reglas en código). Luego lo pasamos a tabla configurable.
              </div>
            </div>
          </div>
        </div>

        <!-- Tabla: Tickets recientes -->
        <div class="col-12 col-lg-6">
          <div class="card shadow-sm">
            <div class="card-header">
              <h3 class="card-title mb-0">
                <i class="bi bi-clock-history"></i> Tickets recientes
              </h3>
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
                    <tr>
                      <td colspan="6" class="text-center text-muted">No hay tickets recientes.</td>
                    </tr>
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
                        <td>
                          <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                            <?= htmlspecialchars(labelStatus((string)$t['status'])) ?>
                          </span>
                        </td>
                        <td class="small text-muted"><?= htmlspecialchars((string)$t['created_at']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>

              <a class="btn btn-primary" href="<?= BASE_URL ?>?route=admin-tickets">
                <i class="bi bi-ticket-perforated"></i> Ver todos los tickets
              </a>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>
</main>

<!-- Chart.js (CDN) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<script>
  // Línea: tickets diarios
  const dailyLabels = <?= json_encode($daily['labels']) ?>;
  const dailyData   = <?= json_encode($daily['data']) ?>;

  const ctxDaily = document.getElementById('chartDaily');
  new Chart(ctxDaily, {
    type: 'line',
    data: {
      labels: dailyLabels,
      datasets: [{
        label: 'Tickets',
        data: dailyData,
        tension: 0.35,
        fill: true
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: true } }
    }
  });

  // Donut: prioridad
  const p = <?= json_encode($priMap) ?>;
  const ctxPri = document.getElementById('chartPriority');
  new Chart(ctxPri, {
    type: 'doughnut',
    data: {
      labels: ['low','medium','high','critical'],
      datasets: [{
        data: [p.low, p.medium, p.high, p.critical]
      }]
    },
    options: { responsive: true }
  });
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
