<?php
declare(strict_types=1);

class Ticket
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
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

    // 1) Insert con CODE temporal ÚNICO
    $tmpCode = $this->generateCode();

    $sql = "INSERT INTO tickets
      (code, type, requester_id, title, description, urgency, priority, status" . ($hasCategory ? ", category_id" : "") . ", created_at)
      VALUES
      (:code, :type, :requester_id, :title, :description, :urgency, :priority, :status" . ($hasCategory ? ", :category_id" : "") . ", NOW())";

    $stmt = $this->pdo->prepare($sql);

    $params = [
      ':code' => $tmpCode,
      ':type' => $data['type'] ?? 'incident',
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

    // auditoría (si existe tabla)
    $this->logActivity($ticketId, (int)($data['requester_id'] ?? 0), 'Ticket creado', null, (string)($data['status'] ?? 'new'));

    return $ticketId;
  }

  /* =========================================================
   * Listados
   * ========================================================= */

  /**
   * ✅ FIX REAL: getAll() acepta int o array (filtros)
   */
  public function getAll(int|array $limitOrFilters = 200): array
  {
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
    $stmt = $this->pdo->prepare("SELECT * FROM tickets WHERE requester_id = ? ORDER BY created_at DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  public function getByAssignedTo(int $agentId): array
  {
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
    $stmt = $this->pdo->query("SELECT COUNT(*) FROM tickets WHERE assigned_to IS NULL");
    return (int)$stmt->fetchColumn();
  }

  public function countByPriority(?string $priority = null, ?int $assignedTo = null, ?int $requesterId = null): int|array
  {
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

  public function updateStatus(int $ticketId, string $status, int $actorUserId): bool
  {
    $allowed = ['new','open','in_progress','on_hold','resolved','closed'];
    if (!in_array($status, $allowed, true)) return false;

    $stmt = $this->pdo->prepare("SELECT status FROM tickets WHERE id = ? LIMIT 1");
    $stmt->execute([$ticketId]);
    $from = (string)$stmt->fetchColumn();

    $ok = $this->pdo->prepare("UPDATE tickets SET status = ? WHERE id = ?")->execute([$status, $ticketId]);

    if ($ok) {
      if ($status === 'resolved' && $this->columnExists('tickets', 'resolved_at')) {
        $this->pdo->prepare("UPDATE tickets SET resolved_at = COALESCE(resolved_at, NOW()) WHERE id = ?")
          ->execute([$ticketId]);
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
    foreach (['response_hours','response_hrs','first_response_hours','first_response_hrs'] as $c) {
      if ($this->columnExists($table, $c)) { $respCol = $c; break; }
    }

    $resCol = null;
    foreach (['resolve_hours','resolve_hrs','solution_hours','solution_hrs'] as $c) {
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

      $out[$k] = [
        'response' => (int)($r['resp'] ?? 0),
        'resolve'  => (int)($r['res'] ?? 0),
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
