<?php
/**
 * PopiaConsent - POPIA Section 11 opt-in/opt-out consent ledger
 * Implements [INV-PII-FERNET]: Fernet encryption (AES-128-CBC + HMAC-SHA256)
 * Implements SHA-256 blind indexing for phone numbers
 */
declare(strict_types=1);

namespace PcZaWhatsappCrm;

use Random\RandomException;

final class PopiaConsent implements \JsonSerializable
{
    private string $id;
    private string $user;
    private int $consentedAt;
    private string $encryptedPii;
    private string $blindIndex;
    private ?int $optedOutAt;

    private const FERNET_VERSION = 0x80;
    private const FERNET_TTL_SECONDS = 86400 * 365 * 10;

    public function __construct(
        string $id,
        string $user,
        int $consentedAt,
        string $encryptedPii,
        string $blindIndex,
        ?int $optedOutAt = null
    ) {
        $this->id = $id;
        $this->user = $user;
        $this->consentedAt = $consentedAt;
        $this->encryptedPii = $encryptedPii;
        $this->blindIndex = $blindIndex;
        $this->optedOutAt = $optedOutAt;
    }

    public static function create(
        string $user,
        string $pii,
        string $fernetKey,
        int $timestamp = 0
    ): self {
        if ($timestamp === 0) {
            $timestamp = time();
        }
        $id = self::generateUuid();
        $encrypted = self::fernetEncrypt($pii, $fernetKey);
        $blindIndex = self::computeBlindIndex($pii, $fernetKey);
        return new self($id, $user, $timestamp, $encrypted, $blindIndex);
    }

    public static function computeBlindIndex(string $pii, string $fernetKey): string
    {
        $keyBytes = base64_decode($fernetKey, true);
        if ($keyBytes === false || strlen($keyBytes) !== 32) {
            throw new \InvalidArgumentException('Fernet key must be 32-byte base64-encoded');
        }
        // Use the signing key (first 16 bytes) as the blind index pepper
        $signingKey = substr($keyBytes, 0, 16);
        return hash_hmac('sha256', $pii, $signingKey);
    }

    public static function fromDatabase(
        string $id,
        string $user,
        int $consentedAt,
        string $encryptedPii,
        string $blindIndex,
        ?int $optedOutAt
    ): self {
        return new self($id, $user, $consentedAt, $encryptedPii, $blindIndex, $optedOutAt);
    }

    public function optOut(int $timestamp = 0): self
    {
        if ($this->optedOutAt !== null) {
            throw new \LogicException('Consent already opted out');
        }
        $ts = $timestamp === 0 ? time() : $timestamp;
        return new self(
            $this->id,
            $this->user,
            $this->consentedAt,
            $this->encryptedPii,
            $this->blindIndex,
            $ts
        );
    }

    public function decryptPii(string $fernetKey): string
    {
        return self::fernetDecrypt($this->encryptedPii, $fernetKey);
    }

    public function verifyBlindIndex(string $fernetKey, string $pii): bool
    {
        $computedIndex = self::computeBlindIndex($pii, $fernetKey);
        return hash_equals($this->blindIndex, $computedIndex);
    }

    public function isOptedOut(): bool
    {
        return $this->optedOutAt !== null;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getUser(): string
    {
        return $this->user;
    }

    public function getConsentedAt(): int
    {
        return $this->consentedAt;
    }

    public function getOptedOutAt(): ?int
    {
        return $this->optedOutAt;
    }

    public function getBlindIndex(): string
    {
        return $this->blindIndex;
    }

    public function getEncryptedPii(): string
    {
        return $this->encryptedPii;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user,
            'consented_at' => $this->consentedAt,
            'encrypted_pii' => $this->encryptedPii,
            'blind_index' => $this->blindIndex,
            'opted_out_at' => $this->optedOutAt,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function generateUuid(): string
    {
        try {
            $bytes = random_bytes(16);
        } catch (RandomException $e) {
            throw new \RuntimeException('Failed to generate UUID: ' . $e->getMessage());
        }
        $bytesArr = array_values(unpack('C*', $bytes));
        $bytesArr[6] = ((int) $bytesArr[6] & 0x0f) | 0x40;
        $bytesArr[8] = ((int) $bytesArr[8] & 0x3f) | 0x80;
        $hex = '';
        foreach ($bytesArr as $b) {
            $hex .= sprintf('%02x', $b);
        }
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split($hex, 4));
    }

    public static function fernetEncrypt(string $plaintext, string $key): string
    {
        $keyBytes = base64_decode($key, true);
        if ($keyBytes === false || strlen($keyBytes) !== 32) {
            throw new \InvalidArgumentException('Fernet key must be 32-byte base64-encoded');
        }
        $signingKey = substr($keyBytes, 0, 16);
        $encryptionKey = substr($keyBytes, 16, 16);

        $iv = random_bytes(16);
        $timestamp = pack('N', time());
        $version = chr(self::FERNET_VERSION);

        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-128-cbc',
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv
        );
        if ($ciphertext === false) {
            throw new \RuntimeException('Encryption failed');
        }

        $token = $version . $timestamp . $iv . $ciphertext;
        $hmac = hash_hmac('sha256', $token, $signingKey, true);
        return base64_encode($token . $hmac);
    }

    public static function fernetDecrypt(string $token, string $key): string
    {
        $keyBytes = base64_decode($key, true);
        if ($keyBytes === false || strlen($keyBytes) !== 32) {
            throw new \InvalidArgumentException('Fernet key must be 32-byte base64-encoded');
        }
        $signingKey = substr($keyBytes, 0, 16);
        $encryptionKey = substr($keyBytes, 16, 16);

        $data = base64_decode($token, true);
        if ($data === false) {
            throw new \InvalidArgumentException('Invalid base64 token');
        }
        if (strlen($data) < 1 + 4 + 16 + 32) {
            throw new \InvalidArgumentException('Token too short');
        }

        $version = ord($data[0]);
        if ($version !== self::FERNET_VERSION) {
            throw new \InvalidArgumentException('Unsupported Fernet version');
        }

        $timestamp = unpack('N', substr($data, 1, 4))[1];
        $currentTime = time();
        if ($currentTime - $timestamp > self::FERNET_TTL_SECONDS) {
            throw new \RuntimeException('Token expired');
        }

        $iv = substr($data, 5, 16);
        $ciphertext = substr($data, 21, -32);
        $hmac = substr($data, -32);

        $tokenWithoutHmac = substr($data, 0, -32);
        $expectedHmac = hash_hmac('sha256', $tokenWithoutHmac, $signingKey, true);
        if (!hash_equals($hmac, $expectedHmac)) {
            throw new \RuntimeException('Invalid token signature');
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            'aes-128-cbc',
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv
        );
        if ($plaintext === false) {
            throw new \RuntimeException('Decryption failed');
        }
        return $plaintext;
    }
}