import SwiftUI

extension Color {
    /// Warna utama yang sama dengan versi web, sedikit lebih terang di mode gelap.
    static let utama = Color(uiColor: UIColor { $0.userInterfaceStyle == .dark ? UIColor(red: 0.08, green: 0.58, blue: 0.53, alpha: 1) : UIColor(red: 0.06, green: 0.46, blue: 0.43, alpha: 1) })
}

struct Redup: View {
    var teks: String

    init(_ teks: String) { self.teks = teks }

    var body: some View { Text(teks).font(.footnote).foregroundStyle(.secondary) }
}

struct Keliru: View {
    var teks: String?

    init(_ teks: String?) { self.teks = teks }

    var body: some View {
        if let teks, !teks.isEmpty { Text(teks).font(.subheadline).foregroundStyle(.red).accessibilityIdentifier("galat") }
    }
}

/// Merek wajib tampil persis seperti di web.
struct Merek: View {
    static let depan = "Dibuat Oleh : Harindra Darmawan. Powered By "
    static let tautan = "Vibetool.Id"

    var body: some View {
        Link(destination: URL(string: "https://vibetool.id")!) {
            (Text(Self.depan).foregroundStyle(Color.secondary) + Text(Self.tautan).foregroundStyle(Color.utama))
                .font(.caption2).multilineTextAlignment(.center)
        }
        .frame(maxWidth: .infinity)
        .accessibilityIdentifier("merek")
    }
}

/// Muat data, tampilkan galatnya, dan beri tombol coba lagi.
struct Muat<Data, Isi: View>: View {
    var ambil: @MainActor () async throws -> Data
    @ViewBuilder var isi: (Data, @escaping () -> Void) -> Isi

    @State private var data: Data?
    @State private var galat: String?
    @State private var ulang = 0

    var body: some View {
        Group {
            if let data {
                isi(data) { ulang += 1 }
                    .safeAreaInset(edge: .top, spacing: 0) {
                        if let galat { Keliru(galat).padding(8).frame(maxWidth: .infinity).background(.bar) }
                    }
            } else if let galat {
                VStack(spacing: 12) {
                    Keliru(galat).multilineTextAlignment(.center)
                    Button(t("coba_lagi")) { self.galat = nil; ulang += 1 }.buttonStyle(.bordered)
                }
                .padding()
                .frame(maxWidth: .infinity, maxHeight: .infinity)
            } else {
                ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity)
            }
        }
        .task(id: ulang) {
            do {
                data = try await ambil()
                galat = nil
            } catch is CancellationError {
            } catch {
                galat = error.localizedDescription
            }
        }
    }
}

/// Menjalankan satu tindakan ke server: tombolnya terkunci selama berjalan dan galatnya ditampilkan.
@MainActor
@Observable
final class Tindakan {
    var sibuk = false
    var galat: String?

    func jalan(_ kerja: @escaping @MainActor () async throws -> Void) {
        guard !sibuk else { return }
        sibuk = true
        galat = nil
        Task {
            defer { sibuk = false }
            do { try await kerja() } catch is CancellationError {} catch { galat = error.localizedDescription }
        }
    }
}

struct TombolUtama: View {
    var judul: String
    var tanda: String
    var mati = false
    var aksi: () -> Void

    var body: some View {
        Button(action: aksi) { Text(judul).fontWeight(.semibold).frame(maxWidth: .infinity).padding(.vertical, 4) }
            .buttonStyle(.borderedProminent)
            .disabled(mati)
            .accessibilityIdentifier(tanda)
    }
}
