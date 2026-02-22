<?php
declare(strict_types=1);

class Sla
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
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

  private function ensureSettingsTable(): void
  {
    if ($this->tableExists('system_settings')) return;

    $this->pdo->exec("
      CREATE TABLE IF NOT EXISTS system_settings (
        setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
  }

  /* =========================
   * Policy
   * ========================= */
  public function getDefaultPolicy(string $type): ?array
  {
    $stmt = $this->pdo->prepare("
      SELECT *
      FROM sla_policies
      WHERE applies_to_type = ?
        AND is_active = 1
        AND is_default = 1
      LIMIT 1
    ");
    $stmt->execute([$type]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  public function getPolicyById(int $id): ?array
  {
    $stmt = $this->pdo->prepare("SELECT * FROM sla_policies WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  /* =========================
   * Rules
   * ========================= */
  public function getRulesByPolicyId(int $policyId): array
  {
    $stmt = $this->pdo->prepare("
      SELECT *
      FROM sla_rules
      WHERE policy_id = ?
      ORDER BY FIELD(urgency,'low','medium','high','critical')
    ");
    $stmt->execute([$policyId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $map = [];
    foreach ($rows as $r) {
      $map[(string)$r['urgency']] = $r;
    }
    return $map;
  }

  public function upsertRule(int $policyId, string $urgency, array $payload): void
  {
    // payload: response_value,response_unit,response_minutes,resolve_value,resolve_unit,resolve_minutes,is_active
    $stmt = $this->pdo->prepare("
      INSERT INTO sla_rules
        (policy_id, urgency, response_value, response_unit, response_minutes, resolve_value, resolve_unit, resolve_minutes, is_active, updated_at)
      VALUES
        (:policy_id, :urgency, :rv, :ru, :rm, :sv, :su, :sm, :active, NOW())
      ON DUPLICATE KEY UPDATE
        response_value = VALUES(response_value),
        response_unit  = VALUES(response_unit),
        response_minutes = VALUES(response_minutes),
        resolve_value = VALUES(resolve_value),
        resolve_unit  = VALUES(resolve_unit),
        resolve_minutes = VALUES(resolve_minutes),
        is_active = VALUES(is_active),
        updated_at = NOW()
    ");
    $stmt->execute([
      ':policy_id' => $policyId,
      ':urgency' => $urgency,
      ':rv' => (int)$payload['response_value'],
      ':ru' => (string)$payload['response_unit'],
      ':rm' => (int)$payload['response_minutes'],
      ':sv' => (int)$payload['resolve_value'],
      ':su' => (string)$payload['resolve_unit'],
      ':sm' => (int)$payload['resolve_minutes'],
      ':active' => (int)$payload['is_active'],
    ]);
  }

  public function getAutoCloseMinutes(): int
  {
    $this->ensureSettingsTable();

    $stmt = $this->pdo->prepare("
      SELECT setting_value
      FROM system_settings
      WHERE setting_key = 'tickets_auto_close_minutes'
      LIMIT 1
    ");
    $stmt->execute();
    $v = (int)($stmt->fetchColumn() ?: 0);
    return max(0, $v);
  }

  public function saveAutoCloseMinutes(int $minutes): void
  {
    $this->ensureSettingsTable();
    $minutes = max(0, $minutes);

    $stmt = $this->pdo->prepare("
      INSERT INTO system_settings (setting_key, setting_value, updated_at)
      VALUES ('tickets_auto_close_minutes', :v, NOW())
      ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
    ");
    $stmt->execute([':v' => (string)$minutes]);
  }
}


