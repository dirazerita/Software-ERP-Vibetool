import Foundation

struct Pilih: Codable, Hashable, Identifiable {
    var id: Int
    var name: String
}

struct Orang: Codable, Equatable {
    var id: Int
    var name: String
    var email: String
}

struct Akun: Codable, Equatable {
    var server: String
    var token: String
    var pengguna: Orang
    var perusahaan: Pilih
    var pilihan: [Pilih]
}

struct IzinMasuk: Decodable {
    var token: String
    var pengguna: Orang
    var perusahaan: Pilih
    var pilihan: [Pilih]
}

struct Beranda: Codable {
    struct Angka: Codable { var label: String; var nilai: String }
    struct Menu: Codable { var kasir: Bool; var stok: Bool; var absen: Bool }
    struct Kabar: Codable { var judul: String; var isi: String? }
    var angka: [Angka]
    var persetujuan: Int
    var menu: Menu
    var pengumuman: [Kabar]
}

struct Persetujuan: Decodable, Identifiable {
    var id: Int
    var judul: String
    var pihak: String?
    var nilai: String?
    var tanggal: String
}

struct Stok: Decodable, Identifiable {
    struct Gudang: Decodable { var nama: String; var stok: Double }
    var id: Int
    var sku: String?
    var nama: String
    var satuan: String?
    var harga: Double
    var stok: Double
    var gudang: [Gudang]
}

struct Hari: Decodable {
    var tanggal: String
    var masuk: String?
    var pulang: String?
    var status: String?
}

struct Absen: Decodable {
    struct Cuti: Decodable { var jenis: String?; var mulai: String; var sampai: String; var status: String }
    var nama: String
    var shift: String?
    var fotoWajib: Bool
    var lokasiWajib: Bool
    var hariIni: Hari?
    var riwayat: [Hari]
    var sisaCuti: Double
    var jenisCuti: [Pilih]
    var cuti: [Cuti]
}

struct Shift: Codable, Equatable {
    var id: Int
    var mesin: String?
    var transaksi: Int
    var laci: Double
}

struct Kasir: Codable {
    struct Toko: Codable { var nama: String; var alamat: String?; var telepon: String? }
    static let urutan = ["tunai", "qris", "kartu", "transfer", "ewallet", "tempo"]

    var shift: Shift?
    var mesin: [Pilih]
    var cara: [String: String]
    var hargaTermasukPajak: Bool
    var diskonMaks: Double
    var pesanStruk: String?
    var toko: Toko
    var pelanggan: [Pilih]

    /// Objek JSON tidak menjamin urutan, jadi urutannya ditetapkan di sini.
    var daftarCara: [(kunci: String, nama: String)] {
        cara.map { ($0.key, $0.value) }.sorted { a, b in
            (Self.urutan.firstIndex(of: a.0) ?? 99, a.0) < (Self.urutan.firstIndex(of: b.0) ?? 99, b.0)
        }
    }
}

/// Satuan lain dari barang yang sama, misalnya dus, dengan harga dan kode batangnya sendiri.
struct SatuanLain: Codable, Equatable {
    var satuan: Int
    var namaSatuan: String
    var kode: String
    var harga: Double
}

struct Barang: Codable, Equatable, Identifiable {
    var id: Int
    var sku: String
    var kode: String
    var nama: String
    var satuan: Int?
    var namaSatuan: String
    var harga: Double
    var pajak: Double
    var stok: Double?
    var lacak: String?
    var lain: [SatuanLain]
}

struct IsiBaris: Codable, Equatable {
    var id: Int
    var qty: Double
    var satuan: Int?
    var disk: Double
    var harga: Double
    var lot: String?

    init(_ b: Baris) {
        id = b.id; qty = b.qty; satuan = b.satuan == 0 ? nil : b.satuan; disk = b.disk; harga = b.harga; lot = b.lot.isEmpty ? nil : b.lot
    }
}

struct IsiBayar: Codable, Equatable {
    var cara: String
    var jumlah: Double
}

struct IsiJual: Codable, Equatable {
    var ref: String
    var baris: [IsiBaris]
    var pelanggan: Int?
    var waktu: String
    var bayar: [IsiBayar]
    var luring: Bool
}

struct IsiHitung: Encodable {
    var baris: [IsiBaris]
    var pelanggan: Int?
}

struct HasilHitung: Decodable {
    var total: Double
    var promo: [String]
}

struct HasilJual: Decodable {
    var nomor: String
    var total: Double
}

struct Penjualan: Codable, Equatable, Identifiable {
    var id: String { isi.ref }
    var isi: IsiJual
    var total: Int
    var waktu: Date
    var terkirim = false
    var nomor: String?
    var galat: String?

    var sebutan: String { nomor ?? String(isi.ref.prefix(8)).uppercased() }
}
