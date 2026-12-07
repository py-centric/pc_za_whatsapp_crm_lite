<?php
/**
 * CrmStore - Database persistence layer for WhatsApp CRM.
 * Hexagonal driven adapter supporting PDO MySQL 8 (Afrihost cPanel),
 * PDO SQLite (when pdo_sqlite is loaded), and a zero-extension in-memory fallback.
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

use PDO;

final class CrmStore
{
    private ?PDO $pdo;
    private string $fernetKey;
    private bool $inMemory;

    /** @var array<string, PopiaConsent> */
    private array $memConsents = [];
    /** @var array<int, array<string, mixed>> */
    private array $memMessages = [];
    /** @var array<int, array<string, mixed>> */
    private array $memDeals = [];
    /** @var array<int, array<string, mixed>> */
    private array $memWebhooks = [];
    private int $nextMsgId = 1;
    private int $nextDealId = 1;

    public function __construct(?PDO $pdo, string $fernetKey)
    {
        $this->pdo = $pdo;
        $this->fernetKey = $fernetKey;
        $this->inMemory = ($pdo === null);
        if (!$this->inMemory) {
            $this->initializeSchema();
        }
    }

    public static function createSqlite(string $fernetKey): self
    {
        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $pdo = new PDO('sqlite::memory:');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            return new self($pdo, $fernetKey);
        }
        return new self(null, $fernetKey);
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
        assert($this->pdo !== null);
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS popia_consents (
    id CHAR(36) PRIMARY KEY,
    user VARCHAR(255) NOT NULL,
    consented_at INTEGER NOT NULL,
    encrypted_pii TEXT NOT NULL,
    blind_index CHAR(64) NOT NULL UNIQUE,
    opted_out_at INTEGER DEFAULT NULL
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
    created_at INTEGER NOT NULL
);
SQL
        );
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS deals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title VARCHAR(255) NOT NULL,
    amount_cents BIGINT NOT NULL,
    stage VARCHAR(50) NOT NULL DEFAULT 'lead',
    consent_id CHAR(36) DEFAULT NULL,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
