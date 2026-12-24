import BackgroundTasks
import Foundation
import Network
import Observation
import UIKit

private struct Kosong: Encodable {}

/// Satu pintu ke data: server bila tersambung, simpanan perangkat bila tidak.
@MainActor
@Observable
final class Gudang {
    static let tugas = "com.jodmdia.erp.kirim"

    private(set) var akun: Akun?
    private(set) var katalog: [Barang]
    private(set) var penjualan: [Penjualan]
    var server: String { akun?.server ?? simpanan.baca("server") ?? "" }
    var tertunda: [Penjualan] { penjualan.filter { !$0.terkirim } }

    @ObservationIgnored private let simpanan: Simpanan
    @ObservationIgnored private let brankas: Brankas
    @ObservationIgnored private let pantau = NWPathMonitor()
    @ObservationIgnored private var pengiriman: Task<Bool, Never>?
    @ObservationIgnored private var sedangDikirim: Set<String> = []

    init(simpanan: Simpanan = Simpanan(), brankas: Brankas = Brankas()) {
        self.simpanan = simpanan
        self.brankas = brankas
        // Rantai Kunci tetap ada setelah aplikasi dihapus. Pemasangan baru selalu mulai dari layar masuk.
        if simpanan.baca("terpasang", Bool.self) == nil {
            brankas.simpan(nil)
            try? simpanan.tulis("terpasang", true)
        }
        akun = brankas.baca()
        katalog = simpanan.baca("katalog") ?? []
        penjualan = simpanan.baca("penjualan") ?? []
        pantau.pathUpdateHandler = { [weak self] p in
            guard p.status == .satisfied else { return }
            Task { await self?.kirimAntrean() }
        }
        pantau.start(queue: .main)
    }

    // MARK: Akun

    private func api<T: Decodable>(_ jalur: String, _ isi: (any Encodable)? = nil, sebagai: T.Type = T.self) async throws -> T {
        guard let a = akun else { throw Galat(pesan: t("galat_masuk"), kode: 401) }
        do {
            return try await Api.kirim(a.server, a.token, jalur, isi: isi)
        } catch let g as Galat where g.kode == 401 {
            // Penjualan yang belum terkirim tetap disimpan; masuk lagi akan mengirimnya.
            if akun?.token == a.token { lupakan() }
            throw g
        }
    }

    private func lupakan() {
        brankas.simpan(nil)
        akun = nil
    }

    func masuk(server: String, email: String, sandi: String, kode: String) async throws {
        struct Isi: Encodable { var email, sandi: String; var kode: String?; var perangkat: String }
        let alamat = Api.rapikan(server)
        let k = kode.trimmingCharacters(in: .whitespaces)
        let d: IzinMasuk = try await Api.kirim(alamat, nil, "masuk", isi: Isi(email: email.trimmingCharacters(in: .whitespaces), sandi: sandi, kode: k.isEmpty ? nil : k, perangkat: UIDevice.current.model))
        // Penjualan tertunda milik server atau orang lain tidak boleh terkirim lewat akun ini.
        let pemilik = "\(alamat)|\(d.pengguna.email)"
        if !tertunda.isEmpty, let lama: String = simpanan.baca("pemilik"), lama != pemilik { throw Galat(pesan: t("galat_pemilik"), kode: 409) }
        try? simpanan.tulis("server", alamat)
        try? simpanan.tulis("pemilik", pemilik)
        pakai(d, alamat)
        await kirimAntrean()
    }

    private func pakai(_ d: IzinMasuk, _ alamat: String) {
        let a = Akun(server: alamat, token: d.token, pengguna: d.pengguna, perusahaan: d.perusahaan, pilihan: d.pilihan)
        brankas.simpan(a)
        kosongkanKatalog()
        akun = a
    }

    private func kosongkanKatalog() {
        katalog = []
        simpanan.buang("katalog", "kasir", "beranda")
    }

    func pindah(_ perusahaan: Int) async throws {
        guard let a = akun else { return }
        await kirimAntrean()
        guard tertunda.isEmpty else { throw Galat(pesan: t("galat_pindah"), kode: 409) }
        let d: IzinMasuk = try await api("pindah", ["perusahaan": perusahaan])
        pakai(d, a.server)
    }

    func keluar() async throws {
        await kirimAntrean()
        guard tertunda.isEmpty else { throw Galat(pesan: t("galat_keluar"), kode: 409) }
        _ = try? await api("keluar", Kosong(), sebagai: Bool.self)
        kosongkanKatalog()
        lupakan()
    }

    // MARK: Data dengan simpanan

