import SwiftUI

struct LayarMasuk: View {
    @Environment(Gudang.self) private var gudang
    @State private var server = ""
    @State private var email = ""
    @State private var sandi = ""
    @State private var kode = ""
    @State private var butuhKode = false
    @State private var tindakan = Tindakan()

    private var kosong: Bool { server.isEmpty || email.isEmpty || sandi.isEmpty }

    var body: some View {
        Form {
            Section {
                TextField(t("alamat_server"), text: $server, prompt: Text(t("contoh_server")))
                    .keyboardType(.URL).textContentType(.URL).accessibilityIdentifier("server")
                TextField(t("email"), text: $email)
                    .keyboardType(.emailAddress).textContentType(.username).accessibilityIdentifier("email")
                SecureField(t("sandi"), text: $sandi)
                    .textContentType(.password).accessibilityIdentifier("sandi")
                if butuhKode {
                    TextField(t("kode"), text: $kode)
                        .keyboardType(.numberPad).textContentType(.oneTimeCode).accessibilityIdentifier("kode")
                }
            } header: {
                Text(t("nama_aplikasi")).font(.largeTitle.bold()).foregroundStyle(Color.accentColor).textCase(nil).padding(.vertical, 24)
            }
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()

            Section {
                Keliru(tindakan.galat)
                TombolUtama(judul: t("masuk"), tanda: "masuk", mati: kosong || tindakan.sibuk, aksi: masuk)
                    .listRowInsets(EdgeInsets()).listRowBackground(Color.clear)
            } footer: {
                Merek().padding(.top, 16)
            }
        }
        .onAppear { server = gudang.server }
    }

    private func masuk() {
        tindakan.jalan {
            do {
                try await gudang.masuk(server: server, email: email, sandi: sandi, kode: kode)
            } catch let g as Galat {
                if g.butuhKode { butuhKode = true }
                throw g
            }
        }
    }
}
