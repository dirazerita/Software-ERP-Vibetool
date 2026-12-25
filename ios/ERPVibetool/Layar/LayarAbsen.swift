import SwiftUI

struct LayarAbsen: View {
    @Environment(Gudang.self) private var gudang
    @State private var tindakan = Tindakan()
    @State private var pencari = PencariLokasi()
    @State private var potret = false
    @State private var cuti = false
    @State private var kabar: String?

    var body: some View {
        Muat(ambil: { try await gudang.absen() }) { d, ulang in
            let masuk = d.hariIni?.masuk ?? "", pulang = d.hariIni?.pulang ?? ""
            List {
                Section {
                    VStack(alignment: .leading, spacing: 4) {
                        Text(d.nama).font(.headline)
                        if let s = d.shift { Redup(s) }
                    }
                    Text(masuk.isEmpty ? t("belum_absen") : [t("jam_masuk", masuk), pulang.isEmpty ? "" : t("jam_pulang", pulang)].filter { !$0.isEmpty }.joined(separator: ", "))
                        .accessibilityIdentifier("status-absen")
                    if d.fotoWajib { Redup(t("perlu_foto")) }
                    Keliru(tindakan.galat)
                    if pulang.isEmpty {
                        TombolUtama(judul: t(tindakan.sibuk ? "mencari_lokasi" : masuk.isEmpty ? "absen_masuk" : "absen_pulang"), tanda: "absen", mati: tindakan.sibuk) {
                            if !d.fotoWajib { kirim(d, nil, ulang) } else if PotretWajah.bisa { potret = true } else { tindakan.galat = t("tanpa_kamera") }
                        }
                    } else {
                        Redup(t("sudah_lengkap"))
                    }
                }
                Section {
                    LabeledContent(t("sisa_cuti", Int(d.sisaCuti))) {
                        Button(t("ajukan_cuti")) { kabar = nil; cuti = true }.accessibilityIdentifier("ajukan-cuti")
                    }
                    if let kabar { Text(kabar).foregroundStyle(Color.accentColor).accessibilityIdentifier("kabar") }
                    ForEach(Array(d.cuti.prefix(5).enumerated()), id: \.offset) { _, x in DuaRedup("\(x.jenis ?? ""), \(x.mulai) - \(x.sampai)", x.status) }
                }
                Section(t("riwayat")) {
                    ForEach(Array(d.riwayat.enumerated()), id: \.offset) { _, x in
                        let jam = [x.masuk, x.pulang].compactMap { $0 }.joined(separator: " - ")
                        LabeledContent(x.tanggal, value: jam.isEmpty ? x.status ?? "" : jam)
                    }
                }
            }
            .refreshable { ulang() }
            .fullScreenCover(isPresented: $potret) {
                PotretWajah { gambar in
                    potret = false
                    if let gambar { kirim(d, fotoKecil(gambar), ulang) }
                }
                .ignoresSafeArea()
            }
            .sheet(isPresented: $cuti) {
                FormulirCuti(jenis: d.jenisCuti) { hari in
                    kabar = t("cuti_terkirim", hari)
                    ulang()
                }
            }
        }
    }

    private func kirim(_ d: Absen, _ foto: String?, _ ulang: @escaping () -> Void) {
        tindakan.jalan {
            let l = await pencari.cari()
            if l == nil && d.lokasiWajib { throw Galat(pesan: t("izin_lokasi")) }
            try await gudang.catatAbsen(lat: l?.coordinate.latitude, lng: l?.coordinate.longitude, akurasi: l?.horizontalAccuracy, palsu: l?.sourceInformation?.isSimulatedBySoftware ?? false, foto: foto)
            ulang()
        }
    }
}

private struct FormulirCuti: View {
    var jenis: [Pilih]
    var selesai: (Int) -> Void
    @Environment(Gudang.self) private var gudang
    @Environment(\.dismiss) private var tutup
    @State private var pilih = 0
    @State private var mulai = Date()
    @State private var sampai = Date()
    @State private var alasan = ""
    @State private var tindakan = Tindakan()

    var body: some View {
        NavigationStack {
            Form {
                Picker(t("jenis"), selection: $pilih) { ForEach(jenis) { Text($0.name).tag($0.id) } }
                DatePicker(t("mulai"), selection: $mulai, displayedComponents: .date)
                DatePicker(t("sampai"), selection: $sampai, in: mulai..., displayedComponents: .date)
                TextField(t("alasan"), text: $alasan, axis: .vertical).accessibilityIdentifier("alasan")
                Keliru(tindakan.galat)
            }
            .navigationTitle(t("ajukan_cuti"))
            .navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button(t("batal")) { tutup() } }
                ToolbarItem(placement: .confirmationAction) {
                    Button(t("kirim"), action: kirim)
                        .disabled(pilih == 0 || alasan.trimmingCharacters(in: .whitespaces).isEmpty || tindakan.sibuk)
                        .accessibilityIdentifier("kirim-cuti")
                }
            }
        }
        .onAppear {
            pilih = jenis.first?.id ?? 0
            #if DEBUG
            // Uji layar mengajukan rentang beberapa hari supaya tetap lolos saat dijalankan di hari libur.
            sampai = Calendar.current.date(byAdding: .day, value: UserDefaults.standard.integer(forKey: "hariCuti"), to: mulai) ?? mulai
            #endif
        }
        .onChange(of: mulai) { if sampai < mulai { sampai = mulai } }
    }

    private func hari(_ d: Date) -> String { d.formatted(.verbatim("\(year: .defaultDigits)-\(month: .twoDigits)-\(day: .twoDigits)", timeZone: .current, calendar: Calendar(identifier: .gregorian))) }

    private func kirim() {
        tindakan.jalan {
            let n = try await gudang.cuti(jenis: pilih, mulai: hari(mulai), sampai: hari(sampai), alasan: alasan)
            tutup()
            selesai(n)
        }
    }
}
