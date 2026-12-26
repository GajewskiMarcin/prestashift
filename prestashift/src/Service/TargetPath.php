<?php
/**
 * PrestaShift Migration Module
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @attribution PrestaShift by Marcin Gajewski (marcingajewski.pl). Keep the Attribution Notice in prestashift.php — AFL-3.0 section 6.
 * @version   1.8.0
 */
namespace PrestaShift\Service;

/**
 * Where a file brought from the source shop is allowed to land.
 *
 * Every file the migration writes is named by the source shop: the hash in
 * ps_attachment.file, the one in ps_product_download.filename, the path a CMS
 * page writes in an <img src="img/cms/...">. Those names were pasted straight
 * onto the target directory, so a source shop could name a file ../../ its way
 * out of it and have the migration write a PHP file of its choosing anywhere
 * the web user can write. A shop that was broken into is one of the common
 * reasons to migrate in the first place, so that source is not hypothetical.
 *
 * A name is refused rather than repaired. Guessing what a hostile name meant
 * is how the guess becomes the hole, and a refused file is one warning in the
 * log next to a record that migrated.
 */
class TargetPath
{
    /**
     * Extensions a web server may hand to an interpreter. Refused wherever
     * they appear in the name, not only at its end: with AddHandler, Apache
     * runs "shell.php.jpg" as PHP.
     */
    private static $executable = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'pht', 'phtml', 'phar',
        'shtml', 'cgi', 'pl', 'py', 'rb', 'sh', 'asp', 'aspx', 'jsp', 'jspx',
        'htaccess', 'htpasswd', 'user', 'ini', 'conf',
    ];

    /**
     * The absolute path $name is allowed to be written to inside $baseDir, or
     * null when the name may not be written at all.
     *
     * @param string $baseDir absolute path of the directory the file belongs in
     * @param string $name name as the source shop gave it
     * @param array|null $extensions lowercase extensions the file may have; null allows any that is not executable
     * @param bool $subdirs whether the name may name a subdirectory of $baseDir
     *
     * @return string|null
     */
    public static function under($baseDir, $name, $extensions = null, $subdirs = false)
    {
        $extensions = is_array($extensions) ? $extensions : null;
        $name = (string) $name;
        if ($name === '' || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return null;
        }
        // php://, data://, http:// — fopen() and file_put_contents() take them
        if (strpos($name, '://') !== false) {
            return null;
        }
        $name = str_replace('\\', '/', $name);
        // Absolute, whether unix-style or with a Windows drive letter
        if ($name[0] === '/' || preg_match('#^[A-Za-z]:#', $name)) {
            return null;
        }

        $parts = explode('/', $name);
        if (!$subdirs && count($parts) > 1) {
            return null;
        }
        foreach ($parts as $part) {
            // "" is a doubled slash or a trailing one, "." and ".." move
            // around, and a leading dot writes .htaccess and its relatives
            if ($part === '' || $part[0] === '.') {
                return null;
            }
        }

        $file = $parts[count($parts) - 1];
        $dotted = explode('.', strtolower($file));
        array_shift($dotted); // the name itself, not an extension
        foreach ($dotted as $ext) {
            if (in_array($ext, self::$executable, true)) {
                return null;
            }
        }
        if ($extensions !== null && (empty($dotted) || !in_array(end($dotted), $extensions, true))) {
            return null;
        }

        $base = realpath($baseDir);
        if ($base === false) {
            return null;
        }
        $base = rtrim(str_replace('\\', '/', $base), '/');
        $path = $base . '/' . implode('/', $parts);

        // The segments cannot climb out on their own any more, but a symbolic
        // link inside the directory can still point elsewhere. Resolve the
        // deepest part of the path that exists — the file itself when it is
        // already there — and see where it really is.
        $existing = $path;
        while (!file_exists($existing)) {
            $parent = dirname($existing);
            if ($parent === $existing) {
                return null;
            }
            $existing = $parent;
        }
        $real = realpath($existing);
        if ($real === false) {
            return null;
        }
        $real = rtrim(str_replace('\\', '/', $real), '/');
        if ($real !== $base && strpos($real . '/', $base . '/') !== 0) {
            return null;
        }

        return $path;
    }
}
