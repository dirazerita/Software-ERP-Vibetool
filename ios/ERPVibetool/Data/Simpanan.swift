import Foundation
import Security

/// Simpanan di perangkat. Terkunci sampai ponsel dibuka pertama kali sesudah dinyalakan.
final class Simpanan {
    private let folder: URL
    private let antre = DispatchQueue(label: "simpanan")

    init(_ folder: URL = URL.applicationSupportDirectory.appending(path: "kasir")) {
        self.folder = folder
        try? FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
    }

    private func berkas(_ nama: String) -> URL { folder.appending(path: nama + ".json") }

    /// Tertulis utuh atau tidak sama sekali, dan sudah di penyimpanan saat fungsi ini kembali.
    func tulis<T: Encodable>(_ nama: String, _ isi: T) throws {
        let data = try JSONEncoder().encode(isi)
        try antre.sync { try data.write(to: berkas(nama), options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication]) }
    }

    /// Untuk data besar yang bisa diunduh ulang, seperti katalog.
    func tulisNanti<T: Encodable>(_ nama: String, _ isi: T) {
        antre.async { [self] in
            guard let data = try? JSONEncoder().encode(isi) else { return }
            try? data.write(to: berkas(nama), options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication])
        }
    }

    func baca<T: Decodable>(_ nama: String, _ jenis: T.Type = T.self) -> T? {
        antre.sync { try? Data(contentsOf: berkas(nama)) }.flatMap { try? JSONDecoder().decode(T.self, from: $0) }
    }

    func buang(_ nama: String...) {
        antre.sync { nama.forEach { try? FileManager.default.removeItem(at: berkas($0)) } }
    }
}

/// Token masuk disimpan di Rantai Kunci dan tidak ikut tersalin ke perangkat lain.
struct Brankas {
    var layanan = "com.jodmdia.erp.akun"

    private var dasar: [CFString: Any] { [kSecClass: kSecClassGenericPassword, kSecAttrService: layanan, kSecAttrAccount: "akun"] }

    func baca() -> Akun? {
        var hasil: CFTypeRef?
        let cari = dasar.merging([kSecReturnData: true, kSecMatchLimit: kSecMatchLimitOne]) { a, _ in a }
        guard SecItemCopyMatching(cari as CFDictionary, &hasil) == errSecSuccess, let d = hasil as? Data else { return nil }
        return try? JSONDecoder().decode(Akun.self, from: d)
    }

    @discardableResult
    func simpan(_ akun: Akun?) -> Bool {
        SecItemDelete(dasar as CFDictionary)
        guard let akun, let d = try? JSONEncoder().encode(akun) else { return akun == nil }
        let isi = dasar.merging([kSecValueData: d, kSecAttrAccessible: kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly]) { a, _ in a }
        return SecItemAdd(isi as CFDictionary, nil) == errSecSuccess
    }
}
