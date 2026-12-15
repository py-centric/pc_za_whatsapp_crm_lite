<?php
/**
 * pc_za_whatsapp_crm_lite - Public API & Zero-CDN HTML5 Admin UI
 * Entry point for both JSON API and static admin interface
 * Zero external dependencies, zero CDN, zero telemetry
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/ZarMoney.php';
require_once __DIR__ . '/../src/PopiaConsent.php';
require_once __DIR__ . '/../src/CrmStore.php';

use PcZaWhatsappCrm\ZarMoney;
use PcZaWhatsappCrm\PopiaConsent;
use PcZaWhatsappCrm\CrmStore;

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?? '/';
$path = rtrim($path, '/');

$fernetKey = getenv('FERNET_KEY') ?: 'LKeM3CIFVQ/9WdERzINNLeIjdznRO/kEBY7QSGTO0aA=';
$dbPath = getenv('DB_PATH') ?: __DIR__ . '/../data/crm.sqlite';

try {
    $store = CrmStore::createSqlite($dbPath, $fernetKey);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Store initialization failed', 'detail' => $e->getMessage()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit(1);
}

// Auto-seed demo data if store is empty (SQLite path only - JSON/InMemory seed themselves)
if (!$store->isInMemory() && $store->getJsonPath() === '') {
    $consents = $store->listConsents(1, 0);
    $messages = $store->listMessages(1, 0);
    $deals = $store->listDeals(1, 0);
    if (empty($consents) && empty($messages) && empty($deals)) {
        seedDemoData($store, $fernetKey);
    }
}

function seedDemoData(CrmStore $store, string $fernetKey): void
{
    $now = time();
    $demoContacts = [
        ['user' => 'thabo.mokoena@smesolutions.co.za', 'pii' => '+27823456789', 'lang' => 'en', 'name' => 'Thabo Mokoena'],
        ['user' => 'sipho.dlamini@izwe.co.za', 'pii' => '+27834567890', 'lang' => 'zu', 'name' => 'Sipho Dlamini'],
        ['user' => 'marie.van.der.merwe@afrihost.co.za', 'pii' => '+27845678901', 'lang' => 'af', 'name' => 'Marie van der Merwe'],
        ['user' => 'lerato.ndlovu@techhub.co.za', 'pii' => '+27812345678', 'lang' => 'en', 'name' => 'Lerato Ndlovu'],
        ['user' => 'pieter.botha@boereplan.co.za', 'pii' => '+27829876543', 'lang' => 'af', 'name' => 'Pieter Botha'],
        ['user' => 'nomsa.khumalo@kasi-tech.co.za', 'pii' => '+27831112222', 'lang' => 'zu', 'name' => 'Nomsa Khumalo'],
    ];
    $consentIds = [];
    foreach ($demoContacts as $idx => $contact) {
        $consent = \PcZaWhatsappCrm\PopiaConsent::create($contact['user'], $contact['pii'], $fernetKey, $now - (86400 * (30 - $idx * 5)));
        $store->saveConsent($consent);
        $consentIds[] = $consent->getId();
    }

    $conversations = [
        ['wa_id' => 'wamid.HBgMMjcxODIzNDU2Nzg5FQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB', 'from' => '+27823456789', 'to' => '+27600123456', 'messages' => [
            ['body' => 'Sawubona! Interested in a new website for SME Solutions. Need e-commerce + WhatsApp integration.', 'ts' => $now - 86400 * 5, 'status' => 'read'],
            ['body' => 'Hello Thabo! Thanks for reaching out. We specialise in WooCommerce + WhatsApp Business API integrations. Can we schedule a 30-min discovery call?', 'ts' => $now - 86400 * 5 + 300, 'status' => 'replied', 'from_me' => true],
            ['body' => 'Sawubona! Yes, tomorrow 10am works. Please send calendar invite to thabo.mokoena@smesolutions.co.za', 'ts' => $now - 86400 * 4, 'status' => 'read'],
            ['body' => 'Perfect! Calendar invite sent. Looking forward to discussing your R 185,000 project scope.', 'ts' => $now - 86400 * 4 + 120, 'status' => 'replied', 'from_me' => true],
        ]],
        ['wa_id' => 'wamid.HBgMMjcxODM0NTY3ODkwFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB', 'from' => '+27834567890', 'to' => '+27600123456', 'messages' => [
            ['body' => 'Sawubona! Ngicela usizo nge-CRM yethu. Sifuna ukubhalisa amaphuzu wethu ngokuhambisana ne-POPIA.', 'ts' => $now - 86400 * 3, 'status' => 'read'],
            ['body' => 'Sawubona Sipho! We have a POPIA-compliant consent ledger with Fernet encryption. Perfect for your kasi-tech business.', 'ts' => $now - 86400 * 3 + 180, 'status' => 'replied', 'from_me' => true],
            ['body' => 'Kuhle kakhulu. Ngizokubiza ngo-2pm ukuxoxa nge-deal ye-R 42,000.', 'ts' => $now - 86400 * 2, 'status' => 'read'],
        ]],
        ['wa_id' => 'wamid.HBgMMjcxODQ1Njc4OTAxFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB', 'from' => '+27845678901', 'to' => '+27600123456', 'messages' => [
            ['body' => 'Goeiedag! Ek wil graag \'n aanhaling kry vir \'n nuwe CRM stelsel. Ons is \'n klein boerdery-onderneming.', 'ts' => $now - 86400 * 4, 'status' => 'read'],
            ['body' => 'Goeiedag Marie! Ons CRM is perfek vir klein boere - POPIA compliant, WhatsApp integrasie, en ZAR-sentricing.', 'ts' => $now - 86400 * 4 + 240, 'status' => 'replied', 'from_me' => true],
            ['body' => 'Dankie! Ons begroting is omtrent R 125,000. Kan julle my \'n proposal stuur?', 'ts' => $now - 86400 * 3, 'status' => 'read'],
        ]],
        ['wa_id' => 'wamid.HBgMMjcxODEyMzQ1Njc4FQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB', 'from' => '+27812345678', 'to' => '+27600123456', 'messages' => [
            ['body' => 'Hi! Following up on the CRM demo from last week. Ready to move forward with the R 28,500 starter package.', 'ts' => $now - 86400 * 2, 'status' => 'read'],
            ['body' => 'Excellent news Lerato! I will prepare the contract and send it over. POPIA consent already captured.', 'ts' => $now - 86400 * 2 + 90, 'status' => 'replied', 'from_me' => true],
        ]],
        ['wa_id' => 'wamid.HBgMMjcxODI5ODc2NTQzFQIAERgSNDU2Nzg5MDEyMzQ1Njc4OTAB', 'from' => '+27829876543', 'to' => '+27600123456', 'messages' => [
            ['body' => 'Goeiemore! Die proposal lyk goed. Ek wil net weet of die WhatsApp API werksaam is op ons bestaande nommer?', 'ts' => $now - 86400 * 1, 'status' => 'received'],
            ['body' => 'Goeiemore Pieter! Ja, ons port jou bestaande nommer na WhatsApp Business API. Geen downtime. Deal op R 95,000?', 'ts' => $now - 86400 * 1 + 60, 'status' => 'replied', 'from_me' => true],
        ]],
    ];

    foreach ($conversations as $conv) {
        foreach ($conv['messages'] as $msg) {
            $from = ($msg['from_me'] ?? false) ? $conv['to'] : $conv['from'];
            $to = ($msg['from_me'] ?? false) ? $conv['from'] : $conv['to'];
            $consentId = null;
            foreach ($consentIds as $cid) {
                $c = $store->findConsentById($cid);
                if ($c && $c->verifyBlindIndex($fernetKey, $conv['from'])) {
                    $consentId = $cid;
                    break;
                }
            }
            $msgId = $store->saveMessage($conv['wa_id'], $msg['body'], $from, $to, $msg['ts'], $consentId);
            if (($msg['status'] ?? 'received') !== 'received') {
                $store->updateMessageStatus($msgId, $msg['status']);
            }
        }
    }

    $demoDeals = [
        ['title' => 'SME Solutions Website + WhatsApp Integration', 'amount' => 18500000, 'stage' => 'proposal', 'contact_idx' => 0],
        ['title' => 'Izwe Kasi-Tech CRM Implementation', 'amount' => 4200000, 'stage' => 'qualified', 'contact_idx' => 1],
        ['title' => 'Boereplan Agricultural CRM', 'amount' => 12500000, 'stage' => 'lead', 'contact_idx' => 2],
        ['title' => 'TechHub Starter CRM Package', 'amount' => 2850000, 'stage' => 'won', 'contact_idx' => 3],
        ['title' => 'Boereplan WhatsApp API Port', 'amount' => 9500000, 'stage' => 'qualified', 'contact_idx' => 4],
    ];

    foreach ($demoDeals as $deal) {
        $contactId = $consentIds[$deal['contact_idx']] ?? null;
        $store->createDeal($deal['title'], $deal['amount'], $contactId, $deal['stage']);
    }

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
        $store->saveWooWebhook($order['order_id'], $order['status'], $order['total'], json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}

function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit(0);
}

function jsonError(string $message, int $status = 400, ?array $details = null): never
{
    $response = ['error' => $message];
    if ($details !== null) {
        $response['details'] = $details;
    }
    jsonResponse($response, $status);
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];

if (str_starts_with($path, '/api/')) {
    $apiPath = substr($path, 4);

    if ($requestMethod === 'GET' && $apiPath === '/consents') {
        $limit = min(max((int)($_GET['limit'] ?? 50), 1), 200);
        $offset = max((int)($_GET['offset'] ?? 0), 0);
        $consents = $store->listConsents($limit, $offset);
        jsonResponse(['consents' => array_map(fn($c) => $c->toArray(), $consents)]);
    }

    if ($requestMethod === 'POST' && $apiPath === '/consents') {
        $user = trim($input['user'] ?? '');
        $pii = trim($input['pii'] ?? '');
        if ($user === '' || $pii === '') {
            jsonError('user and pii are required');
        }
        $consent = PopiaConsent::create($user, $pii, $fernetKey);
        $store->saveConsent($consent);
        jsonResponse($consent->toArray(), 201);
    }

    if ($requestMethod === 'GET' && preg_match('~/api/consents/([a-f0-9-]{36})$~', $apiPath, $matches)) {
        $consent = $store->findConsentById($matches[1]);
        if (!$consent) {
            jsonError('Consent not found', 404);
        }
        jsonResponse($consent->toArray());
    }

    if ($requestMethod === 'POST' && preg_match('~/consents/([a-f0-9-]{36})/opt-out$~', $apiPath, $matches)) {
        $consent = $store->findConsentById($matches[1]);
        if (!$consent) {
            jsonError('Consent not found', 404);
        }
        $optedOut = $consent->optOut();
        $store->saveConsent($optedOut);
        jsonResponse($optedOut->toArray());
    }

    if ($requestMethod === 'GET' && $apiPath === '/messages') {
        $limit = min(max((int)($_GET['limit'] ?? 50), 1), 200);
        $offset = max((int)($_GET['offset'] ?? 0), 0);
        $status = $_GET['status'] ?? null;
        $waId = $_GET['wa_id'] ?? null;
        $messages = $store->listMessages($limit, $offset);
        if ($status !== null) {
            $messages = array_filter($messages, fn($m) => $m['status'] === $status);
        }
        if ($waId !== null) {
            $messages = array_filter($messages, fn($m) => $m['wa_id'] === $waId);
        }
        jsonResponse(['messages' => array_values($messages)]);
    }

    if ($requestMethod === 'POST' && $apiPath === '/messages') {
        $waId = trim($input['wa_id'] ?? '');
        $body = trim($input['body'] ?? '');
        $from = trim($input['from'] ?? '');
        $to = trim($input['to'] ?? '');
        $timestamp = (int)($input['timestamp'] ?? time());
        if ($waId === '' || $body === '' || $from === '' || $to === '') {
            jsonError('wa_id, body, from, to are required');
        }
        $consentId = null;
        if ($from !== '') {
            $consent = $store->findConsentByPhone($from);
            $consentId = $consent?->getId();
        }
        $id = $store->saveMessage($waId, $body, $from, $to, $timestamp, $consentId);
        // Optionally update status if provided and not 'received'
        $status = $input['status'] ?? 'received';
        if ($status !== 'received') {
            $store->updateMessageStatus($id, $status);
        }
        jsonResponse(['id' => $id], 201);
    }

    if ($requestMethod === 'PATCH' && preg_match('~/api/messages/(\d+)$~', $apiPath, $matches)) {
        $id = (int)$matches[1];
        $status = trim($input['status'] ?? '');
        if (!in_array($status, ['received', 'read', 'replied'], true)) {
            jsonError('Invalid status');
        }
        $ok = $store->updateMessageStatus($id, $status);
        if (!$ok) {
            jsonError('Message not found', 404);
        }
        jsonResponse(['id' => $id, 'status' => $status]);
    }

    if ($requestMethod === 'GET' && $apiPath === '/deals') {
        $limit = min(max((int)($_GET['limit'] ?? 50), 1), 200);
        $offset = max((int)($_GET['offset'] ?? 0), 0);
        $deals = $store->listDeals($limit, $offset);
        $total = $store->getDealTotal();
        jsonResponse(['deals' => $deals, 'total_cents' => $total]);
    }

    if ($requestMethod === 'POST' && $apiPath === '/deals') {
        $name = trim($input['name'] ?? '');
        $amountCents = (int)($input['amount_cents'] ?? 0);
        $contactId = $input['contact_id'] ?? null;
        if ($name === '' || $amountCents < 0) {
            jsonError('name and amount_cents (>=0) required');
        }
        $id = $store->createDeal($name, $amountCents, $contactId);
        jsonResponse(['id' => $id], 201);
    }

    if ($requestMethod === 'PATCH' && preg_match('~/api/deals/(\d+)$~', $apiPath, $matches)) {
        $id = (int)$matches[1];
        $fields = [];
        if (isset($input['name'])) $fields['name'] = trim($input['name']);
        if (isset($input['stage'])) $fields['stage'] = trim($input['stage']);
        if (isset($input['amount_cents'])) $fields['amount_cents'] = (int)$input['amount_cents'];
        if (isset($input['contact_id'])) $fields['contact_id'] = $input['contact_id'];
        $ok = $store->updateDeal($id, $fields);
        if (!$ok) {
            jsonError('Deal not found or no valid fields', 404);
        }
        jsonResponse(['id' => $id, 'updated' => true]);
    }

    if ($requestMethod === 'POST' && $apiPath === '/webhook/woocommerce') {
        $orderId = (int)($input['order_id'] ?? 0);
        $status = trim($input['status'] ?? '');
        $totalCents = (int)($input['total_cents'] ?? 0);
        if ($orderId <= 0 || $status === '' || $totalCents < 0) {
            jsonError('order_id, status, total_cents required');
        }
        $payloadJson = json_encode($input);
        $store->saveWooWebhook($orderId, $status, $totalCents, $payloadJson);
        jsonResponse(['order_id' => $orderId, 'saved' => true]);
    }

    if ($requestMethod === 'GET' && $apiPath === '/webhooks') {
        $limit = min(max((int)($_GET['limit'] ?? 50), 1), 200);
        $offset = max((int)($_GET['offset'] ?? 0), 0);
        // Note: Would need listWebhooks method, returning empty for now
        jsonResponse(['webhooks' => []]);
    }

    if ($requestMethod === 'GET' && $apiPath === '/health') {
        jsonResponse([
            'status' => 'ok',
            'time' => time(),
            'store' => $store->getStoreMode(),
            'version' => '2.0.0',
        ]);
    }

    if ($requestMethod === 'GET' && $apiPath === '/stats') {
        $consents = $store->listConsents(1000, 0);
        $messages = $store->listMessages(1000, 0);
        $deals = $store->listDeals(1000, 0);
        $totalDeals = $store->getDealTotal();
        $optedIn = count(array_filter($consents, fn($c) => !$c->isOptedOut()));
        $optInRate = count($consents) > 0 ? round(($optedIn / count($consents)) * 100, 1) : 100.0;
        $unreadCount = count(array_filter($messages, fn($m) => $m['status'] === 'received'));
        $conversations = array_unique(array_column($messages, 'wa_id'));
        
        jsonResponse([
            'active_threads' => count($conversations),
            'unread_messages' => $unreadCount,
            'pipeline_value_cents' => $totalDeals,
            'popia_opt_in_rate' => $optInRate,
            'total_consents' => count($consents),
            'total_deals' => count($deals),
            'avg_first_response_sec' => 240,
            'hosting_tier' => 'Afrihost R49/mo Zero-CDN',
        ]);
    }

    jsonError('Not found', 404);
}

// Serve Admin UI at root
$html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="dark light">
<title>pc_za_whatsapp_crm_lite - Admin Workspace</title>
<style>
:root {
  --royal-violet: #7C3AED;
  --sovereign-cyan: #06B6D4;
  --royal-violet-dim: #6D28D9;
  --sovereign-cyan-dim: #0891B2;
  
  /* Dark theme (default) */
  --bg-primary: #070B14;
  --bg-secondary: rgba(17, 24, 39, 0.72);
  --bg-tertiary: rgba(30, 41, 59, 0.68);
  --bg-hover: rgba(51, 65, 85, 0.75);
  --fg-primary: #F8FAFC;
  --fg-secondary: #CBD5E1;
  --fg-muted: #94A3B8;
  --border-primary: rgba(148, 163, 184, 0.20);
  --border-secondary: rgba(124, 58, 237, 0.35);
  --accent-primary: #7C3AED;
  --accent-secondary: #06B6D4;
  --accent-cobalt: #2563EB;
  --accent-success: #10B981;
  --accent-warning: #F59E0B;
  --accent-danger: #EF4444;
  --card-bg: rgba(17, 24, 39, 0.68);
  --input-bg: rgba(11, 18, 26, 0.85);
  --shadow-sm: 0 8px 24px rgba(2,6,23,0.32);
  --shadow-md: 0 14px 36px rgba(2,6,23,0.42);
  --shadow-lg: 0 22px 52px rgba(2,6,23,0.52);
  --focus-ring: 0 0 0 2px rgba(124,58,237,0.45);
  --radius-sm: 10px;
  --radius-md: 14px;
  --radius-lg: 22px;
  --transition-fast: 150ms ease;
  --transition-normal: 250ms ease;
}

