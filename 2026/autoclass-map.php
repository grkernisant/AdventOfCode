<?php

declare(strict_types=1);

$utils_path = __DIR__ . "/utils.php";
$utils_file = fopen($utils_path,"r");
if ($utils_file === false) throw new \Exception("Could not open utils.php to read class map");

const UTILS_CLASS_AUTODUMP_MARKER_START = "# >>> autoclass map";
const UTILS_CLASS_AUTODUMP_MARKER_END = "# <<< autoclass map";

$content = fread($utils_file, filesize($utils_path));
fclose($utils_file);
$marker_start = strpos($content, UTILS_CLASS_AUTODUMP_MARKER_START);
if ($marker_start === false) throw new \Exception("Could not find start marker in utils.php to dump class map");
$marker_end = strpos($content, UTILS_CLASS_AUTODUMP_MARKER_END);
if ($marker_end === false) throw new \Exception("Could not find end marker in utils.php to dump class map");
if ($marker_start > $marker_end) throw new \Exception("utils.php file structure is corrupted");

$classes_path = __DIR__ . "/common/";
// hack :(
$preload_first = [
    'SortedByTrait.php',
    'Element2DInterface.php',
    'EventDispatcherInterface.php',
];
$new_content = getUtilsAutoClassMap($content, getClassFilesFrom($classes_path, $preload_first));
if (file_put_contents($utils_path, $new_content) !== false) {
    echo "Auto classmap dump...\n";
} else {
    throw new \Exception("Cannot write to utils.php");
}

/**
 * Summary of getClassFilesFrom
 * @param string $dir
 * @param array<int,string> $preload_first
 * @return string
 */
function getClassFilesFrom(string $dir, array $preload_first): string
{
    $directory = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);
    $iterator = new RecursiveIteratorIterator($directory);
    $php_files = [
        'preload' => [],
        'classes' => []
    ];

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $stack = in_array(needle: basename($file->getPathname()), haystack: $preload_first) ? 'preload' : 'classes';
            $php_files[$stack][] = $file->getPathname();
        }
    }

    sort($php_files['classes']);
    $current_dir = __DIR__;
    $require_files = array_map(
        fn($file) => str_replace($current_dir, "require_once __DIR__ . '", $file) . "';",
        [... $php_files['preload'], ... $php_files['classes']]
    );

    return implode("\n", $require_files);
}

function getUtilsAutoClassMap(string $content, string $required_classes): string
{
    $start = substr($content, 0, strpos($content, UTILS_CLASS_AUTODUMP_MARKER_START));
    $end = substr($content, strpos($content, UTILS_CLASS_AUTODUMP_MARKER_END));

    $utils = trim(sprintf(
        str_repeat("%s\n", 4),
        trim($start) . "\n",
        UTILS_CLASS_AUTODUMP_MARKER_START,
        trim($required_classes),
        trim($end)
    ));

    return $utils;
}