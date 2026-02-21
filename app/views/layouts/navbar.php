<nav class="app-header navbar navbar-expand bg-body">
  <div class="container-fluid">
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-lte-toggle="sidebar" href="#">
          <i class="bi bi-list"></i>
        </a>
      </li>
    </ul>

    <ul class="navbar-nav ms-auto">
      <li class="nav-item">
        <span class="nav-link">
          <?= htmlspecialchars($_SESSION['user']['nombres'] ?? '') ?>
        </span>
      </li>
      <li class="nav-item">
        <a href="<?= BASE_URL ?>?route=logout" class="nav-link">
          <i class="bi bi-box-arrow-right"></i>
        </a>
      </li>
    </ul>
  </div>
</nav>
