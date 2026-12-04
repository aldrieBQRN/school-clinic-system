<?php
session_start();
require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $record_id = $_POST['record_id'] ?? '';

    if (empty($record_id)) {
        header("Location: ../../nurse/health_records.php?error=invalid");
        exit();
    }

    try {
        // 1. Find the visit_id linked to this health record before we delete it
        $stmt = $conn->prepare("SELECT visit_id FROM health_records WHERE record_id = ?");
        $stmt->execute([$record_id]);
        $visit_id = $stmt->fetchColumn();

        if ($visit_id) {
            // Delete both rows together so a failure never leaves one without the other.
            $conn->beginTransaction();

            // 2. Delete the Health Record first
            $deleteRecord = $conn->prepare("DELETE FROM health_records WHERE record_id = ?");
            $deleteRecord->execute([$record_id]);

            // 3. Delete the original Visit Log so it doesn't get left behind
            $deleteVisit = $conn->prepare("DELETE FROM visits WHERE visit_id = ?");
            $deleteVisit->execute([$visit_id]);

            $conn->commit();

            // Redirect back to the page with a success message
            header("Location: ../../nurse/health_records.php?success=deleted");
            exit();
        } else {
            header("Location: ../../nurse/health_records.php?error=not_found");
            exit();
        }
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Delete Health Record Error: " . $e->getMessage());
        header("Location: ../../nurse/health_records.php?error=db_fail");
        exit();
    }
} else {
    header("Location: ../../nurse/health_records.php");
    exit();
}
