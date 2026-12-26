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
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.8.0 — what the old shop sends is data, not instructions.
 *
 * Three things the module took from the source shop at face value: the names
 * of the files it writes, the names it builds the mapping tables out of, and
 * the certificate of the server it asks. None of them needs a database change,
 * so this file only exists to move the version a shop reports — PrestaShop
 * reports an upgrade as done without writing the new version when no
 * upgrade-*.php file is newer than the stored one, and a shop still reporting
 * the old version cannot be told apart from one that never got the fix.
 *
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_1_8_0($module)
{
    return true;
}
