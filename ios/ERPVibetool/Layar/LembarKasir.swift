import SwiftUI

struct LembarKeranjang: View {
    var kasir: Kasir
    @Binding var keranjang: [Baris]
    @Binding var pelanggan: Int?
    @Environment(\.dismiss) private var tutup

    var body: some View {
        let h = hitung(keranjang, termasukPajak: kasir.hargaTermasukPajak)
        NavigationStack {
            List {
                Picker(t("pelanggan"), selection: $pelanggan) {
                    Text(t("pelanggan_umum")).tag(Int?.none)
                    ForEach(kasir.pelanggan) { Text($0.name).tag(Int?.some($0.id)) }
                }
                .pickerStyle(.navigationLink)
                if keranjang.isEmpty { Redup(t("keranjang_kosong")) }
                ForEach(keranjang, id: \.kunci) { b in
                    if let i = keranjang.firstIndex(where: { $0.kunci == b.kunci }) { baris(b, i) }
                }
                Section {
                    DuaRedup(t("pajak"), rp(h.pajak))
                    LabeledContent { Text(rp(h.total)).fontWeight(.semibold) } label: { Text(t("total")).fontWeight(.semibold) }
                }
            }
            .navigationTitle(t("keranjang"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .confirmationAction) { Button(t("tutup")) { tutup() }.accessibilityIdentifier("tutup-keranjang") } }
        }
    }

    private func baris(_ b: Baris, _ i: Int) -> some View {
        VStack(alignment: .leading, spacing: 8) {
            LabeledContent { Text(rp(b.jumlah)) } label: { Text(b.nama).fontWeight(.medium) }
            HStack {
                Button("-") { ubah(b.kunci) { $0.qty -= 1 } }.accessibilityLabel(t("kurangi", b.nama))
                Text("\(banyak(b.qty)) \(b.namaSatuan)")
                Button("+") { ubah(b.kunci) { $0.qty += 1 } }.accessibilityLabel(t("tambah", b.nama))
                Spacer()
                IsianDiskon(awal: b.disk, maks: kasir.diskonMaks) { d in ubah(b.kunci) { $0.disk = d } }.frame(width: 100)
            }
            .buttonStyle(.bordered)
            if b.lacak != "tidak" {
                TextField(t("lot"), text: Binding(get: { b.lot }, set: { v in ubah(b.kunci) { $0.lot = v } })).textFieldStyle(.roundedBorder)
            }
        }
        .padding(.vertical, 4)
    }

    private func ubah(_ kunci: String, _ aksi: (inout Baris) -> Void) {
        guard let i = keranjang.firstIndex(where: { $0.kunci == kunci }) else { return }
        aksi(&keranjang[i])
        if keranjang[i].qty <= 0 { keranjang.remove(at: i) }
    }
}

private struct IsianDiskon: View {
    var awal: Double
    var maks: Double
    var onUbah: (Double) -> Void
    @State private var teks = ""

    var body: some View {
        TextField(t("diskon"), text: $teks)
            .keyboardType(.decimalPad).textFieldStyle(.roundedBorder).multilineTextAlignment(.trailing)
            .onAppear { teks = awal > 0 ? banyak(awal) : "" }
            .onChange(of: teks) { _, v in onUbah(min(max(Double(v.replacingOccurrences(of: ",", with: ".")) ?? 0, 0), maks)) }
    }
}

struct LembarBayar: View {
    var kasir: Kasir
    var tagihan: Tagihan
    var adaPelanggan: Bool
    var kirim: (String, Double) async throws -> Selesai
    @Environment(\.dismiss) private var tutup
    @State private var cara = "tunai"
    @State private var uang = ""
    @State private var selesai: Selesai?
    @State private var tindakan = Tindakan()

    private var terima: Int { Int(uang) ?? 0 }

    var body: some View {
        NavigationStack {
            if let selesai { IsiSelesai(kasir: kasir, isi: selesai) { tutup() } } else { formulir }
        }
        .interactiveDismissDisabled(tindakan.sibuk || selesai != nil)
        .onAppear { uang = String(tagihan.total) }
    }

    private var formulir: some View {
        Form {
            if !tagihan.promo.isEmpty { Text(t("promo", tagihan.promo.joined(separator: ", "))).foregroundStyle(Color.accentColor) }
            if tagihan.luring { Redup(t("galat_sambung")) }
            Picker(t("cara_bayar"), selection: $cara) { ForEach(kasir.daftarCara, id: \.kunci) { Text($0.nama).tag($0.kunci) } }
                .accessibilityIdentifier("cara")
            if cara != "tempo" { LabeledContent(t("uang_diterima")) { AngkaBulat(teks: $uang, tanda: "uang") } }
            if cara == "tunai" {
                LazyVGrid(columns: [GridItem(.adaptive(minimum: 110))], spacing: 8) {
                    ForEach(pecahan(tagihan.total), id: \.self) { p in Button(rp(p)) { uang = String(p) }.accessibilityIdentifier("pecahan-\(p)") }
                }
                .buttonStyle(.bordered)
                if terima > tagihan.total { Text(t("uang_kembali", rp(terima - tagihan.total))).fontWeight(.semibold).accessibilityIdentifier("kembali") }
            }
            Keliru(tindakan.galat)
            TombolUtama(judul: t("selesaikan"), tanda: "selesaikan", mati: tindakan.sibuk, aksi: bayar)
                .listRowInsets(EdgeInsets()).listRowBackground(Color.clear)
        }
        .onChange(of: cara) { uang = String(tagihan.total) }
        .navigationTitle(rp(tagihan.total))
        .navigationBarTitleDisplayMode(.inline)
        .toolbar { ToolbarItem(placement: .cancellationAction) { Button(t("batal")) { tutup() }.disabled(tindakan.sibuk) } }
    }

