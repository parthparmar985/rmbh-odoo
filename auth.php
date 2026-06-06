<?php
// auth.php
session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }
}

function hasRole($roleOrRoles) {
    if (!isLoggedIn()) return false;
    
    $userRole = $_SESSION['user_role'];
    if (is_array($roleOrRoles)) {
        return in_array($userRole, $roleOrRoles);
    }
    return $userRole === $roleOrRoles;
}

function requireRole($roleOrRoles) {
    requireLogin();
    if (!hasRole($roleOrRoles)) {
        die("<div style='text-align:center; padding: 50px; font-family: sans-serif;'><h1>403 Forbidden</h1><p>You do not have permission to access this page.</p><a href='dashboard.php'>Go to Dashboard</a></div>");
    }
}
