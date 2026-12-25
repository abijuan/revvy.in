<?php

function revvy_to_bool($val, int $stock): bool {
    if (is_bool($val)) {
        return $val;
    }
    if (is_string($val)) {
        return in_array(strtolower(trim($val)), ['true', '1', 'yes', 'in stock', 'in_stock'], true);
    }
    return $stock > 0;
}

function revvy_normalize_product(array $raw, int $idx, bool $fromDb = false): array {
    $stock = (int)($raw['stock'] ?? 0);
    $price = (float)($raw['price'] ?? 0);
    $oldPriceRaw = $raw['old_price'] ?? null;
    $oldPrice = ($oldPriceRaw !== null && $oldPriceRaw !== '' && $oldPriceRaw !== 'null') ? (float)$oldPriceRaw : null;

    $inStock = array_key_exists('stock', $raw) && $raw['stock'] !== null
        ? ($stock > 0)
        : revvy_to_bool($raw['in_stock'] ?? null, $stock);

    $imagePath = trim((string)($raw['image_path'] ?? ($raw['image'] ?? '')));
    if ($fromDb && $imagePath !== '' && strpos($imagePath, 'http') !== 0 && strpos($imagePath, '../') !== 0) {
        $imagePath = '../' . ltrim($imagePath, '/');
    }

    return [
        'id' => $raw['id'] ?? ($raw['product_id'] ?? $idx),
        'name' => trim((string)($raw['name'] ?? ($raw['product_name'] ?? 'Unnamed Model'))),
        'brand' => trim((string)($raw['brand'] ?? '')),
        'model' => trim((string)($raw['model'] ?? ($raw['name'] ?? ($raw['product_name'] ?? '')))),
        'scale' => trim((string)($raw['scale'] ?? '')),
        'price' => $price,
        'old_price' => $oldPrice,
        'category' => trim((string)($raw['category'] ?? '')),
        'color' => trim((string)($raw['color'] ?? '')),
        'stock' => $stock,
        'in_stock' => $inStock,
        'image_path' => $imagePath,
        'description' => trim((string)($raw['description'] ?? '')),
        'from_db' => $fromDb,
    ];
}

function load_catalog(string $path): array {
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException("Catalog file not found at: $path");
    }

    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $rows = [];

    if ($ext === 'csv') {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV catalog: $path");
        }
        $headers = fgetcsv($handle);
        if (is_array($headers)) {
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) === count($headers)) {
                    $rows[] = array_combine($headers, $row);
                }
            }
        }
        fclose($handle);
    } else {
        $rawJson = file_get_contents($path);
        $decoded = json_decode((string)$rawJson, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Catalog JSON must be an array of product objects.");
        }
        $rows = $decoded;
    }

    $products = [];
    foreach ($rows as $i => $row) {
        if (is_array($row)) {
            $products[] = revvy_normalize_product($row, $i + 1, false);
        }
    }
    return $products;
}

function load_catalog_from_db(mysqli $conn, string $fallbackPath = ''): array {
    $products = [];
    try {
        $res = $conn->query("SELECT product_id, product_name, brand, category, scale, price, old_price, description, image, stock FROM products WHERE status = 'active' ORDER BY is_featured DESC, created_at DESC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $products[] = revvy_normalize_product($row, (int)$row['product_id'], true);
            }
        }
    } catch (Throwable $e) {
        $products = [];
    }

    if (empty($products) && $fallbackPath !== '' && is_file($fallbackPath)) {
        return load_catalog($fallbackPath);
    }
    return $products;
}

function load_listings(string $path): array {
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return [];
    }
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function load_listings_from_db(mysqli $conn): array {
    $listings = [];
    try {
        $res = $conn->query("SELECT listing_id, listing_type, title, brand, scale, color, item_condition, packaging, price, city, description, image_path FROM market_listings WHERE status = 'active' ORDER BY created_at DESC LIMIT 50");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $listings[] = $row;
            }
        }
    } catch (Throwable $e) {
        return [];
    }
    return $listings;
}

function search_listings(array $listings, string $query = ''): array {
    if (empty($listings)) {
        return [];
    }
    $q = strtolower(trim($query));
    if ($q === '') {
        return array_slice($listings, 0, 5);
    }
    $matches = array_filter($listings, static function (array $item) use ($q): bool {
        $haystack = strtolower(
            ($item['title'] ?? '') . ' ' . ($item['brand'] ?? '') . ' ' . ($item['description'] ?? '')
        );
        return strpos($haystack, $q) !== false;
    });
    return array_slice(array_values($matches), 0, 5);
}

