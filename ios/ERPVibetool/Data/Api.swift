import Foundation

/// Kode 0 berarti server tidak terjangkau, sehingga pekerjaan boleh dicoba lagi nanti.
struct Galat: LocalizedError, Equatable {
    var pesan: String
    var kode = 400
    var butuhKode = false

    var errorDescription: String? { pesan }
    var luring: Bool { kode == 0 }
}

private struct Bungkus<T: Decodable>: Decodable { var data: T }

private struct Penolakan: Decodable {
    var pesan: String?
    var message: String?
    var butuhKode: Bool?
}

/// Token hanya boleh sampai ke alamat yang diketik pengguna, jadi pengalihan tidak diikuti.
private final class TanpaPengalihan: NSObject, URLSessionTaskDelegate {
    func urlSession(_ session: URLSession, task: URLSessionTask, willPerformHTTPRedirection response: HTTPURLResponse, newRequest request: URLRequest, completionHandler: @escaping (URLRequest?) -> Void) {
        completionHandler(nil)
    }
}

enum Api {
    static func pengaturan() -> URLSessionConfiguration {
        let c = URLSessionConfiguration.ephemeral
        c.timeoutIntervalForRequest = 25
        c.waitsForConnectivity = false
        c.httpShouldSetCookies = false
        return c
    }

    static var sesi = buatSesi(pengaturan())

    static func buatSesi(_ c: URLSessionConfiguration) -> URLSession { URLSession(configuration: c, delegate: TanpaPengalihan(), delegateQueue: nil) }

    static let pembaca: JSONDecoder = {
        let d = JSONDecoder()
        d.keyDecodingStrategy = .convertFromSnakeCase
        return d
    }()

    static let penulis: JSONEncoder = {
        let e = JSONEncoder()
        e.keyEncodingStrategy = .convertToSnakeCase
        return e
    }()

    /// Menerima "erp.contoh.id" maupun alamat lengkap. Tanpa https hanya untuk versi uji.
    static func rapikan(_ alamat: String) -> String {
        var a = alamat.trimmingCharacters(in: .whitespacesAndNewlines)
        while a.hasSuffix("/") { a.removeLast() }
        if a.hasPrefix("http://") {
            #if !DEBUG
            a = "https://" + a.dropFirst(7)
            #endif
        } else if !a.hasPrefix("https://") {
            a = "https://" + a
        }
        for ekor in ["/app/login", "/app"] where a.hasSuffix(ekor) { a.removeLast(ekor.count); break }
        return a
    }

    static func kirim<T: Decodable>(_ server: String, _ token: String?, _ jalur: String, isi: (any Encodable)? = nil, sebagai: T.Type = T.self) async throws -> T {
        guard let url = URL(string: "\(server)/api/v1/ponsel/\(jalur)"), url.host() != nil else { throw Galat(pesan: t("galat_alamat")) }
        var r = URLRequest(url: url)
        r.setValue("application/json", forHTTPHeaderField: "Accept")
        r.setValue(String((Bundle.main.preferredLocalizations.first ?? "id").prefix(2)), forHTTPHeaderField: "Accept-Language")
        if let token { r.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization") }
        if let isi {
            r.httpMethod = "POST"
            r.setValue("application/json; charset=utf-8", forHTTPHeaderField: "Content-Type")
            r.httpBody = try penulis.encode(isi)
        }
        let data: Data, jawab: URLResponse
        do {
            (data, jawab) = try await sesi.data(for: r)
        } catch {
            if error is CancellationError || (error as? URLError)?.code == .cancelled { throw CancellationError() }
            throw Galat(pesan: t("galat_sambung"), kode: 0)
        }
        let kode = (jawab as? HTTPURLResponse)?.statusCode ?? 500
        if kode >= 500 { throw Galat(pesan: t("galat_server"), kode: 0) }
        if (200..<300).contains(kode) {
            guard let b = try? pembaca.decode(Bungkus<T>.self, from: data) else { throw Galat(pesan: t("galat_bukan"), kode: 404) }
            return b.data
        }
        guard let p = try? pembaca.decode(Penolakan.self, from: data) else { throw Galat(pesan: t("galat_bukan"), kode: 404) }
        throw Galat(pesan: p.pesan ?? p.message ?? t("galat_tolak", kode), kode: kode, butuhKode: p.butuhKode ?? false)
    }
}