    /// Ambil dari server dan simpan; bila tidak tersambung pakai simpanan terakhir.
    private func tersimpan<T: Codable>(_ nama: String) async throws -> (T, Bool) {
        do {
            let d: T = try await api(nama)
            try? simpanan.tulis(nama, d)
            return (d, true)
        } catch let g as Galat where g.luring {
            guard let lama: T = simpanan.baca(nama) else { throw g }
            return (lama, false)
        }
    }

    func beranda() async throws -> (isi: Beranda, segar: Bool) {
        let (d, s): (Beranda, Bool) = try await tersimpan("beranda")
        return (d, s)
    }

    func kasir() async throws -> (isi: Kasir, segar: Bool) {
        let (d, s): (Kasir, Bool) = try await tersimpan("kasir")
        return (d, s)
    }

    // MARK: Katalog

    func unduhKatalog() async throws {
        guard let a = akun else { throw Galat(pesan: t("galat_masuk"), kode: 401) }
        var isi: [Barang] = []
        var halaman = 1
        while true {
            // Halaman kosong berarti sudah sampai akhir; jumlahnya tetap 500 per halaman.
            let d: [Barang] = try await api("kasir/katalog?halaman=\(halaman)")
            isi += d
            if d.count < 500 { break }
            halaman += 1
        }
        guard akun?.token == a.token else { return }
        katalog = isi.sorted { $0.nama.localizedCaseInsensitiveCompare($1.nama) == .orderedAscending }
        simpanan.tulisNanti("katalog", katalog)
    }

    func cari(_ kata: String) -> [Barang] {
        let k = kata.trimmingCharacters(in: .whitespaces)
        if k.isEmpty { return Array(katalog.prefix(60)) }
        return Array(katalog.lazy.filter { $0.kode == k || $0.nama.localizedCaseInsensitiveContains(k) || $0.sku.localizedCaseInsensitiveContains(k) }.prefix(60))
    }

    /// Kode batang satuan besar, misalnya dus, langsung memakai satuan dan harga itu.
    func menurutKode(_ kode: String) -> Baris? {
        let k = kode.trimmingCharacters(in: .whitespaces)
        guard !k.isEmpty else { return nil }
        if let b = katalog.first(where: { $0.kode == k || $0.sku.caseInsensitiveCompare(k) == .orderedSame }) { return baris(b) }
        for b in katalog {
            if let u = b.lain.first(where: { $0.kode == k }) { return baris(b, u) }
        }
        return nil
    }

    func baris(_ b: Barang, _ u: SatuanLain? = nil) -> Baris {
        Baris(id: b.id, nama: b.nama, satuan: u?.satuan ?? b.satuan ?? 0, namaSatuan: u?.namaSatuan ?? b.namaSatuan, harga: u?.harga ?? b.harga, pajak: b.pajak, lacak: b.lacak ?? "tidak")
    }

    // MARK: Kasir

    private func ubahShift(_ s: Shift?) {
        guard var k: Kasir = simpanan.baca("kasir") else { return }
        k.shift = s
        try? simpanan.tulis("kasir", k)
    }

    func bukaShift(mesin: Int, kas: Double) async throws {
        struct Isi: Encodable { var mesin: Int; var kas: Double }
        let s: Shift = try await api("kasir/buka", Isi(mesin: mesin, kas: kas))
        ubahShift(s)
    }

    func tutupShift(kas: Double) async throws -> Double {
        struct Hasil: Decodable { var selisih: Double }
        await kirimAntrean()
        guard tertunda.isEmpty else { throw Galat(pesan: t("galat_tutup"), kode: 409) }
        let h: Hasil = try await api("kasir/tutup", ["kas": kas])
        ubahShift(nil)
        return h.selisih
    }

    /// Total dengan promo dan harga pelanggan dari server, atau nil bila sedang luring.
    func hitungServer(_ baris: [Baris], pelanggan: Int?) async throws -> HasilHitung? {
        do {
            return try await api("kasir/hitung", IsiHitung(baris: baris.map(IsiBaris.init), pelanggan: pelanggan))
        } catch let g as Galat where g.luring {
            return nil
        }
    }

