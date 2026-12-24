<div class="erp-demo">
    <p>Akun contoh, kata sandi <code>demo12345</code></p>
    <div>
        @foreach (['pemilik' => 'Pemilik', 'keuangan' => 'Keuangan', 'sales' => 'Penjualan', 'gudang' => 'Gudang', 'produksi' => 'Produksi', 'hrd' => 'HRD', 'kasir' => 'Kasir'] as $u => $n)
            <button type="button" wire:click="$set('data', { email: '{{ $u }}@demo.test', password: 'demo12345', remember: true })">{{ $n }}</button>
        @endforeach
    </div>
</div>
