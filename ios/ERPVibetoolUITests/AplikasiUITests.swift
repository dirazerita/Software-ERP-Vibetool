import XCTest

struct Tersangkut: LocalizedError { var errorDescription: String? }

/// Menjalankan aplikasi di simulator dengan server contoh sungguhan lewat ios/perantara.py.
final class AplikasiUITests: XCTestCase {
    private let server = "http://127.0.0.1:8001"
    private var app: XCUIApplication!

    override func setUp() async throws {
        continueAfterFailure = false
        try await jaringan("normal")
    }

    override func tearDown() async throws { try await jaringan("normal") }

    // MARK: Alat bantu

    private func jaringan(_ keadaan: String) async throws { _ = try await URLSession.shared.data(from: URL(string: "\(server)/__\(keadaan)")!) }

    @MainActor
    private func buka() {
        app = XCUIApplication()
        app.launchArguments = ["-AppleLanguages", "(id)", "-AppleLocale", "id_ID", "-hariCuti", "5"]
        app.launch()
    }

    @MainActor
    private func benda(_ tanda: String) -> XCUIElement { app.descendants(matching: .any).matching(identifier: tanda).firstMatch }

    @MainActor
    @discardableResult
    private func tunggu(_ tanda: String, _ detik: TimeInterval = 40, baris: UInt = #line) throws -> XCUIElement {
        let e = benda(tanda)
        guard e.waitForExistence(timeout: detik) else {
            foto("gagal-\(tanda)-\(baris)")
            throw Tersangkut(errorDescription: "baris \(baris): \(tanda) tidak muncul\n\(app.debugDescription)")
        }
        return e
    }

    @MainActor
    private func ketuk(_ tanda: String, _ detik: TimeInterval = 40, baris: UInt = #line) throws {
        let e = try tunggu(tanda, detik, baris: baris)
        for i in 0..<8 where !e.isHittable {
            if tolakSimpanSandi() { continue }
            if i > 1 { app.swipeUp() }
            Thread.sleep(forTimeInterval: 0.5)
        }
        guard e.isHittable else {
            foto("gagal-\(tanda)-\(baris)")
            throw Tersangkut(errorDescription: "baris \(baris): \(tanda) tertutup\n\(app.debugDescription)")
        }
        e.tap()
    }

    /// iOS kadang menawarkan menyimpan sandi setelah masuk.
    @MainActor
    private func tolakSimpanSandi() -> Bool {
        let tolak = NSPredicate(format: "label IN {'Not Now', 'Nanti', 'Jangan Sekarang', 'Lain Kali'}")
        for a in [app!, XCUIApplication(bundleIdentifier: "com.apple.springboard")] {
            let b = a.buttons.matching(tolak).firstMatch
            if b.exists && b.isHittable { b.tap(); return true }
        }
        return false
    }

    @MainActor
    private func ketik(_ tanda: String, _ teks: String) throws {
        let e = try tunggu(tanda)
        e.tap()
        if let isi = e.value as? String, !isi.isEmpty, isi != e.placeholderValue { e.typeText(String(repeating: XCUIKeyboardKey.delete.rawValue, count: isi.count)) }
        e.typeText(teks)
    }

    @MainActor
    private func foto(_ nama: String) {
        Thread.sleep(forTimeInterval: 0.8)
        let g = XCUIScreen.main.screenshot()
        let l = XCTAttachment(screenshot: g)
        l.name = nama
        l.lifetime = .keepAlways
        add(l)
        if let f = ProcessInfo.processInfo.environment["FOLDER_FOTO"] { try? g.pngRepresentation.write(to: URL(filePath: f).appending(path: "\(nama).png")) }
    }

    @MainActor
    private func masuk(_ siapa: String) throws {
        if benda("keluar").exists || benda("menu-persetujuan").waitForExistence(timeout: 3) { try keluar() }
        try ketik("server", server)
        try ketik("email", "\(siapa)@demo.test")
        try ketik("sandi", "demo12345\n")
        try ketuk("masuk")
        for _ in 0..<8 where !tolakSimpanSandi() { Thread.sleep(forTimeInterval: 0.5) }
        try tunggu("menu-persetujuan", 60)
    }

    @MainActor
    private func keluar() throws {
        for _ in 0..<5 where !benda("menu-persetujuan").exists { app.navigationBars.buttons.element(boundBy: 0).tap() }
        try ketuk("keluar")
        try tunggu("server")
    }

