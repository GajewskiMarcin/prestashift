<?php
/**
 * PrestaShift Connector
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @version   1.3.2
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.2 — the read-only guard reads MariaDB's executable comments.
 *
 * The guard strips comments before it checks what a query does. It refused
 * MySQL's executable comments, whose content the server runs as SQL, but
 * MariaDB's own form was stripped like an ordinary comment, so on a MariaDB
 * server anything carried inside one was invisible to the checks that follow.
 * The fix is in sqlguard.php and needs no database change.
 *
 * This file exists so that the version stored in the database actually moves:
 * PrestaShop decides there is nothing to upgrade when no upgrade-*.php file is
 * newer than the stored version, and then reports success without writing the
 * new version. A shop left reporting the old version cannot be told apart from
 * one that never installed the fix.
 *
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_1_3_2($module)
{
    return true;
}
