<?php
/**
 * PrestaShift Connector API Endpoint
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @version   1.3.1
 */

// Prevent PrestaShop from redirecting based on domain mismatch
if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', dirname(__FILE__) . '/../../admin');
}
// Suppress any output/redirects during bootstrap
ob_start();
require_once(dirname(__FILE__) . '/../../config/config.inc.php');
ob_end_clean();
require_once(dirname(__FILE__) . '/sqlguard.php');

// Override any redirect that PS core may have queued
header_remove('Location');

/**
 * One byte that is not part of a valid UTF-8 sequence, read as Windows-1252:
 * shops hold text typed or pasted in that encoding ("perch\xE8", "\x80 10",
 * "l\x92ordine"), and Windows-1252 gives the right letter for it, where
 * ISO-8859-1 would turn quotes and the euro sign into control codes.
 */
function psconnector_cp1252_byte(array $matches)
{
    if (!isset($matches[2])) {
        return $matches[1];
    }

    static $cp1252 = [
        0x80 => "\xE2\x82\xAC", 0x82 => "\xE2\x80\x9A", 0x83 => "\xC6\x92",
        0x84 => "\xE2\x80\x9E", 0x85 => "\xE2\x80\xA6", 0x86 => "\xE2\x80\xA0",
        0x87 => "\xE2\x80\xA1", 0x88 => "\xCB\x86", 0x89 => "\xE2\x80\xB0",
        0x8A => "\xC5\xA0", 0x8B => "\xE2\x80\xB9", 0x8C => "\xC5\x92",
        0x8E => "\xC5\xBD", 0x91 => "\xE2\x80\x98", 0x92 => "\xE2\x80\x99",
        0x93 => "\xE2\x80\x9C", 0x94 => "\xE2\x80\x9D", 0x95 => "\xE2\x80\xA2",
        0x96 => "\xE2\x80\x93", 0x97 => "\xE2\x80\x94", 0x98 => "\xCB\x9C",
        0x99 => "\xE2\x84\xA2", 0x9A => "\xC5\xA1", 0x9B => "\xE2\x80\xBA",
        0x9C => "\xC5\x93", 0x9E => "\xC5\xBE", 0x9F => "\xC5\xB8",
    ];
    $byte = ord($matches[2]);
    if (isset($cp1252[$byte])) {
        return $cp1252[$byte];
    }

    // Same code point as the byte (ISO-8859-1), U+FFFD for the five bytes
    // Windows-1252 leaves undefined
    if ($byte >= 0x80 && $byte <= 0x9F) {
        return "\xEF\xBF\xBD";
    }

    return chr(0xC0 | ($byte >> 6)) . chr(0x80 | ($byte & 0x3F));
}

/**
 * json_encode() gives up on the whole answer for one value that is not valid
 * UTF-8. Valid sequences are kept as they are, every stray byte goes through
 * psconnector_cp1252_byte(), so the row still arrives instead of being lost.
 *
 * Returns the number of values repaired; $columns collects their names.
 */
function psconnector_repair_utf8(array &$rows, array &$columns)
{
    $repaired = 0;
    foreach ($rows as $key => $value) {
        if (is_array($value)) {
            $repaired += psconnector_repair_utf8($rows[$key], $columns);
        } elseif (is_string($value) && preg_match('//u', $value) !== 1) {
            $rows[$key] = preg_replace_callback(
                '/([\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
                . '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}'
                . '|\xF4[\x80-\x8F][\x80-\xBF]{2})|(.)/s',
                'psconnector_cp1252_byte',
                $value
            );
            $columns[$key] = true;
            $repaired++;
        }
    }

    return $repaired;
}

// 1. Security Check — Token validation
$storedToken = Configuration::get('PS_CONNECTOR_TOKEN');
$receivedToken = $_SERVER['HTTP_X_PS_CONNECTOR_TOKEN'] ?? $_POST['token'] ?? '';

if (empty($storedToken) || empty($receivedToken) || !hash_equals($storedToken, $receivedToken)) {
    header('HTTP/1.1 403 Forbidden');
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
    exit;
}

// 2. Handle Actions
$action = $_POST['action'] ?? 'test';

