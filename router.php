<?php
/**
 * LegalFlow - PHP Built-in Server Router
 * Handles URL routing for development server
 * Routes direct file requests, otherwise loads index.php
 */

$requested_file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// If it's a direct file request (css, js, images, php files in subdirs), serve it
if (file_exists($requested_file) && is_file($requested_file)) {
    return false; // Let PHP server serve it
}

// If it's a directory that exists, let it be handled normally
if (is_dir($requested_file)) {
    return false;
}

// Otherwise, route to index.php for all requests
require_once __DIR__ . '/index.php';
