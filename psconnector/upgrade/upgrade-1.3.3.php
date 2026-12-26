<?php
/**
 * PrestaShift Connector
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @version   1.3.3
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.3.3 — api.php stays reachable where the host blocks module PHP files.
 *
 * PrestaShop's own modules/.htaccess, and the extra rules some hosts add,
 * deny direct access to PHP files inside modules. The connector is one PHP
 * file whose whole job is to answer the new shop, so it says so for itself.
 * A file change only; this exists so the version a shop reports moves with it.
 *
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_1_3_3($module)
{
    return true;
}