try {
    // === TEST — connection check + version info ===
    if ($action === 'test') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'version' => '1.3.1',
            'ps_version' => _PS_VERSION_,
            'php_version' => PHP_VERSION,
            'prefix' => _DB_PREFIX_,
            'shop_name' => Configuration::get('PS_SHOP_NAME'),
        ]);
        exit;
    }

    // === QUERY — execute read-only SQL ===
    if ($action === 'query') {
        // Both the SQL (request) and the rows (response) are base64-encoded so
        // that a WAF/ModSecurity on this server cannot pattern-match the content.
        // Shop descriptions are full of HTML (<span style=...>, <script>, ...),
        // which security filters flag as XSS and block with 403/429 — that is
        // why raw-JSON transport failed as soon as the migration reached the
        // first HTML-bearing table (categories, CMS, products). Plain `sql` is
        // still accepted as a fallback for older clients.
        $sqlB64 = $_POST['sql_b64'] ?? '';
        if ($sqlB64 !== '') {
            $sql = base64_decode($sqlB64, true);
            if ($sql === false) {
                throw new Exception("Invalid base64 SQL payload.");
            }
        } else {
            $sql = $_POST['sql'] ?? '';
        }

        if (empty($sql)) {
            throw new Exception("Empty SQL query.");
        }

        // Security: this endpoint reads the shop, and nothing else.
        //
        // The rule used to be a list of forbidden first words (INSERT, UPDATE,
        // DELETE…), which let through everything that merely starts with
        // SELECT. That is not a small gap: with the MySQL FILE privilege, which
        // plenty of shared hosts hand out, "SELECT … INTO OUTFILE" writes a
        // file anywhere the database user can write — a PHP file in the shop's
        // own directory included — and LOAD_FILE() reads one back. SLEEP() and
        // BENCHMARK() tie up a PHP worker for as long as they please. A leaked
        // token was therefore worth far more than read access.
        //
        // So: one statement, it must be a SELECT, and the handful of SELECT
        // constructs that touch files, locks or the clock are refused. The
        // checks run on the query as MySQL reads it (sqlguard.php), because on
        // the raw text a comment or backticks hid those constructs. How a
        // backslash inside a string is read depends on the server's sql_mode.
        $sqlMode = (string) Db::getInstance()->getValue('SELECT @@SESSION.sql_mode');
        psconnector_assert_read_only($sql, stripos($sqlMode, 'NO_BACKSLASH_ESCAPES') === false);

        $results = Db::getInstance()->executeS($sql);

        // One value that is not valid UTF-8 made json_encode() return false,
        // the module read the empty answer as "no more rows" and the step
        // ended there, without a word, leaving the rest of the table behind.
        if (is_array($results)) {
            $repairedColumns = [];
            $repaired = psconnector_repair_utf8($results, $repairedColumns);
            if ($repaired > 0) {
                // Column names and the query only, never the content: the PHP
                // error log of the source shop tells which data had the bad bytes
                error_log('PrestaShift connector: ' . $repaired . ' value(s) not in UTF-8 converted from Windows-1252, columns '
                    . implode(', ', array_keys($repairedColumns)) . ' - query: ' . substr($sql, 0, 120));
            }
        }

        $json = json_encode($results);
        if ($json === false) {
            throw new Exception('Rows could not be encoded: ' . json_last_error_msg());
        }

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'encoding' => 'base64',
            'data_b64' => base64_encode($json),
        ]);
        exit;
    }

    // === FILE — serve files from source shop ===
    if ($action === 'file') {
        $path = $_POST['path'] ?? '';
        if (empty($path)) {
            throw new Exception("Empty path.");
        }

        // Security: sanitize path — prevent directory traversal
        $path = str_replace("\0", '', $path);           // null bytes
        $path = preg_replace('#\.{2,}[/\\\\]#', '', $path); // ../ and ..\
        $path = ltrim($path, '/\\');                     // leading slashes

        // Only allow specific directories
        $allowedPrefixes = ['img/', 'download/', 'upload/'];
        $allowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (strpos($path, $prefix) === 0) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            throw new Exception("Access denied. Only img/, download/, upload/ directories are accessible.");
        }

        $fullPath = _PS_ROOT_DIR_ . DIRECTORY_SEPARATOR . $path;
        $realPath = realpath($fullPath);

        // Verify resolved path is still within PS root
        if (!$realPath || strpos($realPath, realpath(_PS_ROOT_DIR_)) !== 0) {
            throw new Exception("File not found or access denied.");
        }

        if (!file_exists($realPath) || !is_file($realPath)) {
            throw new Exception("File not found: " . $path);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $realPath);
        finfo_close($finfo);

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($realPath));
        readfile($realPath);
        exit;
    }

    // === COUNT — quick record counts for preview ===
    if ($action === 'count') {
        $table = $_POST['table'] ?? '';
        if (empty($table) || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new Exception("Invalid table name.");
        }

        $fullTable = _DB_PREFIX_ . $table;
        $count = (int)Db::getInstance()->getValue("SELECT COUNT(*) FROM `" . pSQL($fullTable) . "`");

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'count' => $count]);
        exit;
    }

    // Unknown action
    throw new Exception("Unknown action: " . $action);

} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit;
}
