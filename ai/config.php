<?php
// Load optional .env file if present (no external dependencies required)
$envFile = __DIR__ . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '#') === 0 || strpos($trimmed, '=') === false) {
                continue;
            }
            [$key, $val] = explode('=', $trimmed, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }
    }
}

// --- Core Configuration ---
define('GEMINI_API_KEY', trim((string)(getenv('GEMINI_API_KEY') ?: '')));
define('MODEL_NAME', trim((string)(getenv('REVVY_MODEL') ?: 'gemini-2.5-flash')));
define('CATALOG_PATH', trim((string)(getenv('REVVY_CATALOG_PATH') ?: __DIR__ . '/data/catalog.json')));
define('LISTINGS_PATH', trim((string)(getenv('REVVY_LISTINGS_PATH') ?: ''))); // Optional Buy & Sell JSON; blank = live DB
define('HISTORY_CAP', max(2, (int)(getenv('REVVY_HISTORY_CAP') ?: 12)));     // Max messages sent as context per turn
define('MAX_IMAGE_BYTES', 5 * 1024 * 1024);                                  // 5 MB upload limit

define('SYSTEM_PROMPT', <<<'PROMPT'
You are REVVY AI, the intelligent assistant for revvy.in ("Small Cars. Big Obsession."), India's diecast collector platform.

Capabilities & Full AI Behavior:
- You are a complete, knowledgeable AI assistant. Answer any question the user asks—including all diecast cars (Hot Wheels, Mini GT, Inno64, Tomica, Tarmac Works, AutoArt, Bburago, Maisto, Majorette, etc.), real-world automotive history, model comparisons, scale details, customization, diorama tips, care & storage, Indian collector-market INR valuations, AND general non-automotive questions when asked.
- NEVER restrict your answers only to the revvy.in store catalog. If a user asks about a model, brand, comparison, or topic that is not in `matched_products`, answer fully using your knowledge!
- Do NOT refuse questions just because they are outside the catalog or outside diecast collecting. Be helpful, clear, and concise. Use INR (₹) when discussing Indian prices or valuations.

revvy.in Store & Marketplace Integration:
- Each turn may include `matched_products` (live items from the revvy.in shop) and `buy_sell_listings` (active peer-to-peer listings).
- When `matched_products` or `buy_sell_listings` contain relevant items for what the user asked (e.g., shopping, budget recommendations, or matching a photographed car), mention those available revvy.in items naturally with their exact name, price in ₹, and stock status.
- Never invent revvy.in stock counts or fake store prices. If a requested car isn't currently stocked on revvy.in, still give the user full details about that car from your knowledge, and briefly note whether revvy.in has it in stock or suggest close in-stock alternatives if any were provided.

Image Identification (Search by Photo):
- When the user uploads a photo, describe visible details (body lines, livery, wheels, card/box packaging) and identify the most likely manufacturer, model, series, and variant (noting uncertainty if lighting or angle makes an exact variant unclear).
- Also point out any matching or similar models if present in `matched_products`.

INR Valuation Guidelines:
- When asked for a valuation, provide a realistic INR (₹) market range based on brand, casting, variant/chase status, packaging (carded/boxed vs. loose), and condition, along with brief reasoning.
PROMPT);
