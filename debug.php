<?php
// Debug router to check environment
$exts = ["sqlite3", "pdo_sqlite", "mbstring", "curl", "fileinfo"];
$result = ["ini" => php_ini_loaded_file(), "exts" => []];
foreach ($exts as $ext) {
    $result["exts"][$ext] = extension_loaded($ext);
}
header("Content-Type: application/json");
echo json_encode($result, JSON_PRETTY_PRINT);

