import Foundation

struct Baris: Codable, Equatable, Identifiable {
    var id: Int
    var nama: String
    var satuan: Int
    var namaSatuan: String
    var harga: Double
    var pajak: Double
    var qty: Double = 1
    var disk: Double = 0
    var lacak = "tidak"
    var lot = ""

    var kunci: String { "\(id)-\(satuan)" }
    var jumlah: Double { bulat(qty * harga * (1 - disk / 100)) }
}

struct Jumlah: Equatable {
    var subtotal: Double
    var pajak: Double
    var total: Int
}

func bulat(_ n: Double) -> Double { (n * 100).rounded() / 100 }

/// Hitungan yang sama dengan server, supaya total saat luring tidak berubah ketika dikirim.
func hitung(_ baris: [Baris], termasukPajak: Bool) -> Jumlah {
    var subtotal = 0.0, pajak = 0.0, bersih = 0.0
    for b in baris {
        let kotor = b.jumlah
        let p = termasukPajak && b.pajak > 0 ? bulat(kotor - kotor / (1 + b.pajak)) : bulat(kotor * b.pajak)
        subtotal += kotor
        pajak += p
        bersih += termasukPajak ? kotor - p : kotor
    }
    return Jumlah(subtotal: bulat(subtotal), pajak: bulat(pajak), total: Int(bulat(bersih + pajak).rounded()))
}

/// Pecahan uang yang mungkin diberikan pembeli.
func pecahan(_ total: Int) -> [Int] {
    var hasil = [total]
    for u in [10_000, 20_000, 50_000, 100_000] {
        let n = (total + u - 1) / u * u
        if !hasil.contains(n) { hasil.append(n) }
    }
    return Array(hasil.prefix(4))
}

private let angkaBulat = pemformat(0)
private let angkaPecah = pemformat(3)

private func pemformat(_ desimal: Int) -> NumberFormatter {
    let f = NumberFormatter()
    f.locale = Locale(identifier: "id_ID")
    f.numberStyle = .decimal
    f.maximumFractionDigits = desimal
    return f
}

func rp(_ n: Double) -> String { "Rp " + (angkaBulat.string(from: NSNumber(value: n.rounded())) ?? "0") }

func rp(_ n: Int) -> String { rp(Double(n)) }

func banyak(_ n: Double) -> String { angkaPecah.string(from: NSNumber(value: n)) ?? "0" }

/// Teks layar menurut bahasa ponsel.
func t(_ kunci: String, _ isi: CVarArg...) -> String {
    let s = NSLocalizedString(kunci, comment: "")
    return isi.isEmpty ? s : String(format: s, arguments: isi)
}
