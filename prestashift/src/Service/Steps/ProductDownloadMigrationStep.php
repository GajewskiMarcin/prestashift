<?php
/**
 * PrestaShift Migration Module
 *
 * @author    marcingajewski.pl <kontakt@marcingajewski.pl>
 * @copyright 2026 marcingajewski.pl
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * @attribution PrestaShift by Marcin Gajewski (marcingajewski.pl). Keep the Attribution Notice in prestashift.php — AFL-3.0 section 6.
 * @version   1.3.0
 */
namespace PrestaShift\Service\Steps;

use PDO;
use PrestaShift\Service\IdMapper;
use PrestaShift\Service\LogService;
use PrestaShift\Service\SchemaHelper;
use PrestaShift\Service\SourceSchema;
use PrestaShift\Service\TargetPath;

class ProductDownloadMigrationStep
{
    private $db_connection;
    private $prefix;
    private $source_url;
    private $skip_files;

    public function __construct($db_connection, $prefix, $source_url = '', $skip_files = false)
    {
        $this->db_connection = $db_connection;
        $this->prefix = $prefix;
        $this->source_url = $source_url;
        $this->skip_files = $skip_files;
    }

    public function process($offset, $limit, $dateFilter = null)
    {
        try {
            $sql = "SELECT * FROM `{$this->prefix}product_download` ORDER BY id_product_download ASC LIMIT $limit OFFSET $offset";
            $stmt = $this->db_connection->query($sql);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            // A source shop without this table has nothing to migrate
            // here. Anything else — a timeout, a dropped connection —
            // must not be written down as a step that finished.
            if (!SourceSchema::absent($e)) {
                throw $e;
            }
            LogService::getInstance()->warning('Virtual product files: the source shop has no such table — nothing to migrate for this step.');

            return ['count' => 0, 'finished' => true];
        }

        if (empty($items)) {
            return ['count' => 0, 'finished' => true];
        }

        foreach ($items as $item) {
            $this->importItem($item);
        }

        return ['count' => count($items), 'finished' => false];
    }

    private function importItem($data)
    {
        $row = IdMapper::row('product_download', $data);
        if ((int)$row['id_product'] <= 0) {
            return;
        }

        SchemaHelper::upsert('product_download', $row, ['id_product_download']);

        // Files are stored under a hash name, not an id
        if (!$this->skip_files && !empty($data['filename'])) {
            try {
                if (!defined('_PS_DOWNLOAD_DIR_')) {
                    define('_PS_DOWNLOAD_DIR_', _PS_ROOT_DIR_ . '/download/');
                }
                // The source shop names this file, so it decided where it
                // landed until the name was checked against the directory it
                // is supposed to stay in. Checked before the file is fetched:
                // there is no reason to carry over bytes with nowhere to put
                // them, and it is one line in the log either way.
                $targetPath = TargetPath::under(_PS_DOWNLOAD_DIR_, $data['filename']);
                if ($targetPath === null) {
                    LogService::getInstance()->warning('Virtual product file "' . $data['filename'] . '" was not'
                        . ' written: that name does not stay inside the downloads directory of this shop. The'
                        . ' product is migrated; copy the file by hand.');

                    return;
                }

                $sourceFile = $this->db_connection->getFile('download/' . $data['filename']);
                if ($sourceFile) {
                    @file_put_contents($targetPath, $sourceFile);
                }
            } catch (\Exception $e) {
            }
        }
    }
}
