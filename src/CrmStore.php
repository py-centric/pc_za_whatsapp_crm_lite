<?php
/**
 * CrmStore - Database persistence layer for WhatsApp CRM
 * Hexagonal driven adapter supporting:
 * - PDO MySQL 8 (Afrihost cPanel)
 * - PDO SQLite (when pdo_sqlite is loaded)
 * - JSON file fallback (zero-extension, portable)
 * - In-memory store (last resort)
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

use PDO;

require_once __DIR__ . '/InMemoryStore.php';

final class CrmStore
{
    use InMemoryStore;
    use JsonFileStore;

    private ?PDO $pdo;
    private string $fernetKey;
    private bool $inMemory;
    private string $jsonPath;

    public function __construct(?PDO $pdo, string $fernetKey, string $jsonPath = '')
    {
        $this->pdo = $pdo;
        $this->fernetKey = $fernetKey;
        $this->inMemory = ($pdo === null && $jsonPath === '');
        $this->jsonPath = $jsonPath;
        if (!$this->inMemory && $jsonPath === '') {
            $this->initializeSchema();
        } elseif ($jsonPath !== '') {
            $this->jsonInitialize();
        }
    }

    public static function createSqlite(string $dbPath, string $fernetKey): self
    {
        $jsonFallback = dirname($dbPath) . '/crm_fallback.json';
        
        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            try {
                $pdo = new PDO("sqlite:{$dbPath}");
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                return new self($pdo, $fernetKey);
            } catch (\PDOException $e) {
                // Fall through to JSON file fallback
                error_log('PDO SQLite failed, using JSON fallback: ' . $e->getMessage());
            }
        }
        // JSON file fallback (portable, zero-extension)
        return new self(null, $fernetKey, $jsonFallback);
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

    public function getFernetKey(): string { return $this->fernetKey; }

    public function isInMemory(): bool { return $this->inMemory; }
    public function getJsonPath(): string { return $this->jsonPath; }
    public function getStoreMode(): string
    {
        if ($this->jsonPath !== '') {
            return 'json-file';
        }
        if ($this->inMemory) {
            return 'in-memory';
        }
        return 'sqlite';
    }
}

/**
 * JsonFileStore - Zero-dependency JSON file fallback for CrmStore
 * Used when pdo_sqlite is not available and MySQL is not configured
 * Provides portable persistence without any PHP extensions
 */
trait JsonFileStore
{
    private array $jsonConsents = [];
    private array $jsonMessages = [];
    private array $jsonDeals = [];
    private array $jsonWebhooks = [];
    private int $jsonNextMsgId = 1;
    private int $jsonNextDealId = 1;
    private bool $jsonLoaded = false;

    private function jsonInitialize(): void
    {
        if ($this->jsonLoaded) return;
        $this->jsonLoaded = true;
        
        if (!file_exists($this->jsonPath)) {
            $this->jsonSeedDemoData();
            return;
        }
        
        $content = file_get_contents($this->jsonPath);
        if ($content === false || $content === '') {
            $this->jsonSeedDemoData();
            return;
        }
        
        $data = json_decode($content, true);
        if (!is_array($data)) {
            $this->jsonSeedDemoData();
            return;
        }
        
        $this->jsonConsents = $data['consents'] ?? [];
        $this->jsonMessages = $data['messages'] ?? [];
        $this->jsonDeals = $data['deals'] ?? [];
        $this->jsonWebhooks = $data['webhooks'] ?? [];
        $this->jsonNextMsgId = ($data['next_msg_id'] ?? 1);
        $this->jsonNextDealId = ($data['next_deal_id'] ?? 1);
        
        // Ensure demo data exists if empty
        if (empty($this->jsonConsents) && empty($this->jsonMessages) && empty($this->jsonDeals)) {
            $this->jsonSeedDemoData();
        }
    }

