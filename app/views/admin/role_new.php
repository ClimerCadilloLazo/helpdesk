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
        <h1 class="mb-0"><i class="bi bi-plus-circle"></i> Nuevo Rol Configurable</h1>
        <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-roles">
          <i class="bi bi-arrow-left"></i> Volver
        </a>
      </div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">
      <div class="card shadow-sm">
        <div class="card-body">
          <form method="post" action="<?= BASE_URL ?>?route=admin-role-create">
            <div class="row g-3">
              <div class="col-12 col-md-6">
                <label class="form-label">Nombre</label>
                <input class="form-control" name="name" required maxlength="120" placeholder="Ej: Coordinador Académico">
              </div>
              <div class="col-12 col-md-6">
                <label class="form-label">Descripción</label>
                <input class="form-control" name="description" maxlength="255" placeholder="Descripción opcional del perfil">
              </div>
              <div class="col-12 col-md-4">
                <label class="form-label">Rol del sistema</label>
                <select class="form-select" name="system_role" required>
                  <option value="end_user">Usuario final</option>
                  <option value="agent">Agente</option>
                  <option value="admin">Administrador</option>
                </select>
                <div class="form-text">Define navegación base y validaciones del usuario.</div>
              </div>
              <div class="col-12">
                <label class="form-label">Permisos del perfil</label>
                <div class="row g-2">
                  <?php foreach ($catalog as $perm => $label): ?>
                    <div class="col-12 col-md-6 col-xl-4">
                      <div class="form-check border rounded p-2">
                        <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= htmlspecialchars($perm) ?>" id="perm_<?= md5($perm) ?>">
                        <label class="form-check-label" for="perm_<?= md5($perm) ?>">
                          <?= htmlspecialchars($label) ?>
                        </label>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="col-12">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="is_active" id="is_active" checked>
                  <label class="form-check-label" for="is_active">Activo</label>
                </div>
              </div>
              <div class="col-12">
                <button class="btn btn-primary" type="submit">
                  <i class="bi bi-save"></i> Guardar rol
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</main>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
