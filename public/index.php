<?php
/**
 * pc_za_whatsapp_crm_lite - Public API & Zero-CDN HTML5 Admin UI
 * Entry point for both JSON API and static admin interface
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

$fernetKey = getenv('FERNET_KEY') ?: 'ZmVybmV0LWtleS1tdXN0LWJlLTMyLWJ5dGVzLWJhc2U2NC1lbmNvZGVkLQ==';
$dbPath = getenv('DB_PATH') ?: __DIR__ . '/../data/crm.sqlite';

try {
    $pdo = new PDO("sqlite:{$dbPath}");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $store = new CrmStore($pdo, $fernetKey);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed', 'detail' => $e->getMessage()]);
    exit(1);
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

    if ($requestMethod === 'POST' && preg_match('~/api/consents/([a-f0-9-]{36})/opt-out$~', $apiPath, $matches)) {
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
        $messages = $store->listMessages($limit, $offset, $status);
        jsonResponse(['messages' => $messages]);
    }

    if ($requestMethod === 'POST' && $apiPath === '/messages') {
        $waId = trim($input['wa_id'] ?? '');
        $body = trim($input['body'] ?? '');
        $from = trim($input['from'] ?? '');
        $to = trim($input['to'] ?? '');
        $timestamp = (int)($input['timestamp'] ?? time());
        $status = $input['status'] ?? 'received';
        if ($waId === '' || $body === '' || $from === '' || $to === '') {
            jsonError('wa_id, body, from, to are required');
        }
        $consentId = null;
        if ($from !== '') {
            $consent = $store->findConsentByPhone($from);
            $consentId = $consent?->getId();
        }
        $id = $store->saveMessage($waId, $body, $from, $to, $timestamp, $status, $consentId);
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

    if ($requestMethod === 'GET' && $apiPath === '/health') {
        jsonResponse(['status' => 'ok', 'time' => time()]);
    }

    jsonError('Not found', 404);
}

$html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>pc_za_whatsapp_crm_lite - Admin</title>
<style>
:root { --bg:#0b0f14; --fg:#e8eaed; --muted:#6b7280; --accent:#10b981; --accent-dim:#059669; --card:#111827; --border:#1f2937; --input:#0b121a; --danger:#ef4444; }
* { box-sizing:border-box; margin:0; padding:0; }
body { font-family:system-ui,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; background:var(--bg); color:var(--fg); line-height:1.5; min-height:100vh; }
header { background:var(--card); border-bottom:1px solid var(--border); padding:1rem 1.5rem; position:sticky; top:0; z-index:10; }
header h1 { font-size:1.25rem; font-weight:600; }
main { max-width:1200px; margin:0 auto; padding:1.5rem; }
.section { background:var(--card); border:1px solid var(--border); border-radius:8px; padding:1.5rem; margin-bottom:1.5rem; }
.section h2 { font-size:1rem; font-weight:600; margin-bottom:1rem; color:var(--accent); }
.grid { display:grid; gap:1rem; }
@media (min-width:768px) { .grid-2 { grid-template-columns:repeat(2,1fr); } .grid-3 { grid-template-columns:repeat(3,1fr); } }
label { display:block; font-size:0.875rem; margin-bottom:0.375rem; color:var(--muted); }
input, select, textarea { width:100%; background:var(--input); border:1px solid var(--border); color:var(--fg); padding:0.625rem 0.75rem; border-radius:6px; font-size:0.9375rem; font-family:inherit; }
input:focus, select:focus, textarea:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 2px rgba(16,185,129,0.2); }
button { background:var(--accent); color:#000; border:none; padding:0.625rem 1.25rem; border-radius:6px; font-weight:600; cursor:pointer; font-size:0.9375rem; transition:background 0.15s; }
button:hover { background:var(--accent-dim); }
button.secondary { background:var(--border); color:var(--fg); }
button.secondary:hover { background:#374151; }
button.danger { background:var(--danger); color:#fff; }
.table-wrap { overflow-x:auto; }
table { width:100%; border-collapse:collapse; font-size:0.875rem; }
th, td { padding:0.75rem; text-align:left; border-bottom:1px solid var(--border); }
th { color:var(--muted); font-weight:500; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em; }
tr:hover td { background:rgba(255,255,255,0.02); }
.badge { display:inline-block; padding:0.125rem 0.5rem; border-radius:9999px; font-size:0.75rem; font-weight:600; }
.badge-new { background:#1e3a8a; color:#93c5fd; }
.badge-qualified { background:#1e4620; color:#86efac; }
.badge-proposal { background:#78350f; color:#fde68a; }
.badge-closed { background:#7f1d1d; color:#fca5a5; }
.badge-won { background:#14532d; color:#86efac; }
.badge-lost { background:#7f1d1d; color:#fca5a5; }
.badge-received { background:#1e3a8a; color:#93c5fd; }
.badge-read { background:#78350f; color:#fde68a; }
.badge-replied { background:#14532d; color:#86efac; }
.muted { color:var(--muted); font-size:0.875rem; }
.flex { display:flex; gap:0.5rem; align-items:center; }
.mt-1 { margin-top:0.5rem; }
.hidden { display:none !important; }
code { background:var(--input); padding:0.125rem 0.375rem; border-radius:4px; font-size:0.8125rem; }
</style>
</head>
<body>
<header><h1>pc_za_whatsapp_crm_lite</h1></header>
<main>
<div class="section">
<h2>POPIA Consent Management</h2>
<div class="grid grid-2">
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Create Consent</h3>
<form id="consentForm">
<label>User Identifier</label><input type="text" name="user" placeholder="e.g. customer@example.com" required>
<label>PII (Phone/Email)</label><input type="text" name="pii" placeholder="+27821234567" required>
<button type="submit">Create Consent</button>
</form>
</div>
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Consents</h3>
<div class="table-wrap"><table id="consentsTable"><thead><tr><th>ID</th><th>User</th><th>Consented</th><th>Status</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</div>
</div>
</div>

<div class="section">
<h2>Shared Inbox (WhatsApp Messages)</h2>
<div class="grid grid-2">
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Send Test Message</h3>
<form id="messageForm">
<label>WhatsApp Message ID</label><input type="text" name="wa_id" placeholder="wamid.xxxxx" required>
<label>From</label><input type="text" name="from" placeholder="+27821234567" required>
<label>To</label><input type="text" name="to" placeholder="+27600123456" required>
<label>Body</label><textarea name="body" rows="3" required></textarea>
<button type="submit">Add Message</button>
</form>
</div>
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Messages</h3>
<select id="statusFilter" onchange="loadMessages()"><option value="">All Statuses</option><option value="received">Received</option><option value="read">Read</option><option value="replied">Replied</option></select>
<div class="table-wrap mt-1"><table id="messagesTable"><thead><tr><th>ID</th><th>WA ID</th><th>From</th><th>Body</th><th>Status</th><th>Time</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</div>
</div>
</div>

<div class="section">
<h2>Deal Pipeline (ZAR Cents)</h2>
<div class="grid grid-2">
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Create Deal</h3>
<form id="dealForm">
<label>Deal Name</label><input type="text" name="name" placeholder="Website Redesign" required>
<label>Amount (ZAR)</label><input type="text" name="amount" placeholder="15000.00" required>
<label>Contact ID (optional)</label><input type="text" name="contact_id" placeholder="consent UUID">
<button type="submit">Create Deal</button>
</form>
</div>
<div>
<h3 style="font-size:0.875rem;margin-bottom:0.75rem">Deals <span id="dealTotal" class="muted"></span></h3>
<div class="table-wrap"><table id="dealsTable"><thead><tr><th>ID</th><th>Name</th><th>Stage</th><th>Amount</th><th>Contact</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</div>
</div>
</div>

<div class="section">
<h2>WooCommerce Webhook Test</h2>
<form id="webhookForm" class="grid grid-3">
<label>Order ID</label><input type="number" name="order_id" min="1" required>
<label>Status</label><select name="status"><option value="processing">Processing</option><option value="completed">Completed</option><option value="refunded">Refunded</option><option value="cancelled">Cancelled</option></select>
<label>Total (ZAR)</label><input type="text" name="total" placeholder="299.99" required>
<button type="submit">Send Webhook</button>
</form>
<pre id="webhookResult" class="mt-1" style="background:var(--input);padding:1rem;border-radius:6px;font-size:0.8125rem;display:none"></pre>
</div>
</main>

<script>
const API = '/api';
async function request(path, options = {}) {
  const res = await fetch(API + path, {
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    ...options
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.error || 'Request failed');
  return data;
}
function fmtDate(ts) { return new Date(ts * 1000).toLocaleString(); }
function fmtCents(cents) { return 'R' + (cents/100).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}); }
function badge(status, prefix='') {
  const cls = 'badge-' + status.replace('_','-');
  return '<span class="badge ' + cls + '">' + prefix + status + '</span>';
}
async function loadConsents() {
  const data = await request('/consents?limit=100');
  const tbody = document.querySelector('#consentsTable tbody');
  tbody.innerHTML = data.consents.map(c => '<tr><td><code>' + c.id.slice(0,8) + '</code></td><td>' + c.user + '</td><td>' + fmtDate(c.consented_at) + '</td><td>' + (c.opted_out_at ? badge('opted_out','Opted Out ') : badge('active','Active ')) + '</td><td>' + (c.opted_out_at ? '' : '<button onclick="optOut(\'' + c.id + '\')" class="danger" style="padding:0.25rem 0.5rem;font-size:0.75rem">Opt Out</button>') + '</td></tr>').join('');
}
async function loadMessages() {
  const status = document.getElementById('statusFilter').value;
  const data = await request('/messages?limit=100' + (status ? '&status=' + status : ''));
  const tbody = document.querySelector('#messagesTable tbody');
  tbody.innerHTML = data.messages.map(m => '<tr><td>' + m.id + '</td><td><code>' + m.wa_id.slice(0,12) + '</code></td><td>' + m.from_number + '</td><td>' + m.body.slice(0,60) + (m.body.length>60?'...':'') + '</td><td>' + badge(m.status) + '</td><td>' + fmtDate(m.timestamp) + '</td><td><select onchange="updateMsg(' + m.id + ',this.value)"><option value="received" ' + (m.status==='received'?'selected':'') + '>Received</option><option value="read" ' + (m.status==='read'?'selected':'') + '>Read</option><option value="replied" ' + (m.status==='replied'?'selected':'') + '>Replied</option></select></td></tr>').join('');
}
async function loadDeals() {
  const data = await request('/deals?limit=100');
  document.getElementById('dealTotal').textContent = 'Total: ' + fmtCents(data.total_cents);
  const tbody = document.querySelector('#dealsTable tbody');
  tbody.innerHTML = data.deals.map(d => '<tr><td>' + d.id + '</td><td>' + d.name + '</td><td>' + badge(d.stage) + '</td><td>' + fmtCents(d.amount_cents) + '</td><td>' + (d.contact_id ? '<code>' + d.contact_id.slice(0,8) + '</code>' : '-') + '</td><td><button onclick="editDeal(' + d.id + ')" class="secondary" style="padding:0.25rem 0.5rem;font-size:0.75rem">Edit</button></td></tr>').join('');
}
document.getElementById('consentForm').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  await request('/consents', { method:'POST', body: JSON.stringify({ user: fd.get('user'), pii: fd.get('pii') }) });
  e.target.reset(); loadConsents();
});
document.getElementById('messageForm').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  await request('/messages', { method:'POST', body: JSON.stringify({ wa_id: fd.get('wa_id'), from: fd.get('from'), to: fd.get('to'), body: fd.get('body') }) });
  e.target.reset(); loadMessages();
});
document.getElementById('dealForm').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  const amount = ZarMoney.fromString(fd.get('amount')).getCents();
  await request('/deals', { method:'POST', body: JSON.stringify({ name: fd.get('name'), amount_cents: amount, contact_id: fd.get('contact_id') || null }) });
  e.target.reset(); loadDeals();
});
document.getElementById('webhookForm').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target);
  const total = ZarMoney.fromString(fd.get('total')).getCents();
  const res = await request('/webhook/woocommerce', { method:'POST', body: JSON.stringify({ order_id: parseInt(fd.get('order_id')), status: fd.get('status'), total_cents: total }) });
  document.getElementById('webhookResult').textContent = JSON.stringify(res, null, 2);
  document.getElementById('webhookResult').classList.remove('hidden');
});
async function optOut(id) { if(confirm('Opt out this consent?')) { await request('/consents/' + id + '/opt-out', { method:'POST' }); loadConsents(); } }
async function updateMsg(id, status) { await request('/messages/' + id, { method:'PATCH', body: JSON.stringify({ status }) }); loadMessages(); }
function editDeal(id) {
  const name = prompt('New deal name:');
  if (!name) return;
  const amount = prompt('New amount (ZAR):');
  if (!amount) return;
  const cents = ZarMoney.fromString(amount).getCents();
  request('/deals/' + id, { method:'PATCH', body: JSON.stringify({ name, amount_cents: cents }) }).then(loadDeals);
}
class ZarMoney {
  static fromString(s) { const c=parseFloat(s.replace(/[^0-9.]/g,''))*100; return { getCents:()=>Math.round(c) }; }
}
loadConsents(); loadMessages(); loadDeals();
</script>
</body>
</html>
HTML;

echo $html;