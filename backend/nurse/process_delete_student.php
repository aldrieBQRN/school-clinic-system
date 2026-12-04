<?php
session_start();
require_once '../../config/db_connect.php';
require_once '../../config/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = $_POST['student_id'] ?? '';

    if (empty($student_id)) {
        header("Location: ../../nurse/student_records.php?error=invalid");
        exit();
    }

    try {
        // Start a database transaction to ensure safe deletion
        $conn->beginTransaction();

        // Lock the student so the checks below stay true until the deletion finishes.
        $lockStudent = $conn->prepare("SELECT student_id FROM students WHERE student_id = ? FOR UPDATE");
        $lockStudent->execute([$student_id]);

        if (!$lockStudent->fetchColumn()) {
            $conn->rollBack();
            header("Location: ../../nurse/student_records.php?error=not_found");
            exit();
        }

        // Never pull a waiting patient out of the live queue.
        $checkQueue = $conn->prepare("SELECT COUNT(*) FROM visits WHERE student_id = ? AND status = 'Active' FOR UPDATE");
        $checkQueue->execute([$student_id]);

        if ($checkQueue->fetchColumn() > 0) {
            $conn->rollBack();
            header("Location: ../../nurse/student_records.php?error=in_queue");
            exit();
        }

        // 1. Delete all Health Records associated with this student
        $stmtHealth = $conn->prepare("DELETE FROM health_records WHERE student_id = ?");
        $stmtHealth->execute([$student_id]);

        // 2. Delete all Visit Logs associated with this student
        $stmtVisits = $conn->prepare("DELETE FROM visits WHERE student_id = ?");
        $stmtVisits->execute([$student_id]);

        // 3. Finally, delete the Student Profile
        $stmtStudent = $conn->prepare("DELETE FROM students WHERE student_id = ?");
        $stmtStudent->execute([$student_id]);

        // If all three deletions succeeded, commit the changes to the database
        $conn->commit();

        header("Location: ../../nurse/student_records.php?success=deleted");
        exit();
    } catch (PDOException $e) {
        // If ANY deletion fails, roll back the entire transaction so nothing is broken
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        // Log the error for debugging (optional)
        error_log("Failed to delete student: " . $e->getMessage());

        header("Location: ../../nurse/student_records.php?error=db_fail");
        exit();
    }
} else {
    header("Location: ../../nurse/student_records.php");
    exit();
}
