<?php

declare(strict_types=1);

namespace Bayfront\MonologPDO;

use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Utils;
use PDO;
use PDOStatement;
use Psr\Log\LogLevel;

class PDOHandler extends AbstractProcessingHandler
{

    private PDO $pdo;
    private string $table_name;
    private ?PDOStatement $insert_statement = null;

    /**
     * @param PDO $pdo
     * @param string $table_name Name of the database table used to store log records
     * @param int|string|Level|LogLevel::* $level Minimum level of records to be handled
     * @param bool $bubble Whether records handled by this handler bubble up the stack
     *
     * @phpstan-param value-of<Level::VALUES>|value-of<Level::NAMES>|Level|LogLevel::* $level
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
     * Quote table name as a MySQL identifier.
     * Each dot-separated segment (e.g. "database.table") is quoted separately,
     * and any existing surrounding backticks are removed.
     *
     * @return string
     */
    private function getQuotedTableName(): string
    {

        $segments = array_map(function (string $segment): string {
            return '`' . str_replace('`', '``', trim($segment, '`')) . '`';
        }, explode('.', $this->table_name));

        return implode('.', $segments);

    }

    /**
     * @inheritDoc
     */
    protected function getDefaultFormatter(): FormatterInterface
    {
        return new NormalizerFormatter();
    }

    /**
     * Encode context/extra array as JSON, or NULL if empty.
     *
     * @param mixed $value
     * @return string|null
     */
    private function encode(mixed $value): ?string
    {

        if (empty($value)) {
            return null;
        }

        return Utils::jsonEncode($value, null, true);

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

        /*
         * Use normalized values from NormalizerFormatter when available,
         * falling back to raw values if a custom formatter is used.
         */

        $formatted = is_array($record->formatted) ? $record->formatted : [];

        $this->insert_statement->execute([
            $record->channel,
            $record->level->value,
            $record->level->getName(),
            $record->message,
            $this->encode(array_key_exists('context', $formatted) ? $formatted['context'] : $record->context),
            $this->encode(array_key_exists('extra', $formatted) ? $formatted['extra'] : $record->extra),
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
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP(),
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