    /// Angka dari server langsung, bukan dari aplikasi yang sedang diuji.
    private func api(_ jalur: String, _ token: String?, _ isi: [String: Any]? = nil) async throws -> [String: Any] {
        var r = URLRequest(url: URL(string: "http://127.0.0.1:8000/api/v1/ponsel/\(jalur)")!)
        r.setValue("application/json", forHTTPHeaderField: "Accept")
        if let token { r.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization") }
        if let isi {
            r.httpMethod = "POST"
            r.setValue("application/json", forHTTPHeaderField: "Content-Type")
            r.httpBody = try JSONSerialization.data(withJSONObject: isi)
        }
        let (d, _) = try await URLSession.shared.data(for: r)
        let j = try XCTUnwrap(JSONSerialization.jsonObject(with: d) as? [String: Any])
        return try XCTUnwrap(j["data"] as? [String: Any], "\(j)")
    }

    private func transaksi() async throws -> Int {
        let token = try await api("masuk", nil, ["email": "kasir@demo.test", "sandi": "demo12345"])["token"] as? String
        let shift = try await api("kasir", token)["shift"] as? [String: Any]
        return try XCTUnwrap(shift?["transaksi"] as? Int)
    }

    @MainActor
    private func jual() throws {
        try ketuk("barang-0", 60)
        try ketuk("barang-1")
        try ketuk("barang-1")
        try ketuk("bayar")
        try tunggu("selesaikan", 60)
    }

    // MARK: Uji

    @MainActor
    func testKasirTetapJalanTanpaJaringanDanTidakMenggandakan() async throws {
        buka()
        try masuk("kasir")
        foto("i-beranda")
        try ketuk("menu-kasir")
        if benda("buka-shift").waitForExistence(timeout: 20) { try ketuk("buka-shift") }
        try tunggu("barang-1", 60)
        let awal = try await transaksi()

        try jual()
        foto("i-bayar")
        try ketuk("selesaikan")
        try tunggu("jual-lagi", 60)
        XCTAssertFalse(benda("luring").exists)
        try ketuk("jual-lagi")
        var kini = try await transaksi()
        XCTAssertEqual(kini, awal + 1)

        // Server mencatat penjualan, tetapi jawabannya tidak pernah sampai ke ponsel.
        try jual()
        try await jaringan("telan")
        try ketuk("selesaikan")
        try tunggu("luring", 60)
        try ketuk("jual-lagi")
        kini = try await transaksi()
        XCTAssertEqual(kini, awal + 2)

        try await jaringan("putus")
        for i in 0..<2 {
            try jual()
            try ketuk("selesaikan")
            try tunggu("luring", 60)
            if i == 0 { foto("i-luring") }
            try ketuk("jual-lagi")
        }
        try tunggu("antrean")
        foto("i-kasir")

        // Aplikasi ditutup paksa dan dibuka lagi tanpa jaringan: katalog, shift, dan antrean masih ada.
        app.terminate()
        app.launch()
        try ketuk("menu-kasir")
        try tunggu("barang-0")
        try tunggu("antrean")

        // Begitu tersambung, antrean terkirim sendiri tanpa ditekan.
        try await jaringan("normal")
        XCTAssertTrue(benda("antrean").waitForNonExistence(timeout: 60), "antrean kosong setelah tersambung")
        kini = try await transaksi()
        XCTAssertEqual(kini, awal + 4, "setiap penjualan masuk tepat sekali")

        try ketuk("menu-shift")
        try ketuk("tutup-shift")
        let sah = try tunggu("sah-tutup")
        for _ in 0..<40 where !sah.isEnabled { Thread.sleep(forTimeInterval: 0.5) }
        sah.tap()
        XCTAssertTrue(try tunggu("selisih").label.contains("Rp 0"))
        try ketuk("selesai-tutup")
        try tunggu("buka-shift")
        try keluar()
    }

    @MainActor
    func testPersetujuanStokAbsenDanCuti() async throws {
        buka()
        try masuk("sales")
        try ketuk("menu-stok")
        try tunggu("stok")
        foto("i-stok")
        app.navigationBars.buttons.element(boundBy: 0).tap()

        try ketuk("menu-absen")
        try tunggu("status-absen")
        foto("i-absen")
        try ketuk("ajukan-cuti")
        try ketik("alasan", "Acara keluarga")
        try ketuk("kirim-cuti")
        XCTAssertTrue(try tunggu("kabar").label.contains("cuti"))
        try keluar()

        try masuk("pemilik")
        foto("i-pemilik")
        try ketuk("menu-persetujuan")
        try tunggu("setujui")
        foto("i-persetujuan")
        let awal = app.buttons.matching(identifier: "setujui").count
        try ketuk("setujui")
        let batas = Date().addingTimeInterval(40)
        while app.buttons.matching(identifier: "setujui").count >= awal && Date() < batas { Thread.sleep(forTimeInterval: 0.5) }
        XCTAssertLessThan(app.buttons.matching(identifier: "setujui").count, awal)
        try keluar()
    }

    @MainActor
    func testBahasaMengikutiPonsel() throws {
        for (kode, tombol) in ["en": "Sign in", "zh-Hans": "登录"] {
            app = XCUIApplication()
            app.launchArguments = ["-AppleLanguages", "(\(kode))"]
            app.launch()
            XCTAssertEqual(try tunggu("masuk").label, tombol)
            XCTAssertTrue(try tunggu("merek").label.contains("Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id"))
            foto("i-masuk-\(kode)")
            app.terminate()
        }
    }
}
