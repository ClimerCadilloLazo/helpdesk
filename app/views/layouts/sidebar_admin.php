<?php
declare(strict_types=1);

// ✅ Sidebar Admin completa + "active" por ruta actual
$route = (string)($_GET['route'] ?? '');

/**
 * Marca ACTIVE si coincide EXACTO
 */
function isActive(string $r, string $current): string {
  return ($r === $current) ? ' active' : '';
}

/**
 * ✅ Marca ACTIVE si estás en cualquiera de estas rutas (submódulos)
 * Ej: admin-user-edit / admin-user-new -> sigue activo "Usuarios"
 */
function isActiveAny(array $routes, string $current): string {
  return in_array($current, $routes, true) ? ' active' : '';
}
?>

<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
  <div class="sidebar-brand">
    <a href="<?= BASE_URL ?>?route=admin-dashboard" class="brand-link">
      <span class="brand-text fw-light"><?= htmlspecialchars(brand('app_name', 'Mesa de Ayuda TI')) ?></span>
    </a>
  </div>

  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">

        <?php if (hasPermission('admin.dashboard')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-dashboard" class="nav-link<?= isActive('admin-dashboard', $route) ?>">
              <i class="bi bi-speedometer nav-icon"></i>
              <p>Dashboard</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('admin.tickets')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-tickets" class="nav-link<?= isActiveAny([
              'admin-tickets',
              'admin-ticket-new',
              'admin-ticket-create',
              'admin-ticket-edit',
              'admin-ticket-update',
              'admin-ticket-delete',
            ], $route) ?>">
              <i class="bi bi-ticket-perforated nav-icon"></i>
              <p>Tickets</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('admin.users')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-users" class="nav-link<?= isActiveAny([
              'admin-users',
              'admin-user-new',
              'admin-user-create',
              'admin-user-edit',
              'admin-user-update',
              'admin-user-toggle',
              'admin-user-delete',
            ], $route) ?>">
              <i class="bi bi-people nav-icon"></i>
              <p>Usuarios</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('admin.roles')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-roles" class="nav-link<?= isActiveAny([
              'admin-roles',
              'admin-role-new',
              'admin-role-create',
              'admin-role-edit',
              'admin-role-update',
              'admin-role-toggle',
              'admin-role-delete',
              'admin-roles-matrix',
              'admin-roles-matrix-save',
            ], $route) ?>">
              <i class="nav-icon bi bi-shield-lock"></i>
              <p>Roles Configurables</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('admin.departments')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-departments" class="nav-link<?= isActiveAny([
              'admin-departments',
              'admin-department-new',
              'admin-department-create',
              'admin-department-edit',
              'admin-department-update',
              'admin-department-toggle',
              'admin-department-delete',
            ], $route) ?>">
              <i class="nav-icon bi bi-diagram-3"></i>
              <p>Departamentos</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('admin.categories')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-categories" class="nav-link<?= isActiveAny([
              'admin-categories',
              'admin-category-new',
              'admin-category-create',
              'admin-category-edit',
              'admin-category-update',
              'admin-category-toggle',
              'admin-category-delete',
            ], $route) ?>">
              <i class="nav-icon bi bi-tags"></i>
              <p>Categorías</p>
            </a>
          </li>
        <?php endif; ?>

        <!-- ✅ CONFIGURACIÓN SLA -->
        <?php if (hasPermission('admin.sla')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=admin-sla" class="nav-link<?= isActiveAny([
              'admin-sla',
              'admin-sla-update',
              'admin-sla-save',
            ], $route) ?>">
              <i class="nav-icon bi bi-alarm"></i>
              <p>Configuración SLA</p>
            </a>
          </li>
        <?php endif; ?>

        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=my-profile" class="nav-link<?= isActive('my-profile', $route) ?>">
            <i class="nav-icon bi bi-person-circle"></i>
            <p>Mi Perfil</p>
          </a>
        </li>

        <!-- (Opcional) ajustes / logs si luego lo implementas -->
        <!--
        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=admin-settings" class="nav-link<?= isActive('admin-settings', $route) ?>">
            <i class="nav-icon bi bi-gear"></i>
            <p>Configuración</p>
          </a>
        </li>
        -->

      </ul>
    </nav>
  </div>
</aside>
