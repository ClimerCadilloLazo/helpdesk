<?php
declare(strict_types=1);

require_once __DIR__ . '/../layouts/head.php';
require_once __DIR__ . '/../layouts/navbar.php';
require_once __DIR__ . '/../layouts/sidebar_admin.php';

$msg = trim((string)($_GET['msg'] ?? ''));
?>

<main class="app-main">
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="d-flex align-items-center justify-content-between">
        <h1 class="mb-0"><i class="bi bi-grid-3x3-gap"></i> Matriz de Permisos</h1>
        <a class="btn btn-outline-dark" href="<?= BASE_URL ?>?route=admin-roles">
          <i class="bi bi-arrow-left"></i> Volver a Roles
        </a>
      </div>
      <div class="text-muted small">Activa o desactiva permisos por cada perfil configurable.</div>
    </div>
  </div>

  <div class="app-content">
    <div class="container-fluid py-3">
      <?php if ($msg !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <div class="row g-2">
            <div class="col-12 col-md-4">
              <label class="form-label">Buscar permiso</label>
              <input id="permSearch" class="form-control" placeholder="Ej: tickets, dashboard, agent.queue...">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label">Módulo</label>
              <select id="moduleFilter" class="form-select">
                <option value="">Todos</option>
                <option value="admin">Admin</option>
                <option value="agent">Agente</option>
                <option value="end_user">Usuario final</option>
                <option value="ticket">Tickets (general)</option>
              </select>
            </div>
            <div class="col-12 col-md-4 d-flex align-items-end">
              <button id="clearFilters" type="button" class="btn btn-outline-secondary w-100">
                <i class="bi bi-x-circle"></i> Limpiar filtros
              </button>
            </div>
          </div>
          <hr>
          <div class="row g-2">
            <div class="col-12 col-md-4">
              <label class="form-label">Aplicar preset a perfil</label>
              <select id="presetRoleTarget" class="form-select">
                <?php foreach ($roles as $r): ?>
                  <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars((string)$r['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-md-8 d-flex align-items-end flex-wrap gap-2">
              <button type="button" class="btn btn-outline-primary preset-btn" data-preset="admin">Solo Admin</button>
              <button type="button" class="btn btn-outline-info preset-btn" data-preset="agent">Solo Agente</button>
              <button type="button" class="btn btn-outline-success preset-btn" data-preset="end_user">Solo Usuario final</button>
              <button type="button" class="btn btn-outline-dark preset-btn" data-preset="read_min">Lectura mínima</button>
              <button type="button" class="btn btn-outline-danger preset-btn" data-preset="clear">Limpiar visibles</button>
              <button type="button" class="btn btn-warning text-dark" id="applyPresetAll">
                <i class="bi bi-lightning"></i> Aplicar preset a todos
              </button>
            </div>
          </div>
        </div>
      </div>

      <form method="post" action="<?= BASE_URL ?>?route=admin-roles-matrix-save" class="card shadow-sm">
        <div class="card-body table-responsive">
          <table class="table table-bordered table-hover align-middle" id="permissionsMatrix">
            <thead>
              <tr>
                <th style="min-width:280px;">Permiso</th>
                <?php foreach ($roles as $r): ?>
                  <th class="text-center" style="min-width:140px;">
                    <div class="fw-semibold"><?= htmlspecialchars((string)$r['name']) ?></div>
                    <div class="form-check d-inline-flex align-items-center gap-1 mt-1">
                      <input class="form-check-input role-toggle-all" type="checkbox" data-role-id="<?= (int)$r['id'] ?>" id="all_role_<?= (int)$r['id'] ?>">
                      <label class="form-check-label small text-muted" for="all_role_<?= (int)$r['id'] ?>">Todo</label>
                    </div>
                  </th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($catalog as $perm => $label): ?>
                <tr class="perm-row" data-perm="<?= htmlspecialchars($perm) ?>">
                  <td>
                    <div class="fw-semibold"><?= htmlspecialchars($label) ?></div>
                    <div class="small text-muted"><code><?= htmlspecialchars($perm) ?></code></div>
                  </td>
                  <?php foreach ($roles as $r): ?>
                    <?php
                      $rid = (int)$r['id'];
                      $checked = in_array($perm, $rolePermissions[$rid] ?? [], true);
                    ?>
                    <td class="text-center">
                      <input class="form-check-input perm-cell" type="checkbox" name="matrix[<?= $rid ?>][]" value="<?= htmlspecialchars($perm) ?>" data-role-id="<?= $rid ?>" <?= $checked ? 'checked' : '' ?>>
                    </td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="card-footer d-flex justify-content-end">
          <button class="btn btn-primary" type="submit">
            <i class="bi bi-save"></i> Guardar matriz
          </button>
        </div>
      </form>
    </div>
  </div>
</main>

<script>
  (function () {
    const search = document.getElementById('permSearch');
    const moduleFilter = document.getElementById('moduleFilter');
    const clearBtn = document.getElementById('clearFilters');
    const presetRoleTarget = document.getElementById('presetRoleTarget');
    const presetBtns = Array.from(document.querySelectorAll('.preset-btn'));
    const applyPresetAllBtn = document.getElementById('applyPresetAll');
    const rows = Array.from(document.querySelectorAll('#permissionsMatrix .perm-row'));
    const roleToggles = Array.from(document.querySelectorAll('.role-toggle-all'));

    const getModule = (perm) => {
      const idx = perm.indexOf('.');
      return idx > 0 ? perm.slice(0, idx) : perm;
    };

    const applyFilters = () => {
      const q = (search?.value || '').trim().toLowerCase();
      const mod = (moduleFilter?.value || '').trim();

      rows.forEach((row) => {
        const perm = (row.getAttribute('data-perm') || '').toLowerCase();
        const text = row.textContent.toLowerCase();
        const moduleMatch = mod === '' || getModule(perm) === mod;
        const queryMatch = q === '' || perm.includes(q) || text.includes(q);
        row.style.display = (moduleMatch && queryMatch) ? '' : 'none';
      });
    };

    const syncRoleToggle = (roleId) => {
      const visibleCells = rows
        .filter((r) => r.style.display !== 'none')
        .flatMap((r) => Array.from(r.querySelectorAll('.perm-cell[data-role-id="' + roleId + '"]')));
      const toggle = document.querySelector('.role-toggle-all[data-role-id="' + roleId + '"]');
      if (!toggle || visibleCells.length === 0) {
        if (toggle) toggle.checked = false;
        return;
      }
      toggle.checked = visibleCells.every((c) => c.checked);
    };

    const matchesPreset = (perm, preset) => {
      if (preset === 'admin') return perm.startsWith('admin.') || perm === 'ticket.view' || perm === 'ticket.reply';
      if (preset === 'agent') return perm.startsWith('agent.') || perm === 'ticket.view' || perm === 'ticket.reply';
      if (preset === 'end_user') return perm.startsWith('end_user.') || perm === 'ticket.view' || perm === 'ticket.reply';
      if (preset === 'read_min') return perm.endsWith('.dashboard') || perm === 'ticket.view';
      return false;
    };

    const applyPresetToVisible = (preset) => {
      const roleId = presetRoleTarget?.value || '';
      if (!roleId) return;

      applyPresetToRoleVisible(roleId, preset);
    };

    const applyPresetToRoleVisible = (roleId, preset) => {
      rows
        .filter((r) => r.style.display !== 'none')
        .forEach((row) => {
          const perm = row.getAttribute('data-perm') || '';
          const cell = row.querySelector('.perm-cell[data-role-id="' + roleId + '"]');
          if (!cell) return;
          if (preset === 'clear') {
            cell.checked = false;
            return;
          }
          cell.checked = matchesPreset(perm, preset);
        });

      syncRoleToggle(roleId);
    };

    const applyPresetToAllRolesVisible = (preset) => {
      const roleIds = roleToggles
        .map((t) => t.getAttribute('data-role-id'))
        .filter((v) => !!v);
      roleIds.forEach((roleId) => applyPresetToRoleVisible(roleId, preset));
    };

    roleToggles.forEach((toggle) => {
      toggle.addEventListener('change', () => {
        const roleId = toggle.getAttribute('data-role-id');
        rows
          .filter((r) => r.style.display !== 'none')
          .forEach((row) => {
            const cell = row.querySelector('.perm-cell[data-role-id="' + roleId + '"]');
            if (cell) cell.checked = toggle.checked;
          });
      });
    });

    document.querySelectorAll('.perm-cell').forEach((cell) => {
      cell.addEventListener('change', () => {
        const roleId = cell.getAttribute('data-role-id');
        if (roleId) syncRoleToggle(roleId);
      });
    });

    search?.addEventListener('input', () => {
      applyFilters();
      roleToggles.forEach((t) => syncRoleToggle(t.getAttribute('data-role-id')));
    });
    moduleFilter?.addEventListener('change', () => {
      applyFilters();
      roleToggles.forEach((t) => syncRoleToggle(t.getAttribute('data-role-id')));
    });
    clearBtn?.addEventListener('click', () => {
      if (search) search.value = '';
      if (moduleFilter) moduleFilter.value = '';
      applyFilters();
      roleToggles.forEach((t) => syncRoleToggle(t.getAttribute('data-role-id')));
    });
    presetBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const preset = btn.getAttribute('data-preset') || '';
        applyPresetToVisible(preset);
      });
    });
    applyPresetAllBtn?.addEventListener('click', () => {
      const preset = prompt('Preset global: escribe admin, agent, end_user, read_min o clear', 'read_min');
      if (!preset) return;
      const p = preset.trim();
      if (!['admin', 'agent', 'end_user', 'read_min', 'clear'].includes(p)) {
        alert('Preset inválido.');
        return;
      }
      if (!confirm('Esto aplicará el preset a TODOS los perfiles visibles. ¿Continuar?')) return;
      applyPresetToAllRolesVisible(p);
    });

    applyFilters();
    roleToggles.forEach((t) => syncRoleToggle(t.getAttribute('data-role-id')));
  })();
</script>

<?php require __DIR__ . '/../layouts/footer.php'; ?>
