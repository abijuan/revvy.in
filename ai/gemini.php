<?php

class RevvyApiException extends RuntimeException {
    public int $statusCode;

    public function __construct(string $message, int $statusCode = 500) {
        parent::__construct($message);
        $this->statusCode = $statusCode;
    }
}

function revvy_call_gemini(array $payload): string {
    if (GEMINI_API_KEY === '') {
        throw new RevvyApiException(
            'GEMINI_API_KEY is not configured. Set it in your environment or .env file and restart the server.',
            503
        );
    }
    if (!function_exists('curl_init')) {
        throw new RevvyApiException('PHP cURL extension is required to contact the Gemini API.', 500);
    }

    $url = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        rawurlencode(MODEL_NAME),
        rawurlencode(GEMINI_API_KEY)
    );

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $rawResponse = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResponse === false) {
        throw new RevvyApiException("Network error contacting Gemini API: $curlErr", 502);
    }

    $decoded = json_decode($rawResponse, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $apiMsg = $decoded['error']['message'] ?? "HTTP $httpCode from Gemini API.";
        throw new RevvyApiException("Gemini API error ($httpCode): $apiMsg", 502);
    }

    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    return trim((string)$text);
}

function revvy_clean_filters(array $raw): array {
    $cleaned = [];
    foreach (['query', 'brand', 'scale', 'category', 'color'] as $key) {
        if (isset($raw[$key]) && is_string($raw[$key]) && trim($raw[$key]) !== '') {
            $cleaned[$key] = trim($raw[$key]);
        }
    }
    foreach (['min_price', 'max_price'] as $numKey) {
        if (isset($raw[$numKey]) && $raw[$numKey] !== '' && is_numeric($raw[$numKey])) {
            $cleaned[$numKey] = (float)$raw[$numKey];
        }
    }
    if (isset($raw['in_stock']) && is_bool($raw['in_stock'])) {
        $cleaned['in_stock'] = $raw['in_stock'];
    }
    if (isset($raw['compare_terms']) && is_array($raw['compare_terms'])) {
        $terms = array_values(array_filter(array_map(
            static fn($t): string => trim((string)$t),
            $raw['compare_terms']
        )));
        if (!empty($terms)) {
            $cleaned['compare_terms'] = $terms;
        }
    }
    return $cleaned;
}

function revvy_append_image_parts(array &$parts, array $images): void {
    foreach ($images as $img) {
        if (!empty($img['bytes']) && !empty($img['mime'])) {
            $parts[] = [
                'inlineData' => [
                    'mimeType' => (string)$img['mime'],
                    'data' => base64_encode((string)$img['bytes']),
                ],
            ];
        }
    }
}

function revvy_extract_plan(
    string $userMessage,
    array $history,
    array $metadata,
    array $images = []
): array {
    $recentLines = [];
    foreach (array_slice($history, -4) as $msg) {
        $recentLines[] = strtoupper($msg['role']) . ': ' . substr($msg['text'], 0, 300);
    }
    $recentContext = $recentLines ? implode("\n", $recentLines) : '(none)';
    $msgText = $userMessage !== '' ? $userMessage : 'Identify these diecast car photo(s) and find matches in the catalog.';
    $hasImages = !empty($images);

    $brands = json_encode($metadata['brands']);
    $categories = json_encode($metadata['categories']);
    $scales = json_encode($metadata['scales']);
    $colors = json_encode($metadata['colors']);

    $plannerPrompt = <<<PROMPT
Analyze the customer's diecast request and return ONLY a valid JSON object.

Available catalog metadata:
- Brands: $brands
- Categories: $categories
- Scales: $scales
- Colors: $colors

Recent conversation context:
$recentContext

Customer message: "$msgText"

Return JSON with this exact schema:
{
  "intent": "recommend | compare | nl_shop | search_by_photo | valuation | collector_qa | general_ai",
  "needs_catalog_search": false,
  "filters": {
    "query": "",
    "brand": "",
    "scale": "",
    "category": "",
    "color": "",
    "min_price": null,
    "max_price": null,
    "in_stock": null,
    "compare_terms": []
  },
  "identified_car": null
}

Rules:
- Set needs_catalog_search=true ONLY when the user is looking to buy/find/browse cars, asking for store recommendations/budget picks, comparing specific diecast models, or uploading photo(s).
- For natural language shopping (e.g. "black sports cars below 700 in stock"), set intent="nl_shop", needs_catalog_search=true, populate color, category, max_price, and in_stock=true; leave query empty unless a specific model/car name is mentioned.
- For comparisons (e.g. "compare these two models"), set intent="compare", needs_catalog_search=true, and set compare_terms to the specific model/brand names.
- For collector_qa (diecast history, scales, care, customization, real car trivia) or general_ai (any non-diecast or general question), set needs_catalog_search=false.
- If one or more images are attached, set intent to "search_by_photo" (or "valuation" if they specifically ask for price/worth/value), needs_catalog_search=true, populate identified_car with {"manufacturer", "model", "series", "variant", "color", "scale", "packaging", "condition", "confidence", "visible_features"}, and set filters.brand / filters.query / filters.color to check the catalog.
PROMPT;

    $parts = [['text' => $plannerPrompt]];
    revvy_append_image_parts($parts, $images);

    $rawJson = revvy_call_gemini([
        'contents' => [['role' => 'user', 'parts' => $parts]],
        'generationConfig' => [
            'temperature' => 0.1,
            'responseMimeType' => 'application/json',
        ],
    ]);

    $plan = json_decode($rawJson, true);
    if (!is_array($plan)) {
        return [
            'intent' => $hasImages ? 'search_by_photo' : 'recommend',
            'needs_catalog_search' => true,
            'filters' => ['query' => $userMessage],
            'identified_car' => null,
        ];
    }
    return $plan;
}

