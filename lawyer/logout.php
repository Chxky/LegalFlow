<?php
/**
 * LegalFlow - Lawyer Logout
 * 
 * Destroys the session and redirects to the login page.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

logout();
header('Location: login.php');
exit;
