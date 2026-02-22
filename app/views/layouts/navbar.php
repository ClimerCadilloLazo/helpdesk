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
      <?php
        $u = $_SESSION['user'] ?? [];
        $fullName = trim((string)($u['nombres'] ?? '') . ' ' . (string)($u['apellidos'] ?? ''));
        if ($fullName === '') $fullName = (string)($u['nombres'] ?? 'Usuario');
        $photoPath = trim((string)($u['photo_path'] ?? ''));
        $publicBase = rtrim(str_replace('\\', '/', dirname(BASE_URL)), '/');
        if ($publicBase === '.' || $publicBase === '') $publicBase = '';
        $photoUrl = $photoPath !== '' ? ($publicBase . '/' . ltrim($photoPath, '/')) : '';
      ?>
      <li class="nav-item">
        <span class="nav-link d-flex align-items-center gap-2 py-1">
          <?php if ($photoUrl !== ''): ?>
            <img src="<?= htmlspecialchars($photoUrl) ?>"
                 alt="Foto perfil"
                 style="width:34px;height:34px;border-radius:50%;object-fit:cover;border:1px solid #d1d5db;">
          <?php else: ?>
            <span class="d-inline-flex align-items-center justify-content-center"
                  style="width:34px;height:34px;border-radius:50%;background:#e5e7eb;color:#374151;border:1px solid #d1d5db;">
              <i class="bi bi-person-fill"></i>
            </span>
          <?php endif; ?>
          <span class="fw-semibold"><?= htmlspecialchars($fullName) ?></span>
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
