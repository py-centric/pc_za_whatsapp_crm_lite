<?php
/**
 * CrmStore - Database persistence layer for WhatsApp CRM
 * Implements Hexagonal Architecture driven adapter using PDO
 * Supports both SQLite (testing) and MySQL 8 (production)
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

use PDO;
use PDOException;

final class CrmStore
{
    private PDO $pdo;
    private string $fernetKey;

    public function __construct(PDO $pdo, string $fernetKey)
    {
        $this->pdo = $pdo;
        $this->fernetKey = $fernetKey;
        $this->initializeSchema();
    }

    public static function createSqlite(string $fernetKey): self
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return new self($pdo, $fernetKey);
    }

    public static function createMysql(
        string $host,
        string $dbname,
        string $user,
        string $pass,
        string $fernetKey,
        int $port = 3306
    ): self {
        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return new self($pdo, $fernetKey);
    }

    private function initializeSchema(): void
    {
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS popia_consents (
    id CHAR(36) PRIMARY KEY,
    user VARCHAR(255) NOT NULL,
    consented_at INTEGER NOT NULL,
    encrypted_pii TEXT NOT NULL,
    blind_index CHAR(64) NOT NULL,
    opted_out_at INTEGER DEFAULT NULL,
    UNIQUE KEY idx_blind_index (blind_index)
);
SQL
        );

        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS whats_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    wa_id VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    from_number VARCHAR(50) NOT NULL,
    to_number VARCHAR(50) NOT NULL,
    timestamp INTEGER NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'received',
    consent_id CHAR(36) DEFAULT NULL,
    created_at INTEGER NOT NULL DEFAULT (strftime('%s', 'now')),
    FOREIGN KEY (consent_id) REFERENCES popia_consents(id)
);
SQL
        );

        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS deals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(255) NOT NULL,
    stage VARCHAR(50) NOT NULL DEFAULT 'new',
    amount_cents BIGINT NOT NULL DEFAULT 0,
    contact_id CHAR(36) DEFAULT NULL,
    created_at INTEGER NOT NULL DEFAULT (strftime('%s', 'now')),
    updated_at INTEGER NOT NULL DEFAULT (strftime('%s', 'now')),
    FOREIGN KEY (contact_id) REFERENCES popia_consents(id)
);
SQL
        );

        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS woo_webhooks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id BIGINT NOT NULL,
    status VARCHAR(50) NOT NULL,
    total_cents BIGINT NOT NULL,
    payload_json TEXT NOT NULL,
    received_at INTEGER NOT NULL DEFAULT (strftime('%s', 'now')),
    UNIQUE KEY idx_order_id (order_id)
);
SQL
        );
    }

    public function saveConsent(PopiaConsent $consent): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
INSERT INTO popia_consents (id, user, consented_at, encrypted_pii, blind_index, opted_out_at)
VALUES (:id, :user, :consented_at, :encrypted_pii, :blind_index, :opted_out_at)
ON CONFLICT(id) DO UPDATE SET
    opted_out_at = excluded.opted_out_at
SQL
        );
        $stmt->execute([
            ':id' => $consent->getId(),
            ':user' => $consent->getUser(),
            ':consented_at' => $consent->getConsentedAt(),
            ':encrypted_pii' => $consent->getEncryptedPii(),
            ':blind_index' => $consent->getBlindIndex(),
            ':opted_out_at' => $consent->getOptedOutAt(),
        ]);
    }

    public function findConsentById(string $id): ?PopiaConsent
    {
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return PopiaConsent::fromDatabase(
            $row['id'],
            $row['user'],
            (int)$row['consented_at'],
            $row['encrypted_pii'],
            $row['blind_index'],
            $row['opted_out_at'] !== null ? (int)$row['opted_out_at'] : null
        );
    }

    public function findConsentByBlindIndex(string $blindIndex): ?PopiaConsent
    {
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE blind_index = :idx');
        $stmt->execute([':idx' => $blindIndex]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return PopiaConsent::fromDatabase(
            $row['id'],
            $row['user'],
            (int)$row['consented_at'],
            $row['encrypted_pii'],
            $row['blind_index'],
            $row['opted_out_at'] !== null ? (int)$row['opted_out_at'] : null
        );
    }

    public function findConsentByPhone(string $phone): ?PopiaConsent
    {
        $encrypted = PopiaConsent::fernetEncrypt($phone, $this->fernetKey);
        $blindIndex = hash('sha256', $encrypted);
        return $this->findConsentByBlindIndex($blindIndex);
    }

    public function listConsents(int $limit = 100, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents ORDER BY consented_at DESC LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $results = [];
        while ($row = $stmt->fetch()) {
            $results[] = PopiaConsent::fromDatabase(
                $row['id'],
                $row['user'],
                (int)$row['consented_at'],
                $row['encrypted_pii'],
                $row['blind_index'],
                $row['opted_out_at'] !== null ? (int)$row['opted_out_at'] : null
            );
        }
        return $results;
    }

    public function saveMessage(
        string $waId,
        string $body,
        string $from,
        string $to,
        int $timestamp,
        string $status = 'received',
        ?string $consentId = null
    ): int {
        $stmt = $this->pdo->prepare(<<<'SQL'
INSERT INTO whats_messages (wa_id, body, from_number, to_number, timestamp, status, consent_id)
VALUES (:wa_id, :body, :from_number, :to_number, :timestamp, :status, :consent_id)
SQL
        );
        $stmt->execute([
            ':wa_id' => $waId,
            ':body' => $body,
            ':from_number' => $from,
            ':to_number' => $to,
            ':timestamp' => $timestamp,
            ':status' => $status,
            ':consent_id' => $consentId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function getMessage(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM whats_messages WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function listMessages(int $limit = 50, int $offset = 0, ?string $status = null): array
    {
        $sql = 'SELECT * FROM whats_messages';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE status = :status';
            $params[':status'] = $status;
        }
        $sql .= ' ORDER BY timestamp DESC LIMIT :limit OFFSET :offset';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function updateMessageStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE whats_messages SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function createDeal(string $name, int $amountCents, ?string $contactId = null): int
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
INSERT INTO deals (name, stage, amount_cents, contact_id)
VALUES (:name, 'new', :amount_cents, :contact_id)
SQL
        );
        $stmt->execute([
            ':name' => $name,
            ':amount_cents' => $amountCents,
            ':contact_id' => $contactId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function getDeal(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deals WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function updateDeal(int $id, array $fields): bool
    {
        $allowed = ['name', 'stage', 'amount_cents', 'contact_id'];
        $setParts = [];
        $params = [':id' => $id];
        foreach ($fields as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                continue;
            }
            $setParts[] = "{$key} = :{$key}";
            $params[":{$key}"] = $value;
        }
        if (empty($setParts)) {
            return false;
        }
        $setParts[] = 'updated_at = strftime("%s", "now")';
        $sql = 'UPDATE deals SET ' . implode(', ', $setParts) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function listDeals(int $limit = 50, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM deals ORDER BY created_at DESC LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getDealTotal(): int
    {
        $stmt = $this->pdo->query('SELECT COALESCE(SUM(amount_cents), 0) as total FROM deals');
        $row = $stmt->fetch();
        return (int)$row['total'];
    }

    public function saveWooWebhook(int $orderId, string $status, int $totalCents, string $payloadJson): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
INSERT INTO woo_webhooks (order_id, status, total_cents, payload_json)
VALUES (:order_id, :status, :total_cents, :payload_json)
ON CONFLICT(order_id) DO UPDATE SET
    status = excluded.status,
    total_cents = excluded.total_cents,
    payload_json = excluded.payload_json,
    received_at = strftime("%s", "now")
SQL
        );
        $stmt->execute([
            ':order_id' => $orderId,
            ':status' => $status,
            ':total_cents' => $totalCents,
            ':payload_json' => $payloadJson,
        ]);
    }

    public function getWooWebhook(int $orderId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM woo_webhooks WHERE order_id = :order_id');
        $stmt->execute([':order_id' => $orderId]);
        return $stmt->fetch() ?: null;
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }
}