    /// Penjualan disimpan dulu, baru dikirim. Bila jawaban server tidak sampai atau aplikasi mati di tengah jalan,
    /// kiriman ulangnya memakai nomor yang sama, sehingga tidak pernah tercatat dua kali.
    func jual(_ baris: [Baris], cara: String, uang: Double, total: Int, pelanggan: Int?, luring: Bool) async throws -> Penjualan {
        let waktu = Date()
        let isi = IsiJual(ref: UUID().uuidString.lowercased(), baris: baris.map(IsiBaris.init), pelanggan: pelanggan, waktu: waktu.ISO8601Format(), bayar: [IsiBayar(cara: cara, jumlah: uang)], luring: true)
        var jual = Penjualan(isi: isi, total: total, waktu: waktu)
        penjualan.append(jual)
        do {
            try simpanan.tulis("penjualan", penjualan)
        } catch {
            penjualan.removeAll { $0.id == jual.id }
            throw Galat(pesan: t("galat_simpan"))
        }
        if !luring {
            sedangDikirim.insert(jual.id)
            defer { sedangDikirim.remove(jual.id) }
            var kini = isi
            kini.luring = false
            do {
                let r: HasilJual = try await api("kasir/jual", kini)
                jual.terkirim = true
                jual.nomor = r.nomor
                jual.total = Int(r.total.rounded())
                ganti(jual)
            } catch let g as Galat where !g.luring && g.kode != 401 {
                // Ditolak saat pembeli masih di depan kasir: belum menjadi penjualan.
                penjualan.removeAll { $0.id == jual.id }
                try? simpanan.tulis("penjualan", penjualan)
                throw g
            } catch {}
        }
        for b in baris {
            if let i = katalog.firstIndex(where: { $0.id == b.id && ($0.satuan ?? 0) == b.satuan }), let s = katalog[i].stok { katalog[i].stok = s - b.qty }
        }
        simpanan.tulisNanti("katalog", katalog)
        return jual
    }

    private func ganti(_ p: Penjualan) {
        guard let i = penjualan.firstIndex(where: { $0.id == p.id }) else { return }
        penjualan[i] = p
        try? simpanan.tulis("penjualan", penjualan)
    }

    /// true bila semua terkirim atau sisanya memang ditolak server.
    @discardableResult
    func kirimAntrean() async -> Bool {
        if let p = pengiriman { return await p.value }
        let p = Task { await kirimSemua() }
        pengiriman = p
        defer { pengiriman = nil }
        return await p.value
    }

    private func kirimSemua() async -> Bool {
        guard akun != nil else { return false }
        for var j in tertunda where !sedangDikirim.contains(j.id) {
            do {
                let r: HasilJual = try await api("kasir/jual", j.isi)
                j.terkirim = true
                j.nomor = r.nomor
                j.galat = nil
                ganti(j)
            } catch let g as Galat where !g.luring && g.kode != 401 && g.kode != 429 {
                j.galat = g.pesan
                ganti(j)
            } catch {
                return false
            }
        }
        let batas = Date().addingTimeInterval(-30 * 86_400)
        if penjualan.contains(where: { $0.terkirim && $0.waktu < batas }) {
            penjualan.removeAll { $0.terkirim && $0.waktu < batas }
            try? simpanan.tulis("penjualan", penjualan)
        }
        return true
    }

    /// Selama aplikasi terbuka, antrean dicoba lagi tiap 15 detik walau tanda jaringannya tidak berubah.
    func jaga() async {
        while !Task.isCancelled {
            try? await Task.sleep(for: .seconds(15))
            if tertunda.contains(where: { $0.galat == nil }) { await kirimAntrean() }
        }
    }

    /// Minta iOS membangunkan aplikasi untuk mengirim sisa antrean di belakang layar.
    func jadwalkan() {
        guard !tertunda.isEmpty else { return }
        let r = BGAppRefreshTaskRequest(identifier: Self.tugas)
        r.earliestBeginDate = Date(timeIntervalSinceNow: 60)
        try? BGTaskScheduler.shared.submit(r)
    }

    // MARK: Lainnya

    func absen() async throws -> Absen { try await api("absen") }

    func catatAbsen(lat: Double?, lng: Double?, akurasi: Double?, palsu: Bool, foto: String?) async throws {
        struct Isi: Encodable { var lat, lng, akurasi: Double?; var palsu: Bool; var foto: String? }
        _ = try await api("absen", Isi(lat: lat, lng: lng, akurasi: akurasi, palsu: palsu, foto: foto), sebagai: Hari.self)
    }

    func cuti(jenis: Int, mulai: String, sampai: String, alasan: String) async throws -> Int {
        struct Isi: Encodable { var jenis: Int; var mulai, sampai, alasan: String }
        struct Hasil: Decodable { var hari: Double }
        let h: Hasil = try await api("cuti", Isi(jenis: jenis, mulai: mulai, sampai: sampai, alasan: alasan))
        return Int(h.hari)
    }

    func persetujuan() async throws -> [Persetujuan] { try await api("persetujuan") }

    func putuskan(_ id: Int, setuju: Bool, catatan: String = "") async throws {
        struct Isi: Encodable { var setuju: Bool; var catatan: String? }
        _ = try await api("persetujuan/\(id)", Isi(setuju: setuju, catatan: catatan.isEmpty ? nil : catatan), sebagai: Bool.self)
    }

    func stok(_ kata: String) async throws -> [Stok] {
        try await api("stok?cari=" + (kata.addingPercentEncoding(withAllowedCharacters: .alphanumerics) ?? ""))
    }
}
