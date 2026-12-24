import SwiftUI

struct LayarKasir: View {
    @Environment(Gudang.self) private var gudang

    var body: some View {
        Muat(ambil: {
            let d = try await gudang.kasir()
            if d.segar && gudang.katalog.isEmpty { try await gudang.unduhKatalog() }
            return d.isi
        }) { d, ulang in
            if d.shift == nil { BukaShift(kasir: d, ulang: ulang) } else { Jual(kasir: d, ulang: ulang) }
        }
    }
}

private struct BukaShift: View {
    var kasir: Kasir
    var ulang: () -> Void
    @Environment(Gudang.self) private var gudang
    @State private var mesin = 0
    @State private var kas = "0"
    @State private var tindakan = Tindakan()

    var body: some View {
        Form {
            Picker(t("mesin_kasir"), selection: $mesin) { ForEach(kasir.mesin) { Text($0.name).tag($0.id) } }
            LabeledContent(t("kas_awal")) { AngkaBulat(teks: $kas, tanda: "kas") }
            Keliru(tindakan.galat)
            TombolUtama(judul: t("mulai_jual"), tanda: "buka-shift", mati: mesin == 0 || tindakan.sibuk) {
                tindakan.jalan {
                    try await gudang.bukaShift(mesin: mesin, kas: Double(kas) ?? 0)
                    ulang()
                }
            }
        }
        .onAppear { mesin = kasir.mesin.first?.id ?? 0 }
    }
}

struct AngkaBulat: View {
    @Binding var teks: String
    var tanda: String

    var body: some View {
        TextField("0", text: $teks)
            .keyboardType(.numberPad).multilineTextAlignment(.trailing)
            .onChange(of: teks) { _, v in
                let bersih = String(v.filter(\.isWholeNumber).prefix(12))
                if bersih != v { teks = bersih }
            }
            .accessibilityIdentifier(tanda)
    }
}

struct Tagihan: Identifiable {
    var id = UUID()
    var total: Int
    var promo: [String]
    var luring: Bool
}

struct Selesai: Identifiable {
    var id: String { jual.id }
    var jual: Penjualan
    var baris: [Baris]
    var cara: String
    var uang: Double
}

private struct Jual: View {
    var kasir: Kasir
    var ulang: () -> Void
    @Environment(Gudang.self) private var gudang
    @State private var keranjang: [Baris] = []
    @State private var pelanggan: Int?
    @State private var kata = ""
    @State private var tagihan: Tagihan?
    @State private var selesai: Selesai?
    @State private var lihat = false
    @State private var antre = false
    @State private var tutup = false
    @State private var tindakan = Tindakan()

    private var jumlah: Jumlah { hitung(keranjang, termasukPajak: kasir.hargaTermasukPajak) }

    var body: some View {
        VStack(spacing: 0) {
            BarisCari(kata: $kata, onKirim: kode).textFieldStyle(.roundedBorder).padding(.horizontal).padding(.vertical, 8)
            if !gudang.tertunda.isEmpty {
                Button(t("belum_terkirim", gudang.tertunda.count)) { antre = true }
                    .tint(.red).padding(.bottom, 6).accessibilityIdentifier("antrean")
            }
            Keliru(tindakan.galat).padding(.horizontal)
            ScrollView {
                LazyVGrid(columns: [GridItem(.adaptive(minimum: 150), spacing: 10)], spacing: 10) {
                    ForEach(Array(gudang.cari(kata).enumerated()), id: \.element.id) { i, b in
                        KartuBarang(barang: b, tanda: "barang-\(i)") { tambah(gudang.baris(b)) }
                    }
                }
                .padding()
            }
            .background(Color(.systemGroupedBackground))
            bawah
        }
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) {
                Menu(t("kasir"), systemImage: "ellipsis.circle") {
                    Button(t("perbarui"), systemImage: "arrow.clockwise", action: perbarui)
                    Button(t("tutup_shift"), systemImage: "lock") { tutup = true }.accessibilityIdentifier("tutup-shift")
                }
                .accessibilityIdentifier("menu-shift")
            }
        }
        .sheet(isPresented: $lihat) { LembarKeranjang(kasir: kasir, keranjang: $keranjang, pelanggan: $pelanggan) }
        .sheet(item: $tagihan) { x in
            LembarBayar(kasir: kasir, tagihan: x, adaPelanggan: pelanggan != nil) { cara, uang in
                let isi = keranjang
                let p = try await gudang.jual(isi, cara: cara, uang: uang, total: x.total, pelanggan: pelanggan, luring: x.luring)
                keranjang = []
                pelanggan = nil
                return Selesai(jual: p, baris: isi, cara: kasir.cara[cara] ?? cara, uang: uang)
            }
        }
        .sheet(isPresented: $antre) { LembarAntrean() }
        .sheet(isPresented: $tutup) { LembarTutup(selesai: ulang) }
    }

    private var bawah: some View {
        VStack(spacing: 8) {
            HStack {
                Button("\(t("keranjang")) (\(banyak(keranjang.reduce(0) { $0 + $1.qty })))") { lihat = true }.accessibilityIdentifier("keranjang")
                Spacer()
                Text(rp(jumlah.total)).font(.title2.weight(.semibold)).monospacedDigit().accessibilityIdentifier("total")
            }
            TombolUtama(judul: t("bayar"), tanda: "bayar", mati: keranjang.isEmpty || tindakan.sibuk) {
                tindakan.jalan {
                    let s = try await gudang.hitungServer(keranjang, pelanggan: pelanggan)
                    tagihan = Tagihan(total: s.map { Int($0.total.rounded()) } ?? jumlah.total, promo: s?.promo ?? [], luring: s == nil)
                }
            }
        }
        .padding()
        .background(.bar)
    }

    private func tambah(_ b: Baris) {
        tindakan.galat = nil
        if let i = keranjang.firstIndex(where: { $0.kunci == b.kunci }) { keranjang[i].qty += 1 } else { keranjang.append(b) }
    }

    private func kode(_ k: String) {
        if let b = gudang.menurutKode(k) {
            tambah(b)
            kata = ""
        } else if gudang.cari(k).isEmpty {
            tindakan.galat = t("barang_tidak_ada")
        } else {
            kata = k
        }
    }

    private func perbarui() {
        tindakan.jalan {
            _ = try await gudang.kasir()
            try await gudang.unduhKatalog()
        }
    }
}

private struct KartuBarang: View {
    var barang: Barang
    var tanda: String
    var aksi: () -> Void

    var body: some View {
        Button(action: aksi) {
            VStack(alignment: .leading, spacing: 6) {
                Text(barang.nama).font(.subheadline.weight(.medium)).lineLimit(2, reservesSpace: true).multilineTextAlignment(.leading)
                HStack {
                    Text(rp(barang.harga)).font(.subheadline).minimumScaleFactor(0.8).lineLimit(1)
                    Spacer()
                    if let s = barang.stok { Redup(banyak(s)) }
                }
            }
            .padding(12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(Color(.secondarySystemGroupedBackground), in: .rect(cornerRadius: 12))
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier(tanda)
    }
}
