<?php
/**
 * pc_za_whatsapp_crm_lite - Standalone Test Runner
 * Tests: PDO SQLite in-memory, integer ZAR cents, POPIA opt-in/opt-out,
 * SHA-256 blind index, Fernet encryption, WooCommerce webhook
 * Exits 0 on pass, 1 on fail
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/ZarMoney.php';
require_once __DIR__ . '/../src/PopiaConsent.php';
require_once __DIR__ . '/../src/CrmStore.php';

use PcZaWhatsappCrm\ZarMoney;
use PcZaWhatsappCrm\PopiaConsent;
use PcZaWhatsappCrm\CrmStore;

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ✓ $message\n";
    } else {
        $failed++;
        echo "  ✗ $message\n";
    }
}

function assertEquals(mixed $expected, mixed $actual, string $message): void {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "  ✓ $message\n";
    } else {
        $failed++;
        echo "  ✗ $message (expected: " . json_encode($expected) . ", got: " . json_encode($actual) . ")\n";
    }
}

function assertThrows(callable $fn, string $message): void {
    global $passed, $failed;
    try {
        $fn();
        $failed++;
        echo "  ✗ $message (expected exception)\n";
    } catch (\Throwable) {
        $passed++;
        echo "  ✓ $message\n";
    }
}

echo "Running pc_za_whatsapp_crm_lite tests...\n\n";

echo "=== ZarMoney Tests ===\n";

$m1 = ZarMoney::fromCents(150000);
assertEquals(150000, $m1->getCents(), 'fromCents preserves cents');
assertEquals(1500.00, $m1->getRands(), 'getRands converts correctly');
assertEquals('R1 500.00', $m1->formatted(), 'formatted output');

$m2 = ZarMoney::fromRands(299.99);
assertEquals(29999, $m2->getCents(), 'fromRands converts correctly');

$m3 = ZarMoney::fromString('R 1 234.56');
assertEquals(123456, $m3->getCents(), 'fromString parses ZAR format');

$m4 = ZarMoney::fromString('1500.00');
assertEquals(150000, $m4->getCents(), 'fromString parses plain number');

$sum = $m1->add($m2);
assertEquals(180000 - 1, $sum->getCents(), 'add works (1500.00 + 299.99)');

$diff = $m1->subtract($m2);
assertEquals(120001, $diff->getCents(), 'subtract works');

$product = $m2->multiply(2);
assertEquals(59998, $product->getCents(), 'multiply works');

$quotient = $m1->divide(3);
assertEquals(50000, $quotient->getCents(), 'divide works');

assertTrue($m1->equals(ZarMoney::fromCents(150000)), 'equals works');
assertTrue($m2->lessThan($m1), 'lessThan works');
assertTrue($m1->greaterThan($m2), 'greaterThan works');

assertThrows(fn() => ZarMoney::fromCents(-1), 'negative cents throws');
assertThrows(fn() => ZarMoney::fromRands(-10), 'negative rands throws');
assertThrows(fn() => $m1->subtract($m1->add($m2)), 'subtract larger throws');
assertThrows(fn() => $m1->multiply(-1), 'negative multiply throws');
assertThrows(fn() => $m1->divide(0), 'divide by zero throws');

$json = json_encode($m1);
assertEquals(150000, json_decode($json), 'jsonSerialize returns cents');

echo "\n=== PopiaConsent Tests ===\n";

$fernetKey = base64_encode(random_bytes(32));

$consent = PopiaConsent::create('customer@example.com', '+27821234567', $fernetKey);
assertTrue(strlen($consent->getId()) === 36, 'UUID generated');
assertEquals('customer@example.com', $consent->getUser(), 'user stored');
assertTrue($consent->getConsentedAt() > 0, 'timestamp set');
assertTrue($consent->getOptedOutAt() === null, 'opted_out_at null initially');
assertTrue(strlen($consent->getEncryptedPii()) > 0, 'encrypted_pii present');
assertTrue(strlen($consent->getBlindIndex()) === 64, 'blind_index is SHA-256 hex');

$decrypted = $consent->decryptPii($fernetKey);
assertEquals('+27821234567', $decrypted, 'decrypt recovers original PII');

$verified = $consent->verifyBlindIndex($fernetKey, '+27821234567');
assertTrue($verified, 'verifyBlindIndex matches');

$verifiedFalse = $consent->verifyBlindIndex($fernetKey, '+27829999999');
assertTrue(!$verifiedFalse, 'verifyBlindIndex rejects different PII');

$optedOut = $consent->optOut();
assertTrue($optedOut->isOptedOut(), 'optOut marks opted out');
assertTrue($optedOut->getOptedOutAt() > 0, 'opted_out_at timestamp set');
assertEquals($consent->getId(), $optedOut->getId(), 'optOut preserves ID');

assertThrows(fn() => $optedOut->optOut(), 'double optOut throws');

$array = $consent->toArray();
assertTrue(array_key_exists('id', $array), 'toArray has id');
assertTrue(array_key_exists('user', $array), 'toArray has user');
assertTrue(array_key_exists('consented_at', $array), 'toArray has consented_at');
assertTrue(array_key_exists('encrypted_pii', $array), 'toArray has encrypted_pii');
assertTrue(array_key_exists('blind_index', $array), 'toArray has blind_index');
assertTrue(array_key_exists('opted_out_at', $array), 'toArray has opted_out_at');

$jsonConsent = json_encode($consent);
$decoded = json_decode($jsonConsent, true);
assertEquals($consent->getId(), $decoded['id'], 'jsonSerialize works');

$fromDb = PopiaConsent::fromDatabase(
    $consent->getId(),
    $consent->getUser(),
    $consent->getConsentedAt(),
    $consent->getEncryptedPii(),
    $consent->getBlindIndex(),
    $consent->getOptedOutAt()
);
assertEquals($consent->getId(), $fromDb->getId(), 'fromDatabase reconstructs');

$fernetKey2 = base64_encode(random_bytes(32));
$validConsent = PopiaConsent::create('u', 'p', $fernetKey2);
assertTrue($validConsent !== null, 'encrypt with valid key works');
assertThrows(fn() => PopiaConsent::fernetDecrypt('invalid', $fernetKey), 'decrypt invalid token throws');

$consent2 = PopiaConsent::create('user2', '+27821111111', $fernetKey);
assertTrue($consent->getBlindIndex() !== $consent2->getBlindIndex(), 'different PII produces different blind index');

$consent3 = PopiaConsent::create('user3', '+27821234567', $fernetKey);
assertTrue($consent->getBlindIndex() === $consent3->getBlindIndex(), 'same PII produces same blind index (deterministic)');

echo "\n=== CrmStore Tests (SQLite in-memory) ===\n";

if (!extension_loaded('pdo_sqlite')) {
    echo "  ⊘ Skipped: pdo_sqlite extension not available\n";
    $skippedSqlite = true;
} else {
    $skippedSqlite = false;
    $store = CrmStore::createSqlite($fernetKey);

    $c1 = PopiaConsent::create('test1@example.com', '+27820000001', $fernetKey);
    $store->saveConsent($c1);

    $found = $store->findConsentById($c1->getId());
    assertTrue($found !== null, 'findConsentById finds saved consent');
    assertEquals($c1->getId(), $found->getId(), 'found consent has correct ID');

    $byPhone = $store->findConsentByPhone('+27820000001');
    assertTrue($byPhone !== null, 'findConsentByPhone finds by blind index');
    assertEquals($c1->getId(), $byPhone->getId(), 'phone lookup returns correct consent');

    $byPhone2 = $store->findConsentByPhone('+27820000002');
    assertTrue($byPhone2 === null, 'findConsentByPhone returns null for unknown');

    $c2 = PopiaConsent::create('test2@example.com', '+27820000002', $fernetKey);
    $store->saveConsent($c2);

    $all = $store->listConsents(10, 0);
    assertEquals(2, count($all), 'listConsents returns both');

    $c1OptedOut = $c1->optOut();
    $store->saveConsent($c1OptedOut);
    $refetched = $store->findConsentById($c1->getId());
    assertTrue($refetched->isOptedOut(), 'optOut persisted');

    $msgId = $store->saveMessage('wamid.test123', 'Hello world', '+27820000001', '+27600123456', time());
    assertTrue($msgId > 0, 'saveMessage returns ID');

    $msg = $store->getMessage($msgId);
    assertTrue($msg !== null, 'getMessage retrieves');
    assertEquals('Hello world', $msg['body'], 'message body correct');
    assertEquals('+27820000001', $msg['from_number'], 'from_number correct');
    assertEquals($c1->getId(), $msg['consent_id'], 'consent_id linked');

    $messages = $store->listMessages(10, 0);
    assertEquals(1, count($messages), 'listMessages returns one');

    $store->updateMessageStatus($msgId, 'read');
    $updated = $store->getMessage($msgId);
    assertEquals('read', $updated['status'], 'updateMessageStatus works');

    $dealId = $store->createDeal('Test Deal', 500000, $c1->getId());
    assertTrue($dealId > 0, 'createDeal returns ID');

    $deal = $store->getDeal($dealId);
    assertTrue($deal !== null, 'getDeal retrieves');
    assertEquals('Test Deal', $deal['name'], 'deal name correct');
    assertEquals(500000, $deal['amount_cents'], 'deal amount correct');
    assertEquals($c1->getId(), $deal['contact_id'], 'deal contact_id linked');

    $store->updateDeal($dealId, ['stage' => 'proposal', 'amount_cents' => 750000]);
    $updatedDeal = $store->getDeal($dealId);
    assertEquals('proposal', $updatedDeal['stage'], 'updateDeal stage works');
    assertEquals(750000, $updatedDeal['amount_cents'], 'updateDeal amount works');

    $deals = $store->listDeals(10, 0);
    assertEquals(1, count($deals), 'listDeals returns one');

    $total = $store->getDealTotal();
    assertEquals(750000, $total, 'getDealTotal sums correctly');

    $store->saveWooWebhook(12345, 'completed', 29999, '{"test":true}');
    $webhook = $store->getWooWebhook(12345);
    assertTrue($webhook !== null, 'getWooWebhook retrieves');
    assertEquals(12345, $webhook['order_id'], 'webhook order_id correct');
    assertEquals('completed', $webhook['status'], 'webhook status correct');
    assertEquals(29999, $webhook['total_cents'], 'webhook total_cents correct');

    $store->saveWooWebhook(12345, 'refunded', 0, '{"refunded":true}');
    $updatedWebhook = $store->getWooWebhook(12345);
    assertEquals('refunded', $updatedWebhook['status'], 'webhook upsert updates status');
    assertEquals(0, $updatedWebhook['total_cents'], 'webhook upsert updates total');

    // WooCommerce Webhook Integration Test
    echo "\n=== WooCommerce Webhook Integration Test ===\n";

    $wcPayload = [
        'id' => 999,
        'status' => 'processing',
        'total' => '1499.95',
        'currency' => 'ZAR',
        'billing' => [
            'phone' => '+27820000001',
            'email' => 'test1@example.com',
        ],
    ];

    $store->saveWooWebhook(
        $wcPayload['id'],
        $wcPayload['status'],
        (int)round($wcPayload['total'] * 100),
        json_encode($wcPayload)
    );

    $wcWebhook = $store->getWooWebhook(999);
    assertTrue($wcWebhook !== null, 'WooCommerce webhook saved');
    assertEquals(149995, $wcWebhook['total_cents'], 'WooCommerce total_cents correct');

    $wcDeals = $store->listDeals(10, 0);
    $orderDeal = null;
    foreach ($wcDeals as $d) {
        if (strpos($d['name'], 'Order #999') !== false) {
            $orderDeal = $d;
            break;
        }
    }
    assertTrue($orderDeal !== null, 'Deal auto-created from WooCommerce order');
    assertEquals(149995, $orderDeal['amount_cents'], 'Deal amount matches order total');
    assertEquals($c1->getId(), $orderDeal['contact_id'], 'Deal linked to consent via phone');

    echo "\n=== Fernet Encryption Round-trip Test ===\n";

    $testKey = base64_encode(random_bytes(32));
    $testPii = '+27825551234';
    $encrypted = PopiaConsent::fernetEncrypt($testPii, $testKey);
    $decrypted = PopiaConsent::fernetDecrypt($encrypted, $testKey);
    assertEquals($testPii, $decrypted, 'Fernet encrypt/decrypt round-trip');

    $tampered = substr($encrypted, 0, -5) . 'xxxxx';
    assertThrows(fn() => PopiaConsent::fernetDecrypt($tampered, $testKey), 'Fernet detects tampering');

    $expiredToken = PopiaConsent::fernetEncrypt($testPii, $testKey);
    $expiredData = base64_decode($expiredToken, true);
    $expiredData[1] = chr(0); $expiredData[2] = chr(0); $expiredData[3] = chr(0); $expiredData[4] = chr(1);
    $expiredToken = base64_encode($expiredData);
    assertThrows(fn() => PopiaConsent::fernetDecrypt($expiredToken, $testKey), 'Fernet rejects expired token');

    echo "\n=== Edge Cases & Error Handling ===\n";

    $emptyStore = CrmStore::createSqlite($fernetKey);
    assertEquals([], $emptyStore->listConsents(), 'empty store returns empty list');
    assertEquals([], $emptyStore->listMessages(), 'empty messages returns empty list');
    assertEquals([], $emptyStore->listDeals(), 'empty deals returns empty list');
    assertEquals(0, $emptyStore->getDealTotal(), 'empty deal total is 0');
    assertTrue($emptyStore->getWooWebhook(1) === null, 'missing webhook returns null');
    assertTrue($emptyStore->getMessage(1) === null, 'missing message returns null');
    assertTrue($emptyStore->getDeal(1) === null, 'missing deal returns null');
    assertTrue($emptyStore->findConsentById('00000000-0000-0000-0000-000000000000') === null, 'missing consent returns null');

    $badJson = json_encode(['amount_cents' => 'not-a-number']);
    $store->saveWooWebhook(9999, 'test', 0, $badJson);
    $retrieved = $store->getWooWebhook(9999);
    assertEquals($badJson, $retrieved['payload_json'], 'arbitrary JSON payload stored');
}

echo "\n=== Fernet Encryption Round-trip Test (standalone) ===\n";

$testKey = base64_encode(random_bytes(32));
$testPii = '+27825551234';
$encrypted = PopiaConsent::fernetEncrypt($testPii, $testKey);
$decrypted = PopiaConsent::fernetDecrypt($encrypted, $testKey);
assertEquals($testPii, $decrypted, 'Fernet encrypt/decrypt round-trip');

$tampered = substr($encrypted, 0, -5) . 'xxxxx';
assertThrows(fn() => PopiaConsent::fernetDecrypt($tampered, $testKey), 'Fernet detects tampering');

$expiredToken = PopiaConsent::fernetEncrypt($testPii, $testKey);
$expiredData = base64_decode($expiredToken, true);
$expiredData[1] = chr(0); $expiredData[2] = chr(0); $expiredData[3] = chr(0); $expiredData[4] = chr(1);
$expiredToken = base64_encode($expiredData);
assertThrows(fn() => PopiaConsent::fernetDecrypt($expiredToken, $testKey), 'Fernet rejects expired token');

echo "\n=== Test Summary ===\n";
echo "Passed: $passed\n";
echo "Failed: $failed\n";

if ($failed > 0) {
    echo "\n❌ SOME TESTS FAILED\n";
    exit(1);
} else {
    echo "\n✅ ALL TESTS PASSED\n";
    exit(0);
}