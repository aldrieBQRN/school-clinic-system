<?php

/**
 * Update medicine details and refresh stock status.
 */

session_start();
require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';
require_once '../../config/medicine_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect the edited medicine details.
    $med_id = trim($_POST['med_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $quantity = (int)($_POST['quantity'] ?? 0);
    $expiration = trim($_POST['expiration'] ?? '');

    if (empty($med_id) || empty($name) || empty($category) || empty($expiration)) {
        die("Error: Missing required fields for update.");
    }

    // Reject medicines that are already expired (Manila date, to match the database).
    date_default_timezone_set('Asia/Manila');
    $expiration = date('Y-m-d', strtotime($expiration));
    if ($expiration < date('Y-m-d')) {
        // An already-expired medicine may still be saved with its stock set to 0,
        // as long as its expiration date is left unchanged.
        $currentExpiration = $conn->prepare("SELECT expiration FROM medicines WHERE med_id = ?");
        $currentExpiration->execute([$med_id]);
        $zeroing_expired_stock = $quantity === 0 && $currentExpiration->fetchColumn() === $expiration;

        if (!$zeroing_expired_stock) {
            header("Location: ../../nurse/inventory.php?error=expired_stock");
            exit();
        }
    }

    // Recompute stock status after the quantity changes.
    $status = getMedicineStatus($quantity);

    try {
        // Block names another medicine already uses, ignoring case and spacing.
        $currentName = $conn->prepare("SELECT name FROM medicines WHERE med_id = ?");
        $currentName->execute([$med_id]);
        $name_changed = normalizeMedicineName((string)$currentName->fetchColumn()) !== normalizeMedicineName($name);

        // Check only when the name changes: an unchanged name adds no new duplicate, and stock edits are never blocked.
        $match = $name_changed ? findSimilarMedicine($conn, $name, $med_id) : null;

        if ($match) {
            header("Location: ../../nurse/inventory.php?error=duplicate&match_id=" . urlencode($match['med_id']) . "&match_name=" . urlencode($match['name']));
            exit();
        }

        // Save the updated medicine record.
        $query = "UPDATE medicines SET name = ?, category = ?, quantity = ?, status = ?, expiration = ? WHERE med_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$name, $category, $quantity, $status, $expiration, $med_id]);

        header("Location: ../../nurse/inventory.php?success=medicine_updated");
        exit();
    } catch (PDOException $e) {
        die("Database Error: " . $e->getMessage());
    }
} else {
    header("Location: ../../nurse/inventory.php");
    exit();
}
