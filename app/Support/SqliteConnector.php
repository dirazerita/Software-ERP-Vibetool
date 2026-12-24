<?php

namespace App\Support;

use Illuminate\Database\Connectors\SQLiteConnector as Base;
use PDO;

/**
 * SQLite dengan BEGIN IMMEDIATE untuk PHP 8.3. Transaksi langsung mengantre untuk menulis, sehingga dua kasir
 * yang menyimpan bersamaan saling menunggu, bukan gagal dengan "database is locked".
 * Di PHP 8.4 ke atas Laravel sudah melakukannya lewat 'transaction_mode'.
 */
class SqliteConnector extends Base
{
    protected function createPdoConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        return new class($dsn, $username, $password, $options) extends PDO
        {
            private bool $open = false;

            public function beginTransaction(): bool
            {
                $this->exec('BEGIN IMMEDIATE');

                return $this->open = true;
            }

            public function commit(): bool
            {
                $this->exec('COMMIT');
                $this->open = false;

                return true;
            }

            public function rollBack(): bool
            {
                $this->open = false;
                $this->exec('ROLLBACK');

                return true;
            }

            public function inTransaction(): bool
            {
                return $this->open;
            }
        };
    }
}
