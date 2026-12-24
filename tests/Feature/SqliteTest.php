<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Transaksi SQLite mengunci sejak awal, sehingga dua penyimpanan bersamaan mengantre dan tidak gagal di tengah jalan. */
class SqliteTest extends TestCase
{
    public function test_transaksi_langsung_mengunci(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'erp');
        foreach (['satu', 'dua'] as $name) {
            config(["database.connections.$name" => ['database' => $file, 'url' => null, 'busy_timeout' => 50] + config('database.connections.sqlite')]);
        }
        DB::connection('satu')->statement('create table t (n integer)');
        DB::connection('satu')->beginTransaction();
        try {
            DB::connection('dua')->beginTransaction();
            $this->fail('Transaksi kedua seharusnya menunggu yang pertama.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('locked', $e->getMessage());
        }
        DB::connection('satu')->table('t')->insert(['n' => 1]);
        DB::connection('satu')->commit();
        DB::connection('dua')->transaction(fn () => DB::connection('dua')->table('t')->insert(['n' => 2]));
        try {
            DB::connection('dua')->transaction(function () {
                DB::connection('dua')->table('t')->delete();
                throw new \RuntimeException('batal');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame(2, DB::connection('satu')->table('t')->count());
        DB::purge('satu');
        DB::purge('dua');
        array_map(fn ($s) => @unlink($file.$s), ['', '-wal', '-shm']);
    }
}
