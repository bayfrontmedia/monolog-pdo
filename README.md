## Monolog PDO

[Monolog](https://github.com/Seldaek/monolog) handler used to write log records to a MySQL database.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

- PHP `>=8.1` (Tested up to `8.5`)
- `PDO` PHP extension

## Installation

```shell
composer require bayfrontmedia/monolog-pdo
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Usage

Before pushing this handler to a `Logger` instance, you must first create the necessary database table 
to store the records.

The table can be created using the `up` method, and removed using the `down` method.

The constructor requires a `PDO` instance, and optionally the table name you wish to use (default `logs`), 
the minimum log level to handle (default `Level::Debug`), and whether records should bubble up the stack (default `true`).
For MySQL connections, the table name is quoted as an identifier, and may include the database name 
(e.g. `database.table_name`).
The table name can be retrieved using the `getTableName` method.

```php
use Bayfront\MonologPDO\PDOHandler;

/** @var PDO $pdo */
$handler = new PDOHandler($pdo, 'table_name');

$handler->up();
```

Once the table has been created, the handler can be pushed to a `Logger` instance:

```php
use Bayfront\MonologPDO\PDOHandler;
use Monolog\Logger;

$log = new Logger('channel_name');

/** @var PDO $pdo */
$handler = new PDOHandler($pdo, 'table_name');

$log->pushHandler($handler);
```

From here, your log records should appear in the MySQL table.

The `context` and `extra` arrays are stored as JSON, or `NULL` if empty.
Exceptions, including those nested in arrays, are stored with their class, message, code, file and trace.

The `created_at` column is set using the record's datetime, which uses the PHP default timezone
unless the `Logger` instance is configured otherwise.