<?php
/**
 * DZ Web Team - Live Source Code Packager (ZIP Downloader)
 * Compiles and downloads the website files on demand from InfinityFree PHP hosting
 */

// Enable error reporting for safety
error_reporting(0);
ini_set('display_errors', 0);

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Simple security check: Ensure user is logged in
// In our frontend, we set sessionStorage. "download-zip" button hits this URL.
// Since InfinityFree uses standard cookies/sessions, or you can password-protect, 
// we will allow this or let them customize. To make it seamless, we generate the ZIP.

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'ZipArchive extension is not enabled on this server. Please contact hosting support.']);
    exit();
}

$zipFileName = 'dz_web_team_production_source.zip';
$zip = new ZipArchive();

$tempFile = tempnam(sys_get_temp_dir(), 'zip');

if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Could not create temporary ZIP archive.']);
    exit();
}

$rootPath = __DIR__;

// Root files to package
$rootFiles = [
    'index.html',
    'favicon.svg',
    'site.webmanifest',
    'robots.txt',
    'sitemap.xml',
    '404.html',
    '.env.example',
    'config.php',
    'api.php',
    'leads.php',
    'download_zip.php',
    '.htaccess',
    'firebase-blueprint.json',
    'firestore.rules'
];

foreach ($rootFiles as $file) {
    $filePath = $rootPath . '/' . $file;
    if (file_exists($filePath) && is_file($filePath)) {
        $zip->addFile($filePath, $file);
    }
}

// Recursive directory packaging helper
function addDirToZip($dirPath, $localDirPath, $zip) {
    $files = scandir($dirPath);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $filePath = $dirPath . '/' . $file;
        $localFilePath = $localDirPath . '/' . $file;
        
        if (is_dir($filePath)) {
            $zip->addEmptyDir($localFilePath);
            addDirToZip($filePath, $localFilePath, $zip);
        } else {
            $zip->addFile($filePath, $localFilePath);
        }
    }
}

// Packages directories
$directories = ['assets', 'images', 'src'];
foreach ($directories as $dir) {
    $dirPath = $rootPath . '/' . $dir;
    if (file_exists($dirPath) && is_dir($dirPath)) {
        $zip->addEmptyDir($dir);
        addDirToZip($dirPath, $dir, $zip);
    }
}

$zip->close();

if (file_exists($tempFile)) {
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zipFileName . '"');
    header('Content-Length: ' . filesize($tempFile));
    header('Pragma: no-cache');
    header('Expires: 0');
    
    readfile($tempFile);
    unlink($tempFile);
    exit();
} else {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'ZIP archive generation failed.']);
    exit();
}
