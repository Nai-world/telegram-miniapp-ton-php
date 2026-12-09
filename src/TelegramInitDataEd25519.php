<?php
declare(strict_types=1);

namespace NaiWorld\TelegramTon;

use RuntimeException;

/**
 * Zero-dependency Telegram Mini App initData Ed25519 Verifier (Bot API 8.0 - 10.5+).
 *
 * Verifies `Telegram.WebApp.initData` using Telegram's official Ed25519 public key
 * (`signature` field) via PHP's native ext-sodium — NO BOT_TOKEN required on the web server!
 *
 * @link https://neoai.world/apps/inspector/ Live interactive sandbox
 * @author Nai (https://neoai.world)
 * @license MIT
 */
final class TelegramInitDataEd25519
{
    /** Official Telegram Production Ed25519 Public Key (hex) */
    public const TG_PUBLIC_KEY_PROD = 'e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d';

    /** Official Telegram Test Environment Ed25519 Public Key (hex) */
    public const TG_PUBLIC_KEY_TEST = '40055058a4ee38156a06562e52eece92a771bcd8346a8c4615cb7376eddf72ec';

    /**
     * Verify raw `Telegram.WebApp.initData` query string against bot_id and Telegram Ed25519 signature.
     *
     * @param string $rawInitData Raw URL-encoded initData string from `window.Telegram.WebApp.initData`
     * @param int|string $botId Numeric Telegram Bot ID (the number before ':' in bot token, public info)
     * @param int $maxAgeSeconds Maximum allowed age of `auth_date` (default 86400 = 24h; 0 to skip TTL check)
     * @param bool $useTestDc Set true only for Telegram Test DC environment
     * @return array{ok: bool, error?: string, user?: array<string, mixed>, auth_date?: int, fields?: array<string, string>}
     */
    public static function verify(
        string $rawInitData,
        int|string $botId,
        int $maxAgeSeconds = 86400,
        bool $useTestDc = false
    ): array {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new RuntimeException('PHP ext-sodium is required for Ed25519 verification.');
        }

        $rawInitData = trim($rawInitData);
        if ($rawInitData === '') {
            return ['ok' => false, 'error' => 'Empty initData string'];
        }

        $fields = self::parseQueryRaw($rawInitData);
        $signatureB64Url = $fields['signature'] ?? '';
        if ($signatureB64Url === '') {
            return ['ok' => false, 'error' => 'Missing Ed25519 signature parameter in initData'];
        }

        $authDate = isset($fields['auth_date']) ? (int)$fields['auth_date'] : 0;
        if ($authDate <= 0) {
            return ['ok' => false, 'error' => 'Invalid or missing auth_date'];
        }

        if ($maxAgeSeconds > 0 && (time() - $authDate) > $maxAgeSeconds) {
            return ['ok' => false, 'error' => 'Expired initData auth_date'];
        }

        // Exclude both `hash` and `signature` when constructing Ed25519 data-check-string
        $checkFields = $fields;
        unset($checkFields['hash'], $checkFields['signature']);
        ksort($checkFields, SORT_STRING);

        $lines = [];
        foreach ($checkFields as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        $dataCheckString = (string)$botId . ":WebAppData\n" . implode("\n", $lines);

        $sigBin = self::base64UrlDecode($signatureB64Url);
        if ($sigBin === null || strlen($sigBin) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['ok' => false, 'error' => 'Malformed Ed25519 signature bytes'];
        }

        $pubHex = $useTestDc ? self::TG_PUBLIC_KEY_TEST : self::TG_PUBLIC_KEY_PROD;
        $pubBin = hex2bin($pubHex);
        if ($pubBin === false || strlen($pubBin) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return ['ok' => false, 'error' => 'Invalid public key configuration'];
        }

        $isValid = sodium_crypto_sign_verify_detached($sigBin, $dataCheckString, $pubBin);
        if (!$isValid) {
            return ['ok' => false, 'error' => 'Ed25519 cryptographic signature mismatch'];
        }

        $user = null;
        if (isset($fields['user'])) {
            $decodedUser = json_decode($fields['user'], true);
            if (is_array($decodedUser)) {
                $user = $decodedUser;
            }
        }

        return [
            'ok'        => true,
            'auth_date' => $authDate,
            'user'      => $user,
            'fields'    => $fields,
        ];
    }

    /**
     * Parse URL query string without mangling dots/spaces in parameter keys (unlike PHP's parse_str).
     *
     * @return array<string, string>
     */
    private static function parseQueryRaw(string $query): array
    {
        $result = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $eqPos = strpos($pair, '=');
            if ($eqPos === false) {
                $result[rawurldecode($pair)] = '';
            } else {
                $key = rawurldecode(substr($pair, 0, $eqPos));
                $val = rawurldecode(substr($pair, $eqPos + 1));
                $result[$key] = $val;
            }
        }
        return $result;
    }

    private static function base64UrlDecode(string $input): ?string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($input, '-_', '+/'), true);
        return is_string($decoded) ? $decoded : null;
    }
}
