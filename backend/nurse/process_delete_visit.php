<?php

/**
 * Delete a visit from the active queue or visit archive.
 */

session_start();
require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the visit selected for deletion.
    $visit_id = $_POST['visit_id'] ?? '';

    // Set only after the user confirmed the warning about the linked health record.
    $delete_linked = ($_POST['delete_linked'] ?? '') === '1';

    // Return to the list the action came from.
    $source = $_POST['source'] ?? 'visit_log';
    $redirect_page = ($source === 'visits') ? 'visits.php' : 'visit_log.php';

    if (empty($visit_id)) {
        header("Location: ../../nurse/$redirect_page?error=invalid_id");
        exit();
    }

    try {
        // Delete the visit and any linked health records together, or not at all.
        $conn->beginTransaction();

        $lockVisit = $conn->prepare("SELECT visit_id FROM visits WHERE visit_id = ? FOR UPDATE");
        $lockVisit->execute([$visit_id]);

        if (!$lockVisit->fetchColumn()) {
            $conn->rollBack();
            header("Location: ../../nurse/$redirect_page?error=not_found");
            exit();
        }

        $checkRecords = $conn->prepare("SELECT COUNT(*) FROM health_records WHERE visit_id = ? FOR UPDATE");
        $checkRecords->execute([$visit_id]);
        $record_count = (int)$checkRecords->fetchColumn();

        // A finalized visit is only deleted when the user confirmed losing its health record.
        if ($record_count > 0 && !$delete_linked) {
            $conn->rollBack();
            header("Location: ../../nurse/$redirect_page?error=has_health_record");
            exit();
        }

        $deleteRecords = $conn->prepare("DELETE FROM health_records WHERE visit_id = ?");
        $deleteRecords->execute([$visit_id]);

        $deleteVisit = $conn->prepare("DELETE FROM visits WHERE visit_id = ?");
        $deleteVisit->execute([$visit_id]);

        $conn->commit();

        $result = $record_count > 0 ? 'deleted_with_record' : 'deleted';
        header("Location: ../../nurse/$redirect_page?success=$result");
        exit();
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Delete Visit Error: " . $e->getMessage());

        // Map foreign key errors to a friendlier message.
        if ($e->getCode() == '23000') {
            header("Location: ../../nurse/$redirect_page?error=has_health_record");
        } else {
            header("Location: ../../nurse/$redirect_page?error=db_error");
        }
        exit();
    }
} else {
    header("Location: ../../nurse/visit_log.php");
    exit();
}
