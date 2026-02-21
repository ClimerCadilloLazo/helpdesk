<?php
declare(strict_types=1);

require_once __DIR__ . '/../layouts/head.php';
require_once __DIR__ . '/../layouts/navbar.php';
require_once __DIR__ . '/../layouts/sidebar_admin.php';
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-plus-circle"></i> Nuevo Departamento</h1>
        <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>?route=admin-departments">
          Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">
      <div class="card shadow-sm">
        <div class="card-body">
          <form method="post" action="<?= BASE_URL ?>?route=admin-department-create">
            <div class="mb-3">
              <label class="form-label">Nombre</label>
              <input name="name" class="form-control" required maxlength="120" placeholder="Ej: TI Infraestructura">
            </div>

            <div class="mb-3">
              <label class="form-label">Descripción</label>
              <input name="description" class="form-control" maxlength="255" placeholder="Opcional">
            </div>

            <div class="mb-3">
              <label class="form-label">Estado</label>
              <select name="is_active" class="form-select">
                <option value="1" selected>Activo</option>
                <option value="0">Inactivo</option>
              </select>
            </div>

            <button class="btn btn-primary">
              <i class="bi bi-save"></i> Guardar
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
