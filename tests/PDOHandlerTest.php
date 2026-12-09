<?php

namespace Bayfront\MonologPDO\Tests;

use Bayfront\MonologPDO\PDOHandler;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Level;
use Monolog\Logger;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PDOHandlerTest extends TestCase
{

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->createTable('logs');
    }

    private function createTable(string $name): void
    {
        $this->pdo->exec('CREATE TABLE `' . $name . '` (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            channel TEXT,
            level INTEGER,
            level_name TEXT,
            message TEXT,
            context TEXT,
            extra TEXT,
            created_at TEXT NOT NULL
        )');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRows(string $table = 'logs'): array
    {

        $stmt = $this->pdo->query('SELECT * FROM `' . $table . '` ORDER BY id');

        $this->assertInstanceOf(PDOStatement::class, $stmt);

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;

    }

    /**
     * @return array<mixed>
     */
    private function decode(mixed $json): array
    {

        $this->assertIsString($json);

        $decoded = json_decode($json, true);

        $this->assertIsArray($decoded);

        return $decoded;

    }

    public function testGetTableName(): void
    {
        $this->assertSame('logs', (new PDOHandler($this->pdo))->getTableName());
        $this->assertSame('custom', (new PDOHandler($this->pdo, 'custom'))->getTableName());
    }

    public function testWritesRecord(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->warning('Test message');

        $rows = $this->fetchRows();

        $this->assertCount(1, $rows);
        $this->assertSame('channel_name', $rows[0]['channel']);
        $this->assertEquals(300, $rows[0]['level']);
        $this->assertSame('WARNING', $rows[0]['level_name']);
        $this->assertSame('Test message', $rows[0]['message']);
        $this->assertNull($rows[0]['context']);
        $this->assertNull($rows[0]['extra']);
        $this->assertIsString($rows[0]['created_at']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $rows[0]['created_at']);

    }

    public function testWritesContextAndExtra(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));
        $log->pushProcessor(function ($record) {
            $record->extra['request_id'] = 'abc/123';
            return $record;
        });

        $log->info('With context', ['user' => ['id' => 5, 'name' => 'Jöhn']]);

        $rows = $this->fetchRows();

        $this->assertSame(['user' => ['id' => 5, 'name' => 'Jöhn']], $this->decode($rows[0]['context']));
        $this->assertSame(['request_id' => 'abc/123'], $this->decode($rows[0]['extra']));

    }

    public function testNormalizesExceptionInContext(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->error('Exception', ['exception' => new RuntimeException('Something failed', 42)]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertArrayHasKey('exception', $context);
        $exception = $context['exception'];
        $this->assertIsArray($exception);
        $this->assertSame(RuntimeException::class, $exception['class']);
        $this->assertSame('Something failed', $exception['message']);
        $this->assertSame(42, $exception['code']);

    }

    public function testNonExceptionValuesAreStoredAsInPreviousVersions(): void
    {

        $object = new \stdClass();
        $object->x = 1;
        $object->path = 'a/b';

        $context = [
            'string' => 'Jöhn / path',
            'float' => 1.0,
            'list' => [1, 2, 3],
            'object' => $object,
            'date' => new \DateTimeImmutable('2026-12-08 10:00:00', new \DateTimeZone('UTC')),
        ];

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->info('Format', $context);

        // Identical to the json_encode output stored by v1.1.0
        $this->assertSame(json_encode($context), $this->fetchRows()[0]['context']);

    }

    public function testNestedExceptionIsNormalized(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->error('Nested', ['errors' => ['first' => new RuntimeException('Nested failure', 7)], 'id' => 5]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertSame(5, $context['id']);
        $this->assertIsArray($context['errors']);
        $this->assertIsArray($context['errors']['first']);
        $this->assertSame(RuntimeException::class, $context['errors']['first']['class']);
        $this->assertSame('Nested failure', $context['errors']['first']['message']);
        $this->assertSame(7, $context['errors']['first']['code']);

    }

    public function testInvalidUtf8IsStoredAsValidJson(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->info('Invalid UTF-8', ['value' => "abc\xB1def"]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertArrayHasKey('value', $context);

    }

    public function testLargeContextIsNotTruncated(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->info('Large context', ['items' => range(1, 1500)]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertSame(['items' => range(1, 1500)], $context);

    }

    public function testDeeplyNestedContextIsNotTruncated(): void
    {

        $nested = 'value';

        for ($i = 0; $i < 20; $i++) {
            $nested = ['level' => $nested];
        }

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->info('Nested context', ['nested' => $nested]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertSame(['nested' => $nested], $context);

    }

    public function testDefaultFormatterIsLineFormatter(): void
    {
        $this->assertInstanceOf(LineFormatter::class, (new PDOHandler($this->pdo))->getFormatter());
    }

    public function testCustomFormatterDoesNotAffectStoredValues(): void
    {

        $handler = new PDOHandler($this->pdo);
        $handler->setFormatter(new JsonFormatter());

        $log = new Logger('channel_name');
        $log->pushHandler($handler);

        $log->info('Custom formatter', ['key' => 'value', 'exception' => new RuntimeException('Failed')]);

        $context = $this->decode($this->fetchRows()[0]['context']);

        $this->assertSame('value', $context['key']);
        $this->assertIsArray($context['exception']);
        $this->assertSame(RuntimeException::class, $context['exception']['class']);

    }

    public function testRecordsBelowLevelAreNotWritten(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, 'logs', Level::Error));

        $log->info('Ignored');
        $log->critical('Written');

        $rows = $this->fetchRows();

        $this->assertCount(1, $rows);
        $this->assertSame('Written', $rows[0]['message']);

    }

    public function testWritesMultipleRecords(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo));

        $log->info('One');
        $log->info('Two');
        $log->info('Three');

        $this->assertSame(['One', 'Two', 'Three'], array_column($this->fetchRows(), 'message'));

    }

    public function testTableNameIsQuoted(): void
    {

        $this->createTable('my-logs');

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, 'my-logs'));

        $log->info('Quoted');

        $this->assertCount(1, $this->fetchRows('my-logs'));

    }

    public function testAlreadyQuotedTableName(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, '`logs`'));

        $log->info('Quoted');

        $this->assertCount(1, $this->fetchRows());

    }

    public function testAlreadyQuotedTableNameContainingDot(): void
    {

        $this->createTable('my.logs');

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, '`my.logs`'));

        $log->info('Quoted');

        $this->assertCount(1, $this->fetchRows('my.logs'));

    }

    public function testTableNameWithSurroundingWhitespace(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, ' logs '));

        $log->info('Whitespace');

        $this->assertCount(1, $this->fetchRows());

    }

    public function testTableNameBackticksAreEscaped(): void
    {

        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->expects($this->once())
            ->method('prepare')
            ->with('DROP TABLE IF EXISTS `logs``; DROP TABLE users; --`')
            ->willReturn(false);

        (new PDOHandler($pdo, 'logs`; DROP TABLE users; --'))->down();

    }

    public function testTableNameIsNotQuotedForOtherDrivers(): void
    {

        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('pgsql');
        $pdo->expects($this->once())
            ->method('prepare')
            ->with('DROP TABLE IF EXISTS public.Logs')
            ->willReturn(false);

        (new PDOHandler($pdo, 'public.Logs'))->down();

    }

    public function testSchemaQualifiedTableName(): void
    {

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, 'main.logs'));

        $log->info('Qualified');

        $this->assertCount(1, $this->fetchRows());

    }

    public function testFailedPrepareInSilentModeDoesNotThrow(): void
    {

        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);

        $log = new Logger('channel_name');
        $log->pushHandler(new PDOHandler($this->pdo, 'missing_table'));

        $log->info('Not written');

        $this->assertCount(0, $this->fetchRows());

    }

    public function testUp(): void
    {

        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('execute')->willReturn(true);

        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->expects($this->once())
            ->method('prepare')
            ->with($this->logicalAnd(
                $this->stringContains('CREATE TABLE IF NOT EXISTS `log``s`'),
                $this->stringContains('`level` SMALLINT UNSIGNED'),
                $this->stringContains('`message` MEDIUMTEXT'),
                $this->stringContains('KEY `idx_log_created_at` (`created_at`)')
            ))
            ->willReturn($statement);

        (new PDOHandler($pdo, 'log`s'))->up();

    }

    public function testDown(): void
    {

        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('execute')->willReturn(true);

        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->expects($this->once())
            ->method('prepare')
            ->with('DROP TABLE IF EXISTS `db`.`logs`')
            ->willReturn($statement);

        (new PDOHandler($pdo, 'db.logs'))->down();

    }

    public function testUpAndDownDoNotThrowWhenPrepareFails(): void
    {

        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->exactly(2))->method('prepare')->willReturn(false);

        $handler = new PDOHandler($pdo);
        $handler->up();
        $handler->down();

    }

    public function testDownAndUpResetCachedStatement(): void
    {

        $handler = new PDOHandler($this->pdo);

        $log = new Logger('channel_name');
        $log->pushHandler($handler);

        $log->info('Before');

        // SQLite cannot run the MySQL-specific up(), so recreate the table manually
        $handler->down();
        $this->createTable('logs');

        $log->info('After');

        $rows = $this->fetchRows();

        $this->assertCount(1, $rows);
        $this->assertSame('After', $rows[0]['message']);

    }

}
