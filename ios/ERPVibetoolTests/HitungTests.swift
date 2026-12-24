import XCTest
@testable import ERPVibetool

final class HitungTests: XCTestCase {
    private func b(_ harga: Double, _ qty: Double, _ pajak: Double, disk: Double = 0) -> Baris {
        Baris(id: 1, nama: "x", satuan: 1, namaSatuan: "Pcs", harga: harga, pajak: pajak, qty: qty, disk: disk)
    }

    func testPajakDitambahkan() {
        XCTAssertEqual(hitung([b(25_000, 2, 0.11), b(10_000, 1, 0, disk: 10)], termasukPajak: false), Jumlah(subtotal: 59_000, pajak: 5_500, total: 64_500))
    }

    func testHargaSudahTermasukPajak() {
        XCTAssertEqual(hitung([b(111_000, 1, 0.11)], termasukPajak: true), Jumlah(subtotal: 111_000, pajak: 11_000, total: 111_000))
    }

    func testPecahanUang() {
        XCTAssertEqual(pecahan(64_500), [64_500, 70_000, 80_000, 100_000])
        XCTAssertEqual(pecahan(100_000), [100_000])
    }

    func testAlamatServer() {
        XCTAssertEqual(Api.rapikan(" erp.contoh.id/ "), "https://erp.contoh.id")
        XCTAssertEqual(Api.rapikan("https://contoh.id/erp/app/login"), "https://contoh.id/erp")
    }

    func testAngkaDanMerek() {
        XCTAssertEqual(rp(1_250_000), "Rp 1.250.000")
        XCTAssertEqual(banyak(2.5), "2,5")
        XCTAssertEqual(Merek.depan + Merek.tautan, "Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id")
    }

    func testSemuaBahasaPunyaTeksYangSama() throws {
        func kunci(_ b: String) throws -> Set<String> {
            let f = try XCTUnwrap(Bundle.main.path(forResource: "Localizable", ofType: "strings", inDirectory: nil, forLocalization: b), b)
            return Set(try XCTUnwrap(NSDictionary(contentsOfFile: f) as? [String: String]).keys)
        }
        let id = try kunci("id")
        XCTAssertGreaterThan(id.count, 80)
        for b in ["en", "ms", "zh-Hans"] { XCTAssertEqual(try kunci(b), id, b) }
    }
}
