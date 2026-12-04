<?php

/**
 * Finalize a visit, create the health record, and update dispensed medicine stock.
 */

session_start();
require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';
require_once '../../config/medicine_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect the visit outcome details and any dispensed medicines.
    $visit_id = $_POST['visit_id'] ?? '';
    $student_id = $_POST['student_id'] ?? '';
    $diagnosis = trim($_POST['diagnosis'] ?? '');
    $treatment = trim($_POST['treatment'] ?? '');
    $medicine_ids = $_POST['medicine_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];

    if (empty($visit_id) || empty($student_id) || empty($diagnosis) || empty($treatment)) {
        die("Error: Missing required fields.");
    }

    try {
        // Update all related tables in a single transaction.
        $conn->beginTransaction();

        // Lock the visit so it can only be finalized once (double click, back button, second tab).
        $stmtActive = $conn->prepare("SELECT status FROM visits WHERE visit_id = ? AND student_id = ? FOR UPDATE");
        $stmtActive->execute([$visit_id, $student_id]);

        if ($stmtActive->fetchColumn() !== 'Active') {
            $conn->rollBack();
            header("Location: ../../nurse/visits.php?error=not_active");
            exit();
        }

        // Mark the visit as completed in the queue.
        $stmtVisit = $conn->prepare("UPDATE visits SET status = 'Completed' WHERE visit_id = ?");
        $stmtVisit->execute([$visit_id]);

        // Deduct any dispensed medicine and lock rows to avoid race conditions.
        $dispensed = [];
        if (!empty($medicine_ids)) {
            for ($i = 0; $i < count($medicine_ids); $i++) {
                $med_id = $medicine_ids[$i];
                $qty = (int)$quantities[$i];

                if (empty($med_id) || $qty <= 0) {
                    continue;
                }

                // Lock the stock row before checking availability and expiration.
                $stmtLock = $conn->prepare("SELECT name, quantity, (expiration < CURDATE()) AS is_expired FROM medicines WHERE med_id = ? FOR UPDATE");
                $stmtLock->execute([$med_id]);
                $medicine = $stmtLock->fetch();

                // The medicine may have been removed from inventory while the form was open.
                if (!$medicine) {
                    $conn->rollBack();
                    header("Location: ../../nurse/visits.php?error=medicine_unavailable");
                    exit();
                }

                // Never dispense expired stock; undo the whole consultation so the visit stays active.
                if ($medicine['is_expired']) {
                    $conn->rollBack();
                    header("Location: ../../nurse/visits.php?error=expired");
                    exit();
                }

                $currentQty = $medicine['quantity'];

                // Never dispense more than the available stock; undo the whole consultation as well.
                if ($currentQty < $qty) {
                    $conn->rollBack();
                    header("Location: ../../nurse/visits.php?error=insufficient_stock");
                    exit();
                }

                // Apply the stock deduction and refresh the stored stock status.
                $newQty = $currentQty - $qty;
                $status = getMedicineStatus($newQty);
                $stmtUpdateStock = $conn->prepare("UPDATE medicines SET quantity = ?, status = ? WHERE med_id = ?");
                $stmtUpdateStock->execute([$newQty, $status, $med_id]);

                $dispensed[$medicine['name']] = ($dispensed[$medicine['name']] ?? 0) + $qty;
            }
        }

        // Keep what was dispensed as part of the permanent treatment text.
        $treatment = appendDispensedMedicines($treatment, $dispensed);

        // Insert the permanent health record.
        $stmtRecord = $conn->prepare("INSERT INTO health_records (visit_id, student_id, diagnosis, treatment) VALUES (?, ?, ?, ?)");
        $stmtRecord->execute([$visit_id, $student_id, $diagnosis, $treatment]);

        $conn->commit();
        header("Location: ../../nurse/visits.php?success=consultation_completed");
        exit();
    } catch (Exception $e) {
        $conn->rollBack();
        die("Database Error: " . $e->getMessage());
    }
} else {
    header("Location: ../../nurse/visits.php");
    exit();
}
