<?php
require_once __DIR__ . '/../../core/auth.php';
require_once __DIR__ . '/../../core/flash.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../models/Ticket.php';

requireRole(['end_user']);

$user = $_SESSION['user'];

$model = new Ticket($pdo);
$tickets = $model->getByUser((int)$user['id']);
$total = count($tickets);

$last = $tickets[0] ?? null;
$statusCounts = [
  'new' => 0,
  'open' => 0,
  'in_progress' => 0,
  'on_hold' => 0,
  'resolved' => 0,
  'closed' => 0,
];
foreach ($tickets as $t) {
  $st = (string)($t['status'] ?? '');
  if (isset($statusCounts[$st])) $statusCounts[$st]++;
}
$activeTotal = $statusCounts['new'] + $statusCounts['open'] + $statusCounts['in_progress'] + $statusCounts['on_hold'];
$resolvedTotal = $statusCounts['resolved'] + $statusCounts['closed'];
$closedRate = $total > 0 ? (int)round(($statusCounts['closed'] / $total) * 100) : 0;
$recent = array_slice($tickets, 0, 5);
$chartTotal = array_sum($statusCounts);
$pNew = $chartTotal > 0 ? (100 * $statusCounts['new'] / $chartTotal) : 0;
$pOpen = $chartTotal > 0 ? (100 * $statusCounts['open'] / $chartTotal) : 0;
$pInProgress = $chartTotal > 0 ? (100 * $statusCounts['in_progress'] / $chartTotal) : 0;
$pOnHold = $chartTotal > 0 ? (100 * $statusCounts['on_hold'] / $chartTotal) : 0;
$pResolved = $chartTotal > 0 ? (100 * $statusCounts['resolved'] / $chartTotal) : 0;
$pClosed = $chartTotal > 0 ? (100 * $statusCounts['closed'] / $chartTotal) : 0;
$c1 = $pNew;
$c2 = $c1 + $pOpen;
$c3 = $c2 + $pInProgress;
$c4 = $c3 + $pOnHold;
$c5 = $c4 + $pResolved;
$c6 = 100;

$title = "Dashboard (Usuario)";
require __DIR__ . '/../layouts/head.php';
require __DIR__ . '/../layouts/navbar.php';
require __DIR__ . '/../layouts/sidebar_user.php';

