<?php
/**
 * PrestaShift Migration Module
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @attribution PrestaShift by Marcin Gajewski (marcingajewski.pl). Keep the Attribution Notice in prestashift.php — AFL-3.0 section 6.
 * @version   1.7.5
 */
namespace PrestaShift\Service;

/**
 * Telling "the source shop has no such table" apart from "the source shop did
 * not answer".
 *
 * The steps below used to treat both the same way: a read that threw anything
 * at all returned finished, the manager wrote the step down as done and moved
 * on. That is right for the first case — a source on an older PrestaShop, or
 * without the module that owns the table, has nothing to migrate there — and
 * wrong for the second, where a timeout or a dropped connection in the middle
 * of a table ended the step with most of its rows still in the old shop and
 * not a word about it anywhere.
 *
 * So the two are separated. A missing table or column is a quiet, logged
 * nothing-to-do; everything else leaves the step and reaches the manager,
 * which rolls the batch back and offers Resume.
 */
class SourceSchema
{
    /**
     * True when the source answered that the table or column is not there.
     *
     * Over a direct connection PDO reports it as SQLSTATE 42S02 (base table
     * not found) or 42S22 (column not found). Over the connector the same
     * failure arrives as text in the connector's answer, so the message is
     * read as well — in whatever language the source server speaks, hence the
     * error numbers next to the English wording.
     *
     * @param \Exception|\Throwable $e
     *
     * @return bool
     */
    public static function absent($e)
    {
        if ($e instanceof \PDOException) {
            $state = isset($e->errorInfo[0]) ? (string) $e->errorInfo[0] : (string) $e->getCode();
            if ($state === '42S02' || $state === '42S22') {
                return true;
            }
            $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
            if (in_array($driverCode, [1054, 1109, 1146], true)) {
                return true;
            }
        }

        $message = $e->getMessage();

        return (bool) preg_match('/\b(1054|1109|1146|42S02|42S22)\b/', $message)
            || (bool) preg_match("/doesn't exist|does not exist|Unknown column|Unknown table|no such table/i", $message);
    }
}