function revvy_handle_chat(
    string $userMessage,
    array $history,
    array $products,
    array $listings,
    array $images = [],
    array $referenceNotes = [],
    string $valuationDisclaimer = ''
): array {
    $metadata = catalog_metadata($products);
    $plan = revvy_extract_plan($userMessage, $history, $metadata, $images);

    $intent = (string)($plan['intent'] ?? 'collector_qa');
    $filters = revvy_clean_filters(is_array($plan['filters'] ?? null) ? $plan['filters'] : []);
    $identifiedCar = $plan['identified_car'] ?? null;
    $needsSearch = !empty($plan['needs_catalog_search']) || in_array(
        $intent,
        ['recommend', 'nl_shop', 'search_by_photo'],
        true
    );

    $matchedProducts = [];
    $exactMatch = true;

    if ($needsSearch) {
        $matchedProducts = search_catalog($products, $filters, 8);
        if (empty($matchedProducts) && (isset($filters['query']) || isset($filters['brand']) || isset($filters['category']))) {
            $exactMatch = false;
            $broadFilters = array_intersect_key(
                $filters,
                array_flip(['brand', 'category', 'scale', 'max_price', 'in_stock'])
            );
            if (!empty($broadFilters)) {
                $matchedProducts = search_catalog($products, $broadFilters, 4);
            }
            if (empty($matchedProducts) && isset($filters['brand'])) {
                $matchedProducts = search_catalog($products, ['brand' => $filters['brand']], 4);
            }
        }
    }

    $matchedListings = !empty($listings) ? search_listings($listings, (string)($filters['query'] ?? '')) : [];

    $groundingContext = [
        'intent' => $intent,
        'filters_applied' => $filters,
        'exact_catalog_match' => $exactMatch,
        'identified_car_from_image' => $identifiedCar,
        'matched_products' => $matchedProducts,
        'buy_sell_listings' => $matchedListings,
        'admin_reference_notes' => $referenceNotes,
        'valuation_disclaimer' => $valuationDisclaimer,
    ];

    $contents = [];
    foreach (array_slice($history, -HISTORY_CAP) as $msg) {
        $contents[] = [
            'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $msg['text']]],
        ];
    }

    $promptText = $userMessage !== '' ? $userMessage : 'Please identify the diecast car(s) in these photo(s) and check the revvy.in catalog.';
    $hasAdminRefs = !empty($referenceNotes) || trim($valuationDisclaimer) !== '';
    if ($needsSearch || !empty($matchedProducts) || !empty($matchedListings) || $identifiedCar !== null || $hasAdminRefs) {
        $promptText .= "\n\nrevvy.in store, marketplace & admin reference context (JSON):\n"
            . json_encode($groundingContext, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
    if (!empty($referenceNotes)) {
        $promptText .= "\n\nIMPORTANT VALUATION RULE: If the user asks about the value, price, or worth of a car that matches (or closely matches) any entry in admin_reference_notes above, prioritize and cite that admin INR range (est_min_inr to est_max_inr) and packaging/notes in your answer.";
    }
    if (trim($valuationDisclaimer) !== '') {
        $promptText .= "\n\nWhen giving any valuation or price estimate, clearly note: " . trim($valuationDisclaimer);
    }

    $userParts = [['text' => $promptText]];
    revvy_append_image_parts($userParts, $images);

    $contents[] = ['role' => 'user', 'parts' => $userParts];

    $replyText = revvy_call_gemini([
        'systemInstruction' => ['parts' => [['text' => SYSTEM_PROMPT]]],
        'contents' => $contents,
        'generationConfig' => ['temperature' => 0.4],
    ]);

    if ($replyText === '') {
        $replyText = "I couldn't generate a response right now. Please try rephrasing your diecast question.";
    }

    return [
        'reply' => $replyText,
        'products' => $matchedProducts,
        'filters' => $filters,
        'identified_car' => $identifiedCar,
        'intent' => $intent,
    ];
}
