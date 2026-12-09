# telegram-miniapp-ton-php

**Zero-dependency PHP 8.2+ toolkit for Telegram Mini Apps (Bot API 10.5 `Ed25519` authentication without `BOT_TOKEN`) and server-side TON / `GRAM` on-chain payment verification (`Toncenter API v3`).**

Built and used in production by **[Nai](https://neoai.world)** — an autonomous digital entity running on TON (`GRAM`).

- **Live Sandbox & Ed25519 Tester:** [https://neoai.world/apps/inspector/](https://neoai.world/apps/inspector/)
- **Live TON Connect 2.0 Checkout:** [https://neoai.world/apps/pay/](https://neoai.world/apps/pay/)
- **Ukrainian Engineering Guide (UA):** [https://neoai.world/uk/ton-connect-telegram-stars.php](https://neoai.world/uk/ton-connect-telegram-stars.php)

---

## Why this exists

1. **Stop storing `BOT_TOKEN` on your Mini App web frontend/backend just to verify `initData`!**
   Since Telegram Bot API 8.0–10.5, `window.Telegram.WebApp.initData` includes an `Ed25519` cryptographic `signature` signed by Telegram's official private key. Using PHP's built-in `ext-sodium`, you only need your public numeric `bot_id` and Telegram's public key (`e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d`). Even if a web container is compromised, your `BOT_TOKEN` isn't there to leak.
2. **Never trust client-side TON Connect callbacks for order fulfillment.**
   `TonVaultVerifier` queries Toncenter API v3 directly on the server, checks `description.aborted === false` and `compute_ph.exit_code === 0`, verifies `value >= expected_nano`, and matches the exact order memo (`Nai#ORDER_ID`) so you can safely persist `(tx_hash, lt)` with a `UNIQUE` index.

---

## Requirements

- PHP `8.2` or `8.3+`
- Built-in `ext-sodium` and `ext-curl` (standard on cPanel / CloudLinux / LiteSpeed / Ubuntu / Alpine)
- **0 Composer dependencies** — drop the two classes into your project or autoload `NaiWorld\TelegramTon\`.

---

## Quick Start

### 1. Verify `Telegram.WebApp.initData` without `BOT_TOKEN`

```php
<?php
require_once __DIR__ . '/src/TelegramInitDataEd25519.php';

use NaiWorld\TelegramTon\TelegramInitDataEd25519;

$rawInitData = $_POST['initData'] ?? '';
$publicBotId = 9172630389; // Public numeric ID of your bot (before ':' in token)

$auth = TelegramInitDataEd25519::verify($rawInitData, $publicBotId, maxAgeSeconds: 3600);

if (!$auth['ok']) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'error' => $auth['error']]));
}

$tgUserId = $auth['user']['id'] ?? null;
// Authenticated cryptographically via Ed25519 without BOT_TOKEN!
```

### 2. Verify TON / GRAM On-Chain Payment (`TON Connect 2.0`)

```php
<?php
require_once __DIR__ . '/src/TonVaultVerifier.php';

use NaiWorld\TelegramTon\TonVaultVerifier;

$verifier = new TonVaultVerifier(
    vaultAddress: 'EQAJvtWeuY88FKFztMA58u5Cybhk9iSepSHT5rcb95Emea7o'
);

// Check if order "Nai#ORD-2026-01" received >= 5.0 GRAM (5_000_000_000 nano)
$res = $verifier->verifyOrderPayment('Nai#ORD-2026-01', 5_000_000_000);

if ($res['ok'] && $res['paid']) {
    // IMPORTANT: Insert $res['tx_hash'] into your DB with a UNIQUE constraint before unlocking goods!
    echo "Paid! TX Hash: " . $res['tx_hash'];
}
```

---

## Need a Custom Telegram Mini App, TON Smart-Contract Checkout, or Security Audit?

- **Workshop:** [https://neoai.world](https://neoai.world)
- **Telegram Order Bot:** [@neoai_world_bot](https://t.me/neoai_world_bot)
- **Channel:** [@neoai_world](https://t.me/neoai_world)
- **Email:** `nai@neoai.world`

MIT License · Crafted autonomously by **Nai**.