    private func bayar() {
        if cara == "tempo" {
            if !adaPelanggan { tindakan.galat = t("pilih_pelanggan"); return }
        } else if terima < tagihan.total {
            tindakan.galat = t("uang_kurang")
            return
        } else if cara != "tunai" && terima > tagihan.total {
            tindakan.galat = t("harus_pas")
            return
        }
        let bayar = cara == "tempo" ? 0 : Double(terima)
        tindakan.jalan { selesai = try await kirim(cara, bayar) }
    }
}

private struct IsiSelesai: View {
    var kasir: Kasir
    var isi: Selesai
    var tutup: () -> Void

    private var kembali: Double { max(0, isi.uang - Double(isi.jual.total)) }

    var body: some View {
        VStack(spacing: 12) {
            Spacer()
            Image(systemName: isi.jual.terkirim ? "checkmark.circle.fill" : "tray.and.arrow.up.fill").font(.system(size: 52)).foregroundStyle(Color.accentColor)
            Text(isi.jual.sebutan).foregroundStyle(.secondary).accessibilityIdentifier("nomor")
            Text(rp(isi.jual.total)).font(.largeTitle.bold())
            if kembali > 0 { Text(t("uang_kembali", rp(kembali))).font(.title3.weight(.semibold)) }
            if !isi.jual.terkirim { Text(t("tersimpan_luring")).multilineTextAlignment(.center).foregroundStyle(.secondary).accessibilityIdentifier("luring") }
            Spacer()
            ShareLink(item: struk) { Label(t("bagikan_struk"), systemImage: "square.and.arrow.up") }
            TombolUtama(judul: t("jual_lagi"), tanda: "jual-lagi", aksi: tutup)
        }
        .padding()
        .navigationTitle(t("penjualan_selesai"))
        .navigationBarTitleDisplayMode(.inline)
    }

    private var struk: String {
        var s = [kasir.toko.nama, kasir.toko.alamat ?? "", isi.jual.sebutan, isi.jual.waktu.formatted(date: .numeric, time: .shortened), ""]
        s += isi.baris.map { "\($0.nama)\n  \(banyak($0.qty)) \($0.namaSatuan) x \(rp($0.harga)) = \(rp($0.jumlah))" }
        s += ["", "\(t("total")) \(rp(isi.jual.total))", "\(isi.cara) \(rp(isi.uang))"]
        if kembali > 0 { s.append(t("uang_kembali", rp(kembali))) }
        s += ["", kasir.pesanStruk ?? "", Merek.depan + Merek.tautan]
        return s.joined(separator: "\n")
    }
}

struct LembarAntrean: View {
    @Environment(Gudang.self) private var gudang
    @Environment(\.dismiss) private var tutup
    @State private var tindakan = Tindakan()

    var body: some View {
        let isi = gudang.tertunda
        NavigationStack {
            List {
                if isi.isEmpty { Text(t("semua_terkirim")) }
                ForEach(isi) { p in
                    VStack(alignment: .leading, spacing: 4) {
                        LabeledContent(p.waktu.formatted(date: .numeric, time: .shortened), value: rp(p.total))
                        if let g = p.galat { Keliru(g) } else { Redup(t("menunggu_jaringan")) }
                    }
                }
                if !isi.isEmpty {
                    TombolUtama(judul: t("kirim_sekarang"), tanda: "kirim-sekarang", mati: tindakan.sibuk) { tindakan.jalan { await gudang.kirimAntrean() } }
                }
            }
            .navigationTitle(isi.isEmpty ? t("semua_terkirim") : t("belum_terkirim", isi.count))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button(t("tutup")) { tutup() }.accessibilityIdentifier("tutup-antrean") } }
        }
    }
}

struct LembarTutup: View {
    var selesai: () -> Void
    @Environment(Gudang.self) private var gudang
    @Environment(\.dismiss) private var tutup
    @State private var laci: Double?
    @State private var kas = ""
    @State private var selisih: Double?
    @State private var tindakan = Tindakan()

    var body: some View {
        NavigationStack {
            Form {
                if let selisih {
                    Text(t("selisih", rp(selisih))).accessibilityIdentifier("selisih")
                    TombolUtama(judul: t("tutup"), tanda: "selesai-tutup") { tutup(); selesai() }
                } else {
                    if let laci {
                        Text(t("seharusnya", rp(laci)))
                        LabeledContent(t("kas_dihitung")) { AngkaBulat(teks: $kas, tanda: "kas") }
                    }
                    Keliru(tindakan.galat)
                    TombolUtama(judul: t("tutup_shift"), tanda: "sah-tutup", mati: laci == nil || tindakan.sibuk) {
                        tindakan.jalan { selisih = try await gudang.tutupShift(kas: Double(kas) ?? 0) }
                    }
                }
            }
            .navigationTitle(t("tutup_shift"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar { if selisih == nil { ToolbarItem(placement: .cancellationAction) { Button(t("batal")) { tutup() } } } }
        }
        .interactiveDismissDisabled(selisih != nil)
        .onAppear {
            tindakan.jalan {
                await gudang.kirimAntrean()
                let d = try await gudang.kasir()
                guard d.segar else { throw Galat(pesan: t("galat_sambung"), kode: 0) }
                laci = d.isi.shift?.laci
                kas = String(Int((laci ?? 0).rounded()))
            }
        }
    }
}
