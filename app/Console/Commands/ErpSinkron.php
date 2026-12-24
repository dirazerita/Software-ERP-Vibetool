<?php

namespace App\Console\Commands;

use App\Exceptions\BizException;
use App\Models\Company;
use App\Services\BankFeedService;
use App\Services\BankSnapService;
use App\Services\CourierService;
use App\Services\MailboxService;
use App\Services\MarketplaceSync;
use App\Services\MekariService;
use App\Services\PaymentBatchService;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Throwable;

class ErpSinkron extends Command
{
    protected $signature = 'erp:sinkron {--perusahaan= : Slug satu perusahaan saja}';

    protected $description = 'Tarik pesanan dan obrolan marketplace, kirim stok, tarik email masuk, tarik mutasi bank, dan periksa status faktur pajak serta tanda tangan';

    public function handle(): int
    {
        foreach (Company::where('is_active', true)->when($this->option('perusahaan'), fn ($q, $s) => $q->where('slug', $s))->get() as $company) {
            Tenant::run($company, function () use ($company) {
                foreach (['pesanan marketplace' => fn () => MarketplaceSync::all(), 'email masuk' => fn () => MailboxService::pull(), 'mutasi bank' => fn () => BankFeedService::all(), 'mutasi API bank' => fn () => BankSnapService::all(), 'pembayaran massal diperiksa' => fn () => PaymentBatchService::resume(), 'status Mekari' => fn () => MekariService::poll(), 'resi dilacak' => fn () => CourierService::trackAll()] as $name => $work) {
                    try {
                        ($n = $work()) && $this->line("{$company->name}: $n $name");
                    } catch (BizException $e) {
                        $this->warn("{$company->name}: $name dilewati, {$e->getMessage()}");
                    } catch (Throwable $e) {
                        report($e);
                        $this->error("{$company->name}: $name gagal, {$e->getMessage()}");
                    }
                }
            });
        }

        return self::SUCCESS;
    }
}
