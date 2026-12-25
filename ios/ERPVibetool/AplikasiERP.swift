import SwiftUI

@main
struct AplikasiERP: App {
    @State private var gudang = Gudang()
    @Environment(\.scenePhase) private var fase

    var body: some Scene {
        WindowGroup {
            Utama()
                .environment(gudang)
                .tint(Color.utama)
                .task { await gudang.jaga() }
        }
        .onChange(of: fase) { _, kini in
            if kini == .background { gudang.jadwalkan() }
            if kini == .active { Task { await gudang.kirimAntrean() } }
        }
        .backgroundTask(.appRefresh(Gudang.tugas)) {
            await gudang.kirimAntrean()
        }
    }
}

enum Layar: String, Hashable {
    case kasir, absen, persetujuan, stok
}

struct Utama: View {
    @Environment(Gudang.self) private var gudang
    @State private var jalur: [Layar] = []

    var body: some View {
        if let a = gudang.akun {
            NavigationStack(path: $jalur) {
                LayarBeranda(akun: a)
                    .navigationDestination(for: Layar.self) { l in
                        Group {
                            switch l {
                            case .kasir: LayarKasir()
                            case .absen: LayarAbsen()
                            case .persetujuan: LayarPersetujuan()
                            case .stok: LayarStok()
                            }
                        }
                        .navigationTitle(t(l.rawValue))
                        .navigationBarTitleDisplayMode(.inline)
                    }
            }
            .id(a.perusahaan.id)
        } else {
            LayarMasuk().onAppear { jalur = [] }
        }
    }
}
