<?php
declare(strict_types=1);

class Department
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  public function getAll(array $filters = []): array
  {
    $where = [];
    $params = [];

    if (isset($filters['is_active']) && $filters['is_active'] !== '') {
      $where[] = "d.is_active = ?";
      $params[] = (int)$filters['is_active'];
    }

    if (!empty($filters['q'])) {
      $q = '%' . (string)$filters['q'] . '%';
      $where[] = "(d.name LIKE ? OR d.description LIKE ?)";
      $params[] = $q;
      $params[] = $q;
    }

    $sql = "SELECT d.* FROM departments d";
    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY d.name ASC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getById(int $id): ?array
  {
    $stmt = $this->pdo->prepare("SELECT * FROM departments WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  public function create(array $data): bool
  {
    $name = trim((string)($data['name'] ?? ''));
    if ($name === '') return false;

    $description = trim((string)($data['description'] ?? ''));
    $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    $stmt = $this->pdo->prepare("
      INSERT INTO departments (name, description, is_active, created_at)
      VALUES (?, ?, ?, NOW())
    ");
    return $stmt->execute([$name, ($description !== '' ? $description : null), $isActive]);
  }

  public function update(int $id, array $data): bool
  {
    $name = trim((string)($data['name'] ?? ''));
    if ($id <= 0 || $name === '') return false;

    $description = trim((string)($data['description'] ?? ''));
    $isActive = isset($data['is_active']) ? (int)$data['is_active'] : 1;

    $stmt = $this->pdo->prepare("
      UPDATE departments
      SET name = ?, description = ?, is_active = ?, updated_at = NOW()
      WHERE id = ?
      LIMIT 1
    ");
    return $stmt->execute([$name, ($description !== '' ? $description : null), $isActive, $id]);
  }

  public function toggle(int $id): bool
  {
    if ($id <= 0) return false;
    $stmt = $this->pdo->prepare("
      UPDATE departments
      SET is_active = IF(is_active=1,0,1), updated_at = NOW()
      WHERE id = ?
      LIMIT 1
    ");
    return $stmt->execute([$id]);
  }

  public function delete(int $id): bool
  {
    if ($id <= 0) return false;

    // Si hay FK en users.department_id, esto NO rompe porque ON DELETE SET NULL
    $stmt = $this->pdo->prepare("DELETE FROM departments WHERE id = ? LIMIT 1");
    return $stmt->execute([$id]);
  }
}
