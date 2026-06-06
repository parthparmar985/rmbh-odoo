<?php
// clean.php
header('Content-Type: text/plain');

$files = [
    'components.json',
    'next.config.mjs',
    'package.json',
    'postcss.config.cjs',
    'tailwind.config.ts',
    'tsconfig.json'
];

$dirs = [
    'prisma',
    'src'
];

echo "Cleaning up non-PHP/unused React configuration files:\n";
echo "====================================================\n";

foreach ($files as $file) {
    if (file_exists($file)) {
        if (unlink($file)) {
            echo "[SUCCESS] Deleted file: $file\n";
        } else {
            echo "[ERROR] Failed to delete file: $file\n";
        }
    } else {
        echo "[INFO] File does not exist: $file\n";
    }
}

function deleteDirectory($dirPath) {
    if (!is_dir($dirPath)) return false;
    $items = array_diff(scandir($dirPath), array('.', '..'));
    foreach ($items as $item) {
        $path = $dirPath . '/' . $item;
        if (is_dir($path)) {
            deleteDirectory($path);
        } else {
            unlink($path);
        }
    }
    return rmdir($dirPath);
}

foreach ($dirs as $dir) {
    if (is_dir($dir)) {
        if (deleteDirectory($dir)) {
            echo "[SUCCESS] Deleted directory: $dir\n";
        } else {
            echo "[ERROR] Failed to delete directory: $dir\n";
        }
    } else {
        echo "[INFO] Directory does not exist: $dir\n";
    }
}

echo "====================================================\n";
echo "Cleanup complete! You can now delete this clean.php file.";
?>
