<?php
declare(strict_types=1);

class User
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->ensureProfileSchema();
  }

  /* =========================
   * Helpers (BD)
   * ========================= */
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

  private function hasIsActive(): bool
  {
    return $this->columnExists('users', 'is_active');
  }

  private function ensureProfileSchema(): void
  {
    if (!$this->tableExists('users')) return;
    if (!$this->columnExists('users', 'phone')) {
      $this->pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(30) NULL AFTER email");
    }
    if (!$this->columnExists('users', 'language_code')) {
      $this->pdo->exec("ALTER TABLE users ADD COLUMN language_code VARCHAR(10) NOT NULL DEFAULT 'es' AFTER phone");
    }
    if (!$this->columnExists('users', 'photo_path')) {
      $this->pdo->exec("ALTER TABLE users ADD COLUMN photo_path VARCHAR(255) NULL AFTER language_code");
    }
  }

  private function ensureRoleProfilesSchema(): void
  {
    if (!$this->tableExists('roles')) {
      $this->pdo->exec("
        CREATE TABLE roles (
          id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(120) NOT NULL UNIQUE,
          description VARCHAR(255) NULL,
          system_role VARCHAR(20) NOT NULL DEFAULT 'end_user',
          is_active TINYINT(1) NOT NULL DEFAULT 1,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
      ");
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

  private function hasRoleProfileId(): bool
  {
    $this->ensureRoleProfilesSchema();
    return $this->columnExists('users', 'role_id');
  }

  private function hasRolesTable(): bool
  {
    $this->ensureRoleProfilesSchema();
    return $this->tableExists('roles');
  }

  private function hasRoleSystemRoleColumn(): bool
  {
    return $this->hasRolesTable() && $this->columnExists('roles', 'system_role');
  }

  private function hasDepartmentId(): bool
  {
    return $this->columnExists('users', 'department_id');
  }

  private function hasDepartmentsTable(): bool
  {
    return $this->tableExists('departments');
  }

  private function departmentExists(int $departmentId): bool
  {
    if ($departmentId <= 0 || !$this->hasDepartmentsTable()) return false;
    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM departments WHERE id = ? LIMIT 1");
    $stmt->execute([$departmentId]);
    return ((int)$stmt->fetchColumn()) > 0;
  }

  private function roleProfileExists(int $roleId): bool
  {
    if ($roleId <= 0 || !$this->hasRolesTable()) return false;
    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM roles WHERE id = ? LIMIT 1");
    $stmt->execute([$roleId]);
    return ((int)$stmt->fetchColumn()) > 0;
  }

  private function getRoleProfileById(int $roleId): ?array
  {
    if ($roleId <= 0 || !$this->hasRolesTable()) return null;
    $sql = "SELECT id, name, is_active"
      . ($this->hasRoleSystemRoleColumn() ? ", system_role" : ", 'end_user' AS system_role")
      . " FROM roles WHERE id = ? LIMIT 1";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([$roleId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  private function normalizeSystemRole(string $raw): string
  {
    $role = trim(strtolower($raw));
    return in_array($role, ['admin', 'agent', 'end_user'], true) ? $role : 'end_user';
  }

  public function getDepartments(bool $onlyActive = false): array
  {
    if (!$this->hasDepartmentsTable()) return [];

    $sql = "SELECT id, name, is_active FROM departments";
    if ($onlyActive && $this->columnExists('departments', 'is_active')) {
      $sql .= " WHERE is_active = 1";
    }
    $sql .= " ORDER BY name ASC";

    $stmt = $this->pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getRoleProfiles(bool $onlyActive = false): array
  {
    if (!$this->hasRolesTable()) return [];

    $sql = "SELECT id, name, is_active"
      . ($this->hasRoleSystemRoleColumn() ? ", system_role" : ", 'end_user' AS system_role")
      . " FROM roles";
    if ($onlyActive && $this->columnExists('roles', 'is_active')) {
      $sql .= " WHERE is_active = 1";
    }
    $sql .= " ORDER BY name ASC";

    $stmt = $this->pdo->query($sql);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /**
   * ✅ Detecta la columna real del password
   * Ajusta el orden según tu BD si quieres.
   */
  private function detectPasswordColumn(): ?string
  {
    $candidates = ['password', 'password_hash', 'clave', 'contrasena', 'contrasenia', 'pass'];
    foreach ($candidates as $c) {
      if ($this->columnExists('users', $c)) return $c;
    }
    return null;
  }

  /* =========================
   * CRUD
   * ========================= */

  /** ✅ LISTAR (con búsqueda) */
  public function getAll(int $limit = 500, string $q = '', string $roleFilter = ''): array
  {
    $limit = max(1, min(2000, $limit));
    $where = [];
    $params = [];
    $withDept = $this->hasDepartmentId() && $this->hasDepartmentsTable();
    $withRoleProfile = $this->hasRoleProfileId() && $this->hasRolesTable();

    if ($q !== '') {
      $like = '%' . $q . '%';
      if ($withDept && $withRoleProfile) {
        $where[] = "(u.nombres LIKE ? OR u.apellidos LIKE ? OR u.email LIKE ? OR u.role LIKE ? OR d.name LIKE ? OR rp.name LIKE ?)";
        array_push($params, $like, $like, $like, $like, $like, $like);
      } elseif ($withDept) {
        $where[] = "(u.nombres LIKE ? OR u.apellidos LIKE ? OR u.email LIKE ? OR u.role LIKE ? OR d.name LIKE ?)";
        array_push($params, $like, $like, $like, $like, $like);
      } elseif ($withRoleProfile) {
        $where[] = "(u.nombres LIKE ? OR u.apellidos LIKE ? OR u.email LIKE ? OR u.role LIKE ? OR rp.name LIKE ?)";
        array_push($params, $like, $like, $like, $like, $like);
      } else {
        $where[] = "(u.nombres LIKE ? OR u.apellidos LIKE ? OR u.email LIKE ? OR u.role LIKE ?)";
        array_push($params, $like, $like, $like, $like);
      }
    }

    $normalizedRole = $this->normalizeSystemRole($roleFilter);
    if (in_array($roleFilter, ['admin', 'agent', 'end_user'], true)) {
      $where[] = "u.role = ?";
      $params[] = $normalizedRole;
    }

    $sql = "SELECT u.*"
      . ($withDept ? ", d.name AS department_name, d.is_active AS department_active" : "")
      . ($withRoleProfile ? ", rp.name AS role_profile_name, rp.is_active AS role_profile_active" : "")
      . " FROM users u";
    if ($withDept) $sql .= " LEFT JOIN departments d ON d.id = u.department_id";
    if ($withRoleProfile) $sql .= " LEFT JOIN roles rp ON rp.id = u.role_id";
    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY u.id DESC LIMIT {$limit}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /** ✅ GET BY ID */
  public function getById(int $id): ?array
  {
    $withDept = $this->hasDepartmentId() && $this->hasDepartmentsTable();
    $withRoleProfile = $this->hasRoleProfileId() && $this->hasRolesTable();
    $sql = "SELECT u.*"
      . ($withDept ? ", d.name AS department_name, d.is_active AS department_active" : "")
      . ($withRoleProfile ? ", rp.name AS role_profile_name, rp.is_active AS role_profile_active" : "")
      . "
            FROM users u"
      . ($withDept ? " LEFT JOIN departments d ON d.id = u.department_id" : "")
      . ($withRoleProfile ? " LEFT JOIN roles rp ON rp.id = u.role_id" : "")
      . "
            WHERE u.id = ? LIMIT 1";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  /** ✅ EMAIL ÚNICO */
  public function emailExists(string $email, ?int $excludeId = null): bool
  {
    $email = trim(strtolower($email));

    if ($excludeId !== null) {
      $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email)=? AND id <> ? LIMIT 1");
      $stmt->execute([$email, $excludeId]);
    } else {
      $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email)=? LIMIT 1");
      $stmt->execute([$email]);
    }

    return ((int)$stmt->fetchColumn()) > 0;
  }

  /** ✅ CREATE (password obligatorio) */
  public function create(array $data): int
  {
    $nombres   = trim((string)($data['nombres'] ?? ''));
    $apellidos = trim((string)($data['apellidos'] ?? ''));
    $email     = trim((string)($data['email'] ?? ''));
    $roleInput = trim((string)($data['role'] ?? 'end_user'));
    $password  = (string)($data['password'] ?? '');

    if ($nombres === '' || $apellidos === '' || $email === '' || $password === '') return 0;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 0;
    if ($this->emailExists($email)) return 0;

    $passCol = $this->detectPasswordColumn();
    if ($passCol === null) {
      // No hay ninguna columna de password en BD
      return 0;
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);

    $hasActive = $this->hasIsActive();
    $hasDept = $this->hasDepartmentId() && $this->hasDepartmentsTable();
    $hasRoleProfile = $this->hasRoleProfileId() && $this->hasRolesTable();
    $isActive = isset($data['is_active']) ? (int)((bool)$data['is_active']) : 1;
    $departmentId = (int)($data['department_id'] ?? 0);
    $roleId = (int)($data['role_id'] ?? 0);
    $role = $this->normalizeSystemRole($roleInput);

    if ($hasRoleProfile) {
      if ($roleId <= 0) return 0;
      $roleProfile = $this->getRoleProfileById($roleId);
      if (!$roleProfile) return 0;
      $role = $this->normalizeSystemRole((string)($roleProfile['system_role'] ?? 'end_user'));
    }

    $requiresDept = in_array($role, ['agent', 'end_user'], true);
    if ($hasDept) {
      if ($requiresDept && $departmentId <= 0) return 0;
      if ($departmentId > 0 && !$this->departmentExists($departmentId)) return 0;
    }
    if ($hasRoleProfile && !$this->roleProfileExists($roleId)) return 0;

    $sql = "INSERT INTO users (nombres, apellidos, email, {$passCol}, role"
      . ($hasDept ? ", department_id" : "")
      . ($hasRoleProfile ? ", role_id" : "")
      . ($hasActive ? ", is_active" : "")
      . ")
            VALUES (:nombres, :apellidos, :email, :password_value, :role"
      . ($hasDept ? ", :department_id" : "")
      . ($hasRoleProfile ? ", :role_id" : "")
      . ($hasActive ? ", :is_active" : "")
      . ")";

    $stmt = $this->pdo->prepare($sql);

    $params = [
      ':nombres' => $nombres,
      ':apellidos' => $apellidos,
      ':email' => $email,
      ':password_value' => $hash,
      ':role' => $role,
    ];
    if ($hasDept) $params[':department_id'] = $departmentId > 0 ? $departmentId : null;
    if ($hasRoleProfile) $params[':role_id'] = $roleId > 0 ? $roleId : null;
    if ($hasActive) $params[':is_active'] = $isActive;

    $ok = $stmt->execute($params);
    if (!$ok) return 0;

    return (int)$this->pdo->lastInsertId();
  }

  /** ✅ UPDATE (password opcional) */
  public function update(int $id, array $data): bool
  {
    $user = $this->getById($id);
    if (!$user) return false;

    $nombres   = trim((string)($data['nombres'] ?? $user['nombres']));
    $apellidos = trim((string)($data['apellidos'] ?? $user['apellidos']));
    $email     = trim((string)($data['email'] ?? $user['email']));
    $password  = (string)($data['password'] ?? '');

    if ($nombres === '' || $apellidos === '' || $email === '') return false;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    if ($this->emailExists($email, $id)) return false;
    $hasDept = $this->hasDepartmentId() && $this->hasDepartmentsTable();
    $hasRoleProfile = $this->hasRoleProfileId() && $this->hasRolesTable();
    $effectiveRole = $this->normalizeSystemRole(trim((string)($data['role'] ?? $user['role'])));
    $effectiveDeptId = (int)($data['department_id'] ?? ($user['department_id'] ?? 0));
    $effectiveRoleId = (int)($data['role_id'] ?? ($user['role_id'] ?? 0));

    if ($hasRoleProfile) {
      if ($effectiveRoleId <= 0) return false;
      $effectiveRoleProfile = $this->getRoleProfileById($effectiveRoleId);
      if (!$effectiveRoleProfile) return false;
      $effectiveRole = $this->normalizeSystemRole((string)($effectiveRoleProfile['system_role'] ?? 'end_user'));
    }

    $requiresDept = in_array($effectiveRole, ['agent', 'end_user'], true);
    if ($hasDept) {
      if ($requiresDept && $effectiveDeptId <= 0) return false;
      if ($effectiveDeptId > 0 && !$this->departmentExists($effectiveDeptId)) return false;
    }
    if ($hasRoleProfile && !$this->roleProfileExists($effectiveRoleId)) return false;

    $fields = [
      "nombres = :nombres",
      "apellidos = :apellidos",
      "email = :email",
      "role = :role",
    ];

    $params = [
      ':nombres' => $nombres,
      ':apellidos' => $apellidos,
      ':email' => $email,
      ':role' => $effectiveRole,
      ':id' => $id,
    ];

    if ($hasDept && array_key_exists('department_id', $data)) {
      $departmentId = (int)$data['department_id'];
      $fields[] = "department_id = :department_id";
      $params[':department_id'] = $departmentId > 0 ? $departmentId : null;
    }

    if ($hasRoleProfile && array_key_exists('role_id', $data)) {
      $roleId = (int)$data['role_id'];
      $fields[] = "role_id = :role_id";
      $params[':role_id'] = $roleId > 0 ? $roleId : null;
    }

    // password opcional
    if ($password !== '') {
      $passCol = $this->detectPasswordColumn();
      if ($passCol !== null) {
        $fields[] = "{$passCol} = :password_value";
        $params[':password_value'] = password_hash($password, PASSWORD_BCRYPT);
      }
    }

    // is_active opcional
    if ($this->hasIsActive() && array_key_exists('is_active', $data)) {
      $fields[] = "is_active = :is_active";
      $params[':is_active'] = (int)((bool)$data['is_active']);
    }

    $sql = "UPDATE users SET " . implode(", ", $fields) . " WHERE id = :id";
    $stmt = $this->pdo->prepare($sql);
    return (bool)$stmt->execute($params);
  }

  /** ✅ TOGGLE ACTIVO */
  public function toggle(int $id): bool
  {
    if (!$this->hasIsActive()) return false;

    $stmt = $this->pdo->prepare("UPDATE users SET is_active = IF(is_active=1,0,1) WHERE id = ?");
    return (bool)$stmt->execute([$id]);
  }

  /** ✅ DELETE */
  public function delete(int $id): bool
  {
    $stmt = $this->pdo->prepare("DELETE FROM users WHERE id = ?");
    return (bool)$stmt->execute([$id]);
  }

  public function updateOwnProfile(int $id, array $data): bool
  {
    $user = $this->getById($id);
    if (!$user) return false;

    $nombres = trim((string)($data['nombres'] ?? $user['nombres']));
    $apellidos = trim((string)($data['apellidos'] ?? $user['apellidos']));
    $phone = trim((string)($data['phone'] ?? ($user['phone'] ?? '')));
    $language = trim(strtolower((string)($data['language_code'] ?? ($user['language_code'] ?? 'es'))));

    if ($nombres === '' || $apellidos === '') return false;
    if (!in_array($language, ['es', 'en', 'pt'], true)) $language = 'es';
    if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) return false;

    $fields = [
      "nombres = :nombres",
      "apellidos = :apellidos",
      "phone = :phone",
      "language_code = :language_code",
    ];
    $params = [
      ':nombres' => $nombres,
      ':apellidos' => $apellidos,
      ':phone' => ($phone !== '' ? $phone : null),
      ':language_code' => $language,
      ':id' => $id,
    ];

    if (array_key_exists('photo_path', $data)) {
      $fields[] = "photo_path = :photo_path";
      $photoPath = trim((string)$data['photo_path']);
      $params[':photo_path'] = ($photoPath !== '' ? $photoPath : null);
    }

    $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = :id";
    $stmt = $this->pdo->prepare($sql);
    return (bool)$stmt->execute($params);
  }
}

