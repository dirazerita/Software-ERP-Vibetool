import XCTest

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
        app.launchArguments = ["-AppleLanguages", "(id)", "-AppleLocale", "id_ID"]
        app.launch()
    }

    @MainActor
    private func benda(_ tanda: String) -> XCUIElement { app.descendants(matching: .any).matching(identifier: tanda).firstMatch }

    @MainActor
    @discardableResult
    private func tunggu(_ tanda: String, _ detik: TimeInterval = 40, baris: UInt = #line) -> XCUIElement {
        let e = benda(tanda)
        XCTAssertTrue(e.waitForExistence(timeout: detik), "\(tanda) tidak muncul\n\(app.debugDescription)", line: baris)
        return e
    }

    @MainActor
    private func ketuk(_ tanda: String, _ detik: TimeInterval = 40, baris: UInt = #line) {
        let e = tunggu(tanda, detik, baris: baris)
        for _ in 0..<6 where !e.isHittable { app.swipeUp() }
        e.tap()
    }

    @MainActor
    private func ketik(_ tanda: String, _ teks: String) {
        let e = tunggu(tanda)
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
    private func masuk(_ siapa: String) {
        if benda("keluar").exists || benda("menu-persetujuan").waitForExistence(timeout: 3) { keluar() }
        ketik("server", server)
        ketik("email", "\(siapa)@demo.test")
        ketik("sandi", "demo12345\n")
        ketuk("masuk")
        // Tawaran iOS untuk menyimpan sandi, bila muncul.
        let nanti = XCUIApplication(bundleIdentifier: "com.apple.springboard").buttons.matching(NSPredicate(format: "label IN {'Not Now', 'Nanti'}")).firstMatch
        if nanti.waitForExistence(timeout: 4) { nanti.tap() }
        tunggu("menu-persetujuan", 60)
    }

    @MainActor
    private func keluar() {
        while !benda("menu-persetujuan").exists { app.navigationBars.buttons.element(boundBy: 0).tap() }
        ketuk("keluar")
        tunggu("server")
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
    private func jual() {
        ketuk("barang-0", 60)
        ketuk("barang-1")
        ketuk("barang-1")
        ketuk("bayar")
        tunggu("selesaikan", 60)
    }

    // MARK: Uji

    @MainActor
    func testKasirTetapJalanTanpaJaringanDanTidakMenggandakan() async throws {
        buka()
        masuk("kasir")
        foto("i-beranda")
        ketuk("menu-kasir")
        if benda("buka-shift").waitForExistence(timeout: 20) { ketuk("buka-shift") }
        tunggu("barang-1", 60)
        let awal = try await transaksi()

        jual()
        foto("i-bayar")
        ketuk("selesaikan")
        tunggu("jual-lagi", 60)
        XCTAssertFalse(benda("luring").exists)
        ketuk("jual-lagi")
        var kini = try await transaksi()
        XCTAssertEqual(kini, awal + 1)

        // Server mencatat penjualan, tetapi jawabannya tidak pernah sampai ke ponsel.
        jual()
        try await jaringan("telan")
        ketuk("selesaikan")
        tunggu("luring", 60)
        ketuk("jual-lagi")
        kini = try await transaksi()
        XCTAssertEqual(kini, awal + 2)

        try await jaringan("putus")
        for i in 0..<2 {
            jual()
            ketuk("selesaikan")
            tunggu("luring", 60)
            if i == 0 { foto("i-luring") }
            ketuk("jual-lagi")
        }
        tunggu("antrean")
        foto("i-kasir")

        // Aplikasi ditutup paksa dan dibuka lagi tanpa jaringan: katalog, shift, dan antrean masih ada.
        app.terminate()
        app.launch()
        ketuk("menu-kasir")
        tunggu("barang-0")
        tunggu("antrean")

        // Begitu tersambung, antrean terkirim sendiri tanpa ditekan.
        try await jaringan("normal")
        XCTAssertTrue(benda("antrean").waitForNonExistence(timeout: 60), "antrean kosong setelah tersambung")
        kini = try await transaksi()
        XCTAssertEqual(kini, awal + 4, "setiap penjualan masuk tepat sekali")

        ketuk("menu-shift")
        ketuk("tutup-shift")
        let sah = tunggu("sah-tutup")
        for _ in 0..<40 where !sah.isEnabled { Thread.sleep(forTimeInterval: 0.5) }
        sah.tap()
        XCTAssertTrue(tunggu("selisih").label.contains("Rp 0"))
        ketuk("selesai-tutup")
        tunggu("buka-shift")
        keluar()
    }

    @MainActor
    func testPersetujuanStokAbsenDanCuti() async throws {
        buka()
        masuk("sales")
        ketuk("menu-stok")
        tunggu("stok")
        foto("i-stok")
        app.navigationBars.buttons.element(boundBy: 0).tap()

        ketuk("menu-absen")
        tunggu("status-absen")
        foto("i-absen")
        ketuk("ajukan-cuti")
        ketik("alasan", "Acara keluarga")
        ketuk("kirim-cuti")
        XCTAssertTrue(tunggu("kabar").label.contains("cuti"))
        keluar()

        masuk("pemilik")
        foto("i-pemilik")
        ketuk("menu-persetujuan")
        tunggu("setujui")
        foto("i-persetujuan")
        let awal = app.buttons.matching(identifier: "setujui").count
        ketuk("setujui")
        let batas = Date().addingTimeInterval(40)
        while app.buttons.matching(identifier: "setujui").count >= awal && Date() < batas { Thread.sleep(forTimeInterval: 0.5) }
        XCTAssertLessThan(app.buttons.matching(identifier: "setujui").count, awal)
        keluar()
    }

    @MainActor
    func testBahasaMengikutiPonsel() throws {
        for (kode, tombol) in ["en": "Sign in", "zh-Hans": "登录"] {
            app = XCUIApplication()
            app.launchArguments = ["-AppleLanguages", "(\(kode))"]
            app.launch()
            XCTAssertEqual(tunggu("masuk").label, tombol)
            XCTAssertTrue(tunggu("merek").label.contains("Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id"))
            foto("i-masuk-\(kode)")
            app.terminate()
        }
    }
}
