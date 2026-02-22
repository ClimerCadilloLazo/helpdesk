<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../models/Sla.php';

class AdminSlaController
{
  private PDO $pdo;
  private Sla $sla;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->sla = new Sla($pdo);
  }

  private function toMinutes(int $value, string $unit): int
  {
    return match ($unit) {
      'minutes' => $value,
      'hours' => $value * 60,
      'days' => $value * 1440,
      default => $value
    };
  }

  public function index(): void
  {
    requireRole(['admin']);

    $type = (string)($_GET['type'] ?? 'incident');
    if (!in_array($type, ['incident','request'], true)) $type = 'incident';

    $policy = $this->sla->getDefaultPolicy($type);
    $policyId = (int)($policy['id'] ?? 0);

    $rules = $policyId > 0 ? $this->sla->getRulesByPolicyId($policyId) : [];
    $autoCloseMinutes = $this->sla->getAutoCloseMinutes();

    $title = "Configuración de SLA";
    require __DIR__ . '/../views/admin/sla.php';
  }

  public function save(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $type = (string)($_POST['type'] ?? 'incident');
    if (!in_array($type, ['incident','request'], true)) $type = 'incident';

    $policy = $this->sla->getDefaultPolicy($type);
    $policyId = (int)($policy['id'] ?? 0);

    if ($policyId <= 0) {
      header('Location: ' . BASE_URL . '?route=admin-sla&type=' . urlencode($type) . '&msg=' . urlencode('No existe policy default para este tipo.'));
      exit;
    }

    $autoCloseValue = max(0, (int)($_POST['auto_close_value'] ?? 0));
    $autoCloseUnit = (string)($_POST['auto_close_unit'] ?? 'hours');
    if (!in_array($autoCloseUnit, ['minutes', 'hours', 'days'], true)) {
      $autoCloseUnit = 'hours';
    }
    $this->sla->saveAutoCloseMinutes($this->toMinutes($autoCloseValue, $autoCloseUnit));

    foreach (['low','medium','high','critical'] as $u) {
      $respValue = max(1, (int)($_POST["resp_value_$u"] ?? 1));
      $respUnit  = (string)($_POST["resp_unit_$u"] ?? 'hours');

      $resvValue = max(1, (int)($_POST["resv_value_$u"] ?? 1));
      $resvUnit  = (string)($_POST["resv_unit_$u"] ?? 'hours');

      $active    = isset($_POST["act_$u"]) ? 1 : 0;

      if (!in_array($respUnit, ['minutes','hours','days'], true)) $respUnit = 'hours';
      if (!in_array($resvUnit, ['minutes','hours','days'], true)) $resvUnit = 'hours';

      $payload = [
        'response_value' => $respValue,
        'response_unit' => $respUnit,
        'response_minutes' => $this->toMinutes($respValue, $respUnit),
        'resolve_value' => $resvValue,
        'resolve_unit' => $resvUnit,
        'resolve_minutes' => $this->toMinutes($resvValue, $resvUnit),
        'is_active' => $active,
      ];

      $this->sla->upsertRule($policyId, $u, $payload);
    }

    header('Location: ' . BASE_URL . '?route=admin-sla&type=' . urlencode($type) . '&msg=' . urlencode('SLA guardado correctamente.'));
    exit;
  }
}