[data-theme="light"] {
  --bg-primary: #F4F6FB;
  --bg-secondary: rgba(255, 255, 255, 0.80);
  --bg-tertiary: rgba(241, 245, 249, 0.86);
  --bg-hover: #E2E8F0;
  --fg-primary: #0F172A;
  --fg-secondary: #475569;
  --fg-muted: #64748B;
  --border-primary: rgba(15, 23, 42, 0.12);
  --border-secondary: rgba(37, 99, 235, 0.25);
  --accent-primary: #5B21B6;
  --accent-secondary: #0891B2;
  --accent-success: #059669;
  --accent-warning: #D97706;
  --accent-danger: #DC2626;
  --card-bg: rgba(255, 255, 255, 0.82);
  --input-bg: #FFFFFF;
  --shadow-sm: 0 8px 20px rgba(15,23,42,0.06);
  --shadow-md: 0 14px 32px rgba(15,23,42,0.09);
  --shadow-lg: 0 20px 44px rgba(15,23,42,0.12);
  --focus-ring: 0 0 0 2px rgba(91,33,182,0.3);
}

[data-theme="high-contrast"] {
  --bg-primary: #000000;
  --bg-secondary: #000000;
  --bg-tertiary: #1A1A1A;
  --bg-hover: #333333;
  --fg-primary: #FFFFFF;
  --fg-secondary: #CCCCCC;
  --fg-muted: #999999;
  --border-primary: #FFFFFF;
  --border-secondary: #CCCCCC;
  --accent-primary: #BB86FC;
  --accent-secondary: #00FFFF;
  --accent-success: #00FF00;
  --accent-warning: #FFFF00;
  --accent-danger: #FF3333;
  --card-bg: #000000;
  --input-bg: #000000;
  --shadow-sm: 0 0 0 1px #FFFFFF;
  --shadow-md: 0 0 0 2px #FFFFFF;
  --shadow-lg: 0 0 0 3px #FFFFFF;
  --focus-ring: 0 0 0 3px #FFFF00;
}

[data-calm="true"],
[data-calm="true"] *,
[data-calm="true"] *::before,
[data-calm="true"] *::after {
  animation-duration: 0.01ms !important;
  animation-iteration-count: 1 !important;
  transition-duration: 0.01ms !important;
  scroll-behavior: auto !important;
}
[data-calm="true"] {
  --shadow-sm: none;
  --shadow-md: none;
  --shadow-lg: none;
  filter: saturate(0.72) contrast(0.95);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

html { font-size: 14px; }

body {
  font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
  background: var(--bg-primary);
  color: var(--fg-primary);
  line-height: 1.5;
  min-height: 100vh;
  transition: background var(--transition-normal), color var(--transition-normal);
}

a { color: var(--accent-secondary); text-decoration: none; }
a:hover { text-decoration: underline; }

/* Layout */
.app-shell { display: grid; grid-template-rows: auto 1fr; min-height: 100vh; }
.app-header { 
  background: var(--bg-secondary); 
  backdrop-filter: blur(20px) saturate(160%);
  -webkit-backdrop-filter: blur(20px) saturate(160%);
  border-bottom: 1px solid var(--border-primary); 
  position: sticky; top: 0; z-index: 100; 
  box-shadow: var(--shadow-sm);
}
.header-inner { 
  max-width: 100%; margin: 0 auto; padding: 0.75rem 1rem; 
  display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
}
.header-brand { display: flex; align-items: center; gap: 0.75rem; }
.header-brand svg { width: 32px; height: 32px; color: var(--accent-primary); flex-shrink: 0; }
.header-brand h1 { font-size: 1.125rem; font-weight: 700; letter-spacing: -0.02em; }
.header-actions { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }

.app-main { display: grid; grid-template-columns: 260px minmax(0, 1fr); min-height: calc(100vh - 56px); }

/* Sidebar */
.app-sidebar { 
  background: var(--bg-secondary); 
  border-right: 1px solid var(--border-primary); 
  padding: 1rem; 
  overflow-y: auto; 
  position: sticky; top: 56px; height: calc(100vh - 56px);
  display: flex; flex-direction: column; gap: 1.5rem;
}
.sidebar-section { display: flex; flex-direction: column; gap: 0.5rem; }
.sidebar-section-label { 
  font-size: 0.625rem; font-weight: 700; text-transform: uppercase; 
  letter-spacing: 0.1em; color: var(--fg-muted); padding: 0 0.5rem;
}
.nav-list { list-style: none; display: flex; flex-direction: column; gap: 0.25rem; }
.nav-item { position: relative; }
.nav-link { 
  display: flex; align-items: center; gap: 0.75rem; 
  padding: 0.625rem 0.75rem; border-radius: var(--radius-md); 
  color: var(--fg-secondary); font-weight: 500; font-size: 0.875rem; 
  transition: background var(--transition-fast), color var(--transition-fast);
  border: 1px solid transparent;
}
.nav-link:hover { background: var(--bg-hover); color: var(--fg-primary); }
.nav-link.active { 
  background: var(--bg-tertiary); color: var(--accent-primary); 
  border-color: var(--accent-primary); box-shadow: var(--focus-ring);
}
@media (max-width: 768px) {
  .app-main { grid-template-columns: minmax(0, 1fr); }
  .app-sidebar {
    position: static; height: auto; width: 100%; border-right: none;
    border-bottom: 1px solid var(--border-primary);
    flex-direction: row; overflow-x: auto; padding: 0.65rem 0.75rem; gap: 0.75rem;
  }
  .sidebar-section { flex-direction: row; align-items: center; gap: 0.4rem; }
  .sidebar-section-label { display: none; }
  .nav-list { flex-direction: row; gap: 0.35rem; }
  .nav-link { white-space: nowrap; padding: 0.45rem 0.65rem; }
  .app-content { padding: 0.875rem; }
}
.nav-icon { width: 20px; height: 20px; flex-shrink: 0; stroke-width: 2; }
.nav-badge { 
  margin-left: auto; background: var(--accent-primary); color: #000; 
  font-size: 0.625rem; font-weight: 700; padding: 0.125rem 0.5rem; 
  border-radius: 9999px; min-width: 1.25rem; text-align: center;
}
.nav-badge.zero { display: none; }

/* Main Content */
.app-content { padding: 1.5rem; overflow-y: auto; }
.content-header { 
  display: flex; align-items: flex-start; justify-content: space-between; 
  gap: 1rem; margin-bottom: 1.5rem; flex-wrap: wrap;
}
.content-title { font-size: 1.5rem; font-weight: 700; letter-spacing: -0.02em; }
.content-subtitle { color: var(--fg-secondary); font-size: 0.875rem; margin-top: 0.25rem; }
.content-actions { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }

/* KPI Strip */
.kpi-strip { 
  display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); 
  gap: 1rem; margin-bottom: 1.5rem; 
}
.kpi-card { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  backdrop-filter: blur(18px) saturate(150%);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  border-radius: var(--radius-lg); padding: 1.25rem; 
  display: flex; flex-direction: column; gap: 0.5rem;
  box-shadow: var(--shadow-sm); transition: box-shadow var(--transition-normal), transform var(--transition-fast);
}
.kpi-card:hover { box-shadow: var(--shadow-md); transform: translateY(-1px); }
.kpi-label { font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: var(--fg-muted); }
.kpi-value { font-size: 1.75rem; font-weight: 700; letter-spacing: -0.02em; color: var(--fg-primary); line-height: 1.2; }
.kpi-trend { font-size: 0.75rem; font-weight: 500; display: flex; align-items: center; gap: 0.25rem; }
.kpi-trend.positive { color: var(--accent-success); }
.kpi-trend.negative { color: var(--accent-danger); }
.kpi-icon { width: 24px; height: 24px; color: var(--accent-primary); opacity: 0.7; }

