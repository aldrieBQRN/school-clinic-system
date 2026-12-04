<?php

/**
 * config/auth_check.php
 *
 * Enforce authentication and simple role-based access control for pages
 * under `/admin/` and `/nurse/`. Redirects unauthenticated users.
 *
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_uri = strtolower($_SERVER['REQUEST_URI']);

// Subfolder pages and backend handlers sit two levels below the project root.
$root_path = ((isset($is_subfolder) && $is_subfolder) || strpos($current_uri, '/backend/') !== false) ? '../../' : '../';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: " . $root_path . "index.php?error=unauthorized");
    exit();
}

if (strpos($current_uri, '/admin/') !== false && $_SESSION['role'] !== 'Admin') {
    header("Location: " . $root_path . "nurse/dashboard.php");
    exit();
}

if (strpos($current_uri, '/nurse/') !== false && $_SESSION['role'] !== 'Nurse') {
    header("Location: " . $root_path . "admin/dashboard.php");
    exit();
}
