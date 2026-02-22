<?php
declare(strict_types=1);

class Ticket
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->ensureObserversSchema();
    $this->ensureLifecycleSchema();
    $this->ensureAttachmentsSchema();
  }

  /* =========================================================
   * Helpers BD
   * ========================================================= */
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

  private function detectActivityActorColumn(): ?string
  {
    if (!$this->tableExists('ticket_activities')) return null;

    foreach (['actor_id','user_id','performed_by','created_by'] as $col) {
      if ($this->columnExists('ticket_activities', $col)) return $col;
    }
    return null;
  }

  private function activityHasFromTo(): bool
  {
    if (!$this->tableExists('ticket_activities')) return false;
    return $this->columnExists('ticket_activities', 'from_status')
        && $this->columnExists('ticket_activities', 'to_status');
  }

  private function getAutoCloseMinutesSetting(): int
  {
    if (!$this->tableExists('system_settings')) return 0;

    $stmt = $this->pdo->prepare("
      SELECT setting_value
      FROM system_settings
      WHERE setting_key = 'tickets_auto_close_minutes'
      LIMIT 1
    ");
    $stmt->execute();
    return max(0, (int)($stmt->fetchColumn() ?: 0));
  }

  private function ensureObserversSchema(): void
  {
    if (!$this->tableExists('ticket_watchers')) {
      $this->pdo->exec("
        CREATE TABLE ticket_watchers (
          id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
          ticket_id INT NOT NULL,
          user_id INT NOT NULL,
          added_by INT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_ticket_watchers_ticket_user (ticket_id, user_id),
          INDEX idx_ticket_watchers_ticket (ticket_id),
          INDEX idx_ticket_watchers_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
      ");
    } elseif (!$this->columnExists('ticket_watchers', 'added_by')) {
      $this->pdo->exec("ALTER TABLE ticket_watchers ADD COLUMN added_by INT NULL AFTER user_id");
    }
  }

  private function ensureLifecycleSchema(): void
  {
    if (!$this->tableExists('tickets')) return;

    if (!$this->columnExists('tickets', 'resolved_at')) {
      $this->pdo->exec("ALTER TABLE tickets ADD COLUMN resolved_at DATETIME NULL");
    }
    if (!$this->columnExists('tickets', 'closed_at')) {
      $this->pdo->exec("ALTER TABLE tickets ADD COLUMN closed_at DATETIME NULL");
    }
    if (!$this->columnExists('tickets', 'resolved_by')) {
      $this->pdo->exec("ALTER TABLE tickets ADD COLUMN resolved_by INT NULL");
    }
  }

  private function ensureAttachmentsSchema(): void
  {
    if (!$this->tableExists('ticket_attachments')) {
      $this->pdo->exec("
        CREATE TABLE ticket_attachments (
          id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
          ticket_id INT NOT NULL,
          file_name VARCHAR(255) NOT NULL,
          mime_type VARCHAR(120) NOT NULL,
          file_size INT NOT NULL DEFAULT 0,
          file_data LONGBLOB NOT NULL,
          file_path VARCHAR(255) NULL,
          uploaded_by INT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_ticket_attachments_ticket (ticket_id),
          INDEX idx_ticket_attachments_user (uploaded_by)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
      ");
      return;
    }

    if (!$this->columnExists('ticket_attachments', 'ticket_id')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN ticket_id INT NULL");
    }
    if (!$this->columnExists('ticket_attachments', 'file_name')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN file_name VARCHAR(255) NOT NULL DEFAULT 'adjunto.bin'");
    }
    if (!$this->columnExists('ticket_attachments', 'mime_type')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream'");
    }
    if (!$this->columnExists('ticket_attachments', 'file_size')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN file_size INT NOT NULL DEFAULT 0");
    }
    if (!$this->columnExists('ticket_attachments', 'file_data')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN file_data LONGBLOB NULL");
    }
    if (!$this->columnExists('ticket_attachments', 'file_path')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN file_path VARCHAR(255) NULL AFTER file_data");
    }
    if (!$this->columnExists('ticket_attachments', 'uploaded_by')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN uploaded_by INT NULL");
    }
    if (!$this->columnExists('ticket_attachments', 'created_at')) {
      $this->pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
  }

  private function runAutoCloseResolvedTickets(): void
  {
    static $ran = false;
    if ($ran) return;
    $ran = true;

    $minutes = $this->getAutoCloseMinutesSetting();
    if ($minutes <= 0) return;
    if (!$this->columnExists('tickets', 'status') || !$this->columnExists('tickets', 'resolved_at')) return;

    $sets = ["status = 'closed'"];
    if ($this->columnExists('tickets', 'closed_at')) {
      $sets[] = "closed_at = COALESCE(closed_at, NOW())";
    }
    if ($this->columnExists('tickets', 'updated_at')) {
      $sets[] = "updated_at = NOW()";
    }

    $sql = "UPDATE tickets
            SET " . implode(', ', $sets) . "
            WHERE status = 'resolved'
              AND resolved_at IS NOT NULL
              AND TIMESTAMPDIFF(MINUTE, resolved_at, NOW()) >= :mins";
    $this->pdo->prepare($sql)->execute([':mins' => $minutes]);
  }

  /* =========================================================
   * Código / creación
   * ========================================================= */

  /**
   * ✅ CORREGIDO: ya NO usamos COUNT() porque genera duplicados.
   * Lo dejamos por compatibilidad: devuelve un TMP único.
   */
  public function generateCode(): string
  {
    return 'TMP-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
  }

  /** ✅ Genera el code final desde el ID (garantiza unicidad) */
  private function generateFinalCodeFromId(int $id): string
  {
    $date = date('Ymd');
    $suffix = str_pad((string)$id, 4, '0', STR_PAD_LEFT);
    return "TCK-{$date}-{$suffix}";
  }

  /** create() = compatibilidad (devuelve bool) */
  public function create(array $data): bool
  {
    return $this->createAndReturnId($data) > 0;
  }

  /** ✅ crea y retorna el ID (SIN duplicados en code) */
  public function createAndReturnId(array $data): int
  {
    $hasCategory = $this->columnExists('tickets', 'category_id');
    $rawType = strtolower(trim((string)($data['type'] ?? 'incident')));
    $appType = match ($rawType) {
      'request', 'service_request' => 'request',
      default => 'incident',
    };
    $dbType = ($appType === 'request') ? 'service_request' : 'incident';

    // 1) Insert con CODE temporal ÚNICO
    $tmpCode = $this->generateCode();

    $sql = "INSERT INTO tickets
      (code, type, requester_id, title, description, urgency, priority, status" . ($hasCategory ? ", category_id" : "") . ", created_at)
      VALUES
      (:code, :type, :requester_id, :title, :description, :urgency, :priority, :status" . ($hasCategory ? ", :category_id" : "") . ", NOW())";

    $stmt = $this->pdo->prepare($sql);

    $params = [
      ':code' => $tmpCode,
      ':type' => $dbType,
      ':requester_id' => (int)($data['requester_id'] ?? 0),
      ':title' => (string)($data['title'] ?? ''),
      ':description' => (string)($data['description'] ?? ''),
      ':urgency' => (string)($data['urgency'] ?? 'low'),
      ':priority' => (string)($data['priority'] ?? ($data['urgency'] ?? 'low')),
      ':status' => (string)($data['status'] ?? 'new'),
    ];

    if ($hasCategory) {
      $cid = (int)($data['category_id'] ?? 0);
      $params[':category_id'] = $cid > 0 ? $cid : null;
    }

    $ok = $stmt->execute($params);
    if (!$ok) return 0;

    $ticketId = (int)$this->pdo->lastInsertId();
    if ($ticketId <= 0) return 0;

    // 2) Update code final basado en ID => ÚNICO
    $finalCode = $this->generateFinalCodeFromId($ticketId);
    $this->pdo->prepare("UPDATE tickets SET code = ? WHERE id = ?")->execute([$finalCode, $ticketId]);

    // 3) Asignar deadlines SLA al crear (si existen reglas/columnas)
    $urgency = (string)($data['urgency'] ?? 'low');
    $this->assignSlaDeadlinesOnCreate($ticketId, $appType, $urgency);

    // auditoría (si existe tabla)
    $this->logActivity($ticketId, (int)($data['requester_id'] ?? 0), 'Ticket creado', null, (string)($data['status'] ?? 'new'));

    return $ticketId;
  }

  private function findSlaMinutes(string $appType, string $urgency): ?array
  {
    if (!$this->tableExists('sla_policies') || !$this->tableExists('sla_rules')) {
      return null;
    }

    $u = strtolower(trim($urgency));
    if (!in_array($u, ['low', 'medium', 'high', 'critical'], true)) {
      $u = 'low';
    }

    $t = ($appType === 'request') ? 'request' : 'incident';

    $sql = "
      SELECT r.response_minutes, r.resolve_minutes
      FROM sla_policies p
      JOIN sla_rules r ON r.policy_id = p.id
      WHERE p.applies_to_type = ?
        AND p.is_active = 1
        AND p.is_default = 1
        AND r.urgency = ?
        AND r.is_active = 1
      ORDER BY p.id DESC
      LIMIT 1
    ";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([$t, $u]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // Fallback: si no hay policy por tipo, usar cualquier default activa con la regla de urgencia.
    if (!$row) {
      $stmt = $this->pdo->prepare("
        SELECT r.response_minutes, r.resolve_minutes
        FROM sla_policies p
        JOIN sla_rules r ON r.policy_id = p.id
        WHERE p.is_active = 1
          AND p.is_default = 1
          AND r.urgency = ?
          AND r.is_active = 1
        ORDER BY p.id DESC
        LIMIT 1
      ");
      $stmt->execute([$u]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) return null;

    $resp = (int)($row['response_minutes'] ?? 0);
    $resv = (int)($row['resolve_minutes'] ?? 0);
    if ($resp <= 0 || $resv <= 0) return null;

    return ['response_minutes' => $resp, 'resolve_minutes' => $resv];
  }

  private function assignSlaDeadlinesOnCreate(int $ticketId, string $appType, string $urgency): void
  {
    if (
      !$this->columnExists('tickets', 'due_response_at') &&
      !$this->columnExists('tickets', 'due_resolve_at')
    ) {
      return;
    }

    $mins = $this->findSlaMinutes($appType, $urgency);
    if ($mins === null) return;

    $stmt = $this->pdo->prepare("SELECT created_at FROM tickets WHERE id = ? LIMIT 1");
    $stmt->execute([$ticketId]);
    $createdAt = $stmt->fetchColumn();
    if (!$createdAt) return;

    $base = new DateTime((string)$createdAt);
    $dueResponse = (clone $base)->modify('+' . (int)$mins['response_minutes'] . ' minutes')->format('Y-m-d H:i:s');
    $dueResolve  = (clone $base)->modify('+' . (int)$mins['resolve_minutes'] . ' minutes')->format('Y-m-d H:i:s');

    $sets = [];
    $params = [];

    if ($this->columnExists('tickets', 'due_response_at')) {
      $sets[] = "due_response_at = :due_response_at";
      $params[':due_response_at'] = $dueResponse;
    }
    if ($this->columnExists('tickets', 'due_resolve_at')) {
      $sets[] = "due_resolve_at = :due_resolve_at";
      $params[':due_resolve_at'] = $dueResolve;
    }

    if (!$sets) return;

    $params[':id'] = $ticketId;
    $sql = "UPDATE tickets SET " . implode(', ', $sets) . " WHERE id = :id";
    $this->pdo->prepare($sql)->execute($params);
  }

  /* =========================================================
   * Listados
   * ========================================================= */

  /**
   * ✅ FIX REAL: getAll() acepta int o array (filtros)
   */
  public function getAll(int|array $limitOrFilters = 200): array
  {
    $this->runAutoCloseResolvedTickets();

    $filters = [];
    $limit = 200;

    if (is_array($limitOrFilters)) {
      $filters = $limitOrFilters;
      if (isset($filters['limit']) && is_numeric($filters['limit'])) {
        $limit = (int)$filters['limit'];
      }
    } else {
      $limit = (int)$limitOrFilters;
    }

    $limit = max(1, min(1000, $limit));

    $where = [];
    $params = [];

    if (!empty($filters['status'])) {
      $where[] = "t.status = ?";
      $params[] = (string)$filters['status'];
    }

    if (!empty($filters['priority'])) {
      $where[] = "t.priority = ?";
      $params[] = (string)$filters['priority'];
    }

    if (!empty($filters['type'])) {
      $where[] = "t.type = ?";
      $params[] = (string)$filters['type'];
    }

    if (isset($filters['assigned_to']) && $filters['assigned_to'] !== '') {
      $where[] = "t.assigned_to = ?";
      $params[] = (int)$filters['assigned_to'];
    }

    if (isset($filters['requester_id']) && $filters['requester_id'] !== '') {
      $where[] = "t.requester_id = ?";
      $params[] = (int)$filters['requester_id'];
    }

    if (!empty($filters['q'])) {
      $q = '%' . (string)$filters['q'] . '%';
      $where[] = "(t.code LIKE ? OR t.title LIKE ?)";
      $params[] = $q;
      $params[] = $q;
    }

    $sql = "
      SELECT
        t.*,
        req.nombres AS req_nombres, req.apellidos AS req_apellidos, req.email AS req_email,
        ag.nombres AS ag_nombres, ag.apellidos AS ag_apellidos, ag.email AS ag_email
      FROM tickets t
      JOIN users req ON req.id = t.requester_id
      LEFT JOIN users ag ON ag.id = t.assigned_to
    ";

    if ($where) $sql .= " WHERE " . implode(" AND ", $where);

    $sql .= " ORDER BY t.created_at DESC LIMIT {$limit}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function all(int|array $limitOrFilters = 200): array
  {
    return $this->getAll($limitOrFilters);
  }

  public function getAllTickets(int|array $limitOrFilters = 200): array
  {
    return $this->getAll($limitOrFilters);
  }

  public function getByUser(int $userId): array
  {
    $this->runAutoCloseResolvedTickets();

    $stmt = $this->pdo->prepare("
      SELECT
        t.*,
        CASE WHEN t.requester_id = :uid_req THEN 0 ELSE 1 END AS is_observer,
        req.nombres AS req_nombres,
        req.apellidos AS req_apellidos,
        ag.nombres AS ag_nombres,
        ag.apellidos AS ag_apellidos
      FROM tickets t
      JOIN users req ON req.id = t.requester_id
      LEFT JOIN users ag ON ag.id = t.assigned_to
      LEFT JOIN ticket_watchers tw ON tw.ticket_id = t.id AND tw.user_id = :uid_obs
      WHERE (t.requester_id = :uid_where OR tw.user_id IS NOT NULL)
      ORDER BY t.created_at DESC
    ");
    $stmt->execute([
      ':uid_req' => $userId,
      ':uid_obs' => $userId,
      ':uid_where' => $userId,
    ]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getByAssignedTo(int $agentId): array
  {
    $this->runAutoCloseResolvedTickets();

    $stmt = $this->pdo->prepare("
      SELECT t.*, u.nombres AS req_nombres, u.apellidos AS req_apellidos
      FROM tickets t
      JOIN users u ON u.id = t.requester_id
      WHERE t.assigned_to = ?
      ORDER BY t.created_at DESC
    ");
    $stmt->execute([$agentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getAssignedToAgent(int $agentId): array
  {
    return $this->getByAssignedTo($agentId);
  }

  public function getTicketsAssignedToAgent(int $agentId): array
  {
    return $this->getByAssignedTo($agentId);
  }

  public function getByAgent(int $agentId): array
  {
    return $this->getByAssignedTo($agentId);
  }

  /**
   * ✅ CORREGIDO: ahora acepta filtros opcionales (para agent/queue.php)
   * Retorna req_nombres/req_apellidos para la tabla.
   */
  public function getUnassigned(array $filters = []): array
  {
    $this->runAutoCloseResolvedTickets();

    $where = ["t.assigned_to IS NULL"];
    $params = [];

    if (!empty($filters['status'])) {
      $where[] = "t.status = ?";
      $params[] = (string)$filters['status'];
    }
    if (!empty($filters['type'])) {
      $where[] = "t.type = ?";
      $params[] = (string)$filters['type'];
    }
    if (!empty($filters['priority'])) {
      $where[] = "t.priority = ?";
      $params[] = (string)$filters['priority'];
    }
    if (!empty($filters['q'])) {
      $q = '%' . (string)$filters['q'] . '%';
      $where[] = "(t.code LIKE ? OR t.title LIKE ?)";
      $params[] = $q;
      $params[] = $q;
    }

    $sql = "
      SELECT
        t.*,
        u.nombres AS req_nombres,
        u.apellidos AS req_apellidos
      FROM tickets t
      JOIN users u ON u.id = t.requester_id
      WHERE " . implode(" AND ", $where) . "
      ORDER BY t.created_at DESC
    ";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getAgents(): array
  {
    $stmt = $this->pdo->query("
      SELECT id, nombres, apellidos, email
      FROM users
      WHERE role = 'agent' AND is_active = 1
      ORDER BY nombres, apellidos
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /* =========================================================
   * Contadores (Status / Priority)
   * ========================================================= */

  public function countByStatus(?string $status = null, ?int $assignedTo = null, ?int $requesterId = null): int|array
  {
    $this->runAutoCloseResolvedTickets();

    if ($status === null) {
      $where = [];
      $params = [];

      if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
      if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

      $sql = "SELECT status, COUNT(*) AS total FROM tickets";
      if ($where) $sql .= " WHERE " . implode(" AND ", $where);
      $sql .= " GROUP BY status";

      $stmt = $this->pdo->prepare($sql);
      $stmt->execute($params);
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

      $out = ['new'=>0,'open'=>0,'in_progress'=>0,'on_hold'=>0,'resolved'=>0,'closed'=>0];
      foreach ($rows as $r) {
        $s = (string)($r['status'] ?? '');
        if (isset($out[$s])) $out[$s] = (int)$r['total'];
      }
      return $out;
    }

    $where = ["status = ?"];
    $params = [$status];

    if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

    $sql = "SELECT COUNT(*) FROM tickets WHERE " . implode(" AND ", $where);

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
  }

  public function countUnassigned(): int
  {
    $this->runAutoCloseResolvedTickets();

    $stmt = $this->pdo->query("SELECT COUNT(*) FROM tickets WHERE assigned_to IS NULL");
    return (int)$stmt->fetchColumn();
  }

  public function countByPriority(?string $priority = null, ?int $assignedTo = null, ?int $requesterId = null): int|array
  {
    $this->runAutoCloseResolvedTickets();

    if ($priority === null) {
      $where = [];
      $params = [];

      if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
      if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

      $sql = "SELECT priority, COUNT(*) AS total FROM tickets";
      if ($where) $sql .= " WHERE " . implode(" AND ", $where);
      $sql .= " GROUP BY priority";

      $stmt = $this->pdo->prepare($sql);
      $stmt->execute($params);
      $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

      $out = ['low'=>0,'medium'=>0,'high'=>0,'critical'=>0];
      foreach ($rows as $r) {
        $p = (string)($r['priority'] ?? '');
        if (isset($out[$p])) $out[$p] = (int)$r['total'];
      }
      return $out;
    }

    $where = ["priority = ?"];
    $params = [$priority];

    if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

    $sql = "SELECT COUNT(*) FROM tickets WHERE " . implode(" AND ", $where);

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
  }

  public function countGroupByPriority(?int $assignedTo = null, ?int $requesterId = null): array
  {
    $where = [];
    $params = [];
    $sql = "SELECT priority, COUNT(*) AS total FROM tickets";

    if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " GROUP BY priority ORDER BY total DESC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /* =========================================================
   * Gráfico últimos días + tabla recientes (dashboards)
   * ========================================================= */
  public function ticketsCreatedLastDays(int $days = 14, ?int $assignedTo = null, ?int $requesterId = null): array
  {
    $where = ["created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)"];
    $params = [$days];

    if ($assignedTo !== null) { $where[] = "assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "requester_id = ?"; $params[] = $requesterId; }

    $sql = "
      SELECT DATE(created_at) AS day, COUNT(*) AS total
      FROM tickets
      WHERE " . implode(" AND ", $where) . "
      GROUP BY DATE(created_at)
      ORDER BY day ASC
    ";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $labels = [];
    $data = [];
    foreach ($rows as $r) {
      $labels[] = (string)$r['day'];
      $data[] = (int)$r['total'];
    }

    return ['labels' => $labels, 'data' => $data, 'rows' => $rows];
  }

  public function dailyCreated(int $days = 14, ?int $assignedTo = null, ?int $requesterId = null): array
  {
    return $this->ticketsCreatedLastDays($days, $assignedTo, $requesterId);
  }

  public function getRecentTickets(int $limit = 8, ?int $assignedTo = null, ?int $requesterId = null): array
  {
    $this->runAutoCloseResolvedTickets();

    $limit = max(1, min(50, $limit));
    $where = [];
    $params = [];

    if ($assignedTo !== null) { $where[] = "t.assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "t.requester_id = ?"; $params[] = $requesterId; }

    $sql = "
      SELECT
        t.id, t.code, t.title, t.priority, t.status, t.created_at,
        CONCAT(req.nombres,' ',req.apellidos) AS requester_name,
        req.nombres AS nombres,
        req.apellidos AS apellidos
      FROM tickets t
      JOIN users req ON req.id = t.requester_id
    ";

    if ($where) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY t.created_at DESC LIMIT {$limit}";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function latestTickets(int $limit = 8, ?int $assignedTo = null, ?int $requesterId = null): array
  {
    return $this->getRecentTickets($limit, $assignedTo, $requesterId);
  }

  /* =========================================================
   * SLA Snapshot (para dashboards)
   * ========================================================= */
  public function slaSnapshot(array $slaRules = [], int $days = 30, ?int $assignedTo = null, ?int $requesterId = null): array
  {
    $this->runAutoCloseResolvedTickets();

    $where = ["t.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)"];
    $params = [$days];

    if ($assignedTo !== null) { $where[] = "t.assigned_to = ?"; $params[] = $assignedTo; }
    if ($requesterId !== null) { $where[] = "t.requester_id = ?"; $params[] = $requesterId; }

    $sql = "
      SELECT t.id, t.created_at, t.urgency, t.status, t.first_response_at, t.resolved_at
      FROM tickets t
      WHERE " . implode(" AND ", $where) . "
      ORDER BY t.created_at DESC
    ";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ✅ Para compatibilidad con tus vistas: ok/risk/overdue
    $resp = ['ok' => 0, 'risk' => 0, 'overdue' => 0];
    $sol  = ['ok' => 0, 'risk' => 0, 'overdue' => 0];

    foreach ($tickets as $t) {
      $s = $this->slaStatus($t);

      $rStatus = (string)($s['response'] ?? 'ok');
      $sStatus = (string)($s['resolve'] ?? 'ok');

      if (!isset($resp[$rStatus])) $rStatus = 'ok';
      if (!isset($sol[$sStatus]))  $sStatus = 'ok';

      $resp[$rStatus]++;
      $sol[$sStatus]++;
    }

    $total = max(1, count($tickets));
    $rateRespOk = (int)round(($resp['ok'] / $total) * 100);
    $rateSolOk  = (int)round(($sol['ok'] / $total) * 100);

    return [
      'response' => $resp,
      'resolve'  => $sol, // ✅ compatibilidad (algunas vistas usan 'resolve')
      'solution' => $sol, // ✅ compatibilidad (tus dashboards usaban 'solution')
      'rate_response_ok' => $rateRespOk,
      'rate_solution_ok' => $rateSolOk,
      'total' => count($tickets),
      'days' => $days,
    ];
  }

  /* =========================================================
   * Detalle
   * ========================================================= */
  public function getById(int $id): ?array
  {
    $this->runAutoCloseResolvedTickets();

    $sql = "
      SELECT
        t.*,
        req.nombres AS req_nombres, req.apellidos AS req_apellidos, req.email AS req_email,
        ag.nombres AS ag_nombres, ag.apellidos AS ag_apellidos, ag.email AS ag_email
      FROM tickets t
      JOIN users req ON req.id = t.requester_id
      LEFT JOIN users ag ON ag.id = t.assigned_to
      WHERE t.id = ?
      LIMIT 1
    ";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  public function getPotentialObserversForRequester(int $requesterId): array
  {
    if ($requesterId <= 0) return [];
    if (!$this->columnExists('users', 'department_id')) return [];

    $stmt = $this->pdo->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$requesterId]);
    $departmentId = (int)($stmt->fetchColumn() ?: 0);
    if ($departmentId <= 0) return [];

    $where = ["u.department_id = ?", "u.id <> ?"];
    $params = [$departmentId, $requesterId];

    if ($this->columnExists('users', 'is_active')) {
      $where[] = "u.is_active = 1";
    }

    $sql = "
      SELECT u.id, u.nombres, u.apellidos, u.email, u.role
      FROM users u
      WHERE " . implode(' AND ', $where) . "
      ORDER BY u.nombres ASC, u.apellidos ASC
    ";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function isValidObserverForRequester(int $requesterId, int $observerId): bool
  {
    if ($requesterId <= 0 || $observerId <= 0 || $requesterId === $observerId) return false;
    if (!$this->columnExists('users', 'department_id')) return false;

    $sql = "
      SELECT r.department_id AS req_dep, o.department_id AS obs_dep"
      . ($this->columnExists('users', 'is_active') ? ", o.is_active AS obs_active" : ", 1 AS obs_active") . "
      FROM users r
      JOIN users o ON o.id = :observer_id
      WHERE r.id = :requester_id
      LIMIT 1
    ";
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
      ':requester_id' => $requesterId,
      ':observer_id' => $observerId,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    $reqDep = (int)($row['req_dep'] ?? 0);
    $obsDep = (int)($row['obs_dep'] ?? 0);
    $obsActive = (int)($row['obs_active'] ?? 0);

    return $reqDep > 0 && $reqDep === $obsDep && $obsActive === 1;
  }

  public function addWatcher(int $ticketId, int $userId, int $addedBy): bool
  {
    if ($ticketId <= 0 || $userId <= 0) return false;
    if (!$this->tableExists('ticket_watchers')) return false;

    $stmt = $this->pdo->prepare("
      INSERT INTO ticket_watchers (ticket_id, user_id, added_by, created_at)
      VALUES (?, ?, ?, NOW())
      ON DUPLICATE KEY UPDATE added_by = VALUES(added_by)
    ");
    return (bool)$stmt->execute([$ticketId, $userId, ($addedBy > 0 ? $addedBy : null)]);
  }

  public function getWatchers(int $ticketId): array
  {
    if ($ticketId <= 0 || !$this->tableExists('ticket_watchers')) return [];

    $stmt = $this->pdo->prepare("
      SELECT tw.user_id, tw.created_at, u.nombres, u.apellidos, u.email, u.role
      FROM ticket_watchers tw
      JOIN users u ON u.id = tw.user_id
      WHERE tw.ticket_id = ?
      ORDER BY u.nombres ASC, u.apellidos ASC
    ");
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function addAttachment(
    int $ticketId,
    string $fileName,
    string $mimeType,
    int $fileSize,
    string $fileData,
    int $uploadedBy = 0
  ): bool {
    if ($ticketId <= 0 || $fileName === '' || $mimeType === '' || $fileSize <= 0 || $fileData === '') return false;
    if (!$this->tableExists('ticket_attachments')) return false;

    // Evita enviar blobs grandes que rompen max_allowed_packet.
    if (!$this->shouldStoreAttachmentInDb($fileSize)) {
      $storedPath = $this->storeAttachmentOnDisk($fileData, $fileName);
      if ($storedPath === null) return false;
      return $this->insertAttachmentRecord($ticketId, $fileName, $mimeType, $fileSize, '', $storedPath, $uploadedBy);
    }

    try {
      return $this->insertAttachmentRecord($ticketId, $fileName, $mimeType, $fileSize, $fileData, null, $uploadedBy);
    } catch (Throwable $e) {
      $msg = $e->getMessage();
      $packetIssue =
        str_contains($msg, 'max_allowed_packet') ||
        str_contains($msg, 'Got a packet bigger') ||
        str_contains($msg, 'MySQL server has gone away') ||
        str_contains($msg, 'SQLSTATE[08S01]') ||
        str_contains($msg, 'SQLSTATE[HY000]: General error: 2006');
      if (!$packetIssue) return false;

      $storedPath = $this->storeAttachmentOnDisk($fileData, $fileName);
      if ($storedPath === null) return false;
      try {
        return $this->insertAttachmentRecord($ticketId, $fileName, $mimeType, $fileSize, '', $storedPath, $uploadedBy);
      } catch (Throwable) {
        return false;
      }
    }
  }

  public function getAttachments(int $ticketId): array
  {
    if ($ticketId <= 0 || !$this->tableExists('ticket_attachments')) return [];

    $stmt = $this->pdo->prepare("
      SELECT id, ticket_id, file_name, mime_type, file_size, file_path, uploaded_by, created_at
      FROM ticket_attachments
      WHERE ticket_id = ?
      ORDER BY created_at ASC, id ASC
    ");
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getAttachmentById(int $attachmentId): ?array
  {
    if ($attachmentId <= 0 || !$this->tableExists('ticket_attachments')) return null;
    $stmt = $this->pdo->prepare("
      SELECT id, ticket_id, file_name, mime_type, file_size, file_data, file_path, uploaded_by, created_at
      FROM ticket_attachments
      WHERE id = ?
      LIMIT 1
    ");
    $stmt->execute([$attachmentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  private function storeAttachmentOnDisk(string $binary, string $originalName): ?string
  {
    $ext = pathinfo($originalName, PATHINFO_EXTENSION);
    $ext = preg_replace('/[^a-zA-Z0-9]/', '', (string)$ext);
    if ($ext === '') $ext = 'bin';

    $baseDir = dirname(__DIR__, 2) . '/public/uploads/ticket_attachments';
    if (!is_dir($baseDir)) {
      @mkdir($baseDir, 0775, true);
    }
    if (!is_dir($baseDir)) return null;

    $fileName = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . strtolower($ext);
    $fullPath = $baseDir . '/' . $fileName;
    $ok = file_put_contents($fullPath, $binary);
    if ($ok === false) return null;

    return 'uploads/ticket_attachments/' . $fileName;
  }

  private function insertAttachmentRecord(
    int $ticketId,
    string $fileName,
    string $mimeType,
    int $fileSize,
    string $fileData,
    ?string $filePath,
    int $uploadedBy
  ): bool {
    $stmt = $this->pdo->prepare("
      INSERT INTO ticket_attachments (ticket_id, file_name, mime_type, file_size, file_data, file_path, uploaded_by, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    return (bool)$stmt->execute([
      $ticketId,
      $fileName,
      $mimeType,
      $fileSize,
      $fileData,
      $filePath,
      ($uploadedBy > 0 ? $uploadedBy : null),
    ]);
  }

  private function shouldStoreAttachmentInDb(int $fileSize): bool
  {
    static $maxPacket = null;
    if ($maxPacket === null) {
      try {
        $stmt = $this->pdo->query("SELECT @@max_allowed_packet");
        $maxPacket = (int)($stmt->fetchColumn() ?: 0);
      } catch (Throwable) {
        $maxPacket = 1024 * 1024; // 1MB fallback conservador
      }
    }

    // Dejamos margen por overhead de protocolo y consulta.
    $safeLimit = max(256 * 1024, (int)floor($maxPacket * 0.6));
    return $fileSize <= $safeLimit;
  }

  /* =========================================================
   * Replies
   * ========================================================= */
  public function addReply(int $ticketId, int $userId, string $message): bool
  {
    if (!$this->tableExists('ticket_replies')) return false;

    $stmt = $this->pdo->prepare("
      INSERT INTO ticket_replies (ticket_id, user_id, message, created_at)
      VALUES (?, ?, ?, NOW())
    ");
    $ok = $stmt->execute([$ticketId, $userId, $message]);

    if ($ok) {
      if ($this->columnExists('tickets', 'first_response_at')) {
        $this->pdo->prepare("UPDATE tickets SET first_response_at = COALESCE(first_response_at, NOW()) WHERE id = ?")
          ->execute([$ticketId]);
      }
      $this->logActivity($ticketId, $userId, 'Respuesta añadida', null, null);
      $this->touchUpdatedAt($ticketId);
    }

    return $ok;
  }

  public function getReplies(int $ticketId): array
  {
    if (!$this->tableExists('ticket_replies')) return [];

    $stmt = $this->pdo->prepare("
      SELECT r.*, u.nombres, u.apellidos, u.role
      FROM ticket_replies r
      JOIN users u ON u.id = r.user_id
      WHERE r.ticket_id = ?
      ORDER BY r.created_at ASC
    ");
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /* =========================================================
   * Asignación / estado
   * ========================================================= */
  public function assignTo(int $ticketId, int $agentId, int $actorUserId): bool
  {
    $stmt = $this->pdo->prepare("UPDATE tickets SET assigned_to = ?, assigned_at = NOW() WHERE id = ?");
    $ok = $stmt->execute([$agentId, $ticketId]);

    if ($ok) {
      $this->logActivity($ticketId, $actorUserId, 'Asignación de ticket', null, null);
      $this->touchUpdatedAt($ticketId);
    }
    return $ok;
  }

  public function unassign(int $ticketId, int $actorUserId): bool
  {
    $sets = ["assigned_to = NULL"];
    if ($this->columnExists('tickets', 'assigned_at')) {
      $sets[] = "assigned_at = NULL";
    }

    $sql = "UPDATE tickets SET " . implode(', ', $sets) . " WHERE id = ?";
    $stmt = $this->pdo->prepare($sql);
    $ok = $stmt->execute([$ticketId]);

    if ($ok) {
      $this->logActivity($ticketId, $actorUserId, 'Desasignación de ticket', null, null);
      $this->touchUpdatedAt($ticketId);
    }
    return $ok;
  }

  public function updateStatus(int $ticketId, string $status, int $actorUserId): bool
  {
    $allowed = ['new','open','in_progress','on_hold','resolved','closed'];
    if (!in_array($status, $allowed, true)) return false;

    $selectCols = "status, assigned_to";
    if ($this->columnExists('tickets', 'resolved_by')) {
      $selectCols .= ", resolved_by";
    }

    $stmt = $this->pdo->prepare("SELECT {$selectCols} FROM tickets WHERE id = ? LIMIT 1");
    $stmt->execute([$ticketId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $from = (string)($row['status'] ?? '');
    $currentAssignedTo = (int)($row['assigned_to'] ?? 0);
    $resolvedBy = (int)($row['resolved_by'] ?? 0);

    $ok = $this->pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?")->execute([$status, $ticketId]);

    if ($ok) {
      if ($status === 'resolved' && $this->columnExists('tickets', 'resolved_at')) {
        $this->pdo->prepare("UPDATE tickets SET resolved_at = NOW() WHERE id = ?")
          ->execute([$ticketId]);
      }
      if ($status === 'resolved' && $this->columnExists('tickets', 'resolved_by')) {
        $this->pdo->prepare("UPDATE tickets SET resolved_by = ? WHERE id = ?")
          ->execute([$actorUserId, $ticketId]);
      }
      $reopenStatuses = ['new', 'open', 'in_progress', 'on_hold'];
      if (in_array($status, $reopenStatuses, true) && $from === 'resolved' && $this->columnExists('tickets', 'resolved_at')) {
        $this->pdo->prepare("UPDATE tickets SET resolved_at = NULL WHERE id = ?")->execute([$ticketId]);
      }
      if (in_array($status, $reopenStatuses, true) && $from === 'resolved' && $currentAssignedTo <= 0 && $resolvedBy > 0) {
        $sets = ["assigned_to = ?"];
        if ($this->columnExists('tickets', 'assigned_at')) {
          $sets[] = "assigned_at = NOW()";
        }
        $sql = "UPDATE tickets SET " . implode(', ', $sets) . " WHERE id = ?";
        $this->pdo->prepare($sql)->execute([$resolvedBy, $ticketId]);
      }
      if ($status === 'closed' && $this->columnExists('tickets', 'closed_at')) {
        $this->pdo->prepare("UPDATE tickets SET closed_at = COALESCE(closed_at, NOW()) WHERE id = ?")
          ->execute([$ticketId]);
      }

      $this->logActivity($ticketId, $actorUserId, 'Cambio de estado', $from, $status);
      $this->touchUpdatedAt($ticketId);
    }
    return $ok;
  }

  private function touchUpdatedAt(int $ticketId): void
  {
    if ($this->columnExists('tickets', 'updated_at')) {
      $this->pdo->prepare("UPDATE tickets SET updated_at = NOW() WHERE id = ?")->execute([$ticketId]);
    }
  }

  /* =========================================================
   * Auditoría
   * ========================================================= */
  public function logActivity(int $ticketId, int $actorUserId, string $action, ?string $fromStatus, ?string $toStatus): void
  {
    if (!$this->tableExists('ticket_activities')) return;

    $actorCol = $this->detectActivityActorColumn();
    if ($actorCol === null) return;

    $hasFromTo = $this->activityHasFromTo();

    if ($hasFromTo) {
      $stmt = $this->pdo->prepare("
        INSERT INTO ticket_activities (ticket_id, {$actorCol}, action, from_status, to_status, created_at)
        VALUES (:ticket_id, :actor_id, :action, :from_status, :to_status, NOW())
      ");
      $stmt->execute([
        ':ticket_id' => $ticketId,
        ':actor_id' => $actorUserId,
        ':action' => $action,
        ':from_status' => $fromStatus,
        ':to_status' => $toStatus,
      ]);
    } else {
      $stmt = $this->pdo->prepare("
        INSERT INTO ticket_activities (ticket_id, {$actorCol}, action, created_at)
        VALUES (:ticket_id, :actor_id, :action, NOW())
      ");
      $stmt->execute([
        ':ticket_id' => $ticketId,
        ':actor_id' => $actorUserId,
        ':action' => $action,
      ]);
    }
  }

  public function getActivities(int $ticketId): array
  {
    if (!$this->tableExists('ticket_activities')) return [];

    $actorCol = $this->detectActivityActorColumn();
    if ($actorCol === null) return [];

    $stmt = $this->pdo->prepare("
      SELECT a.*, u.nombres, u.apellidos, u.role
      FROM ticket_activities a
      LEFT JOIN users u ON u.id = a.{$actorCol}
      WHERE a.ticket_id = ?
      ORDER BY a.created_at DESC
    ");
    $stmt->execute([$ticketId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /**
   * Marca tickets reabiertos por rechazo del usuario final.
   * Se detecta por el mensaje registrado al rechazar solución.
   *
   * @param int[] $ticketIds
   * @return array<int,bool> map ticket_id => true/false
   */
  public function getRejectedReopenMap(array $ticketIds): array
  {
    $out = [];
    $ids = array_values(array_unique(array_map('intval', $ticketIds)));
    if (!$ids || !$this->tableExists('ticket_replies')) return $out;

    foreach ($ids as $id) {
      if ($id > 0) $out[$id] = false;
    }
    if (!$out) return $out;

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "
      SELECT DISTINCT ticket_id
      FROM ticket_replies
      WHERE ticket_id IN ($ph)
        AND message LIKE 'Rechazo de solución por usuario final:%'
    ";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($ids);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
      $tid = (int)($r['ticket_id'] ?? 0);
      if (isset($out[$tid])) $out[$tid] = true;
    }

    return $out;
  }

  /* =========================================================
   * SLA (✅ INTEGRACIÓN REAL: lee desde BD si existe)
   * ========================================================= */

  /**
   * Busca una tabla SLA “razonable” en tu BD.
   * - sla_rules (recomendado)
   * - sla_config
   * - sla_policies
   */
  private function detectSlaTable(): ?string
  {
    foreach (['sla_rules', 'sla_config', 'sla_policies'] as $t) {
      if ($this->tableExists($t)) return $t;
    }
    return null;
  }

  /**
   * Carga reglas SLA desde BD y devuelve un mapa por "urgency".
   * Soporta columnas comunes:
   * - urgency / priority / level (para el key)
   * - response_hours / response_hrs / first_response_hours
   * - resolve_hours / resolve_hrs / solution_hours
   * - is_active (opcional)
   */
  private function loadSlaRulesFromDb(): array
  {
    $table = $this->detectSlaTable();
    if ($table === null) return [];

    // Detectar columna key
    $keyCol = null;
    foreach (['urgency', 'priority', 'level', 'name'] as $c) {
      if ($this->columnExists($table, $c)) { $keyCol = $c; break; }
    }
    if ($keyCol === null) return [];

    // Detectar columnas horas (respuesta / solución)
    $respCol = null;
    foreach (['response_hours','response_hrs','first_response_hours','first_response_hrs','response_minutes'] as $c) {
      if ($this->columnExists($table, $c)) { $respCol = $c; break; }
    }

    $resCol = null;
    foreach (['resolve_hours','resolve_hrs','solution_hours','solution_hrs','resolve_minutes'] as $c) {
      if ($this->columnExists($table, $c)) { $resCol = $c; break; }
    }

    if ($respCol === null || $resCol === null) return [];

    $sql = "SELECT {$keyCol} AS k, {$respCol} AS resp, {$resCol} AS res FROM {$table}";
    if ($this->columnExists($table, 'is_active')) {
      $sql .= " WHERE is_active = 1";
    }

    $stmt = $this->pdo->query($sql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $out = [];
    foreach ($rows as $r) {
      $k = strtolower(trim((string)($r['k'] ?? '')));
      if ($k === '') continue;

      $respRaw = (int)($r['resp'] ?? 0);
      $resRaw = (int)($r['res'] ?? 0);
      if ($respRaw <= 0 || $resRaw <= 0) continue;

      $respHours = str_contains($respCol, 'minutes') ? (int)max(1, ceil($respRaw / 60)) : $respRaw;
      $resHours  = str_contains($resCol, 'minutes') ? (int)max(1, ceil($resRaw / 60)) : $resRaw;

      $out[$k] = [
        'response' => $respHours,
        'resolve'  => $resHours,
      ];
    }

    return $out;
  }

  /**
   * Devuelve SLA hours para una urgencia dada.
   * 1) Si existe tabla en BD y hay regla => usa BD
   * 2) Si no, usa fallback en código (MVP)
   */
  private function getSlaHoursForUrgency(string $urgency): array
  {
    static $cache = null;

    if ($cache === null) {
      $cache = $this->loadSlaRulesFromDb(); // puede ser []
    }

    $k = strtolower(trim($urgency));
    if ($k !== '' && isset($cache[$k]) && (int)$cache[$k]['response'] > 0 && (int)$cache[$k]['resolve'] > 0) {
      return $cache[$k];
    }

    // fallback MVP
    $map = [
      'low' => ['response' => 8, 'resolve' => 48],
      'medium' => ['response' => 4, 'resolve' => 24],
      'high' => ['response' => 2, 'resolve' => 8],
      'critical' => ['response' => 1, 'resolve' => 4],
    ];
    return $map[$k] ?? $map['low'];
  }

  public function slaStatus(array $ticket): array
  {
    $urg = (string)($ticket['urgency'] ?? 'low');
    $hrs = $this->getSlaHoursForUrgency($urg);

    $createdAt = new DateTime((string)$ticket['created_at']);
    $now = new DateTime();

    $respDeadline = (clone $createdAt)->modify("+{$hrs['response']} hours");
    $resDeadline  = (clone $createdAt)->modify("+{$hrs['resolve']} hours");

    $firstRespAt = $ticket['first_response_at'] ?? null;
    $respStatus = !empty($firstRespAt)
      ? $this->deadlineStatus(new DateTime((string)$firstRespAt), $respDeadline)
      : $this->deadlineStatus($now, $respDeadline);

    $resolvedAt = $ticket['resolved_at'] ?? null;
    $resolveStatus = !empty($resolvedAt)
      ? $this->deadlineStatus(new DateTime((string)$resolvedAt), $resDeadline)
      : $this->deadlineStatus($now, $resDeadline);

    return [
      'response' => $respStatus,
      'resolve' => $resolveStatus,
      'response_deadline' => $respDeadline->format('Y-m-d H:i:s'),
      'resolve_deadline' => $resDeadline->format('Y-m-d H:i:s'),
      'sla_source' => ($this->detectSlaTable() ? 'db' : 'code'), // útil para debug
    ];
  }

  private function deadlineStatus(DateTime $when, DateTime $deadline): string
  {
    if ($when > $deadline) return 'overdue';
    $diff = $deadline->getTimestamp() - $when->getTimestamp();
    if ($diff <= 3600) return 'risk';
    return 'ok';
  }

  public function slaBadge(string|array $status): string
  {
    if (is_array($status)) $status = (string)($status['response'] ?? 'ok');

    return match ($status) {
      'ok' => 'success',
      'risk' => 'warning',
      'overdue' => 'danger',
      default => 'secondary',
    };
  }

  public function slaLabel(string|array $status): string
  {
    if (is_array($status)) $status = (string)($status['response'] ?? 'ok');

    return match ($status) {
      'ok' => 'OK',
      'risk' => 'Riesgo',
      'overdue' => 'Vencido',
      default => 'N/A',
    };
  }

  /* =========================================================
   * Categorías (fallback)
   * ========================================================= */
  public function getCategories(): array
  {
    if (!$this->tableExists('categories')) {
      return [
        ['id' => 1, 'name' => 'Accesos / Cuentas'],
        ['id' => 2, 'name' => 'Hardware / Equipos'],
        ['id' => 3, 'name' => 'Software / Aplicaciones'],
        ['id' => 4, 'name' => 'Red / Conectividad'],
        ['id' => 5, 'name' => 'Otros'],
      ];
    }
    $stmt = $this->pdo->query("SELECT id, name FROM categories ORDER BY name ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}