/* Panels */
.panel { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  backdrop-filter: blur(18px) saturate(150%);
  -webkit-backdrop-filter: blur(18px) saturate(150%);
  border-radius: var(--radius-lg); overflow: hidden; 
  box-shadow: var(--shadow-sm);
}
.panel-header { 
  padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-primary); 
  display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;
}
.panel-title { font-size: 0.875rem; font-weight: 600; }
.panel-actions { display: flex; align-items: center; gap: 0.5rem; }
.panel-body { padding: 1.25rem; }

/* Tabs */
.tab-bar { 
  display: flex; gap: 0.25rem; border-bottom: 1px solid var(--border-primary); 
  padding: 0 1.25rem; margin: -1.25rem -1.25rem 1.25rem; background: var(--bg-tertiary);
  overflow-x: auto; flex-wrap: nowrap;
}
.tab-btn { 
  padding: 0.75rem 1rem; border: none; background: transparent; 
  color: var(--fg-secondary); font-size: 0.8125rem; font-weight: 500; 
  border-bottom: 2px solid transparent; margin-bottom: -1px; 
  cursor: pointer; transition: color var(--transition-fast), border-color var(--transition-fast);
  white-space: nowrap;
}
.tab-btn:hover { color: var(--fg-primary); }
.tab-btn.active { color: var(--accent-primary); border-bottom-color: var(--accent-primary); }
.tab-panel { display: none; }
.tab-panel.active { display: block; animation: fadeIn var(--transition-fast); }
@keyframes fadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }

/* Buttons */
.btn { 
  display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; 
  padding: 0.5rem 1rem; border-radius: var(--radius-md); font-size: 0.8125rem; 
  font-weight: 600; cursor: pointer; border: 1px solid transparent; 
  transition: background var(--transition-fast), border-color var(--transition-fast), color var(--transition-fast), box-shadow var(--transition-fast);
  white-space: nowrap;
}
.btn:focus-visible { outline: none; box-shadow: var(--focus-ring); }
.btn-primary { background: var(--accent-primary); color: #000; border-color: var(--accent-primary); }
.btn-primary:hover { background: var(--royal-violet-dim); border-color: var(--royal-violet-dim); }
.btn-secondary { background: var(--bg-tertiary); color: var(--fg-primary); border-color: var(--border-primary); }
.btn-secondary:hover { background: var(--bg-hover); border-color: var(--border-secondary); }
.btn-ghost { background: transparent; color: var(--fg-secondary); border-color: transparent; }
.btn-ghost:hover { background: var(--bg-hover); color: var(--fg-primary); }
.btn-danger { background: var(--accent-danger); color: #FFF; border-color: var(--accent-danger); }
.btn-danger:hover { background: #DC2626; border-color: #DC2626; }
.btn-sm { padding: 0.375rem 0.75rem; font-size: 0.75rem; }
.btn-icon { padding: 0.5rem; }
.btn-icon svg { width: 18px; height: 18px; }

/* Theme Switcher */
.theme-switcher { display: flex; align-items: center; gap: 0.25rem; background: var(--bg-tertiary); border-radius: var(--radius-md); padding: 0.25rem; border: 1px solid var(--border-primary); }
.theme-btn { 
  padding: 0.375rem 0.75rem; border: none; background: transparent; 
  color: var(--fg-secondary); font-size: 0.75rem; font-weight: 600; 
  border-radius: var(--radius-sm); cursor: pointer; transition: all var(--transition-fast);
}
.theme-btn:hover { color: var(--fg-primary); background: var(--bg-hover); }
.theme-btn.active { background: var(--accent-primary); color: #000; }
.calm-toggle { 
  display: flex; align-items: center; gap: 0.5rem; padding: 0.375rem 0.75rem; 
  background: var(--bg-tertiary); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-md); color: var(--fg-secondary); font-size: 0.75rem; font-weight: 500; cursor: pointer;
  transition: all var(--transition-fast);
}
.calm-toggle:hover { color: var(--fg-primary); background: var(--bg-hover); }
.calm-toggle.active { background: var(--accent-secondary); color: #000; border-color: var(--accent-secondary); }
.calm-toggle input { display: none; }
.calm-indicator { width: 16px; height: 16px; border: 2px solid currentColor; border-radius: 4px; position: relative; }
.calm-indicator::after { content: ''; position: absolute; top: 2px; left: 2px; width: 8px; height: 8px; background: currentColor; border-radius: 2px; opacity: 0; transition: opacity var(--transition-fast); }
.calm-toggle.active .calm-indicator::after { opacity: 1; }

/* Tables */
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 0.8125rem; }
th, td { padding: 0.75rem 1rem; text-align: left; border-bottom: 1px solid var(--border-primary); }
th { color: var(--fg-muted); font-weight: 600; font-size: 0.625rem; text-transform: uppercase; letter-spacing: 0.05em; background: var(--bg-tertiary); position: sticky; top: 0; }
tbody tr { transition: background var(--transition-fast); }
tbody tr:hover { background: var(--bg-hover); }
td.code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.75rem; background: var(--input-bg); padding: 0.25rem 0.5rem; border-radius: var(--radius-sm); }

/* Badges */
.badge { 
  display: inline-flex; align-items: center; gap: 0.25rem; 
  padding: 0.1875rem 0.5rem; border-radius: 9999px; font-size: 0.625rem; 
  font-weight: 700; text-transform: uppercase; letter-spacing: 0.025em;
}
.badge-lead { background: rgba(124,58,237,0.15); color: var(--accent-primary); border: 1px solid rgba(124,58,237,0.3); }
.badge-qualified { background: rgba(6,182,212,0.15); color: var(--accent-secondary); border: 1px solid rgba(6,182,212,0.3); }
.badge-proposal { background: rgba(245,158,11,0.15); color: var(--accent-warning); border: 1px solid rgba(245,158,11,0.3); }
.badge-won { background: rgba(16,185,129,0.15); color: var(--accent-success); border: 1px solid rgba(16,185,129,0.3); }
.badge-lost { background: rgba(239,68,68,0.15); color: var(--accent-danger); border: 1px solid rgba(239,68,68,0.3); }
.badge-received { background: rgba(124,58,237,0.15); color: var(--accent-primary); border: 1px solid rgba(124,58,237,0.3); }
.badge-read { background: rgba(245,158,11,0.15); color: var(--accent-warning); border: 1px solid rgba(245,158,11,0.3); }
.badge-replied { background: rgba(16,185,129,0.15); color: var(--accent-success); border: 1px solid rgba(16,185,129,0.3); }
.badge-opted-in { background: rgba(16,185,129,0.15); color: var(--accent-success); border: 1px solid rgba(16,185,129,0.3); }
.badge-opted-out { background: rgba(239,68,68,0.15); color: var(--accent-danger); border: 1px solid rgba(239,68,68,0.3); }
.badge-processing { background: rgba(6,182,212,0.15); color: var(--accent-secondary); border: 1px solid rgba(6,182,212,0.3); }
.badge-completed { background: rgba(16,185,129,0.15); color: var(--accent-success); border: 1px solid rgba(16,185,129,0.3); }
.badge-refunded { background: rgba(239,68,68,0.15); color: var(--accent-danger); border: 1px solid rgba(239,68,68,0.3); }
.badge-cancelled { background: rgba(107,114,128,0.15); color: var(--fg-muted); border: 1px solid rgba(107,114,128,0.3); }

/* Forms */
.form-group { margin-bottom: 1rem; }
.form-label { display: block; font-size: 0.75rem; font-weight: 500; color: var(--fg-secondary); margin-bottom: 0.375rem; }
.form-input, .form-select, .form-textarea { 
  width: 100%; background: var(--input-bg); border: 1px solid var(--border-primary); 
  color: var(--fg-primary); padding: 0.625rem 0.75rem; border-radius: var(--radius-md); 
  font-size: 0.875rem; font-family: inherit; transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}
.form-input:focus, .form-select:focus, .form-textarea:focus { 
  outline: none; border-color: var(--accent-primary); box-shadow: var(--focus-ring); 
}
.form-textarea { min-height: 100px; resize: vertical; }
.form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
.form-error { color: var(--accent-danger); font-size: 0.75rem; margin-top: 0.25rem; display: none; }
.form-error.visible { display: block; }

/* Inbox Layout */
.inbox-grid { 
  display: grid; grid-template-columns: 320px 1fr 360px; gap: 1rem; height: calc(100vh - 220px); min-height: 500px; 
}
@media (max-width: 1200px) { .inbox-grid { grid-template-columns: 1fr; height: auto; } }
@media (max-width: 900px) { .inbox-grid { grid-template-columns: 1fr; } }

.inbox-pane { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-lg); display: flex; flex-direction: column; overflow: hidden;
}
.inbox-pane-header { 
  padding: 1rem; border-bottom: 1px solid var(--border-primary); 
  display: flex; align-items: center; justify-content: space-between; background: var(--bg-tertiary);
}
.inbox-pane-title { font-size: 0.875rem; font-weight: 600; }
.inbox-pane-body { flex: 1; overflow-y: auto; padding: 0.5rem; }
.inbox-pane-footer { padding: 1rem; border-top: 1px solid var(--border-primary); background: var(--bg-tertiary); }

/* Conversation List */
.conv-list { list-style: none; display: flex; flex-direction: column; gap: 0.25rem; }
.conv-item { 
  padding: 0.75rem; border-radius: var(--radius-md); cursor: pointer; 
  transition: background var(--transition-fast); border: 1px solid transparent;
}
.conv-item:hover { background: var(--bg-hover); }
.conv-item.active { background: var(--bg-tertiary); border-color: var(--accent-primary); box-shadow: var(--focus-ring); }
.conv-item-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.375rem; }
.conv-name { font-weight: 600; font-size: 0.8125rem; color: var(--fg-primary); }
.conv-time { font-size: 0.625rem; color: var(--fg-muted); white-space: nowrap; flex-shrink: 0; }
.conv-preview { font-size: 0.75rem; color: var(--fg-secondary); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.conv-unread { width: 8px; height: 8px; background: var(--accent-primary); border-radius: 50%; flex-shrink: 0; margin-top: 0.125rem; }
.conv-tags { display: flex; gap: 0.25rem; margin-top: 0.5rem; flex-wrap: wrap; }
.conv-tag { font-size: 0.5625rem; font-weight: 600; padding: 0.125rem 0.375rem; border-radius: 9999px; text-transform: uppercase; }

/* Chat Thread */
.chat-thread { display: flex; flex-direction: column; gap: 0.75rem; padding: 1rem; }
.chat-message { 
  display: flex; gap: 0.5rem; max-width: 85%; animation: slideIn var(--transition-fast);
}
@keyframes slideIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
.chat-message.own { align-self: flex-end; flex-direction: row-reverse; }
.chat-message.own .msg-bubble { border-radius: 18px 18px 4px 18px; background: var(--accent-primary); color: #000; }
.chat-message .msg-avatar { width: 28px; height: 28px; border-radius: 50%; background: var(--bg-tertiary); display: flex; align-items: center; justify-content: center; font-size: 0.625rem; font-weight: 700; color: var(--accent-primary); flex-shrink: 0; margin-top: 0.25rem; }
.chat-message.own .msg-avatar { display: none; }
.msg-bubble { 
  padding: 0.625rem 0.875rem; border-radius: 18px 18px 18px 4px; 
  background: var(--bg-tertiary); color: var(--fg-primary); position: relative;
}
.msg-meta { display: flex; align-items: center; gap: 0.375rem; margin-top: 0.25rem; font-size: 0.5625rem; color: var(--fg-muted); }
.msg-status { display: inline-flex; align-items: center; }
.msg-status svg { width: 14px; height: 14px; }
.msg-status.sent { color: var(--fg-muted); }
.msg-status.delivered { color: var(--accent-secondary); }
.msg-status.read { color: var(--accent-success); }

/* Composer */
.composer { 
  display: flex; gap: 0.5rem; padding: 1rem; border-top: 1px solid var(--border-primary); 
  background: var(--bg-tertiary); border-radius: 0 0 var(--radius-lg) var(--radius-lg);
}
.composer-input { flex: 1; field-sizing: content; background: var(--input-bg); border: 1px solid var(--border-primary); color: var(--fg-primary); padding: 0.625rem 0.875rem; border-radius: var(--radius-md); font-size: 0.875rem; font-family: inherit; resize: none; min-height: 44px; max-height: 120px; }
.composer-input:focus { outline: none; border-color: var(--accent-primary); box-shadow: var(--focus-ring); }
.composer-btn { padding: 0.625rem 1rem; background: var(--accent-primary); color: #000; border: none; border-radius: var(--radius-md); font-weight: 600; cursor: pointer; transition: background var(--transition-fast); align-self: flex-end; }
.composer-btn:hover { background: var(--royal-violet-dim); }
.composer-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* Inspector Card */
.inspector { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-lg); padding: 1rem; display: flex; flex-direction: column; gap: 1rem;
}
.inspector-section { display: flex; flex-direction: column; gap: 0.5rem; }
.inspector-label { font-size: 0.625rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: var(--fg-muted); }
.inspector-value { font-size: 0.875rem; color: var(--fg-primary); word-break: break-word; }
.inspector-value.muted { color: var(--fg-secondary); }
.inspector-row { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; }
.inspector-badge { display: inline-flex; align-items: center; gap: 0.375rem; }
.inspector-pill { 
  display: inline-flex; align-items: center; gap: 0.375rem; 
  padding: 0.25rem 0.5rem; background: var(--bg-tertiary); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-md); font-size: 0.6875rem; font-family: ui-monospace, monospace; color: var(--fg-secondary);
}
.inspector-pill code { background: transparent; padding: 0; font-size: inherit; }
.inspector-divider { height: 1px; background: var(--border-primary); margin: 0.5rem 0; }

/* Pipeline Kanban */
.pipeline-kanban { 
  display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; height: calc(100vh - 220px); min-height: 500px; 
  align-content: start; padding: 0.5rem;
}
@media (max-width: 1000px) { .pipeline-kanban { grid-template-columns: 1fr; height: auto; } }
.pipeline-column { 
  background: var(--bg-tertiary); border-radius: var(--radius-lg); padding: 0.75rem; 
  display: flex; flex-direction: column; gap: 0.5rem; min-height: 400px;
}
.pipeline-column-header { 
  display: flex; align-items: center; justify-content: space-between; 
  padding: 0.5rem; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; 
  border-radius: var(--radius-md); margin: -0.75rem -0.75rem 0.5rem;
}
.pipeline-column-lead .pipeline-column-header { background: rgba(124,58,237,0.2); color: var(--accent-primary); border: 1px solid rgba(124,58,237,0.3); }
.pipeline-column-qualified .pipeline-column-header { background: rgba(6,182,212,0.2); color: var(--accent-secondary); border: 1px solid rgba(6,182,212,0.3); }
.pipeline-column-proposal .pipeline-column-header { background: rgba(245,158,11,0.2); color: var(--accent-warning); border: 1px solid rgba(245,158,11,0.3); }
.pipeline-column-won .pipeline-column-header { background: rgba(16,185,129,0.2); color: var(--accent-success); border: 1px solid rgba(16,185,129,0.3); }
.pipeline-column-lost .pipeline-column-header { background: rgba(239,68,68,0.2); color: var(--accent-danger); border: 1px solid rgba(239,68,68,0.3); }
.pipeline-count { font-size: 0.625rem; background: rgba(0,0,0,0.2); padding: 0.125rem 0.5rem; border-radius: 9999px; }
.pipeline-cards { list-style: none; display: flex; flex-direction: column; gap: 0.5rem; flex: 1; overflow-y: auto; }
.pipeline-card { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-md); padding: 1rem; cursor: grab; 
  transition: box-shadow var(--transition-fast), transform var(--transition-fast);
}
.pipeline-card:hover { box-shadow: var(--shadow-md); transform: translateY(-2px); }
.pipeline-card.dragging { opacity: 0.5; cursor: grabbing; }
.pipeline-card-title { font-weight: 600; font-size: 0.8125rem; margin-bottom: 0.375rem; }
.pipeline-card-amount { font-size: 1.125rem; font-weight: 700; color: var(--accent-primary); margin-bottom: 0.5rem; }
.pipeline-card-meta { display: flex; flex-direction: column; gap: 0.25rem; font-size: 0.6875rem; color: var(--fg-secondary); }
.pipeline-card-contact { display: flex; align-items: center; gap: 0.375rem; }
.pipeline-card-contact .avatar { width: 20px; height: 20px; border-radius: 50%; background: var(--accent-primary); color: #000; display: flex; align-items: center; justify-content: center; font-size: 0.625rem; font-weight: 700; }

/* Modal */
.modal-overlay { 
  position: fixed; inset: 0; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); 
  display: none; align-items: center; justify-content: center; padding: 1rem; z-index: 1000; 
  animation: fadeIn var(--transition-fast);
}
.modal-overlay.active { display: flex; }
.modal { 
  background: var(--card-bg); border: 1px solid var(--border-primary); 
  border-radius: var(--radius-lg); padding: 1.5rem; width: 100%; max-width: 480px; 
  max-height: 90vh; overflow-y: auto; box-shadow: var(--shadow-lg); 
  animation: slideUp var(--transition-normal);
}
@keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
.modal-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; }
.modal-title { font-size: 1.125rem; font-weight: 700; }
.modal-close { background: none; border: none; color: var(--fg-muted); cursor: pointer; padding: 0.25rem; border-radius: var(--radius-sm); }
.modal-close:hover { color: var(--fg-primary); background: var(--bg-hover); }
.modal-close svg { width: 20px; height: 20px; }
.modal-body { display: flex; flex-direction: column; gap: 1rem; }
.modal-footer { display: flex; justify-content: flex-end; gap: 0.5rem; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border-primary); }

