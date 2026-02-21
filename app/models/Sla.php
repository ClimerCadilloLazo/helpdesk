<?php
declare(strict_types=1);

class Sla
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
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
}