SQL
        );
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS woo_webhooks (
    order_id BIGINT PRIMARY KEY,
    status VARCHAR(50) NOT NULL,
    amount_cents BIGINT NOT NULL,
    payload TEXT NOT NULL,
    received_at INTEGER NOT NULL
);
SQL
        );
    }

    public function saveConsent(PopiaConsent $consent): void
    {
        if ($this->inMemory) {
            $this->memConsents[$consent->getId()] = $consent;
            return;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare(
            'REPLACE INTO popia_consents (id, user, consented_at, encrypted_pii, blind_index, opted_out_at) VALUES (:id, :user, :consented_at, :encrypted_pii, :blind_index, :opted_out_at)'
        );
        $data = $consent->toArray();
        $stmt->execute([
            ':id' => $data['id'],
            ':user' => $data['user'],
            ':consented_at' => $data['consented_at'],
            ':encrypted_pii' => $data['encrypted_pii'],
            ':blind_index' => $data['blind_index'],
            ':opted_out_at' => $data['opted_out_at'],
        ]);
    }

    public function findConsentById(string $id): ?PopiaConsent
    {
        if ($this->inMemory) {
            return $this->memConsents[$id] ?? null;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? PopiaConsent::fromDatabase($row) : null;
    }

    public function findConsentByPhone(string $phone): ?PopiaConsent
    {
        $blind = hash('sha256', trim($phone));
        if ($this->inMemory) {
            foreach ($this->memConsents as $c) {
                if ($c->getBlindIndex() === $blind) {
                    return $c;
                }
            }
            return null;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE blind_index = :blind');
        $stmt->execute([':blind' => $blind]);
        $row = $stmt->fetch();
        return $row ? PopiaConsent::fromDatabase($row) : null;
    }

    /** @return array<int, PopiaConsent> */
    public function listConsents(int $limit = 50, int $offset = 0): array
    {
        if ($this->inMemory) {
            return array_slice(array_values($this->memConsents), $offset, $limit);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents LIMIT :lim OFFSET :off');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn(array $r) => PopiaConsent::fromDatabase($r), $stmt->fetchAll());
    }

    public function saveMessage(
        string $waId,
        string $body,
        string $from,
        string $to,
        int $timestamp,
        ?string $consentId = null
    ): int {
        if ($this->inMemory) {
            $id = $this->nextMsgId++;
            $this->memMessages[$id] = [
                'id' => $id,
                'wa_id' => $waId,
                'body' => $body,
                'from_number' => $from,
                'to_number' => $to,
                'timestamp' => $timestamp,
                'status' => 'received',
                'consent_id' => $consentId,
                'created_at' => time(),
            ];
            return $id;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare(
            'INSERT INTO whats_messages (wa_id, body, from_number, to_number, timestamp, status, consent_id, created_at) VALUES (:wa_id, :body, :f, :t, :ts, :st, :cid, :ca)'
        );
        $stmt->execute([
            ':wa_id' => $waId,
            ':body' => $body,
            ':f' => $from,
            ':t' => $to,
            ':ts' => $timestamp,
            ':st' => 'received',
            ':cid' => $consentId,
            ':ca' => time(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function getMessage(int $id): ?array
    {
        if ($this->inMemory) {
            return $this->memMessages[$id] ?? null;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM whats_messages WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<int, array<string, mixed>> */
    public function listMessages(int $limit = 50, int $offset = 0): array
    {
        if ($this->inMemory) {
            return array_slice(array_values($this->memMessages), $offset, $limit);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM whats_messages ORDER BY id DESC LIMIT :lim OFFSET :off');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function updateMessageStatus(int $id, string $status): void
    {
        if ($this->inMemory) {
            if (isset($this->memMessages[$id])) {
                $this->memMessages[$id]['status'] = $status;
            }
            return;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('UPDATE whats_messages SET status = :st WHERE id = :id');
        $stmt->execute([':st' => $status, ':id' => $id]);
    }

    public function createDeal(string $title, int $amountCents, ?string $consentId = null, string $stage = 'lead'): int
    {
        $now = time();
        if ($this->inMemory) {
            $id = $this->nextDealId++;
            $this->memDeals[$id] = [
                'id' => $id,
                'title' => $title,
                'amount_cents' => $amountCents,
                'stage' => $stage,
                'consent_id' => $consentId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            return $id;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare(
            'INSERT INTO deals (title, amount_cents, stage, consent_id, created_at, updated_at) VALUES (:t, :a, :s, :c, :ca, :ua)'
        );
        $stmt->execute([
            ':t' => $title,
            ':a' => $amountCents,
            ':s' => $stage,
            ':c' => $consentId,
            ':ca' => $now,
            ':ua' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function getDeal(int $id): ?array
    {
        if ($this->inMemory) {
            return $this->memDeals[$id] ?? null;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM deals WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @param array<string, mixed> $fields */
    public function updateDeal(int $id, array $fields): void
    {
        if ($this->inMemory) {
            if (isset($this->memDeals[$id])) {
                foreach (['title', 'amount_cents', 'stage', 'consent_id'] as $k) {
                    if (array_key_exists($k, $fields)) {
                        $this->memDeals[$id][$k] = $fields[$k];
                    }
                }
                $this->memDeals[$id]['updated_at'] = time();
            }
            return;
        }
        assert($this->pdo !== null);
        $sets = [];
        $params = [':id' => $id, ':ua' => time()];
        foreach (['title', 'amount_cents', 'stage', 'consent_id'] as $k) {
            if (array_key_exists($k, $fields)) {
                $sets[] = "{$k} = :{$k}";
                $params[":{$k}"] = $fields[$k];
            }
        }
        if ($sets) {
            $sets[] = 'updated_at = :ua';
            $sql = 'UPDATE deals SET ' . implode(', ', $sets) . ' WHERE id = :id';
            $this->pdo->prepare($sql)->execute($params);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listDeals(int $limit = 50, int $offset = 0): array
    {
        if ($this->inMemory) {
            return array_slice(array_values($this->memDeals), $offset, $limit);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM deals ORDER BY id DESC LIMIT :lim OFFSET :off');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getDealTotal(): int
    {
        if ($this->inMemory) {
            $sum = 0;
            foreach ($this->memDeals as $d) {
                $sum += (int) $d['amount_cents'];
            }
            return $sum;
        }
        assert($this->pdo !== null);
        return (int) ($this->pdo->query('SELECT COALESCE(SUM(amount_cents), 0) FROM deals')->fetchColumn() ?: 0);
    }

    public function saveWooWebhook(int $orderId, string $status, int $amountCents, string $payload): void
    {
        if ($this->inMemory) {
            $this->memWebhooks[$orderId] = [
                'order_id' => $orderId,
                'status' => $status,
                'amount_cents' => $amountCents,
                'payload' => $payload,
                'received_at' => time(),
            ];
            return;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare(
            'REPLACE INTO woo_webhooks (order_id, status, amount_cents, payload, received_at) VALUES (:oid, :st, :ac, :pl, :ra)'
        );
        $stmt->execute([
            ':oid' => $orderId,
            ':st' => $status,
            ':ac' => $amountCents,
            ':pl' => $payload,
            ':ra' => time(),
        ]);
    }

    /** @return array<string, mixed>|null */
    public function getWooWebhook(int $orderId): ?array
    {
        if ($this->inMemory) {
            return $this->memWebhooks[$orderId] ?? null;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM woo_webhooks WHERE order_id = :oid');
        $stmt->execute([':oid' => $orderId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getFernetKey(): string
    {
        return $this->fernetKey;
    }
}