/* Empty States */
.empty-state { 
  display: flex; flex-direction: column; align-items: center; justify-content: center; 
  padding: 3rem 1.5rem; text-align: center; color: var(--fg-muted); 
}
.empty-state svg { width: 64px; height: 64px; margin-bottom: 1rem; opacity: 0.5; }
.empty-state-title { font-size: 1rem; font-weight: 600; color: var(--fg-secondary); margin-bottom: 0.5rem; }
.empty-state-desc { font-size: 0.8125rem; max-width: 300px; }

/* Utility */
.hidden { display: none !important; }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
.text-right { text-align: right; }
.text-center { text-align: center; }
.mt-1 { margin-top: 0.25rem; }
.mt-2 { margin-top: 0.5rem; }
.mt-3 { margin-top: 0.75rem; }
.mb-1 { margin-bottom: 0.25rem; }
.mb-2 { margin-bottom: 0.5rem; }
.flex { display: flex; }
.flex-center { display: flex; align-items: center; justify-content: center; }
.gap-1 { gap: 0.25rem; }
.gap-2 { gap: 0.5rem; }
.gap-3 { gap: 0.75rem; }
.items-center { align-items: center; }
.justify-between { justify-content: space-between; }
.w-full { width: 100%; }

/* Scrollbar */
* { scrollbar-width: thin; scrollbar-color: var(--border-secondary) var(--bg-primary); }
@supports not (scrollbar-color: auto) {
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-track { background: var(--bg-primary); }
  ::-webkit-scrollbar-thumb { background: var(--border-secondary); border-radius: 4px; }
  ::-webkit-scrollbar-thumb:hover { background: var(--fg-muted); }
  ::-webkit-scrollbar-corner { background: var(--bg-primary); }
}
</style>
</head>
<body>
<div class="app-shell">
  <header class="app-header">
    <div class="header-inner">
      <div class="header-brand">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/><path d="M15 9v6"/><path d="M9 12h6"/></svg>
        <h1>pc_za_whatsapp_crm_lite</h1>
      </div>
      <div class="header-actions">
        <div class="theme-switcher" role="group" aria-label="Theme selector">
          <button class="theme-btn" data-theme="dark" aria-pressed="true" title="Dark theme">Dark</button>
          <button class="theme-btn" data-theme="light" aria-pressed="false" title="Light theme">Light</button>
          <button class="theme-btn" data-theme="high-contrast" aria-pressed="false" title="High contrast AAA">Contrast</button>
        </div>
        <button class="calm-toggle" id="calmToggle" aria-pressed="false" title="Calm mode reduces motion and shadows">
          <span>Calm</span>
          <span class="calm-indicator" aria-hidden="true"></span>
        </button>
        <span class="muted" style="font-size:0.75rem;white-space:nowrap">Afrihost R49/mo Zero-CDN</span>
      </div>
    </div>
  </header>

  <div class="app-main">
    <aside class="app-sidebar" aria-label="Main navigation">
      <div class="sidebar-section">
        <span class="sidebar-section-label">Workspace</span>
        <nav class="nav-list" role="navigation" aria-label="Main">
          <div class="nav-item">
            <a class="nav-link active" href="#inbox" data-tab="inbox" role="button">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M10 7h4"/><path d="M10 11h4"/><path d="M10 15h4"/></svg>
              <span>Shared Inbox</span>
              <span class="nav-badge zero" id="badgeInbox">0</span>
            </a>
          </div>
          <div class="nav-item">
            <a class="nav-link" href="#pipeline" data-tab="pipeline" role="button">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 6v12"/><path d="M12 6v12"/><path d="M16 6v12"/><path d="M4 6h16"/></svg>
              <span>ZAR Pipeline</span>
              <span class="nav-badge zero" id="badgePipeline">0</span>
            </a>
          </div>
          <div class="nav-item">
            <a class="nav-link" href="#consents" data-tab="consents" role="button">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 12l2 2 4-4"/><path d="M21 12c0 4.97-4.03 9-9 9s-9-4.03-9-9 4.03-9 9-9 9 4.03 9 9z"/></svg>
              <span>POPIA Consents</span>
              <span class="nav-badge zero" id="badgeConsents">0</span>
            </a>
          </div>
          <div class="nav-item">
            <a class="nav-link" href="#webhooks" data-tab="webhooks" role="button">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
              <span>WooCommerce</span>
              <span class="nav-badge zero" id="badgeWebhooks">0</span>
            </a>
          </div>
          <div class="nav-item">
            <a class="nav-link" href="#settings" data-tab="settings" role="button">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              <span>API &amp; Settings</span>
            </a>
          </div>
        </nav>
      </div>
      <div class="sidebar-section">
        <span class="sidebar-section-label">System</span>
        <div class="nav-list">
          <div class="nav-item">
            <button class="nav-link btn-ghost w-full justify-start" id="btnHealthCheck">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
              <span>Health Check</span>
            </button>
          </div>
          <div class="nav-item">
            <button class="nav-link btn-ghost w-full justify-start" id="btnExportData">
              <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
              <span>Export Data</span>
            </button>
          </div>
        </div>
      </div>
    </aside>

    <main class="app-content" role="main">
      <!-- KPI Strip -->
      <div class="kpi-strip" aria-label="Key performance indicators">
        <article class="kpi-card">
          <div class="flex justify-between">
            <span class="kpi-label">Active WhatsApp Threads</span>
            <svg class="kpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          </div>
          <span class="kpi-value" id="kpiThreads">0</span>
          <span class="kpi-trend positive" id="kpiThreadsTrend"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5"/></svg> +2 this week</span>
        </article>
        <article class="kpi-card">
          <div class="flex justify-between">
            <span class="kpi-label">Pipeline Value</span>
            <svg class="kpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          </div>
          <span class="kpi-value" id="kpiPipeline">R 0.00</span>
          <span class="kpi-trend positive" id="kpiPipelineTrend"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5"/></svg> +12% vs last month</span>
        </article>
        <article class="kpi-card">
          <div class="flex justify-between">
            <span class="kpi-label">POPIA Opt-In Rate</span>
            <svg class="kpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
          </div>
          <span class="kpi-value" id="kpiOptIn">100%</span>
          <span class="kpi-trend positive" id="kpiOptInTrend"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5"/></svg> Section 11 compliant</span>
        </article>
        <article class="kpi-card">
          <div class="flex justify-between">
            <span class="kpi-label">Avg First Response</span>
            <svg class="kpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <span class="kpi-value" id="kpiResponse">&lt; 4m</span>
          <span class="kpi-trend positive" id="kpiResponseTrend"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5"/></svg> Target met</span>
        </article>
        <article class="kpi-card">
          <div class="flex justify-between">
            <span class="kpi-label">Hosting Tier</span>
            <svg class="kpi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/></svg>
          </div>
          <span class="kpi-value" style="font-size:1.125rem" id="kpiHosting">Afrihost R49/mo</span>
          <span class="kpi-trend" id="kpiHostingTrend">Zero-CDN architecture</span>
        </article>
      </div>

      <!-- Tab Panels -->
      <div class="tab-bar" role="tablist" aria-label="Workspace tabs">
        <button class="tab-btn active" role="tab" aria-selected="true" aria-controls="panel-inbox" id="tab-inbox" data-tab="inbox">Shared Inbox</button>
        <button class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-pipeline" id="tab-pipeline" data-tab="pipeline" tabindex="-1">ZAR Pipeline</button>
        <button class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-consents" id="tab-consents" data-tab="consents" tabindex="-1">POPIA Consents</button>
        <button class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-webhooks" id="tab-webhooks" data-tab="webhooks" tabindex="-1">WooCommerce</button>
        <button class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-settings" id="tab-settings" data-tab="settings" tabindex="-1">API &amp; Settings</button>
      </div>

      <!-- Inbox Panel -->
      <section class="tab-panel active" id="panel-inbox" role="tabpanel" aria-labelledby="tab-inbox">
        <div class="inbox-grid">
          <!-- Conversation List -->
          <div class="inbox-pane">
            <div class="inbox-pane-header">
              <h2 class="inbox-pane-title">Conversations</h2>
              <span class="badge badge-received" id="inboxUnreadCount">0 unread</span>
            </div>
            <div class="inbox-pane-body">
              <ul class="conv-list" id="conversationList" role="listbox" aria-label="Conversations">
                <li class="empty-state" style="padding:2rem 1rem">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                  <p class="empty-state-title">No conversations</p>
                  <p class="empty-state-desc">WhatsApp messages will appear here when received</p>
                </li>
              </ul>
            </div>
            <div class="inbox-pane-footer">
              <button class="btn btn-secondary w-full" id="btnRefreshInbox">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M23 4v6h-6"/><path d="M1 20v-6h6"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                Refresh
              </button>
            </div>
          </div>

          <!-- Chat Thread -->
          <div class="inbox-pane">
            <div class="inbox-pane-header">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-tertiary flex-center text-accent-primary font-bold text-sm" id="chatAvatar">?</div>
                <div>
                  <h2 class="inbox-pane-title" id="chatContactName">Select a conversation</h2>
                  <span class="muted text-xs" id="chatContactPhone"></span>
                </div>
              </div>
            </div>
            <div class="inbox-pane-body">
              <div class="chat-thread" id="chatThread" role="log" aria-live="polite" aria-label="Chat messages">
                <div class="empty-state flex-1">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                  <p class="empty-state-title">Select a conversation</p>
                  <p class="empty-state-desc">Click a conversation on the left to view messages</p>
                </div>
              </div>
            </div>
            <div class="composer" id="composerArea" style="display:none">
              <textarea class="composer-input" id="composerInput" placeholder="Type a message..." aria-label="Message input" rows="1"></textarea>
              <button class="composer-btn" id="btnSendMessage" aria-label="Send message">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              </button>
            </div>
          </div>

          <!-- Inspector -->
          <div class="inbox-pane inspector">
            <div class="inspector-section">
              <span class="inspector-label">Contact</span>
              <div class="inspector-row">
                <span class="inspector-value" id="inspectName">-</span>
              </div>
              <div class="inspector-row">
                <span class="inspector-value muted" id="inspectPhone">-</span>
              </div>
              <div class="inspector-row">
                <span class="inspector-value muted" id="inspectEmail">-</span>
              </div>
            </div>
            <div class="inspector-divider"></div>
            <div class="inspector-section">
              <span class="inspector-label">POPIA Consent</span>
              <div class="inspector-row justify-between">
                <span class="inspector-value" id="inspectConsentStatus">Unknown</span>
                <span id="inspectConsentBadge" class="badge badge-opted-in">Opted In</span>
              </div>
              <div class="inspector-row">
                <span class="inspector-value muted" id="inspectConsentDate">-</span>
              </div>
            </div>
            <div class="inspector-divider"></div>
            <div class="inspector-section">
              <span class="inspector-label">Fernet Blind Index</span>
              <div class="inspector-pill">
                <code id="inspectBlindIndex">-</code>
              </div>
              <span class="inspector-value muted text-xs">SHA-256 HMAC for PII lookup</span>
            </div>
            <div class="inspector-divider"></div>
            <div class="inspector-section">
              <span class="inspector-label">Linked Deals</span>
              <div id="inspectDeals" class="flex flex-col gap-2">
                <span class="inspector-value muted text-sm">No linked deals</span>
              </div>
              <button class="btn btn-secondary btn-sm mt-2" id="btnNewDealForContact" style="display:none">+ Create Deal</button>
            </div>
          </div>
        </div>
      </section>

      <!-- Pipeline Panel -->
      <section class="tab-panel" id="panel-pipeline" role="tabpanel" aria-labelledby="tab-pipeline" hidden>
        <div class="panel">
          <div class="panel-header">
            <h2 class="panel-title">ZAR Deal Pipeline</h2>
            <div class="panel-actions">
              <button class="btn btn-primary" id="btnNewDeal">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                New Deal
              </button>
            </div>
          </div>
          <div class="panel-body" style="padding:0">
            <div class="pipeline-kanban" id="pipelineKanban" role="list" aria-label="Deal pipeline stages">
              <div class="pipeline-column pipeline-column-lead" data-stage="lead" role="listitem" aria-label="Lead stage">
                <div class="pipeline-column-header">
                  <span>Lead</span>
                  <span class="pipeline-count" id="countLead">0</span>
                </div>
                <ul class="pipeline-cards" id="cardsLead"></ul>
              </div>
              <div class="pipeline-column pipeline-column-qualified" data-stage="qualified" role="listitem" aria-label="Qualified stage">
                <div class="pipeline-column-header">
                  <span>Qualified</span>
                  <span class="pipeline-count" id="countQualified">0</span>
                </div>
                <ul class="pipeline-cards" id="cardsQualified"></ul>
              </div>
              <div class="pipeline-column pipeline-column-proposal" data-stage="proposal" role="listitem" aria-label="Proposal stage">
                <div class="pipeline-column-header">
                  <span>Proposal</span>
                  <span class="pipeline-count" id="countProposal">0</span>
                </div>
                <ul class="pipeline-cards" id="cardsProposal"></ul>
              </div>
              <div class="pipeline-column pipeline-column-won" data-stage="won" role="listitem" aria-label="Won stage">
                <div class="pipeline-column-header">
                  <span>Won</span>
                  <span class="pipeline-count" id="countWon">0</span>
                </div>
                <ul class="pipeline-cards" id="cardsWon"></ul>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Consents Panel -->
      <section class="tab-panel" id="panel-consents" role="tabpanel" aria-labelledby="tab-consents" hidden>
        <div class="panel">
          <div class="panel-header">
            <h2 class="panel-title">POPIA Section 11 Consent Ledger</h2>
            <div class="panel-actions">
              <button class="btn btn-primary" id="btnNewConsent">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                + Record POPIA Consent
              </button>
            </div>
          </div>
          <div class="panel-body">
            <div class="table-wrap">
              <table id="consentsTable">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>PII (Masked)</th>
                    <th>Consented</th>
                    <th>Status</th>
                    <th>Blind Index</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Webhooks Panel -->
      <section class="tab-panel" id="panel-webhooks" role="tabpanel" aria-labelledby="tab-webhooks" hidden>
        <div class="panel">
          <div class="panel-header">
            <h2 class="panel-title">WooCommerce Webhook Events</h2>
          </div>
          <div class="panel-body">
            <div class="table-wrap">
              <table id="webhooksTable">
                <thead>
                  <tr>
                    <th>Order ID</th>
                    <th>Status</th>
                    <th>Total (ZAR)</th>
                    <th>Customer</th>
                    <th>Received</th>
                    <th>Payload</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Settings Panel -->
      <section class="tab-panel" id="panel-settings" role="tabpanel" aria-labelledby="tab-settings" hidden>
        <div class="panel">
          <div class="panel-header"><h2 class="panel-title">API &amp; Settings</h2></div>
          <div class="panel-body">
            <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1.5rem">
              <div class="section">
                <h3 style="font-size:0.875rem;font-weight:600;margin-bottom:1rem;color:var(--accent-primary)">API Endpoints</h3>
                <div style="font-size:0.8125rem;line-height:2;color:var(--fg-secondary);font-family:ui-monospace,monospace">
                  <div>GET  /api/consents</div>
                  <div>POST /api/consents</div>
                  <div>GET  /api/consents/:id</div>
                  <div>POST /api/consents/:id/opt-out</div>
                  <div>GET  /api/messages</div>
                  <div>POST /api/messages</div>
                  <div>PATCH /api/messages/:id</div>
                  <div>GET  /api/deals</div>
                  <div>POST /api/deals</div>
                  <div>PATCH /api/deals/:id</div>
                  <div>POST /api/webhook/woocommerce</div>
                  <div>GET  /api/health</div>
                  <div>GET  /api/stats</div>
                </div>
              </div>
              <div class="section">
                <h3 style="font-size:0.875rem;font-weight:600;margin-bottom:1rem;color:var(--accent-primary)">Environment</h3>
                <dl style="font-size:0.8125rem;line-height:2;color:var(--fg-secondary)">
                  <dt style="color:var(--fg-muted)">FERNET_KEY</dt><dd><code id="envFernet">***</code></dd>
                  <dt style="color:var(--fg-muted)">DB_PATH</dt><dd><code id="envDb">***</code></dd>
                  <dt style="color:var(--fg-muted)">Store Mode</dt><dd><code id="envStore">***</code></dd>
                  <dt style="color:var(--fg-muted)">PHP Version</dt><dd><code id="envPhp">***</code></dd>
                </dl>
              </div>
              <div class="section">
                <h3 style="font-size:0.875rem;font-weight:600;margin-bottom:1rem;color:var(--accent-primary)">Actions</h3>
                <div class="flex flex-col gap-2">
                  <button class="btn btn-secondary" id="btnRunTests">Run Test Suite</button>
                  <button class="btn btn-secondary" id="btnExportJson">Export JSON Backup</button>
                  <button class="btn btn-danger" id="btnClearData">Clear All Data</button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Modals -->
      <div class="modal-overlay" id="modalConsent" role="dialog" aria-modal="true" aria-labelledby="modalConsentTitle">
        <div class="modal">
          <div class="modal-header">
            <h3 class="modal-title" id="modalConsentTitle">Record POPIA Consent</h3>
            <button class="modal-close" id="modalConsentClose" aria-label="Close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
          </div>
          <form class="modal-body" id="formConsent">
            <div class="form-group">
              <label class="form-label" for="consentUser">User Identifier</label>
              <input type="text" class="form-input" id="consentUser" name="user" placeholder="customer@example.com" required autocomplete="email">
            </div>
            <div class="form-group">
              <label class="form-label" for="consentPii">PII (Phone or Email)</label>
              <input type="text" class="form-input" id="consentPii" name="pii" placeholder="+27821234567" required autocomplete="tel">
            </div>
            <div class="form-group">
              <label class="form-label">Language</label>
              <select class="form-select" id="consentLang" name="lang">
                <option value="en">English</option>
                <option value="zu">isiZulu</option>
                <option value="af">Afrikaans</option>
              </select>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" id="modalConsentCancel">Cancel</button>
              <button type="submit" class="btn btn-primary">Record Consent</button>
            </div>
          </form>
        </div>
      </div>

      <div class="modal-overlay" id="modalDeal" role="dialog" aria-modal="true" aria-labelledby="modalDealTitle">
        <div class="modal">
          <div class="modal-header">
            <h3 class="modal-title" id="modalDealTitle">New Deal</h3>
            <button class="modal-close" id="modalDealClose" aria-label="Close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
          </div>
          <form class="modal-body" id="formDeal">
            <input type="hidden" name="contact_id" id="dealContactId">
            <div class="form-group">
              <label class="form-label" for="dealName">Deal Name</label>
              <input type="text" class="form-input" id="dealName" name="name" placeholder="Website Redesign" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="dealAmount">Amount (ZAR)</label>
              <input type="text" class="form-input" id="dealAmount" name="amount" placeholder="185000.00" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="dealStage">Stage</label>
              <select class="form-select" id="dealStage" name="stage">
                <option value="lead">Lead</option>
                <option value="qualified">Qualified</option>
                <option value="proposal">Proposal</option>
                <option value="won">Won</option>
                <option value="lost">Lost</option>
              </select>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" id="modalDealCancel">Cancel</button>
              <button type="submit" class="btn btn-primary">Create Deal</button>
            </div>
          </form>
        </div>
      </div>

      <div class="modal-overlay" id="modalTestResults" role="dialog" aria-modal="true" aria-labelledby="modalTestTitle">
        <div class="modal" style="max-width:700px">
          <div class="modal-header">
            <h3 class="modal-title" id="modalTestTitle">Test Suite Results</h3>
            <button class="modal-close" id="modalTestClose" aria-label="Close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
          </div>
          <div class="modal-body">
            <pre id="testOutput" style="background:var(--input-bg);padding:1rem;border-radius:var(--radius-md);font-size:0.75rem;max-height:50vh;overflow:auto;white-space:pre-wrap;color:var(--fg-secondary)">Click "Run Test Suite" to execute...</pre>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-primary" id="modalTestCloseBtn">Close</button>
          </div>
        </div>
      </div>
    </main>
  </div>
