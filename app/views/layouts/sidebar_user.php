<?php
$user = $_SESSION['user'] ?? null;
?>
<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
  <div class="sidebar-brand">
    <a href="<?= BASE_URL ?>?route=user-dashboard" class="brand-link">
      <span class="brand-text fw-light">Mesa de Ayuda TI</span>
    </a>
  </div>

  <div class="sidebar-wrapper">
    <nav class="mt-2">
      <ul class="nav sidebar-menu flex-column" role="menu">

        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=user-dashboard" class="nav-link">
            <i class="nav-icon bi bi-speedometer2"></i>
            <p>Dashboard</p>
          </a>
        </li>

        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=user-ticket-new" class="nav-link">
            <i class="nav-icon bi bi-plus-circle"></i>
            <p>Crear Ticket</p>
          </a>
        </li>

        <li class="nav-item">
          <a href="<?= BASE_URL ?>?route=user-tickets" class="nav-link">
            <i class="nav-icon bi bi-list-ul"></i>
            <p>Mis Tickets</p>
          </a>
        </li>

      </ul>
    </nav>
  </div>
</aside>