$flash = flash_get('user_dashboard');
$publicBase = rtrim(str_replace('\\', '/', dirname(BASE_URL)), '/');
if ($publicBase === '.' || $publicBase === '') $publicBase = '';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex justify-content-between align-items-center">
        <h1 class="mb-0"><i class="bi bi-speedometer2"></i> Dashboard (Usuario)</h1>
        <div class="text-muted small">
          <?= date('Y-m-d H:i') ?>
        </div>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div>
      <?php endif; ?>

      <div class="row g-3">
        <div class="col-12 col-lg-3">
          <div class="card shadow-sm">
            <div class="card-body">
              <div class="d-flex justify-content-between">
                <div>
                  <div class="text-muted small">Tickets totales</div>
                  <div class="fs-3 fw-bold"><?= (int)$total ?></div>
                </div>
                <div class="display-6 text-muted">
                  <i class="bi bi-ticket-perforated"></i>
                </div>
              </div>

              <div class="mt-3 d-flex gap-2">
                <a class="btn btn-primary w-100" href="<?= BASE_URL ?>?route=user-ticket-new">
                  <i class="bi bi-plus-circle"></i> Crear ticket
                </a>
                <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>?route=user-tickets">
                  <i class="bi bi-list-ul"></i> Ver mis tickets
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-9">
          <div class="card shadow-sm">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-bar-chart-line"></i> Estado de mis tickets</h3>
            </div>
            <div class="card-body">
              <div class="row g-3">
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">Nuevo</div>
                    <div class="fw-bold fs-4 text-primary"><?= (int)$statusCounts['new'] ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">Abierto</div>
                    <div class="fw-bold fs-4 text-info"><?= (int)$statusCounts['open'] ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">En proceso</div>
                    <div class="fw-bold fs-4 text-warning"><?= (int)$statusCounts['in_progress'] ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">En espera</div>
                    <div class="fw-bold fs-4 text-secondary"><?= (int)$statusCounts['on_hold'] ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">Resuelto</div>
                    <div class="fw-bold fs-4 text-success"><?= (int)$statusCounts['resolved'] ?></div>
                  </div>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                  <div class="border rounded p-2 h-100">
                    <div class="small text-muted">Cerrado</div>
                    <div class="fw-bold fs-4 text-dark"><?= (int)$statusCounts['closed'] ?></div>
                  </div>
                </div>
              </div>

              <hr>

              <div class="row g-3">
                <div class="col-12 col-md-6">
                  <div class="small text-muted">Activos (nuevo/abierto/proceso/espera)</div>
                  <div class="fw-semibold mb-1"><?= (int)$activeTotal ?> ticket(s)</div>
                  <div class="progress" role="progressbar" aria-valuenow="<?= (int)$activeTotal ?>" aria-valuemin="0" aria-valuemax="<?= max(1, (int)$total) ?>">
                    <div class="progress-bar bg-info" style="width: <?= $total > 0 ? (int)round(($activeTotal / $total) * 100) : 0 ?>%"></div>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="small text-muted">Resueltos/cerrados</div>
                  <div class="fw-semibold mb-1"><?= (int)$resolvedTotal ?> ticket(s)</div>
                  <div class="progress" role="progressbar" aria-valuenow="<?= (int)$resolvedTotal ?>" aria-valuemin="0" aria-valuemax="<?= max(1, (int)$total) ?>">
                    <div class="progress-bar bg-success" style="width: <?= $total > 0 ? (int)round(($resolvedTotal / $total) * 100) : 0 ?>%"></div>
                  </div>
                </div>
                <div class="col-12">
                  <div class="alert alert-light border mb-0 py-2">
                    <span class="fw-semibold">Tasa de cierre:</span> <?= (int)$closedRate ?>%
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="row g-3 mt-1">
        <div class="col-12 col-lg-5">
          <div class="card shadow-sm h-100">
            <div class="card-header">
              <h3 class="card-title mb-0"><i class="bi bi-pie-chart"></i> Distribución por estado</h3>
            </div>
            <div class="card-body">
              <?php if ($chartTotal <= 0): ?>
                <div class="text-muted">Sin datos para graficar.</div>
              <?php else: ?>
                <?php
                  $distRows = [
                    ['label' => 'Nuevo', 'key' => 'new', 'badge' => 'primary'],
                    ['label' => 'Abierto', 'key' => 'open', 'badge' => 'info'],
                    ['label' => 'En proceso', 'key' => 'in_progress', 'badge' => 'warning text-dark'],
                    ['label' => 'En espera', 'key' => 'on_hold', 'badge' => 'secondary'],
                    ['label' => 'Resuelto', 'key' => 'resolved', 'badge' => 'success'],
                    ['label' => 'Cerrado', 'key' => 'closed', 'badge' => 'dark'],
                  ];
                ?>
                <div class="row g-2 align-items-center">
                  <div class="col-4">
                    <div class="small text-muted mb-1">Porcentaje</div>
                    <?php foreach ($distRows as $r): ?>
                      <?php $pct = $chartTotal > 0 ? (int)round(($statusCounts[$r['key']] / $chartTotal) * 100) : 0; ?>
                      <div class="d-flex justify-content-between border rounded px-2 py-1 mb-1">
                        <span class="text-muted"><?= htmlspecialchars($r['label']) ?></span>
                        <span class="fw-semibold"><?= $pct ?>%</span>
                      </div>
                    <?php endforeach; ?>
                  </div>

                  <div class="col-4 d-flex justify-content-center">
                    <div style="
                      width: 170px;
                      aspect-ratio: 1 / 1;
                      border-radius: 50%;
                      background:
                        conic-gradient(
                          #0d6efd 0% <?= number_format($c1, 2, '.', '') ?>%,
                          #0dcaf0 <?= number_format($c1, 2, '.', '') ?>% <?= number_format($c2, 2, '.', '') ?>%,
                          #ffc107 <?= number_format($c2, 2, '.', '') ?>% <?= number_format($c3, 2, '.', '') ?>%,
                          #6c757d <?= number_format($c3, 2, '.', '') ?>% <?= number_format($c4, 2, '.', '') ?>%,
                          #198754 <?= number_format($c4, 2, '.', '') ?>% <?= number_format($c5, 2, '.', '') ?>%,
                          #212529 <?= number_format($c5, 2, '.', '') ?>% <?= number_format($c6, 2, '.', '') ?>%
                        );
                      position: relative;">
                      <div style="
                        position:absolute;
                        inset: 24%;
                        border-radius: 50%;
                        background: #fff;
                        display:flex;
                        align-items:center;
                        justify-content:center;
                        text-align:center;">
                        <div>
                          <div class="small text-muted">Total</div>
                          <div class="fw-bold fs-5"><?= (int)$chartTotal ?></div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="col-4">
                    <div class="small text-muted mb-1">Estados</div>
                    <?php foreach ($distRows as $r): ?>
                      <div class="d-flex justify-content-between align-items-center border rounded px-2 py-1 mb-1">
                        <span class="badge bg-<?= $r['badge'] ?>"><?= htmlspecialchars($r['label']) ?></span>
                        <span class="fw-semibold"><?= (int)$statusCounts[$r['key']] ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-7">
          <div class="card shadow-sm h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
              <h3 class="card-title mb-0"><i class="bi bi-clock-history"></i> Últimos tickets</h3>
              <a class="btn btn-sm btn-outline-secondary" href="<?= BASE_URL ?>?route=user-tickets">Ver todos</a>
            </div>
            <div class="card-body">
              <?php if (!$recent): ?>
                <div class="text-muted">Aún no registras tickets.</div>
              <?php else: ?>
                <div class="table-responsive">
                  <table class="table table-sm align-middle mb-0">
                    <thead>
                      <tr>
                        <th>Código</th>
                        <th>Título</th>
                        <th>Estado</th>
                        <th>Creado</th>
                        <th></th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($recent as $t): ?>
                        <?php
                          $st = (string)($t['status'] ?? 'new');
                          $badge = match ($st) {
                            'new' => 'primary',
                            'open' => 'info',
                            'in_progress' => 'warning',
                            'on_hold' => 'secondary',
                            'resolved' => 'success',
                            'closed' => 'dark',
                            default => 'secondary'
                          };
                        ?>
                        <tr>
                          <td><?= htmlspecialchars((string)($t['code'] ?? '')) ?></td>
                          <td><?= htmlspecialchars((string)($t['title'] ?? '')) ?></td>
                          <td><span class="badge bg-<?= $badge ?>"><?= htmlspecialchars($st) ?></span></td>
                          <td><?= htmlspecialchars((string)($t['created_at'] ?? '')) ?></td>
                          <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>?route=ticket-view&id=<?= (int)$t['id'] ?>">Ver</a>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>