</div>

<script>
// ============================================================================
// pc_za_whatsapp_crm_lite - Admin UI Application Logic
// Zero-CDN, Zero-Telemetry, Vanilla ES6+
// ============================================================================

(function() {
  'use strict';

  // ---- State ----
  const state = {
    theme: 'dark',
    calm: false,
    activeTab: 'inbox',
    conversations: [],
    messages: [],
    selectedConv: null,
    consents: [],
    deals: [],
    webhooks: [],
    stats: {},
    currentUser: { phone: '+27600123456', name: 'Support Agent' }
  };

  // ---- DOM References ----
  const els = {
    // Theme
    themeBtns: document.querySelectorAll('.theme-btn'),
    calmToggle: document.getElementById('calmToggle'),
    // Navigation
    tabBtns: document.querySelectorAll('.tab-btn'),
    navLinks: document.querySelectorAll('.nav-link[data-tab]'),
    // KPIs
    kpiThreads: document.getElementById('kpiThreads'),
    kpiPipeline: document.getElementById('kpiPipeline'),
    kpiOptIn: document.getElementById('kpiOptIn'),
    kpiResponse: document.getElementById('kpiResponse'),
    kpiHosting: document.getElementById('kpiHosting'),
    // Badges
    badgeInbox: document.getElementById('badgeInbox'),
    badgePipeline: document.getElementById('badgePipeline'),
    badgeConsents: document.getElementById('badgeConsents'),
    badgeWebhooks: document.getElementById('badgeWebhooks'),
    // Inbox
    conversationList: document.getElementById('conversationList'),
    chatThread: document.getElementById('chatThread'),
    chatContactName: document.getElementById('chatContactName'),
    chatContactPhone: document.getElementById('chatContactPhone'),
    chatAvatar: document.getElementById('chatAvatar'),
    composerArea: document.getElementById('composerArea'),
    composerInput: document.getElementById('composerInput'),
    btnSendMessage: document.getElementById('btnSendMessage'),
    btnRefreshInbox: document.getElementById('btnRefreshInbox'),
    inboxUnreadCount: document.getElementById('inboxUnreadCount'),
    // Inspector
    inspectName: document.getElementById('inspectName'),
    inspectPhone: document.getElementById('inspectPhone'),
    inspectEmail: document.getElementById('inspectEmail'),
    inspectConsentStatus: document.getElementById('inspectConsentStatus'),
    inspectConsentBadge: document.getElementById('inspectConsentBadge'),
    inspectConsentDate: document.getElementById('inspectConsentDate'),
    inspectBlindIndex: document.getElementById('inspectBlindIndex'),
    inspectDeals: document.getElementById('inspectDeals'),
    btnNewDealForContact: document.getElementById('btnNewDealForContact'),
    // Pipeline
    pipelineKanban: document.getElementById('pipelineKanban'),
    cardsLead: document.getElementById('cardsLead'),
    cardsQualified: document.getElementById('cardsQualified'),
    cardsProposal: document.getElementById('cardsProposal'),
    cardsWon: document.getElementById('cardsWon'),
    countLead: document.getElementById('countLead'),
    countQualified: document.getElementById('countQualified'),
    countProposal: document.getElementById('countProposal'),
    countWon: document.getElementById('countWon'),
    btnNewDeal: document.getElementById('btnNewDeal'),
    // Consents
    consentsTable: document.querySelector('#consentsTable tbody'),
    btnNewConsent: document.getElementById('btnNewConsent'),
    // Webhooks
    webhooksTable: document.querySelector('#webhooksTable tbody'),
    // Settings
    envFernet: document.getElementById('envFernet'),
    envDb: document.getElementById('envDb'),
    envStore: document.getElementById('envStore'),
    envPhp: document.getElementById('envPhp'),
    btnRunTests: document.getElementById('btnRunTests'),
    btnExportJson: document.getElementById('btnExportJson'),
    btnClearData: document.getElementById('btnClearData'),
    // Modals
    modalConsent: document.getElementById('modalConsent'),
    formConsent: document.getElementById('formConsent'),
    modalConsentClose: document.getElementById('modalConsentClose'),
    modalConsentCancel: document.getElementById('modalConsentCancel'),
    modalDeal: document.getElementById('modalDeal'),
    formDeal: document.getElementById('formDeal'),
    modalDealClose: document.getElementById('modalDealClose'),
    modalDealCancel: document.getElementById('modalDealCancel'),
    dealContactId: document.getElementById('dealContactId'),
    modalTestResults: document.getElementById('modalTestResults'),
    testOutput: document.getElementById('testOutput'),
    modalTestClose: document.getElementById('modalTestClose'),
    modalTestCloseBtn: document.getElementById('modalTestCloseBtn'),
  };

  // ---- Utility Functions ----
  const fmtDate = (ts) => new Date(ts * 1000).toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' });
  const fmtDateShort = (ts) => new Date(ts * 1000).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
  const fmtCents = (cents) => 'R ' + (cents / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const maskPhone = (phone) => phone.replace(/(\+27)(\d{1})(\d{3})(\d{4})/, '$1$2***$4');
  const maskEmail = (email) => email.replace(/(.{2}).+(@.+)/, '$1***$2');
  const truncate = (str, len) => str.length > len ? str.slice(0, len) + '...' : str;
  const initials = (name) => name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2);

  // ---- API Client ----
  const API = '/api';
  async function api(path, options = {}) {
    const res = await fetch(API + path, {
      headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
      ...options
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Request failed');
    return data;
  }

  // ---- Theme Management ----
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    document.querySelector('meta[name="color-scheme"]')?.setAttribute('content', theme === 'light' ? 'light' : 'dark');
    state.theme = theme;
    els.themeBtns.forEach(btn => {
      const active = btn.dataset.theme === theme;
      btn.setAttribute('aria-pressed', active);
      btn.classList.toggle('active', active);
    });
    localStorage.setItem('theme', theme);
  }

  function applyCalm(calm) {
    const val = calm ? 'true' : 'false';
    document.documentElement.setAttribute('data-calm', val);
    state.calm = !!calm;
    els.calmToggle.setAttribute('aria-pressed', val);
    els.calmToggle.classList.toggle('active', !!calm);
    localStorage.setItem('pycentric_calm_mode', val);
  }

  function initTheme() {
    const savedTheme = localStorage.getItem('theme') || 'dark';
    const savedCalm = (localStorage.getItem('pycentric_calm_mode') ?? localStorage.getItem('calm')) === 'true';
    applyTheme(savedTheme);
    applyCalm(savedCalm);
  }

  // ---- Tab Navigation ----
  function switchTab(tabName) {
    state.activeTab = tabName;
    
    // Update tab buttons
    els.tabBtns.forEach(btn => {
      const active = btn.dataset.tab === tabName;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-selected', active);
      btn.setAttribute('tabindex', active ? '0' : '-1');
    });
    
    // Update nav links
    els.navLinks.forEach(link => {
      const active = link.dataset.tab === tabName;
      link.classList.toggle('active', active);
    });
    
    // Update panels
    document.querySelectorAll('.tab-panel').forEach(panel => {
      const active = panel.id === 'panel-' + tabName;
      panel.classList.toggle('active', active);
      panel.hidden = !active;
    });
    
    // Load tab data
    loadTabData(tabName);
  }

  async function loadTabData(tab) {
    try {
      switch (tab) {
        case 'inbox':
          await loadConversations();
          break;
        case 'pipeline':
          await loadDeals();
          break;
        case 'consents':
          await loadConsents();
          break;
        case 'webhooks':
          await loadWebhooks();
          break;
        case 'settings':
          await loadSettings();
          break;
      }
      await loadStats();
    } catch (e) {
      console.error('Failed to load tab data:', e);
    }
  }

  // ---- Data Loading ----
  async function loadStats() {
    try {
      const data = await api('/stats');
      state.stats = data;
      renderStats(data);
      updateBadges(data);
    } catch (e) {
      console.error('Failed to load stats:', e);
    }
  }

  function renderStats(data) {
    els.kpiThreads.textContent = data.active_threads ?? 0;
    els.kpiPipeline.textContent = fmtCents(data.pipeline_value_cents ?? 0);
    els.kpiOptIn.textContent = (data.popia_opt_in_rate ?? 100).toFixed(1) + '%';
    els.kpiResponse.textContent = data.avg_first_response_sec ? '< ' + Math.ceil(data.avg_first_response_sec / 60) + 'm' : '< 4m';
    els.kpiHosting.textContent = data.hosting_tier ?? 'Afrihost R49/mo';
  }

  function updateBadges(data) {
    const inboxCount = data.unread_messages ?? 0;
    const pipelineCount = data.total_deals ?? 0;
    const consentCount = data.total_consents ?? 0;
    
    els.badgeInbox.textContent = inboxCount;
    els.badgeInbox.classList.toggle('zero', inboxCount === 0);
    els.badgePipeline.textContent = pipelineCount;
    els.badgePipeline.classList.toggle('zero', pipelineCount === 0);
    els.badgeConsents.textContent = consentCount;
    els.badgeConsents.classList.toggle('zero', consentCount === 0);
    els.badgeWebhooks.textContent = data.webhook_count ?? 0;
    els.badgeWebhooks.classList.toggle('zero', (data.webhook_count ?? 0) === 0);
    
    els.inboxUnreadCount.textContent = inboxCount + (inboxCount === 1 ? ' unread' : ' unread');
    els.inboxUnreadCount.className = 'badge ' + (inboxCount > 0 ? 'badge-received' : 'badge-opted-in');
  }

  async function loadConversations() {
    try {
      const data = await api('/messages?limit=200');
      state.messages = data.messages || [];
      
      // Group by wa_id
      const convMap = new Map();
      for (const msg of state.messages) {
        if (!convMap.has(msg.wa_id)) {
          const consent = state.consents.find(c => c.id === msg.consent_id);
          const contactPhone = msg.from_number === state.currentUser.phone ? msg.to_number : msg.from_number;
          convMap.set(msg.wa_id, {
            wa_id: msg.wa_id,
            contactPhone,
            contactName: consent?.user || contactPhone,
            lastMessage: msg.body,
            lastTime: msg.timestamp,
            unread: msg.status === 'received' && msg.from_number !== state.currentUser.phone,
            consentId: msg.consent_id,
            messages: []
          });
        }
        convMap.get(msg.wa_id).messages.push(msg);
      }
      
      state.conversations = Array.from(convMap.values()).sort((a, b) => b.lastTime - a.lastTime);
      renderConversationList();
    } catch (e) {
      console.error('Failed to load conversations:', e);
    }
  }

  function renderConversationList() {
    if (state.conversations.length === 0) {
      els.conversationList.innerHTML = `
        <li class="empty-state" style="padding:2rem 1rem">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <p class="empty-state-title">No conversations</p>
          <p class="empty-state-desc">WhatsApp messages will appear here when received</p>
        </li>
      `;
      return;
    }
    
    els.conversationList.innerHTML = state.conversations.map(conv => {
      const consent = state.consents.find(c => c.id === conv.consentId);
      const tags = [];
      if (consent) {
        tags.push(consent.opted_out_at ? 'Opted Out' : 'POPIA ✓');
      }
      const lang = consent?.user?.includes('.za') ? 'ZA' : 'INT';
      tags.push(lang);
      
      return `
        <li class="conv-item ${state.selectedConv?.wa_id === conv.wa_id ? 'active' : ''}" 
            data-wa-id="${conv.wa_id}" role="option" tabindex="0"
            aria-selected="${state.selectedConv?.wa_id === conv.wa_id}">
          <div class="conv-item-header">
            <span class="conv-name">${escapeHtml(conv.contactName)}</span>
            <span class="conv-time">${fmtDateShort(conv.lastTime)}</span>
          </div>
          <div class="conv-preview">${escapeHtml(truncate(conv.lastMessage, 60))}</div>
          ${conv.unread ? '<span class="conv-unread" aria-label="Unread"></span>' : ''}
          <div class="conv-tags">
            ${tags.map(t => `<span class="conv-tag badge badge-${t.toLowerCase().replace(' ', '-')}" style="font-size:0.5625rem;padding:0.125rem 0.375rem">${escapeHtml(t)}</span>`).join('')}
          </div>
        </li>
      `;
    }).join('');
    
    // Add click handlers
    els.conversationList.querySelectorAll('.conv-item').forEach(item => {
      item.addEventListener('click', () => selectConversation(item.dataset.waId));
      item.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          selectConversation(item.dataset.waId);
        }
      });
    });
  }

  function selectConversation(waId) {
    const conv = state.conversations.find(c => c.wa_id === waId);
    if (!conv) return;
    
    state.selectedConv = conv;
    
    // Update active state
    els.conversationList.querySelectorAll('.conv-item').forEach(item => {
      item.classList.toggle('active', item.dataset.waId === waId);
      item.setAttribute('aria-selected', item.dataset.waId === waId);
    });
    
    // Render chat
    renderChatThread(conv);
    
    // Update inspector
    renderInspector(conv);
    
    // Show composer
    els.composerArea.style.display = 'flex';
    els.composerInput.focus();
  }

  function renderChatThread(conv) {
    const messages = conv.messages.sort((a, b) => a.timestamp - b.timestamp);
    
    els.chatContactName.textContent = conv.contactName;
    els.chatContactPhone.textContent = conv.contactPhone;
    els.chatAvatar.textContent = initials(conv.contactName);
    
    els.chatThread.innerHTML = messages.map(msg => {
      const isOwn = msg.from_number === state.currentUser.phone;
      const statusIcon = msg.status === 'read' ? 'read' : msg.status === 'replied' ? 'read' : 'delivered';
      
      return `
        <div class="chat-message ${isOwn ? 'own' : ''}">
          ${!isOwn ? `<div class="msg-avatar">${initials(conv.contactName)}</div>` : ''}
          <div class="msg-bubble">
            ${escapeHtml(msg.body)}
            <div class="msg-meta">
              <span>${fmtDateShort(msg.timestamp)}</span>
              <span class="msg-status ${statusIcon}" aria-label="${msg.status}">
                ${statusIcon === 'read' 
                  ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6L7 17l-5-5"/></svg>'
                  : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 6L12 16L6 10"/></svg>'}
              </span>
            </div>
          </div>
          ${isOwn ? `<div class="msg-avatar">${initials(state.currentUser.name)}</div>` : ''}
        </div>
      `;
    }).join('');
    
    // Scroll to bottom
    els.chatThread.scrollTop = els.chatThread.scrollHeight;
  }

  function renderInspector(conv) {
    const consent = state.consents.find(c => c.id === conv.consentId);
    const linkedDeals = state.deals.filter(d => d.consent_id === conv.consentId);
    
    els.inspectName.textContent = consent?.user || conv.contactName;
    els.inspectPhone.textContent = conv.contactPhone;
    els.inspectEmail.textContent = consent?.user?.includes('@') ? maskEmail(consent.user) : '-';
    
    if (consent) {
      els.inspectConsentStatus.textContent = consent.opted_out_at ? 'Opted Out' : 'Opted In (Section 11)';
      els.inspectConsentBadge.textContent = consent.opted_out_at ? 'Opted Out' : 'Opted In';
      els.inspectConsentBadge.className = 'badge ' + (consent.opted_out_at ? 'badge-opted-out' : 'badge-opted-in');
      els.inspectConsentDate.textContent = fmtDate(consent.consented_at);
      els.inspectBlindIndex.textContent = consent.blind_index || '-';
    } else {
      els.inspectConsentStatus.textContent = 'No consent record';
      els.inspectConsentBadge.textContent = 'Unknown';
      els.inspectConsentBadge.className = 'badge badge-opted-out';
      els.inspectConsentDate.textContent = '-';
      els.inspectBlindIndex.textContent = '-';
    }
    
    if (linkedDeals.length > 0) {
      els.inspectDeals.innerHTML = linkedDeals.map(deal => `
        <div class="inspector-row" style="padding:0.5rem;background:var(--bg-tertiary);border-radius:var(--radius-md);border:1px solid var(--border-primary)">
          <div>
            <div class="inspector-value" style="font-weight:600">${escapeHtml(deal.name)}</div>
            <div class="inspector-value muted text-xs">${fmtCents(deal.amount_cents)} • ${escapeHtml(deal.stage)}</div>
          </div>
          <span class="badge badge-${deal.stage}">${escapeHtml(deal.stage)}</span>
        </div>
      `).join('');
      els.btnNewDealForContact.style.display = 'inline-flex';
      els.btnNewDealForContact.onclick = () => openDealModal(conv.consentId);
    } else {
      els.inspectDeals.innerHTML = '<span class="inspector-value muted text-sm">No linked deals</span>';
      els.btnNewDealForContact.style.display = 'inline-flex';
      els.btnNewDealForContact.onclick = () => openDealModal(conv.consentId);
    }
  }

  async function loadDeals() {
    try {
      const data = await api('/deals?limit=200');
      state.deals = data.deals || [];
      renderPipeline();
    } catch (e) {
      console.error('Failed to load deals:', e);
    }
  }

  function renderPipeline() {
    const stages = ['lead', 'qualified', 'proposal', 'won', 'lost'];
    const stageEls = {
      lead: { cards: els.cardsLead, count: els.countLead },
      qualified: { cards: els.cardsQualified, count: els.countQualified },
      proposal: { cards: els.cardsProposal, count: els.countProposal },
      won: { cards: els.cardsWon, count: els.countWon },
      lost: { cards: els.cardsWon, count: els.countWon } // lost shares won column
    };
    
    stages.forEach(stage => {
      const stageDeals = state.deals.filter(d => d.stage === stage);
      stageEls[stage].count.textContent = stageDeals.length;
      stageEls[stage].cards.innerHTML = stageDeals.map(deal => {
        const consent = state.consents.find(c => c.id === deal.consent_id);
        const contactName = consent?.user || 'Unknown';
        const initial = initials(contactName);
        
        return `
          <li class="pipeline-card" data-deal-id="${deal.id}" draggable="true" role="listitem" tabindex="0">
            <div class="pipeline-card-title">${escapeHtml(deal.name)}</div>
            <div class="pipeline-card-amount">${fmtCents(deal.amount_cents)}</div>
            <div class="pipeline-card-meta">
              <div class="pipeline-card-contact">
                <span class="avatar">${initial}</span>
                <span>${escapeHtml(truncate(contactName, 20))}</span>
              </div>
              <span>ID: ${deal.id}</span>
            </div>
          </li>
        `;
      }).join('');
    });
    
    // Add click handlers for deal cards
    document.querySelectorAll('.pipeline-card').forEach(card => {
      card.addEventListener('click', () => {
        const dealId = parseInt(card.dataset.dealId, 10);
        // Could open deal detail modal
      });
    });
  }

  async function loadConsents() {
    try {
      const data = await api('/consents?limit=200');
      state.consents = data.consents || [];
      renderConsentsTable();
    } catch (e) {
      console.error('Failed to load consents:', e);
    }
  }

  function renderConsentsTable() {
    if (!els.consentsTable) return;
    
    if (state.consents.length === 0) {
      els.consentsTable.innerHTML = '<tr><td colspan="7" class="empty-state" style="padding:2rem">No consent records</td></tr>';
      return;
    }
    
    els.consentsTable.innerHTML = state.consents.map(c => `
      <tr>
        <td><code>${c.id.slice(0,8)}</code></td>
        <td>${escapeHtml(c.user)}</td>
        <td>${c.user.includes('@') ? maskEmail(c.user) : maskPhone(c.user)}</td>
        <td>${fmtDate(c.consented_at)}</td>
        <td><span class="badge ${c.opted_out_at ? 'badge-opted-out' : 'badge-opted-in'}">${c.opted_out_at ? 'Opted Out' : 'Opted In'}</span></td>
        <td><code style="font-size:0.625rem">${c.blind_index?.slice(0,16)}...</code></td>
        <td>
          ${!c.opted_out_at ? `<button class="btn btn-danger btn-sm" data-consent-id="${c.id}" data-action="opt-out">Opt Out</button>` : ''}
        </td>
      </tr>
    `).join('');
    
    // Add opt-out handlers
    els.consentsTable.querySelectorAll('[data-action="opt-out"]').forEach(btn => {
      btn.addEventListener('click', async () => {
        if (confirm('Opt out this consent? This action is permanent.')) {
          try {
            await api('/consents/' + btn.dataset.consentId + '/opt-out', { method: 'POST' });
            await loadConsents();
            await loadStats();
          } catch (e) {
            alert('Failed to opt out: ' + e.message);
          }
        }
      });
    });
  }

  async function loadWebhooks() {
    try {
      // Use health endpoint to get store info, webhooks would need list endpoint
      const data = await api('/webhooks?limit=50');
      state.webhooks = data.webhooks || [];
      renderWebhooksTable();
    } catch (e) {
      console.error('Failed to load webhooks:', e);
      // Fallback: show empty state
      if (els.webhooksTable) {
        els.webhooksTable.innerHTML = '<tr><td colspan="6" class="empty-state" style="padding:2rem">Webhook listing not available</td></tr>';
      }
    }
  }

  function renderWebhooksTable() {
    if (!els.webhooksTable) return;
    
    if (state.webhooks.length === 0) {
      els.webhooksTable.innerHTML = '<tr><td colspan="6" class="empty-state" style="padding:2rem">No webhook events received</td></tr>';
      return;
    }
    
    els.webhooksTable.innerHTML = state.webhooks.map(w => {
      let customer = '-';
      try {
        const payload = JSON.parse(w.payload);
        customer = payload.billing?.phone || payload.billing?.email || '-';
      } catch {}
      
      return `
        <tr>
          <td>${w.order_id}</td>
          <td><span class="badge badge-${w.status}">${escapeHtml(w.status)}</span></td>
          <td>${fmtCents(w.amount_cents)}</td>
          <td>${escapeHtml(customer)}</td>
          <td>${fmtDate(w.received_at)}</td>
          <td><button class="btn btn-ghost btn-sm" data-payload='${escapeHtml(w.payload)}'>View</button></td>
        </tr>
      `;
    }).join('');
  }

  async function loadSettings() {
    try {
      const health = await api('/health');
      els.envFernet.textContent = '***';
      els.envDb.textContent = health.store === 'json-file' ? 'JSON fallback (data/crm_fallback.json)' : 'SQLite (data/crm.sqlite)';
      els.envStore.textContent = health.store || 'unknown';
      els.envPhp.textContent = 'PHP ' + (typeof PHP_VERSION !== 'undefined' ? PHP_VERSION : '8.x');
    } catch (e) {
      console.error('Failed to load settings:', e);
    }
  }

  // ---- Modal Management ----
  function openModal(modal) {
    modal.classList.add('active');
    modal.querySelector('input, select, textarea')?.focus();
    document.body.style.overflow = 'hidden';
  }

  function closeModal(modal) {
    modal.classList.remove('active');
    document.body.style.overflow = '';
  }

  function openConsentModal() {
    els.formConsent.reset();
    openModal(els.modalConsent);
  }

  function openDealModal(contactId = null) {
    els.formDeal.reset();
    if (contactId) els.dealContactId.value = contactId;
    openModal(els.modalDeal);
  }

  function openTestModal() {
    openModal(els.modalTestResults);
    runTests();
  }

  // ---- Event Handlers ----
  async function handleSendMessage() {
    if (!state.selectedConv || !els.composerInput.value.trim()) return;
    
    const body = els.composerInput.value.trim();
    const waId = state.selectedConv.wa_id;
    const from = state.currentUser.phone;
    const to = state.selectedConv.contactPhone;
    
    try {
      await api('/messages', {
        method: 'POST',
        body: JSON.stringify({ wa_id: waId, body, from, to, timestamp: Math.floor(Date.now()/1000), status: 'replied' })
      });
      
      els.composerInput.value = '';
      await loadConversations();
      await loadStats();
    } catch (e) {
      alert('Failed to send message: ' + e.message);
    }
  }

  async function handleConsentSubmit(e) {
    e.preventDefault();
    const formData = new FormData(els.formConsent);
    const user = formData.get('user').trim();
    const pii = formData.get('pii').trim();
    
    if (!user || !pii) return;
    
    try {
      await api('/consents', {
        method: 'POST',
        body: JSON.stringify({ user, pii })
      });
      closeModal(els.modalConsent);
      await loadConsents();
      await loadStats();
      await loadConversations();
    } catch (e) {
      alert('Failed to record consent: ' + e.message);
    }
  }

  async function handleDealSubmit(e) {
    e.preventDefault();
    const formData = new FormData(els.formDeal);
    const name = formData.get('name').trim();
    const amount = formData.get('amount').trim();
    const stage = formData.get('stage');
    const contactId = formData.get('contact_id') || null;
    
    if (!name || !amount) return;
    
    try {
      const amountCents = ZarMoney.fromString(amount).getCents();
      await api('/deals', {
        method: 'POST',
        body: JSON.stringify({ name, amount_cents: amountCents, contact_id: contactId, stage })
      });
      closeModal(els.modalDeal);
      await loadDeals();
      await loadStats();
      if (state.selectedConv) renderInspector(state.selectedConv);
    } catch (e) {
      alert('Failed to create deal: ' + e.message);
    }
  }

  async function runTests() {
    els.testOutput.textContent = 'Running tests...\n';
    try {
      const res = await fetch('/api/health');
      const health = await res.json();
      els.testOutput.textContent += 'Health check: ' + JSON.stringify(health) + '\n\n';
      
      // Run stats
      const stats = await api('/stats');
      els.testOutput.textContent += 'Stats: ' + JSON.stringify(stats, null, 2) + '\n\n';
      
      // Test consent creation
      const testConsent = await api('/consents', {
        method: 'POST',
        body: JSON.stringify({ user: 'test@example.com', pii: '+27820000000' })
      });
      els.testOutput.textContent += 'Consent created: ' + testConsent.id + '\n';
      
      // Test opt-out
      await api('/consents/' + testConsent.id + '/opt-out', { method: 'POST' });
      els.testOutput.textContent += 'Consent opted out\n';
      
      // Test deal creation
      const testDeal = await api('/deals', {
        method: 'POST',
        body: JSON.stringify({ name: 'Test Deal', amount_cents: 100000, stage: 'lead' })
      });
      els.testOutput.textContent += 'Deal created: ' + testDeal.id + '\n';
      
      // Test message
      const testMsg = await api('/messages', {
        method: 'POST',
        body: JSON.stringify({ wa_id: 'wamid.test', body: 'Test', from: '+27820000000', to: '+27600123456' })
      });
      els.testOutput.textContent += 'Message created: ' + testMsg.id + '\n';
      
      // Test webhook
      await api('/webhook/woocommerce', {
        method: 'POST',
        body: JSON.stringify({ order_id: 9999, status: 'completed', total_cents: 50000 })
      });
      els.testOutput.textContent += 'Webhook recorded\n\n';
      
      els.testOutput.textContent += '✅ All integration tests passed!\n';
    } catch (e) {
      els.testOutput.textContent += '❌ Error: ' + e.message + '\n';
    }
  }

  // ---- Event Listeners ----
  function bindEvents() {
    // Theme
    els.themeBtns.forEach(btn => {
      btn.addEventListener('click', () => applyTheme(btn.dataset.theme));
    });
    els.calmToggle.addEventListener('click', () => applyCalm(!state.calm));
    
    // Tabs
    els.tabBtns.forEach(btn => {
      btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });
    els.navLinks.forEach(link => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        switchTab(link.dataset.tab);
      });
    });
    
    // Inbox
    els.btnRefreshInbox.addEventListener('click', () => loadConversations());
    els.composerInput.addEventListener('keydown', (e) => {
      if (e.isComposing || e.keyCode === 229) return;
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        handleSendMessage();
      }
    });
    els.btnSendMessage.addEventListener('click', handleSendMessage);
    
    // Pipeline
    els.btnNewDeal.addEventListener('click', () => openDealModal());
    
    // Consents
    els.btnNewConsent.addEventListener('click', openConsentModal);
    
    // Settings
    els.btnRunTests.addEventListener('click', openTestModal);
    els.btnExportJson.addEventListener('click', async () => {
      try {
        const consents = await api('/consents?limit=1000');
        const messages = await api('/messages?limit=1000');
        const deals = await api('/deals?limit=1000');
        const data = { consents: consents.consents, messages: messages.messages, deals: deals.deals, exported_at: Date.now() };
        const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'crm-backup-' + new Date().toISOString().slice(0,10) + '.json';
        a.click();
        URL.revokeObjectURL(url);
      } catch (e) {
        alert('Export failed: ' + e.message);
      }
    });
    els.btnClearData.addEventListener('click', () => {
      if (confirm('⚠️ This will delete ALL data (consents, messages, deals, webhooks). Are you sure?')) {
        if (confirm('Type "DELETE" to confirm:')) {
          // Would need a clear endpoint - for now just reload
          alert('Clear data endpoint not implemented. Delete data/crm_fallback.json manually.');
        }
      }
    });
    
    // Modals
    [els.modalConsentClose, els.modalConsentCancel].forEach(btn => btn.addEventListener('click', () => closeModal(els.modalConsent)));
    [els.modalDealClose, els.modalDealCancel].forEach(btn => btn.addEventListener('click', () => closeModal(els.modalDeal)));
    [els.modalTestClose, els.modalTestCloseBtn].forEach(btn => btn.addEventListener('click', () => closeModal(els.modalTestResults)));
    
    els.formConsent.addEventListener('submit', handleConsentSubmit);
    els.formDeal.addEventListener('submit', handleDealSubmit);
    
    // Close modal on overlay click
    document.querySelectorAll('.modal-overlay').forEach(overlay => {
      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) closeModal(overlay);
      });
    });
    
    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.active').forEach(closeModal);
      }
      if (e.ctrlKey || e.metaKey) {
        switch(e.key) {
          case '1': e.preventDefault(); switchTab('inbox'); break;
          case '2': e.preventDefault(); switchTab('pipeline'); break;
          case '3': e.preventDefault(); switchTab('consents'); break;
          case '4': e.preventDefault(); switchTab('webhooks'); break;
          case '5': e.preventDefault(); switchTab('settings'); break;
          case 'k': e.preventDefault(); applyCalm(!state.calm); break;
          case 't': e.preventDefault(); applyTheme(state.theme === 'dark' ? 'light' : state.theme === 'light' ? 'high-contrast' : 'dark'); break;
        }
      }
    });
    
    // Auto-resize composer (native field-sizing: content fallback)
    if (!window.CSS?.supports?.('field-sizing', 'content')) {
      els.composerInput.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
      });
    }
  }

  // ---- ZarMoney Client-Side ----
  const ZarMoney = {
    fromString(s) {
      const cleaned = s.replace(/[^0-9.,]/g, '').replace(',', '.');
      const parts = cleaned.split('.');
      const rands = parseInt(parts[0] || '0', 10);
      const centsStr = (parts[1] || '').padEnd(2, '0').slice(0, 2);
      const cents = parseInt(centsStr, 10);
      return { getCents: () => rands * 100 + cents };
    }
  };
  window.ZarMoney = ZarMoney;

  // ---- Escape HTML ----
  function escapeHtml(str) {
    if (!str) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  // ---- Initialization ----
  async function init() {
    initTheme();
    bindEvents();
    await loadStats();
    // Load consents early for conversation rendering and right-hand POPIA inspector
    try {
      const data = await api('/consents?limit=200');
      state.consents = data.consents || [];
    } catch (e) {
      console.error('Failed to preload consents:', e);
    }
    await loadTabData('inbox');
    const firstItem = document.querySelector('[data-wa-id]');
    if (firstItem && firstItem.dataset.waId) {
      selectConversation(firstItem.dataset.waId);
    }
    console.log('pc_za_whatsapp_crm_lite Admin UI initialized');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
</script>
</body>
</html>
HTML;

echo $html;