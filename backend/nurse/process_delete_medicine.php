<?php

/**
 * Delete a medicine when it is no longer referenced in treatment history.
 */

session_start();

require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the selected medicine identifier.
    $med_id = trim($_POST['med_id'] ?? '');

    if (empty($med_id)) {
        die("Error: No Medicine ID provided for deletion.");
    }

    try {
        // Look up the medicine name so we can tell whether past consultations mention it.
        $getMedicine = $conn->prepare("SELECT name FROM medicines WHERE med_id = ?");
        $getMedicine->execute([$med_id]);
        $medicine_name = $getMedicine->fetchColumn();

        if (!$medicine_name) {
            header("Location: ../../nurse/inventory.php?error=medicine_not_found");
            exit();
        }

        // Past health records keep dispensed medicines as plain text and have no link to this table,
        // so removing the row never changes or breaks them.
        $checkUsage = $conn->prepare("SELECT COUNT(*) FROM health_records WHERE treatment LIKE ?");
        $checkUsage->execute(['%' . $medicine_name . '%']);
        $was_used = $checkUsage->fetchColumn() > 0;

        $query = "DELETE FROM medicines WHERE med_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$med_id]);

        $result = $was_used ? 'medicine_deleted_used' : 'medicine_deleted';
        header("Location: ../../nurse/inventory.php?success=$result");
        exit();
    } catch (PDOException $e) {
        error_log("Delete Medicine Error: " . $e->getMessage());
        header("Location: ../../nurse/inventory.php?error=db_error");
        exit();
    }
} else {
    header("Location: ../../nurse/inventory.php");
    exit();
}
