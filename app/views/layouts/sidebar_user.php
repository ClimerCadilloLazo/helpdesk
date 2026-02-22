<?php
$user = $_SESSION['user'] ?? null;
?>
<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
  <div class="sidebar-brand">
    <a href="<?= BASE_URL ?>?route=user-dashboard" class="brand-link">
      <span class="brand-text fw-light"><?= htmlspecialchars(brand('app_name', 'Mesa de Ayuda TI')) ?></span>
    </a>
  </div>

  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <ul class="nav sidebar-menu flex-column" role="menu">

        <?php if (hasPermission('end_user.dashboard')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=user-dashboard" class="nav-link">
              <i class="nav-icon bi bi-speedometer2"></i>
              <p>Dashboard</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('end_user.create_ticket')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=user-ticket-new" class="nav-link">
              <i class="nav-icon bi bi-plus-circle"></i>
              <p>Crear Ticket</p>
            </a>
          </li>
        <?php endif; ?>

        <?php if (hasPermission('end_user.tickets')): ?>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>?route=user-tickets" class="nav-link">
              <i class="nav-icon bi bi-list-ul"></i>
              <p>Mis Tickets</p>
            </a>
          </li>
        <?php endif; ?>

        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=my-profile" class="nav-link">
            <i class="nav-icon bi bi-person-circle"></i>
            <p>Mi Perfil</p>
          </a>
        </li>

      </ul>
    </nav>
  </div>
</aside>
