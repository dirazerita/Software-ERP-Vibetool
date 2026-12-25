import SwiftUI

struct LayarBeranda: View {
    var akun: Akun
    @Environment(Gudang.self) private var gudang
    @Environment(\.openURL) private var buka
    @State private var tindakan = Tindakan()
    @State private var kali = 0

    var body: some View {
        Muat(ambil: { try await gudang.beranda() }) { hasil, ulang in
            let d = hasil.isi
            List {
                if !hasil.segar { Redup(t("luring")) }
                if !d.angka.isEmpty {
                    Section {
                        LazyVGrid(columns: [GridItem(.adaptive(minimum: 140), alignment: .leading)], alignment: .leading, spacing: 16) {
                            ForEach(Array(d.angka.enumerated()), id: \.offset) { _, a in
                                VStack(alignment: .leading, spacing: 4) {
                                    Redup(a.label)
                                    Text(a.nilai).font(.headline).minimumScaleFactor(0.7).lineLimit(1)
                                }
                                .accessibilityElement(children: .combine)
                            }
                        }
                        .padding(.vertical, 4)
                    }
                }
                Section {
                    if d.menu.kasir { menu(.kasir, "cart", tanda: gudang.tertunda.count) }
                    if d.menu.absen { menu(.absen, "clock") }
                    menu(.persetujuan, "checkmark.circle", tanda: d.persetujuan)
                    if d.menu.stok { menu(.stok, "shippingbox") }
                }
                if !d.pengumuman.isEmpty {
                    Section(t("pengumuman")) {
                        ForEach(Array(d.pengumuman.enumerated()), id: \.offset) { _, p in
                            VStack(alignment: .leading, spacing: 4) {
                                Text(p.judul).fontWeight(.semibold)
                                Text(p.isi ?? "").font(.subheadline)
                            }
                        }
                    }
                }
                Section {
                    if akun.pilihan.count > 1 {
                        Picker(t("pindah"), selection: Binding(get: { akun.perusahaan.id }, set: { id in
                            if id != akun.perusahaan.id { tindakan.jalan { try await gudang.pindah(id) } }
                        })) {
                            ForEach(akun.pilihan) { Text($0.name).tag($0.id) }
                        }
                    }
                    Button(t("versi_lengkap")) { if let u = URL(string: akun.server + "/app") { buka(u) } }
                    Button(t("keluar"), role: .destructive) { tindakan.jalan { try await gudang.keluar() } }
                        .accessibilityIdentifier("keluar")
                    Keliru(tindakan.galat)
                } footer: {
                    Merek().padding(.top, 16)
                }
                .disabled(tindakan.sibuk)
            }
            .refreshable { ulang() }
            .onAppear {
                // Kembali dari layar lain: angka dan jumlah persetujuannya mungkin sudah berubah.
                if kali > 0 { ulang() }
                kali += 1
            }
        }
        .navigationTitle(akun.perusahaan.name)
    }

    private func menu(_ l: Layar, _ gambar: String, tanda: Int = 0) -> some View {
        NavigationLink(value: l) { Label(t(l.rawValue), systemImage: gambar) }
            .badge(tanda)
            .accessibilityIdentifier("menu-\(l.rawValue)")
    }
}

struct LayarPersetujuan: View {
    @Environment(Gudang.self) private var gudang
    @State private var tindakan = Tindakan()
    @State private var tolak: Persetujuan?
    @State private var alasan = ""

    var body: some View {
        Muat(ambil: { try await gudang.persetujuan() }) { isi, ulang in
            List {
                Keliru(tindakan.galat)
                if isi.isEmpty { Redup(t("tidak_ada_persetujuan")).accessibilityIdentifier("tidak-ada") }
                ForEach(isi) { a in
                    VStack(alignment: .leading, spacing: 8) {
                        LabeledContent { Text(a.nilai ?? "") } label: { Text(a.judul).fontWeight(.semibold) }
                        Redup([a.pihak ?? "", a.tanggal].filter { !$0.isEmpty }.joined(separator: ", "))
                        HStack {
                            Button(t("setujui")) { putuskan(a, true, ulang) }.buttonStyle(.borderedProminent).accessibilityIdentifier("setujui")
                            Button(t("tolak")) { alasan = ""; tolak = a }.buttonStyle(.bordered).accessibilityIdentifier("tolak")
                        }
                        .disabled(tindakan.sibuk)
                    }
                    .padding(.vertical, 4)
                }
            }
            .refreshable { ulang() }
            .alert(tolak?.judul ?? "", isPresented: Binding(get: { tolak != nil }, set: { if !$0 { tolak = nil } }), presenting: tolak) { a in
                TextField(t("alasan"), text: $alasan)
                Button(t("tolak"), role: .destructive) { putuskan(a, false, ulang) }
                Button(t("batal"), role: .cancel) {}
            }
        }
    }

    private func putuskan(_ a: Persetujuan, _ ya: Bool, _ ulang: @escaping () -> Void) {
        let catatan = ya ? "" : alasan
        tindakan.jalan {
            defer { ulang() }
            try await gudang.putuskan(a.id, setuju: ya, catatan: catatan)
        }
    }
}

struct LayarStok: View {
    @Environment(Gudang.self) private var gudang
    @State private var kata = ""
    @State private var isi: [Stok]?
    @State private var galat: String?

    var body: some View {
        List {
            Section { BarisCari(kata: $kata) { kata = $0 } }
            Keliru(galat)
            if let isi {
                if isi.isEmpty && galat == nil { Redup(t("barang_tidak_ada")) }
                ForEach(isi) { p in
                    VStack(spacing: 6) {
                        HStack(alignment: .firstTextBaseline) {
                            Text(p.nama)
                            Spacer()
                            Text("\(banyak(p.stok)) \(p.satuan ?? "")").layoutPriority(1)
                        }
                        .fontWeight(.semibold)
                        DuaRedup(p.sku ?? "", rp(p.harga))
                        ForEach(Array(p.gudang.enumerated()), id: \.offset) { _, g in DuaRedup(g.nama, banyak(g.stok)) }
                    }
                    .accessibilityElement(children: .combine)
                    .accessibilityIdentifier("stok")
                }
            } else if galat == nil {
                ProgressView()
            }
        }
        .task(id: kata) {
            do {
                try await Task.sleep(for: .milliseconds(300))
                isi = try await gudang.stok(kata)
                galat = nil
            } catch is CancellationError {
            } catch {
                galat = error.localizedDescription
            }
        }
    }
}

struct DuaRedup: View {
    var kiri: String
    var kanan: String

    init(_ kiri: String, _ kanan: String) { self.kiri = kiri; self.kanan = kanan }

    var body: some View { HStack { Redup(kiri); Spacer(); Redup(kanan) } }
}
