<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

declare(strict_types=1);

namespace Bayfront\MonologPDO;

use Monolog\Formatter\NormalizerFormatter;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Utils;
use PDO;
use PDOStatement;

class PDOHandler extends AbstractProcessingHandler
{

    private PDO $pdo;
    private string $table_name;
    private ?PDOStatement $insert_statement = null;
    private ?NormalizerFormatter $normalizer = null;

    /**
     * @param PDO $pdo
     * @param string $table_name Name of the database table used to store log records
     * @param int|string|Level $level Minimum level of records to be handled
     * @param bool $bubble Whether records handled by this handler bubble up the stack
     *
     * @phpstan-param value-of<Level::VALUES>|value-of<Level::NAMES>|Level|\Psr\Log\LogLevel::* $level
     */
    public function __construct(PDO $pdo, string $table_name = 'logs', int|string|Level $level = Level::Debug, bool $bubble = true)
    {
        $this->pdo = $pdo;
        $this->table_name = $table_name;
        parent::__construct($level, $bubble);
    }

    /**
     * Get database table name.
     *
     * @return string
     */
    public function getTableName(): string
    {
        return $this->table_name;
    }

    /**
     * Get table name for use in SQL statements.
     *
     * For MySQL and SQLite connections, the table name is quoted as an identifier.
     * Each dot-separated segment (e.g. "database.table") is quoted separately,
     * after surrounding whitespace and backticks are removed.
     * A table name which is already fully quoted (e.g. "`database`.`table`") is used as-is.
     *
     * For all other drivers, the table name is used as-is.
     *
     * @return string
     */
    private function getQuotedTableName(): string
    {

        if (!in_array($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'sqlite'], true)) {
            return $this->table_name;
        }

        $table_name = trim($this->table_name);

        if (preg_match('/^`(?:[^`]|``)+`(?:\.`(?:[^`]|``)+`)?$/', $table_name) === 1) {
            return $table_name;
        }

        $segments = array_map(function (string $segment): string {
            return '`' . str_replace('`', '``', trim(trim($segment), '`')) . '`';
        }, explode('.', $table_name));

        return implode('.', $segments);

    }

    /**
     * Normalize context/extra array and encode as JSON, or NULL if empty.
     *
     * Exceptions, dates, objects and resources are normalized using Monolog's NormalizerFormatter.
     *
     * @param array<mixed> $value
     * @return string|null
     */
    private function encode(array $value): ?string
    {

        if (empty($value)) {
            return null;
        }

        if ($this->normalizer === null) {
            /*
             * Use the same limits as json_encode (512 levels deep, no item limit),
             * so records are not truncated by NormalizerFormatter's default limits.
             */
            $this->normalizer = (new NormalizerFormatter())
                ->setMaxNormalizeDepth(512)
                ->setMaxNormalizeItemCount(PHP_INT_MAX);
        }

        return Utils::jsonEncode($this->normalizer->normalizeValue($value), null, true);

    }

    /**
     * @inheritDoc
     */
    protected function write(LogRecord $record): void
    {

        if ($this->insert_statement === null) {

            /** @noinspection SqlNoDataSourceInspection */
            $stmt = $this->pdo->prepare("INSERT INTO {$this->getQuotedTableName()} (channel, level, level_name, message, context, extra, created_at) VALUES (?,?,?,?,?,?,?)");

            if ($stmt === false) {
                return;
            }

            $this->insert_statement = $stmt;

        }

        $this->insert_statement->execute([
            $record->channel,
            $record->level->value,
            $record->level->getName(),
            $record->message,
            $this->encode($record->context),
            $this->encode($record->extra),
            $record->datetime->format('Y-m-d H:i:s')
        ]);

    }

    /**
     * Create database table for handler.
     *
     * @return void
     */
    public function up(): void
    {

        $this->insert_statement = null;

        /** @noinspection SqlNoDataSourceInspection */
        $query = $this->pdo->prepare("CREATE TABLE IF NOT EXISTS {$this->getQuotedTableName()} (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `channel` VARCHAR(255),
                `level` SMALLINT UNSIGNED,
                `level_name` VARCHAR(10),
                `message` MEDIUMTEXT,
                `context` JSON,
                `extra` JSON,
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(),
                KEY `idx_log_channel` (`channel`),
                KEY `idx_log_level` (`level`),
                KEY `idx_log_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if ($query !== false) {
            $query->execute();
        }

    }

    /**
     * Remove database table for handler.
     *
     * @return void
     */
    public function down(): void
    {

        $this->insert_statement = null;

        /** @noinspection SqlNoDataSourceInspection */
        $query = $this->pdo->prepare("DROP TABLE IF EXISTS {$this->getQuotedTableName()}");

        if ($query !== false) {
            $query->execute();
        }

    }

}