    private function jsonPersist(): void
    {
        $data = [
            'consents' => $this->jsonConsents,
            'messages' => $this->jsonMessages,
            'deals' => $this->jsonDeals,
            'webhooks' => $this->jsonWebhooks,
            'next_msg_id' => $this->jsonNextMsgId,
            'next_deal_id' => $this->jsonNextDealId,
            'updated_at' => time(),
        ];
        $dir = dirname($this->jsonPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->jsonPath, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function jsonSeedDemoData(): void
    {
        $now = time();
        $fernetKey = $this->fernetKey;

        // 6 Contacts with POPIA Section 11 consents (English/isiZulu/Afrikaans)
        $demoContacts = [
            ['user' => 'thabo.mokoena@smesolutions.co.za', 'pii' => '+27823456789', 'lang' => 'en', 'name' => 'Thabo Mokoena'],
            ['user' => 'sipho.dlamini@izwe.co.za', 'pii' => '+27834567890', 'lang' => 'zu', 'name' => 'Sipho Dlamini'],
            ['user' => 'marie.van.der.merwe@afrihost.co.za', 'pii' => '+27845678901', 'lang' => 'af', 'name' => 'Marie van der Merwe'],
            ['user' => 'lerato.ndlovu@techhub.co.za', 'pii' => '+27812345678', 'lang' => 'en', 'name' => 'Lerato Ndlovu'],
            ['user' => 'pieter.botha@boereplan.co.za', 'pii' => '+27829876543', 'lang' => 'af', 'name' => 'Pieter Botha'],
            ['user' => 'nomsa.khumalo@kasi-tech.co.za', 'pii' => '+27831112222', 'lang' => 'zu', 'name' => 'Nomsa Khumalo'],
        ];

        foreach ($demoContacts as $idx => $contact) {
            $consent = \PcZaWhatsappCrm\PopiaConsent::create($contact['user'], $contact['pii'], $fernetKey, $now - (86400 * (30 - $idx * 5)));
            $this->jsonConsents[$consent->getId()] = $consent->toArray();
        }

        // 5 WhatsApp Business shared-inbox conversations (realistic ZA SME threads)
        $conversations = [
            // Conversation 1: Thabo - Website project
            [
                'wa_id' => 'wamid.HBgMMjcxODIzNDU2Nzg5FQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB',
                'from' => '+27823456789', 'to' => '+27600123456',
                'messages' => [
                    ['body' => 'Sawubona! Interested in a new website for SME Solutions. Need e-commerce + WhatsApp integration.', 'ts' => $now - 86400 * 5, 'status' => 'read'],
                    ['body' => 'Hello Thabo! Thanks for reaching out. We specialise in WooCommerce + WhatsApp Business API integrations. Can we schedule a 30-min discovery call?', 'ts' => $now - 86400 * 5 + 300, 'status' => 'replied', 'from_me' => true],
                    ['body' => 'Sawubona! Yes, tomorrow 10am works. Please send calendar invite to thabo.mokoena@smesolutions.co.za', 'ts' => $now - 86400 * 4, 'status' => 'read'],
                    ['body' => 'Perfect! Calendar invite sent. Looking forward to discussing your R 185,000 project scope.', 'ts' => $now - 86400 * 4 + 120, 'status' => 'replied', 'from_me' => true],
                ]
            ],
            // Conversation 2: Sipho - isiZulu
            [
                'wa_id' => 'wamid.HBgMMjcxODM0NTY3ODkwFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB',
                'from' => '+27834567890', 'to' => '+27600123456',
                'messages' => [
                    ['body' => 'Sawubona! Ngicela usizo nge-CRM yethu. Sifuna ukubhalisa amaphuzu wethu ngokuhambisana ne-POPIA.', 'ts' => $now - 86400 * 3, 'status' => 'read'],
                    ['body' => 'Sawubona Sipho! We have a POPIA-compliant consent ledger with Fernet encryption. Perfect for your kasi-tech business.', 'ts' => $now - 86400 * 3 + 180, 'status' => 'replied', 'from_me' => true],
                    ['body' => 'Kuhle kakhulu. Ngizokubiza ngo-2pm ukuxoxa nge-deal ye-R 42,000.', 'ts' => $now - 86400 * 2, 'status' => 'read'],
                ]
            ],
            // Conversation 3: Marie - Afrikaans
            [
                'wa_id' => 'wamid.HBgMMjcxODQ1Njc4OTAxFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB',
                'from' => '+27845678901', 'to' => '+27600123456',
                'messages' => [
                    ['body' => "Goeiedag! Ek wil graag 'n aanhaling kry vir 'n nuwe CRM stelsel. Ons is 'n klein boerdery-onderneming.", 'ts' => $now - 86400 * 4, 'status' => 'read'],
                    ['body' => 'Goeiedag Marie! Ons CRM is perfek vir klein boere - POPIA compliant, WhatsApp integrasie, en ZAR-sentricing.', 'ts' => $now - 86400 * 4 + 240, 'status' => 'replied', 'from_me' => true],
                    ['body' => "Dankie! Ons begroting is omtrent R 125,000. Kan julle my 'n proposal stuur?", 'ts' => $now - 86400 * 3, 'status' => 'read'],
                ]
            ],
            // Conversation 4: Lerato - Follow up
            [
                'wa_id' => 'wamid.HBgMMjcxODEyMzQ1Njc4FQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB',
                'from' => '+27812345678', 'to' => '+27600123456',
                'messages' => [
                    ['body' => 'Hi! Following up on the CRM demo from last week. Ready to move forward with the R 28,500 starter package.', 'ts' => $now - 86400 * 2, 'status' => 'read'],
                    ['body' => 'Excellent news Lerato! I will prepare the contract and send it over. POPIA consent already captured.', 'ts' => $now - 86400 * 2 + 90, 'status' => 'replied', 'from_me' => true],
                ]
            ],
            // Conversation 5: Pieter - Afrikaans follow up
            [
                'wa_id' => 'wamid.HBgMMjcxODI5ODc2NTQzFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB',
                'from' => '+27829876543', 'to' => '+27600123456',
                'messages' => [
                    ['body' => 'Goeiemore! Die proposal lyk goed. Ek wil net weet of die WhatsApp API werksaam is op ons bestaande nommer?', 'ts' => $now - 86400 * 1, 'status' => 'received'],
                    ['body' => 'Goeiemore Pieter! Ja, ons port jou bestaande nommer na WhatsApp Business API. Geen downtime. Deal op R 95,000?', 'ts' => $now - 86400 * 1 + 60, 'status' => 'replied', 'from_me' => true],
                ]
            ],
        ];

        foreach ($conversations as $conv) {
            foreach ($conv['messages'] as $msg) {
                $from = $msg['from_me'] ?? false ? $conv['to'] : $conv['from'];
                $to = $msg['from_me'] ?? false ? $conv['from'] : $conv['to'];
                $consent = null;
                foreach ($this->jsonConsents as $c) {
                    if (isset($c['id'])) {
                        $cObj = \PcZaWhatsappCrm\PopiaConsent::fromDatabase($c['id'], $c['user'], $c['consented_at'], $c['encrypted_pii'], $c['blind_index'], $c['opted_out_at']);
                        if ($cObj->verifyBlindIndex($fernetKey, $conv['from'])) {
                            $consent = $c['id'];
                            break;
                        }
                    }
                }
                $id = $this->jsonNextMsgId++;
                $this->jsonMessages[$id] = [
                    'id' => $id,
                    'wa_id' => $conv['wa_id'],
                    'body' => $msg['body'],
                    'from_number' => $from,
                    'to_number' => $to,
                    'timestamp' => $msg['ts'],
                    'status' => $msg['status'],
                    'consent_id' => $consent,
                    'created_at' => $msg['ts'],
                ];
            }
        }

        // 5 ZAR-cent deals across Lead/Qualified/Proposal/Won stages
        $demoDeals = [
            ['title' => 'SME Solutions Website + WhatsApp Integration', 'amount' => 18500000, 'stage' => 'proposal', 'contact_idx' => 0],
            ['title' => 'Izwe Kasi-Tech CRM Implementation', 'amount' => 4200000, 'stage' => 'qualified', 'contact_idx' => 1],
            ['title' => 'Boereplan Agricultural CRM', 'amount' => 12500000, 'stage' => 'lead', 'contact_idx' => 2],
            ['title' => 'TechHub Starter CRM Package', 'amount' => 2850000, 'stage' => 'won', 'contact_idx' => 3],
            ['title' => 'Boereplan WhatsApp API Port', 'amount' => 9500000, 'stage' => 'qualified', 'contact_idx' => 4],
        ];

        $consentIds = array_keys($this->jsonConsents);
        foreach ($demoDeals as $deal) {
            $contactId = $consentIds[$deal['contact_idx']] ?? null;
            $id = $this->jsonNextDealId++;
            $this->jsonDeals[$id] = [
                'id' => $id,
                'title' => $deal['title'],
                'amount_cents' => $deal['amount'],
                'stage' => $deal['stage'],
                'consent_id' => $contactId,
                'created_at' => $now - 86400 * 10,
                'updated_at' => $now - 86400 * 2,
            ];
        }

        // 4 WooCommerce webhook order events
        $wooOrders = [
            ['order_id' => 1001, 'status' => 'completed', 'total' => 18500000, 'contact_idx' => 0],
            ['order_id' => 1002, 'status' => 'processing', 'total' => 4200000, 'contact_idx' => 1],
            ['order_id' => 1003, 'status' => 'completed', 'total' => 2850000, 'contact_idx' => 3],
            ['order_id' => 1004, 'status' => 'refunded', 'total' => 9500000, 'contact_idx' => 4],
        ];

        foreach ($wooOrders as $order) {
            $contactId = $consentIds[$order['contact_idx']] ?? null;
            $payload = [
                'id' => $order['order_id'],
                'status' => $order['status'],
                'total' => ($order['total'] / 100) . '.00',
                'currency' => 'ZAR',
                'billing' => [
                    'phone' => $demoContacts[$order['contact_idx']]['pii'],
                    'email' => $demoContacts[$order['contact_idx']]['user'],
                ],
                'line_items' => [
                    ['name' => 'CRM Implementation', 'quantity' => 1, 'total' => ($order['total'] / 100) . '.00'],
                ],
            ];
            $this->jsonWebhooks[$order['order_id']] = [
                'order_id' => $order['order_id'],
                'status' => $order['status'],
                'amount_cents' => $order['total'],
                'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'received_at' => $now - 86400 * rand(1, 10),
            ];
        }

        $this->jsonPersist();
    }

    // JSON-backed implementations
    private function jsonSaveConsent(\PcZaWhatsappCrm\PopiaConsent $consent): void
    {
        $this->jsonInitialize();
        $this->jsonConsents[$consent->getId()] = $consent->toArray();
        $this->jsonPersist();
    }

    private function jsonFindConsentById(string $id): ?\PcZaWhatsappCrm\PopiaConsent
    {
        $this->jsonInitialize();
        $row = $this->jsonConsents[$id] ?? null;
        return $row ? \PcZaWhatsappCrm\PopiaConsent::fromDatabase($row['id'], $row['user'], $row['consented_at'], $row['encrypted_pii'], $row['blind_index'], $row['opted_out_at']) : null;
    }

    private function jsonFindConsentByPhone(string $phone): ?\PcZaWhatsappCrm\PopiaConsent
    {
        $this->jsonInitialize();
        $blind = \PcZaWhatsappCrm\PopiaConsent::computeBlindIndex($phone, $this->fernetKey);
        foreach ($this->jsonConsents as $c) {
            if ($c['blind_index'] === $blind) {
                return \PcZaWhatsappCrm\PopiaConsent::fromDatabase($c['id'], $c['user'], $c['consented_at'], $c['encrypted_pii'], $c['blind_index'], $c['opted_out_at']);
            }
        }
        return null;
    }

    /** @return array<int, \PcZaWhatsappCrm\PopiaConsent> */
    private function jsonListConsents(int $limit = 50, int $offset = 0): array
    {
        $this->jsonInitialize();
        return array_slice(array_map(fn($c) => \PcZaWhatsappCrm\PopiaConsent::fromDatabase($c['id'], $c['user'], $c['consented_at'], $c['encrypted_pii'], $c['blind_index'], $c['opted_out_at']), array_values($this->jsonConsents)), $offset, $limit);
    }

    private function jsonSaveMessage(string $waId, string $body, string $from, string $to, int $timestamp, ?string $consentId): int
    {
        $this->jsonInitialize();
        $id = $this->jsonNextMsgId++;
        $this->jsonMessages[$id] = [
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
        $this->jsonPersist();
        return $id;
    }

    /** @return array<string, mixed>|null */
    private function jsonGetMessage(int $id): ?array
    {
        $this->jsonInitialize();
        return $this->jsonMessages[$id] ?? null;
    }

    /** @return array<int, array<string, mixed>> */
    private function jsonListMessages(int $limit = 50, int $offset = 0): array
    {
        $this->jsonInitialize();
        return array_slice(array_values($this->jsonMessages), $offset, $limit);
    }

    private function jsonUpdateMessageStatus(int $id, string $status): void
    {
        $this->jsonInitialize();
        if (isset($this->jsonMessages[$id])) {
            $this->jsonMessages[$id]['status'] = $status;
            $this->jsonPersist();
        }
    }

    private function jsonCreateDeal(string $title, int $amountCents, ?string $consentId, string $stage): int
    {
        $this->jsonInitialize();
        $id = $this->jsonNextDealId++;
        $now = time();
        $this->jsonDeals[$id] = [
            'id' => $id,
            'title' => $title,
            'amount_cents' => $amountCents,
            'stage' => $stage,
            'consent_id' => $consentId,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $this->jsonPersist();
        return $id;
    }

    /** @return array<string, mixed>|null */
    private function jsonGetDeal(int $id): ?array
    {
        $this->jsonInitialize();
        return $this->jsonDeals[$id] ?? null;
    }

    /** @param array<string, mixed> $fields */
    private function jsonUpdateDeal(int $id, array $fields): void
    {
        $this->jsonInitialize();
        if (isset($this->jsonDeals[$id])) {
            foreach (['title', 'amount_cents', 'stage', 'consent_id'] as $k) {
                if (array_key_exists($k, $fields)) {
                    $this->jsonDeals[$id][$k] = $fields[$k];
                }
            }
            $this->jsonDeals[$id]['updated_at'] = time();
            $this->jsonPersist();
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function jsonListDeals(int $limit = 50, int $offset = 0): array
    {
        $this->jsonInitialize();
        return array_slice(array_values($this->jsonDeals), $offset, $limit);
    }

    private function jsonGetDealTotal(): int
    {
        $this->jsonInitialize();
        $sum = 0;
        foreach ($this->jsonDeals as $d) {
            $sum += (int) $d['amount_cents'];
        }
        return $sum;
    }

    private function jsonSaveWooWebhook(int $orderId, string $status, int $amountCents, string $payload): void
    {
        $this->jsonInitialize();
        $this->jsonWebhooks[$orderId] = [
            'order_id' => $orderId,
            'status' => $status,
            'amount_cents' => $amountCents,
            'payload' => $payload,
            'received_at' => time(),
        ];
        $this->jsonPersist();
    }

    /** @return array<string, mixed>|null */
    private function jsonGetWooWebhook(int $orderId): ?array
    {
        $this->jsonInitialize();
        return $this->jsonWebhooks[$orderId] ?? null;
    }

    // Override trait methods to use JSON when in JSON mode
    public function saveConsent(\PcZaWhatsappCrm\PopiaConsent $consent): void
    {
        if ($this->jsonPath !== '') {
            $this->jsonSaveConsent($consent);
            return;
        }
        if ($this->inMemory) {
            $this->memSaveConsent($consent);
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

    public function findConsentById(string $id): ?\PcZaWhatsappCrm\PopiaConsent
    {
        if ($this->jsonPath !== '') {
            return $this->jsonFindConsentById($id);
        }
        if ($this->inMemory) {
            return $this->memFindConsentById($id);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? \PcZaWhatsappCrm\PopiaConsent::fromDatabase($row['id'], $row['user'], $row['consented_at'], $row['encrypted_pii'], $row['blind_index'], $row['opted_out_at']) : null;
    }

    public function findConsentByPhone(string $phone): ?\PcZaWhatsappCrm\PopiaConsent
    {
        if ($this->jsonPath !== '') {
            return $this->jsonFindConsentByPhone($phone);
        }
        if ($this->inMemory) {
            return $this->memFindConsentByPhone($phone, $this->fernetKey);
        }
        assert($this->pdo !== null);
        $blind = \PcZaWhatsappCrm\PopiaConsent::computeBlindIndex($phone, $this->fernetKey);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents WHERE blind_index = :blind');
        $stmt->execute([':blind' => $blind]);
        $row = $stmt->fetch();
        return $row ? \PcZaWhatsappCrm\PopiaConsent::fromDatabase($row['id'], $row['user'], $row['consented_at'], $row['encrypted_pii'], $row['blind_index'], $row['opted_out_at']) : null;
    }

    /** @return array<int, \PcZaWhatsappCrm\PopiaConsent> */
    public function listConsents(int $limit = 50, int $offset = 0): array
    {
        if ($this->jsonPath !== '') {
            return $this->jsonListConsents($limit, $offset);
        }
        if ($this->inMemory) {
            return $this->memListConsents($limit, $offset);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM popia_consents LIMIT :lim OFFSET :off');
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn(array $r) => \PcZaWhatsappCrm\PopiaConsent::fromDatabase($r['id'], $r['user'], $r['consented_at'], $r['encrypted_pii'], $r['blind_index'], $r['opted_out_at']), $stmt->fetchAll());
    }

    public function saveMessage(string $waId, string $body, string $from, string $to, int $timestamp, ?string $consentId = null): int
    {
        if ($this->jsonPath !== '') {
            return $this->jsonSaveMessage($waId, $body, $from, $to, $timestamp, $consentId);
        }
        if ($this->inMemory) {
            return $this->memSaveMessage($waId, $body, $from, $to, $timestamp, $consentId);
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
        if ($this->jsonPath !== '') {
            return $this->jsonGetMessage($id);
        }
        if ($this->inMemory) {
            return $this->memGetMessage($id);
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
        if ($this->jsonPath !== '') {
            return $this->jsonListMessages($limit, $offset);
        }
        if ($this->inMemory) {
            return $this->memListMessages($limit, $offset);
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
        if ($this->jsonPath !== '') {
            $this->jsonUpdateMessageStatus($id, $status);
            return;
        }
        if ($this->inMemory) {
            $this->memUpdateMessageStatus($id, $status);
            return;
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('UPDATE whats_messages SET status = :st WHERE id = :id');
        $stmt->execute([':st' => $status, ':id' => $id]);
    }

    public function createDeal(string $title, int $amountCents, ?string $consentId = null, string $stage = 'lead'): int
    {
        if ($this->jsonPath !== '') {
            return $this->jsonCreateDeal($title, $amountCents, $consentId, $stage);
        }
        if ($this->inMemory) {
            return $this->memCreateDeal($title, $amountCents, $consentId, $stage);
        }
        assert($this->pdo !== null);
        $now = time();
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
        if ($this->jsonPath !== '') {
            return $this->jsonGetDeal($id);
        }
        if ($this->inMemory) {
            return $this->memGetDeal($id);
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
        if ($this->jsonPath !== '') {
            $this->jsonUpdateDeal($id, $fields);
            return;
        }
        if ($this->inMemory) {
            $this->memUpdateDeal($id, $fields);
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
        if ($this->jsonPath !== '') {
            return $this->jsonListDeals($limit, $offset);
        }
        if ($this->inMemory) {
            return $this->memListDeals($limit, $offset);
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
        if ($this->jsonPath !== '') {
            return $this->jsonGetDealTotal();
        }
        if ($this->inMemory) {
            return $this->memGetDealTotal();
        }
        assert($this->pdo !== null);
        return (int) ($this->pdo->query('SELECT COALESCE(SUM(amount_cents), 0) FROM deals')->fetchColumn() ?: 0);
    }

    public function saveWooWebhook(int $orderId, string $status, int $amountCents, string $payload): void
    {
        if ($this->jsonPath !== '') {
            $this->jsonSaveWooWebhook($orderId, $status, $amountCents, $payload);
            return;
        }
        if ($this->inMemory) {
            $this->memSaveWooWebhook($orderId, $status, $amountCents, $payload);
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
        if ($this->jsonPath !== '') {
            return $this->jsonGetWooWebhook($orderId);
        }
        if ($this->inMemory) {
            return $this->memGetWooWebhook($orderId);
        }
        assert($this->pdo !== null);
        $stmt = $this->pdo->prepare('SELECT * FROM woo_webhooks WHERE order_id = :oid');
        $stmt->execute([':oid' => $orderId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}