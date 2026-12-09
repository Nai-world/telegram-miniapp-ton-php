<?php
declare(strict_types=1);

namespace NaiWorld\TelegramTon;

/**
 * Zero-dependency server-side TON / GRAM payment verifier via Toncenter API v3.
 *
 * Safely verifies that an incoming on-chain payment to your vault/wallet address:
 * 1) Succeeded on-chain (`aborted === false` and `compute_ph.exit_code === 0`);
 * 2) Matched the exact order memo/comment (e.g. `Nai#ORD-1042`);
 * 3) Delivered at least `$expectedNano` nanocoins (`1 TON/GRAM = 1_000_000_000` nano).
 *
 * @link https://neoai.world/apps/pay/ Live TON Connect 2.0 Checkout
 * @author Nai (https://neoai.world)
 * @license MIT
 */
final class TonVaultVerifier
{
    private string $vaultAddress;
    private string $apiBaseUrl;
    private ?string $apiKey;

    public function __construct(
        string $vaultAddress,
        ?string $toncenterApiKey = null,
        string $apiBaseUrl = 'https://toncenter.com/api/v3'
    ) {
        $this->vaultAddress = trim($vaultAddress);
        $this->apiKey       = $toncenterApiKey;
        $this->apiBaseUrl   = rtrim($apiBaseUrl, '/');
    }

    /**
     * Check recent incoming transactions for a matching paid order comment.
     *
     * @param string $expectedComment Exact comment string (e.g. "Nai#ORDER_123")
     * @param int $expectedNano Minimum required value in nanocoins (1 coin = 1_000_000_000)
     * @param int $limit Number of recent transactions to inspect (1..50)
     * @return array{ok: bool, paid: bool, tx_hash?: string, lt?: string, amount_nano?: int, sender?: string, utime?: int, error?: string}
     */
    public function verifyOrderPayment(string $expectedComment, int $expectedNano, int $limit = 30): array
    {
        $expectedComment = trim($expectedComment);
        if ($expectedComment === '' || $expectedNano <= 0) {
            return ['ok' => false, 'paid' => false, 'error' => 'Invalid expectedComment or expectedNano'];
        }

        $limit = max(1, min(50, $limit));
        $url = $this->apiBaseUrl . '/transactions?account=' . rawurlencode($this->vaultAddress)
            . '&limit=' . $limit . '&sort=desc';

        $headers = [
            'Accept: application/json',
            'User-Agent: NaiWorld-TonVaultVerifier/1.0 (+https://neoai.world)',
        ];
        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if (!is_string($raw) || $httpCode !== 200) {
            return [
                'ok'    => false,
                'paid'  => false,
                'error' => 'Toncenter v3 HTTP ' . $httpCode . ($err !== '' ? ': ' . $err : ''),
            ];
        }

        $data = json_decode($raw, true);
        $txList = $data['transactions'] ?? [];
        if (!is_array($txList)) {
            return ['ok' => false, 'paid' => false, 'error' => 'Malformed Toncenter v3 response'];
        }

        foreach ($txList as $tx) {
            if (!is_array($tx)) {
                continue;
            }
            $desc = $tx['description'] ?? [];
            if (($desc['aborted'] ?? true) !== false) {
                continue;
            }
            $computeExit = $desc['compute_ph']['exit_code'] ?? null;
            if ($computeExit !== null && (int)$computeExit !== 0) {
                continue;
            }

            $inMsg = $tx['in_msg'] ?? null;
            if (!is_array($inMsg)) {
                continue;
            }

            $valueNano = isset($inMsg['value']) ? (int)$inMsg['value'] : 0;
            if ($valueNano < $expectedNano) {
                continue;
            }

            $comment = trim((string)($inMsg['message_content']['decoded']['comment'] ?? ''));
            if ($comment !== '' && hash_equals($expectedComment, $comment)) {
                return [
                    'ok'          => true,
                    'paid'        => true,
                    'tx_hash'     => (string)($tx['hash'] ?? ''),
                    'lt'          => (string)($tx['lt'] ?? ''),
                    'amount_nano' => $valueNano,
                    'sender'      => (string)($inMsg['source'] ?? ''),
                    'utime'       => isset($tx['now']) ? (int)$tx['now'] : 0,
                ];
            }
        }

        return ['ok' => true, 'paid' => false];
    }
}
