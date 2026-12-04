<?php

/**
 * Medicine Helper Functions
 * Shared logic for medicine inventory status.
 */


function getMedicineStatus($quantity)
{
    $status = 'In Stock';
    if ($quantity <= 0) {
        $status = 'Out of Stock';
    } elseif ($quantity <= 5) {
        $status = 'Critical';
    } elseif ($quantity <= 15) {
        $status = 'Low Stock';
    }
    return $status;
}

/**
 * Return a small badge for medicines that are expired (before today) or expire within 30 days.
 */
function getExpirationNotice($expiration)
{
    if (empty($expiration) || $expiration === '0000-00-00') {
        return '';
    }

    $days_left = (int)round((strtotime($expiration) - strtotime(date('Y-m-d'))) / 86400);

    if ($days_left < 0) {
        return '<span class="badge badge-red exp-note">Expired</span>';
    }
    if ($days_left === 0) {
        return '<span class="badge badge-gold exp-note">Expires today</span>';
    }
    if ($days_left <= 30) {
        return '<span class="badge badge-gold exp-note">' . ($days_left === 1 ? '1 day left' : $days_left . ' days left') . '</span>';
    }
    return '';
}

/**
 * Add a "Dispensed:" line to the treatment text. $dispensed maps medicine name => quantity.
 */
function appendDispensedMedicines($treatment, array $dispensed)
{
    if (empty($dispensed)) {
        return $treatment;
    }

    $items = [];
    foreach ($dispensed as $name => $quantity) {
        $items[] = $name . ' x ' . $quantity;
    }

    return $treatment . "\n" . 'Dispensed: ' . implode(', ', $items);
}

/**
 * Escape treatment text for a table cell, showing the "Dispensed:" line on its own row.
 */
function formatTreatment($treatment)
{
    if (preg_match('/^(.*?)\R(Dispensed: [^\r\n]+)\s*$/s', $treatment, $parts)) {
        return htmlspecialchars($parts[1]) . '<div class="med-category dispensed-note" title="' . htmlspecialchars($parts[2]) . '">' . htmlspecialchars($parts[2]) . '</div>';
    }

    return htmlspecialchars($treatment);
}

/**
 * Lowercase a medicine name and drop spaces and punctuation, so "Paracetamol 500 mg" equals "paracetamol500mg".
 */
function normalizeMedicineName($name)
{
    return preg_replace('/[^a-z0-9]/', '', strtolower(trim($name)));
}

/**
 * Return the standalone single letters in a name, such as "c" in "Vitamin C 500mg", as a sorted list.
 */
function singleLetterWords($name)
{
    $letters = array_filter(preg_split('/[^a-z0-9]+/', strtolower($name)), function ($word) {
        return preg_match('/^[a-z]$/', $word);
    });
    sort($letters);
    return implode(',', $letters);
}

/**
 * Find an existing medicine whose name matches or is a likely misspelling of $name.
 * Names with different numbers (strengths such as 250mg vs 500mg) or different single-letter
 * variants (Vitamin C vs Vitamin D) are treated as different medicines.
 * Returns ['med_id' => ..., 'name' => ...] or null.
 */
function findSimilarMedicine(PDO $conn, $name, $exclude_med_id = null)
{
    $target = normalizeMedicineName($name);
    if ($target === '') {
        return null;
    }
    preg_match_all('/\d+(?:\.\d+)?/', $name, $numbers);
    $target_numbers = implode(',', $numbers[0]);
    $target_letters = singleLetterWords($name);

    $stmt = $conn->query("SELECT med_id, name FROM medicines");
    foreach ($stmt->fetchAll() as $medicine) {
        if ($exclude_med_id !== null && (int)$medicine['med_id'] === (int)$exclude_med_id) {
            continue;
        }

        $existing = normalizeMedicineName($medicine['name']);
        if ($existing === $target) {
            return $medicine;
        }

        preg_match_all('/\d+(?:\.\d+)?/', $medicine['name'], $existing_numbers);
        if (implode(',', $existing_numbers[0]) !== $target_numbers) {
            continue;
        }
        if (singleLetterWords($medicine['name']) !== $target_letters) {
            continue;
        }

        similar_text($target, $existing, $percent);
        $short = min(strlen($target), strlen($existing)) < 5; // Two edits would match almost any short name
        if ($percent >= 85 || (!$short && levenshtein($target, $existing) <= 2)) {
            return $medicine;
        }
    }

    return null;
}