function catalog_metadata(array $products): array {
    $brands = [];
    $categories = [];
    $scales = [];
    $colors = [];

    foreach ($products as $p) {
        if ($p['brand'] !== '') $brands[$p['brand']] = true;
        if ($p['category'] !== '') $categories[$p['category']] = true;
        if ($p['scale'] !== '') $scales[$p['scale']] = true;
        if ($p['color'] !== '') $colors[$p['color']] = true;
    }

    $b = array_keys($brands); sort($b);
    $c = array_keys($categories); sort($c);
    $s = array_keys($scales); sort($s);
    $cl = array_keys($colors); sort($cl);

    return [
        'brands' => $b,
        'categories' => $c,
        'scales' => $s,
        'colors' => $cl,
    ];
}

function revvy_tokenize(string $text): array {
    $parts = preg_split('/[^a-z0-9:]+/', strtolower($text)) ?: [];
    return array_values(array_filter($parts, static fn(string $t): bool => strlen($t) >= 2));
}

function revvy_score_product(array $product, array $tokens): int {
    if (empty($tokens)) {
        return 1;
    }
    $name = strtolower($product['name']);
    $model = strtolower($product['model']);
    $brand = strtolower($product['brand']);
    $category = strtolower($product['category']);
    $haystack = strtolower(implode(' ', [
        $product['name'],
        $product['brand'],
        $product['model'],
        $product['category'],
        $product['color'],
        $product['scale'],
        $product['description'],
    ]));

    $score = 0;
    foreach ($tokens as $tok) {
        if (strpos($name, $tok) !== false || strpos($model, $tok) !== false) {
            $score += 3;
        } elseif (strpos($brand, $tok) !== false || strpos($category, $tok) !== false) {
            $score += 2;
        } elseif (strpos($haystack, $tok) !== false) {
            $score += 1;
        }
    }
    return $score;
}

function search_catalog(array $products, array $filters = [], int $limit = 8): array {
    $compareTerms = $filters['compare_terms'] ?? [];
    if (is_array($compareTerms) && count($compareTerms) >= 2) {
        $combined = [];
        $seenIds = [];
        foreach (array_slice($compareTerms, 0, 4) as $term) {
            $subFilters = $filters;
            $subFilters['compare_terms'] = [];
            $subFilters['query'] = (string)$term;
            foreach (search_catalog($products, $subFilters, 3) as $item) {
                if (!isset($seenIds[$item['id']])) {
                    $seenIds[$item['id']] = true;
                    $combined[] = $item;
                }
            }
        }
        if (!empty($combined)) {
            return array_slice($combined, 0, $limit);
        }
    }

    $brandF = strtolower(trim((string)($filters['brand'] ?? '')));
    $scaleF = strtolower(trim((string)($filters['scale'] ?? '')));
    $categoryF = strtolower(trim((string)($filters['category'] ?? '')));
    $colorF = strtolower(trim((string)($filters['color'] ?? '')));
    $minPrice = isset($filters['min_price']) && $filters['min_price'] !== '' ? (float)$filters['min_price'] : null;
    $maxPrice = isset($filters['max_price']) && $filters['max_price'] !== '' ? (float)$filters['max_price'] : null;
    $inStock = array_key_exists('in_stock', $filters) && is_bool($filters['in_stock']) ? $filters['in_stock'] : null;
    $query = trim((string)($filters['query'] ?? ''));
    $tokens = revvy_tokenize($query);

    $scored = [];
    foreach ($products as $p) {
        if ($brandF !== '' && strpos(strtolower($p['brand']), $brandF) === false) continue;
        if ($scaleF !== '' && strpos(strtolower($p['scale']), $scaleF) === false) continue;
        if ($categoryF !== '' && strpos(strtolower($p['category']), $categoryF) === false && strpos(strtolower($p['description']), $categoryF) === false) continue;
        if ($colorF !== '' && strpos(strtolower($p['color']), $colorF) === false && strpos(strtolower($p['description']), $colorF) === false) continue;
        if ($minPrice !== null && $p['price'] < $minPrice) continue;
        if ($maxPrice !== null && $p['price'] > $maxPrice) continue;
        if ($inStock === true && !$p['in_stock']) continue;
        if ($inStock === false && $p['in_stock']) continue;

        $score = revvy_score_product($p, $tokens);
        if (!empty($tokens) && $score === 0) continue;

        $scored[] = ['score' => $score, 'product' => $p];
    }

    usort($scored, static function (array $a, array $b): int {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        if ($a['product']['in_stock'] !== $b['product']['in_stock']) {
            return (int)$b['product']['in_stock'] <=> (int)$a['product']['in_stock'];
        }
        return $a['product']['price'] <=> $b['product']['price'];
    });

    return array_map(static fn(array $row): array => $row['product'], array_slice($scored, 0, $limit));
}
