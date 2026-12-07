<?php
/**
 * InMemoryStore - Zero-dependency in-memory fallback for CrmStore
 * Used when pdo_sqlite is not available
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

/** @internal */
trait InMemoryStore
{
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

    private function memSaveConsent(PopiaConsent $consent): void
    {
        $this->memConsents[$consent->getId()] = $consent;
    }

    private function memFindConsentById(string $id): ?PopiaConsent
    {
        return $this->memConsents[$id] ?? null;
    }

    private function memFindConsentByPhone(string $phone, string $fernetKey): ?PopiaConsent
    {
        $blind = PopiaConsent::computeBlindIndex($phone, $fernetKey);
        foreach ($this->memConsents as $c) {
            if ($c->getBlindIndex() === $blind) {
                return $c;
            }
        }
        return null;
    }

    /** @return array<int, PopiaConsent> */
    private function memListConsents(int $limit = 50, int $offset = 0): array
    {
        return array_slice(array_values($this->memConsents), $offset, $limit);
    }

    private function memSaveMessage(
        string $waId,
        string $body,
        string $from,
        string $to,
        int $timestamp,
        ?string $consentId
    ): int {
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

    /** @return array<string, mixed>|null */
    private function memGetMessage(int $id): ?array
    {
        return $this->memMessages[$id] ?? null;
    }

    /** @return array<int, array<string, mixed>> */
    private function memListMessages(int $limit = 50, int $offset = 0): array
    {
        return array_slice(array_values($this->memMessages), $offset, $limit);
    }

    private function memUpdateMessageStatus(int $id, string $status): void
    {
        if (isset($this->memMessages[$id])) {
            $this->memMessages[$id]['status'] = $status;
        }
    }

    private function memCreateDeal(string $title, int $amountCents, ?string $consentId, string $stage): int
    {
        $id = $this->nextDealId++;
        $now = time();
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

    /** @return array<string, mixed>|null */
    private function memGetDeal(int $id): ?array
    {
        return $this->memDeals[$id] ?? null;
    }

    /** @param array<string, mixed> $fields */
    private function memUpdateDeal(int $id, array $fields): void
    {
        if (isset($this->memDeals[$id])) {
            foreach (['title', 'amount_cents', 'stage', 'consent_id'] as $k) {
                if (array_key_exists($k, $fields)) {
                    $this->memDeals[$id][$k] = $fields[$k];
                }
            }
            $this->memDeals[$id]['updated_at'] = time();
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function memListDeals(int $limit = 50, int $offset = 0): array
    {
        return array_slice(array_values($this->memDeals), $offset, $limit);
    }

    private function memGetDealTotal(): int
    {
        $sum = 0;
        foreach ($this->memDeals as $d) {
            $sum += (int) $d['amount_cents'];
        }
        return $sum;
    }

    private function memSaveWooWebhook(int $orderId, string $status, int $amountCents, string $payload): void
    {
        $this->memWebhooks[$orderId] = [
            'order_id' => $orderId,
            'status' => $status,
            'amount_cents' => $amountCents,
            'payload' => $payload,
            'received_at' => time(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function memGetWooWebhook(int $orderId): ?array
    {
        return $this->memWebhooks[$orderId] ?? null;
    }
}