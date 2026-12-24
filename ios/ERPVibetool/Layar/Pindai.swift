import CoreLocation
import SwiftUI
import UIKit
import VisionKit

/// Kolom cari dengan tombol pindai kode batang bila kameranya mendukung.
struct BarisCari: View {
    @Binding var kata: String
    var onKirim: (String) -> Void
    @State private var pindai = false

    var body: some View {
        HStack {
            TextField(t("cari_barang"), text: $kata)
                .textInputAutocapitalization(.never).autocorrectionDisabled().submitLabel(.search)
                .onSubmit { if !kata.isEmpty { onKirim(kata) } }
                .accessibilityIdentifier("cari")
            if DataScannerViewController.isSupported {
                Button(t("pindai"), systemImage: "barcode.viewfinder") { pindai = true }.labelStyle(.iconOnly)
            }
        }
        .sheet(isPresented: $pindai) {
            NavigationStack {
                Group {
                    if DataScannerViewController.isAvailable {
                        Pemindai { k in pindai = false; onKirim(k) }.ignoresSafeArea(edges: .bottom)
                    } else {
                        Redup(t("tanpa_kamera")).padding()
                    }
                }
                .toolbar { ToolbarItem(placement: .cancellationAction) { Button(t("tutup")) { pindai = false } } }
            }
        }
    }
}

private struct Pemindai: UIViewControllerRepresentable {
    var onHasil: (String) -> Void

    final class Pengurus: NSObject, DataScannerViewControllerDelegate {
        var onHasil: (String) -> Void
        private var sudah = false

        init(_ onHasil: @escaping (String) -> Void) { self.onHasil = onHasil }

        func dataScanner(_ dataScanner: DataScannerViewController, didAdd addedItems: [RecognizedItem], allItems: [RecognizedItem]) {
            guard !sudah else { return }
            for case .barcode(let b) in addedItems {
                guard let k = b.payloadStringValue, !k.isEmpty else { continue }
                sudah = true
                UINotificationFeedbackGenerator().notificationOccurred(.success)
                onHasil(k)
                return
            }
        }
    }

    func makeCoordinator() -> Pengurus { Pengurus(onHasil) }

    func makeUIViewController(context: Context) -> DataScannerViewController {
        let v = DataScannerViewController(recognizedDataTypes: [.barcode()], isHighlightingEnabled: true)
        v.delegate = context.coordinator
        try? v.startScanning()
        return v
    }

    func updateUIViewController(_ v: DataScannerViewController, context: Context) {}

    static func dismantleUIViewController(_ v: DataScannerViewController, coordinator: Pengurus) { v.stopScanning() }
}

/// Memotret langsung dari kamera depan; tidak ada pilihan mengambil dari galeri.
struct PotretWajah: UIViewControllerRepresentable {
    var onHasil: (UIImage?) -> Void

    static var bisa: Bool { UIImagePickerController.isSourceTypeAvailable(.camera) }

    final class Pengurus: NSObject, UIImagePickerControllerDelegate, UINavigationControllerDelegate {
        var onHasil: (UIImage?) -> Void

        init(_ onHasil: @escaping (UIImage?) -> Void) { self.onHasil = onHasil }

        func imagePickerController(_ picker: UIImagePickerController, didFinishPickingMediaWithInfo info: [UIImagePickerController.InfoKey: Any]) { onHasil(info[.originalImage] as? UIImage) }

        func imagePickerControllerDidCancel(_ picker: UIImagePickerController) { onHasil(nil) }
    }

    func makeCoordinator() -> Pengurus { Pengurus(onHasil) }

    func makeUIViewController(context: Context) -> UIImagePickerController {
        let v = UIImagePickerController()
        v.sourceType = .camera
        if UIImagePickerController.isCameraDeviceAvailable(.front) { v.cameraDevice = .front }
        v.delegate = context.coordinator
        return v
    }

    func updateUIViewController(_ v: UIImagePickerController, context: Context) {}
}

/// Foto diperkecil sampai sisi terpanjangnya 720 titik supaya cepat terkirim.
func fotoKecil(_ asal: UIImage) -> String? {
    let sisi = max(asal.size.width, asal.size.height)
    guard sisi > 0 else { return nil }
    let skala = min(1, 720 / sisi)
    let ukuran = CGSize(width: (asal.size.width * skala).rounded(), height: (asal.size.height * skala).rounded())
    let f = UIGraphicsImageRendererFormat()
    f.scale = 1
    f.opaque = true
    let kecil = UIGraphicsImageRenderer(size: ukuran, format: f).image { _ in asal.draw(in: CGRect(origin: .zero, size: ukuran)) }
    return kecil.jpegData(compressionQuality: 0.8).map { "data:image/jpeg;base64," + $0.base64EncodedString() }
}

/// Satu kali baca lokasi. nil bila tidak diizinkan atau tidak terbaca.
final class PencariLokasi: NSObject, CLLocationManagerDelegate {
    private let m = CLLocationManager()
    private var izin: CheckedContinuation<Void, Never>?
    private var hasil: CheckedContinuation<CLLocation?, Never>?

    @MainActor
    func cari() async -> CLLocation? {
        m.delegate = self
        m.desiredAccuracy = kCLLocationAccuracyBest
        if m.authorizationStatus == .notDetermined {
            await withCheckedContinuation { izin = $0; m.requestWhenInUseAuthorization() }
        }
        guard m.authorizationStatus == .authorizedWhenInUse || m.authorizationStatus == .authorizedAlways else { return nil }
        return await withCheckedContinuation { hasil = $0; m.requestLocation() }
    }

    func locationManagerDidChangeAuthorization(_ manager: CLLocationManager) {
        guard manager.authorizationStatus != .notDetermined else { return }
        izin?.resume()
        izin = nil
    }

    func locationManager(_ manager: CLLocationManager, didUpdateLocations locations: [CLLocation]) { selesai(locations.last) }

    func locationManager(_ manager: CLLocationManager, didFailWithError error: Error) { selesai(nil) }

    private func selesai(_ l: CLLocation?) {
        hasil?.resume(returning: l)
        hasil = nil
    }
}
