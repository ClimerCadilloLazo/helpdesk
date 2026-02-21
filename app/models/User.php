<?php
declare(strict_types=1);

class User
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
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
  public function getAll(int $limit = 500, string $q = ''): array
  {
    $limit = max(1, min(2000, $limit));
    $where = [];
    $params = [];

    if ($q !== '') {
      $like = '%' . $q . '%';
      $where[] = "(nombres LIKE ? OR apellidos LIKE ? OR email LIKE ? OR role LIKE ?)";
      array_push($params, $like, $like, $like, $like);
    }

    $sql = "SELECT * FROM users";
    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY id DESC LIMIT {$limit}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /** ✅ GET BY ID */
  public function getById(int $id): ?array
  {
    $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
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
    $role      = trim((string)($data['role'] ?? 'end_user'));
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
    $isActive = isset($data['is_active']) ? (int)((bool)$data['is_active']) : 1;

    $sql = "INSERT INTO users (nombres, apellidos, email, {$passCol}, role" . ($hasActive ? ", is_active" : "") . ")
            VALUES (:nombres, :apellidos, :email, :password_value, :role" . ($hasActive ? ", :is_active" : "") . ")";

    $stmt = $this->pdo->prepare($sql);

    $params = [
      ':nombres' => $nombres,
      ':apellidos' => $apellidos,
      ':email' => $email,
      ':password_value' => $hash,
      ':role' => $role,
    ];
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
    $role      = trim((string)($data['role'] ?? $user['role']));
    $password  = (string)($data['password'] ?? '');

    if ($nombres === '' || $apellidos === '' || $email === '') return false;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    if ($this->emailExists($email, $id)) return false;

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
      ':role' => $role,
      ':id' => $id,
    ];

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
}

