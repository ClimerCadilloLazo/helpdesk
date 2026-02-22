<?php
declare(strict_types=1);

class Role
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->ensureSchema();
  }

  private function tableExists(string $table): bool
  {
    $stmt = $this->pdo->prepare("
      SELECT COUNT(*)
      FROM information_schema.tables
      WHERE table_schema = DATABASE()
        AND table_name = ?
      LIMIT 1
    ");
    $stmt->execute([$table]);
    return ((int)$stmt->fetchColumn()) > 0;
  }

  private function columnExists(string $table, string $column): bool
  {
    $stmt = $this->pdo->prepare("
      SELECT COUNT(*)
      FROM information_schema.columns
      WHERE table_schema = DATABASE()
        AND table_name = ?
        AND column_name = ?
      LIMIT 1
    ");
    $stmt->execute([$table, $column]);
    return ((int)$stmt->fetchColumn()) > 0;
  }

  private function ensureSchema(): void
  {
    if (!$this->tableExists('roles')) {
      $this->pdo->exec("
        CREATE TABLE roles (
          id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(120) NOT NULL UNIQUE,
          description VARCHAR(255) NULL,
          system_role VARCHAR(20) NOT NULL DEFAULT 'end_user',
          permissions_json TEXT NULL,
          is_active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
      ");
    }

    if ($this->tableExists('roles') && !$this->columnExists('roles', 'permissions_json')) {
      $this->pdo->exec("ALTER TABLE roles ADD COLUMN permissions_json TEXT NULL AFTER description");
    }

    if ($this->tableExists('roles') && !$this->columnExists('roles', 'system_role')) {
      $this->pdo->exec("ALTER TABLE roles ADD COLUMN system_role VARCHAR(20) NOT NULL DEFAULT 'end_user' AFTER description");
      $this->pdo->exec("UPDATE roles SET system_role = " . $this->pdo->quote('admin') . " WHERE LOWER(name) LIKE '%admin%'");
      $this->pdo->exec("UPDATE roles SET system_role = " . $this->pdo->quote('agent') . " WHERE LOWER(name) LIKE '%agent%' OR LOWER(name) LIKE '%agente%'");
    }

    if ($this->tableExists('users') && !$this->columnExists('users', 'role_id')) {
      $this->pdo->exec("ALTER TABLE users ADD COLUMN role_id INT NULL AFTER role");
      $this->pdo->exec("CREATE INDEX idx_users_role_id ON users (role_id)");
    }
  }

  public function getAll(array $filters = []): array
  {
    $where = [];
    $params = [];

    if (isset($filters['is_active']) && $filters['is_active'] !== '') {
      $where[] = "r.is_active = ?";
      $params[] = (int)$filters['is_active'];
    }

    if (!empty($filters['q'])) {
      $q = '%' . (string)$filters['q'] . '%';
      $where[] = "(r.name LIKE ? OR r.description LIKE ?)";
      $params[] = $q;
      $params[] = $q;
    }

    $sql = "SELECT r.* FROM roles r";
    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY r.name ASC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getById(int $id): ?array
  {
    $stmt = $this->pdo->prepare("SELECT * FROM roles WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  public function create(array $data): bool
  {
    $name = trim((string)($data['name'] ?? ''));
    if ($name === '') return false;

    $description = trim((string)($data['description'] ?? ''));
    $systemRole = $this->normalizeSystemRole((string)($data['system_role'] ?? 'end_user'));
    $isActive = isset($data['is_active']) ? (int)((bool)$data['is_active']) : 1;
    $permissions = $this->normalizePermissions($data['permissions'] ?? []);
    $permissionsJson = $permissions ? json_encode($permissions, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $this->pdo->prepare("
      INSERT INTO roles (name, description, system_role, permissions_json, is_active, created_at)
      VALUES (?, ?, ?, ?, ?, NOW())
    ");
    return (bool)$stmt->execute([$name, ($description !== '' ? $description : null), $systemRole, $permissionsJson, $isActive]);
  }

  public function update(int $id, array $data): bool
  {
    $name = trim((string)($data['name'] ?? ''));
    if ($id <= 0 || $name === '') return false;

    $description = trim((string)($data['description'] ?? ''));
    $systemRole = $this->normalizeSystemRole((string)($data['system_role'] ?? 'end_user'));
    $isActive = isset($data['is_active']) ? (int)((bool)$data['is_active']) : 1;
    $permissions = $this->normalizePermissions($data['permissions'] ?? []);
    $permissionsJson = $permissions ? json_encode($permissions, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $this->pdo->prepare("
      UPDATE roles
      SET name = ?, description = ?, system_role = ?, permissions_json = ?, is_active = ?, updated_at = NOW()
      WHERE id = ?
      LIMIT 1
    ");
    return (bool)$stmt->execute([$name, ($description !== '' ? $description : null), $systemRole, $permissionsJson, $isActive, $id]);
  }

  public function toggle(int $id): bool
  {
    if ($id <= 0) return false;
    $stmt = $this->pdo->prepare("
      UPDATE roles
      SET is_active = IF(is_active=1,0,1), updated_at = NOW()
      WHERE id = ?
      LIMIT 1
    ");
    return (bool)$stmt->execute([$id]);
  }

  public function delete(int $id): bool
  {
    if ($id <= 0) return false;

    if ($this->tableExists('users') && $this->columnExists('users', 'role_id')) {
      $stmt = $this->pdo->prepare("UPDATE users SET role_id = NULL WHERE role_id = ?");
      $stmt->execute([$id]);
    }

    $stmt = $this->pdo->prepare("DELETE FROM roles WHERE id = ? LIMIT 1");
    return (bool)$stmt->execute([$id]);
  }

  public function getPermissionsCatalog(): array
  {
    return [
      'admin.dashboard' => 'Admin: Dashboard',
      'admin.tickets' => 'Admin: Tickets',
      'admin.users' => 'Admin: Usuarios',
      'admin.departments' => 'Admin: Departamentos',
      'admin.categories' => 'Admin: Categorías',
      'admin.sla' => 'Admin: SLA',
      'admin.roles' => 'Admin: Roles configurables',
      'agent.dashboard' => 'Agente: Dashboard',
      'agent.tickets' => 'Agente: Mis tickets',
      'agent.queue' => 'Agente: Cola',
      'end_user.dashboard' => 'Usuario final: Dashboard',
      'end_user.tickets' => 'Usuario final: Mis tickets',
      'end_user.create_ticket' => 'Usuario final: Crear ticket',
      'ticket.view' => 'General: Ver detalle ticket',
      'ticket.reply' => 'General: Responder ticket',
    ];
  }

  public function parsePermissions(?string $permissionsJson): array
  {
    if (!$permissionsJson) return [];
    $decoded = json_decode($permissionsJson, true);
    if (!is_array($decoded)) return [];
    return $this->normalizePermissions($decoded);
  }

  public function updatePermissions(int $id, array $permissions): bool
  {
    if ($id <= 0) return false;
    $normalized = $this->normalizePermissions($permissions);
    $json = $normalized ? json_encode($normalized, JSON_UNESCAPED_UNICODE) : null;
    $stmt = $this->pdo->prepare("
      UPDATE roles
      SET permissions_json = ?, updated_at = NOW()
      WHERE id = ?
      LIMIT 1
    ");
    return (bool)$stmt->execute([$json, $id]);
  }

  private function normalizePermissions(mixed $raw): array
  {
    $catalog = $this->getPermissionsCatalog();
    $allowed = array_keys($catalog);
    $list = is_array($raw) ? $raw : [];
    $out = [];
    foreach ($list as $p) {
      $perm = trim((string)$p);
      if ($perm !== '' && in_array($perm, $allowed, true)) {
        $out[] = $perm;
      }
    }
    return array_values(array_unique($out));
  }

  private function normalizeSystemRole(string $raw): string
  {
    $role = trim(strtolower($raw));
    return in_array($role, ['admin', 'agent', 'end_user'], true) ? $role : 'end_user';
  }
}
