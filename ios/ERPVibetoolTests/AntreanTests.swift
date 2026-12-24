import XCTest
@testable import ERPVibetool

/// Server tiruan: jawabannya ditentukan tiap uji, dan nil berarti sambungan putus.
final class ServerTiruan: URLProtocol {
    static var jawab: (String, [String: Any]) -> (Int, Any)? = { _, _ in nil }
    static var masuk: [(jalur: String, isi: [String: Any])] = []

    override class func canInit(with request: URLRequest) -> Bool { true }
    override class func canonicalRequest(for request: URLRequest) -> URLRequest { request }
    override func stopLoading() {}

    override func startLoading() {
        var data = Data()
        if let s = request.httpBodyStream {
            s.open()
            var b = [UInt8](repeating: 0, count: 65_536)
            while case let n = s.read(&b, maxLength: b.count), n > 0 { data.append(contentsOf: b[..<n]) }
            s.close()
        }
        let isi = (try? JSONSerialization.jsonObject(with: data)) as? [String: Any] ?? [:]
        let jalur = request.url!.path().replacingOccurrences(of: "/api/v1/ponsel/", with: "")
        Self.masuk.append((jalur, isi))
        guard let (kode, badan) = Self.jawab(jalur, isi) else {
            client?.urlProtocol(self, didFailWithError: URLError(.networkConnectionLost))
            return
        }
        client?.urlProtocol(self, didReceive: HTTPURLResponse(url: request.url!, statusCode: kode, httpVersion: nil, headerFields: nil)!, cacheStoragePolicy: .notAllowed)
        client?.urlProtocol(self, didLoad: try! JSONSerialization.data(withJSONObject: badan))
        client?.urlProtocolDidFinishLoading(self)
    }
}

@MainActor
final class AntreanTests: XCTestCase {
    private var folder: URL!
    private let baris = [Baris(id: 7, nama: "Kopi", satuan: 1, namaSatuan: "Pcs", harga: 10_000, pajak: 0, qty: 2)]

    override func setUp() async throws {
        folder = FileManager.default.temporaryDirectory.appending(path: UUID().uuidString)
        ServerTiruan.masuk = []
        let c = Api.pengaturan()
        c.protocolClasses = [ServerTiruan.self]
        Api.sesi = Api.buatSesi(c)
    }

    override func tearDown() async throws { Api.sesi = Api.buatSesi(Api.pengaturan()) }

    private func izin(_ email: String) -> [String: Any] {
        ["data": ["token": "pon_x", "pengguna": ["id": 1, "name": "A", "email": email], "perusahaan": ["id": 1, "name": "PT"], "pilihan": [["id": 1, "name": "PT"]]]]
    }

    private func gudang(_ email: String = "a@uji.test") async throws -> Gudang {
        let g = Gudang(simpanan: Simpanan(folder), brankas: Brankas(layanan: "uji." + folder.lastPathComponent))
        if g.akun == nil {
            let lama = ServerTiruan.jawab
            ServerTiruan.jawab = { _, _ in (200, self.izin(email)) }
            defer { ServerTiruan.jawab = lama }
            try await g.masuk(server: "erp.uji", email: email, sandi: "x", kode: "")
        }
        return g
    }

    private func jual(_ g: Gudang, luring: Bool = false) async throws -> Penjualan {
        try await g.jual(baris, cara: "tunai", uang: 20_000, total: 20_000, pelanggan: nil, luring: luring)
    }

    func testJawabanHilangDikirimUlangDenganNomorYangSama() async throws {
        ServerTiruan.jawab = { _, _ in nil }
        let g = try await gudang()
        let p = try await jual(g)
        XCTAssertFalse(p.terkirim)
        XCTAssertEqual(g.tertunda.count, 1)

        // Aplikasi mati lalu dibuka lagi: antreannya masih ada.
        let baru = try await gudang()
        XCTAssertEqual(baru.tertunda.map(\.id), [p.id])
        ServerTiruan.jawab = { _, _ in (200, ["data": ["nomor": "POS-1", "total": 20_000]]) }
        let bersih = await baru.kirimAntrean()
        XCTAssertTrue(bersih)
        XCTAssertTrue(baru.tertunda.isEmpty)
        let kiriman = ServerTiruan.masuk.filter { $0.jalur == "kasir/jual" }
        XCTAssertGreaterThanOrEqual(kiriman.count, 2)
        XCTAssertEqual(Set(kiriman.compactMap { $0.isi["ref"] as? String }), [p.id])
        XCTAssertEqual(kiriman.last?.isi["luring"] as? Bool, true)
        XCTAssertNotNil(kiriman.last?.isi["waktu"])
    }

    func testDitolakServerTidakMenjadiPenjualan() async throws {
        ServerTiruan.jawab = { _, _ in (422, ["pesan": "Stok kurang."]) }
        let g = try await gudang()
        do {
            _ = try await jual(g)
            XCTFail("harus ditolak")
        } catch {
            XCTAssertEqual(error.localizedDescription, "Stok kurang.")
        }
        XCTAssertTrue(g.penjualan.isEmpty)
    }

    func testPenjualanLuringYangDitolakTetapTersimpanDenganAlasannya() async throws {
        ServerTiruan.jawab = { _, _ in nil }
        let g = try await gudang()
        _ = try await jual(g, luring: true)
        ServerTiruan.jawab = { _, _ in (422, ["pesan": "Buka shift dulu."]) }
        await g.kirimAntrean()
        XCTAssertEqual(g.tertunda.first?.galat, "Buka shift dulu.")
    }

    func testAkunLainTidakBolehMengirimAntrean() async throws {
        ServerTiruan.jawab = { _, _ in nil }
        let g = try await gudang()
        _ = try await jual(g, luring: true)
        ServerTiruan.jawab = { _, _ in (401, ["message": "Unauthenticated."]) }
        await g.kirimAntrean()
        XCTAssertNil(g.akun)
        XCTAssertEqual(g.tertunda.count, 1)
        ServerTiruan.jawab = { _, _ in (200, self.izin("b@uji.test")) }
        do {
            try await g.masuk(server: "erp.uji", email: "b@uji.test", sandi: "x", kode: "")
            XCTFail("harus ditolak")
        } catch let e as Galat {
            XCTAssertEqual(e.kode, 409)
        }
        XCTAssertNil(g.akun)
    }
}
