<?php
declare(strict_types=1);

require_once __DIR__ . '/../layouts/head.php';
require_once __DIR__ . '/../layouts/navbar.php';
require_once __DIR__ . '/../layouts/sidebar_admin.php';

$msg = trim((string)($_GET['msg'] ?? ''));
$q = (string)($_GET['q'] ?? '');
$isActive = (string)($_GET['is_active'] ?? '');
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-diagram-3"></i> Departamentos</h1>
        <a class="btn btn-primary" href="<?= BASE_URL ?>?route=admin-department-new">
          <i class="bi bi-plus-circle"></i> Nuevo
        </a>
      </div>
      <div class="text-muted small">Gestión de áreas / departamentos para asignación y control.</div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">

      <?php if ($msg !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <!-- Filtros -->
      <form class="card mb-3" method="get" action="<?= BASE_URL ?>">
        <input type="hidden" name="route" value="admin-departments">
        <div class="card-body">
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
              <label class="form-label">Buscar</label>
              <input class="form-control" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Nombre o descripción...">
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label">Estado</label>
              <select class="form-select" name="is_active">
                <option value="">(todos)</option>
                <option value="1" <?= ($isActive==='1'?'selected':'') ?>>Activos</option>
                <option value="0" <?= ($isActive==='0'?'selected':'') ?>>Inactivos</option>
              </select>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
              <button class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filtrar</button>
              <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>?route=admin-departments">Limpiar</a>
            </div>
          </div>
        </div>
      </form>

      <!-- Tabla -->
      <div class="card shadow-sm">
        <div class="card-body table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th style="width:70px;">ID</th>
                <th>Nombre</th>
                <th>Descripción</th>
                <th style="width:120px;">Estado</th>
                <th style="width:220px;">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($departments)): ?>
                <tr>
                  <td colspan="5" class="text-center text-muted py-4">No hay departamentos.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($departments as $d): ?>
                  <tr>
                    <td><?= (int)$d['id'] ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars((string)$d['name']) ?></td>
                    <td><?= htmlspecialchars((string)($d['description'] ?? '')) ?></td>
                    <td>
                      <?php if ((int)$d['is_active'] === 1): ?>
                        <span class="badge bg-success">Activo</span>
                      <?php else: ?>
                        <span class="badge bg-secondary">Inactivo</span>
                      <?php endif; ?>
                    </td>
                    <td class="d-flex gap-2">
                      <a class="btn btn-outline-primary btn-sm"
                         href="<?= BASE_URL ?>?route=admin-department-edit&id=<?= (int)$d['id'] ?>">
                        <i class="bi bi-pencil"></i> Editar
                      </a>

                      <a class="btn btn-outline-warning btn-sm"
                         href="<?= BASE_URL ?>?route=admin-department-toggle&id=<?= (int)$d['id'] ?>">
                        <i class="bi bi-power"></i> <?= ((int)$d['is_active']===1?'Desactivar':'Activar') ?>
                      </a>

                      <a class="btn btn-outline-danger btn-sm"
                         onclick="return confirm('¿Eliminar este departamento?');"
                         href="<?= BASE_URL ?>?route=admin-department-delete&id=<?= (int)$d['id'] ?>">
                        <i class="bi bi-trash"></i> Eliminar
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
