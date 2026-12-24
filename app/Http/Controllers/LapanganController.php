<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HalamanPublik;
use App\Models\DeliveryRoute;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\Product;
use App\Services\RestaurantService;
use App\Services\RouteService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Halaman tanpa login untuk tamu restoran (QR meja) dan pengemudi (rute kirim). */
class LapanganController extends Controller
{
    use HalamanPublik;

    protected function menu(DiningTable $table): Collection
    {
        // Yang tampil di menu QR sama dengan yang tampil di toko online.
        return Product::where('is_active', true)->where('is_sold', true)->where('shop_visible', true)->whereDoesntHave('children')->with('category')->orderBy('name')->limit(300)->get();
    }

    public function meja(string $token)
    {
        $table = $this->byToken(DiningTable::class, $token);
        $open = RestaurantService::serving($table);
        $order = DiningOrder::with('items')->where('dining_table_id', $table->id)->where('status', 'buka')->first();
        $items = $open ? $this->menu($table) : collect();

        return view('publik.meja', [
            'meja' => $table, 'buka' => $open, 'pesanan' => $order, 'menu' => $items->groupBy(fn ($p) => $p->category?->name ?? 'Lainnya'),
            'data' => $items->mapWithKeys(fn ($p) => [$p->id => ['nama' => $p->name, 'harga' => (float) $p->sale_price, 'habis' => $p->type === 'stok' && $p->qty_on_hand <= 0,
                'kelompok' => RestaurantService::groups($p)->map(fn ($g) => ['id' => $g->id, 'nama' => $g->name, 'min' => $g->min_pick, 'maks' => max(1, $g->max_pick), 'pilihan' => array_values($g->options ?? [])])->all()]])->all(),
        ]);
    }

    public function pesanMeja(Request $request, string $token)
    {
        $table = $this->byToken(DiningTable::class, $token);
        $data = $request->validate(['nama' => 'nullable|string|max:60', 'isi' => 'required|json|max:20000']);
        $rows = array_filter((array) json_decode($data['isi'], true), 'is_array');
        $shown = $this->menu($table)->pluck('id')->all();

        return $this->attempt(function () use ($table, $rows, $data, $shown) {
            $rows = array_values(array_filter($rows, fn ($r) => in_array((int) ($r['id'] ?? 0), $shown, true)));
            RestaurantService::guestOrder($table, $rows, $data['nama'] ?? null);
        }, 'Pesanan diterima. Silakan tunggu di meja Anda.');
    }

    public function panggil(Request $request, string $token)
    {
        $table = $this->byToken(DiningTable::class, $token);
        $why = (string) $request->input('untuk');

        return $this->attempt(fn () => RestaurantService::call($table, $why), 'Pelayan kami segera datang.');
    }

    public function antar(string $token)
    {
        $r = $this->byToken(DeliveryRoute::class, $token);

        return view('publik.antar', ['r' => $r->load('vehicle', 'employee'), 'tujuan' => $r->stops()->orderBy('position')->get()]);
    }

    public function laporAntar(Request $request, string $token, string $id)
    {
        $r = $this->byToken(DeliveryRoute::class, $token);
        $data = $request->validate(['hasil' => 'required|in:terkirim,gagal', 'penerima' => 'required_if:hasil,terkirim|nullable|string|max:100', 'catatan' => 'required_if:hasil,gagal|nullable|string|max:300', 'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144'], [], ['penerima' => 'nama penerima', 'catatan' => 'alasan']);

        return $this->attempt(function () use ($r, $id, $data, $request) {
            if ($request->hasFile('foto')) {
                $data['foto'] = $request->file('foto')->store('berkas/'.$r->company_id, 'local');
            }
            RouteService::report($r, (int) $id, $data);
        }, 'Laporan tersimpan.');
    }
}
