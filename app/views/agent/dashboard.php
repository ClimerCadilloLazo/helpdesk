<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['agent']);

$model = new Ticket($pdo);
$agentId = (int)$_SESSION['user']['id'];

// KPIs por estado (solo tickets asignados al agente)
$statuses = ['new','open','in_progress','on_hold','resolved','closed'];
$kpi = [];
foreach ($statuses as $s) {
  $kpi[$s] = count($model->getAssignedToAgent($agentId, ['status' => $s]));
}
$totalAssigned = count($model->getAssignedToAgent($agentId, []));
$totalQueue = count($model->getUnassigned([]));

// Tickets recientes (del agente)
$recent = array_slice($model->getAssignedToAgent($agentId, []), 0, 8);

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
        </div>

        <div class="col-12 col-md-4 col-xl-2">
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
        </div>

        <div class="col-12 col-md-4 col-xl-2">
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
        </div>

        <div class="col-12 col-md-4 col-xl-2">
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
        </div>

        <div class="col-12 col-md-4 col-xl-2">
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
        </div>

        <div class="col-12 col-md-4 col-xl-2">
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
        </div>

      </div>

      <!-- Charts -->
      <div class="row g-3 mt-1">
        <div class="col-12 col-lg-8">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex align-items-center gap-2">
              <i class="bi bi-graph-up"></i>
              <div class="fw-semibold">Tickets creados (últimos 14 días) - asignados a mí</div>
            </div>
            <div class="card-body">
              <canvas id="chartTickets" height="110"></canvas>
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
              <canvas id="chartPriority" height="220"></canvas>
              <div class="text-muted small mt-2">En MVP la prioridad puede igualar la urgencia.</div>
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
                        <td><?= htmlspecialchars($t['priority']) ?></td>
                        <td>
                          <span class="badge bg-<?= badgeStatus((string)$t['status']) ?>">
                            <?= htmlspecialchars($t['status']) ?>
                          </span>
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

<script src="<?= BASE_URL ?>dist/plugins/chart.js/chart.umd.js"></script>
<script>
  const labels = <?= json_encode($labels) ?>;
  const series = <?= json_encode($dataSeries) ?>;

  const prioLabels = <?= json_encode($priorities) ?>;
  const prioData = <?= json_encode($prioData) ?>;

  const ctx1 = document.getElementById('chartTickets');
  new Chart(ctx1, {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: 'Tickets',
        data: series,
        fill: true,
        tension: 0.35
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: true } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });

  const ctx2 = document.getElementById('chartPriority');
  new Chart(ctx2, {
    type: 'doughnut',
    data: {
      labels: prioLabels,
      datasets: [{
        data: prioData
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { position: 'top' } }
    }
  });
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

