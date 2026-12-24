package com.jodmdia.erp.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import com.jodmdia.erp.Layar
import com.jodmdia.erp.R
import com.jodmdia.erp.data.Akun
import com.jodmdia.erp.data.Galat
import com.jodmdia.erp.data.Gudang
import com.jodmdia.erp.data.daftar
import com.jodmdia.erp.data.teks
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject

@Composable
fun LayarMasuk(gudang: Gudang, onMasuk: () -> Unit) {
    val scope = rememberCoroutineScope()
    var server by rememberSaveable { mutableStateOf(gudang.brankas.server) }
    var email by rememberSaveable { mutableStateOf("") }
    var sandi by remember { mutableStateOf("") }
    var kode by remember { mutableStateOf("") }
    var butuhKode by remember { mutableStateOf(false) }
    var sibuk by remember { mutableStateOf(false) }
    var galat by remember { mutableStateOf<String?>(null) }
    Surface(Modifier.fillMaxSize()) {
        Column(Modifier.safeDrawingPadding().imePadding().verticalScroll(rememberScrollState()).padding(24.dp), Arrangement.spacedBy(14.dp), Alignment.CenterHorizontally) {
            Text(stringResource(R.string.nama_aplikasi), Modifier.padding(top = 48.dp, bottom = 12.dp), style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.SemiBold, color = MaterialTheme.colorScheme.primary)
            val lebar = Modifier.widthIn(max = 420.dp).fillMaxWidth()
            OutlinedTextField(server, { server = it }, lebar.testTag("server"), label = { Text(stringResource(R.string.alamat_server)) }, placeholder = { Text(stringResource(R.string.contoh_server)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri))
            OutlinedTextField(email, { email = it }, lebar.testTag("email"), label = { Text(stringResource(R.string.email)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email))
            OutlinedTextField(sandi, { sandi = it }, lebar.testTag("sandi"), label = { Text(stringResource(R.string.sandi)) }, singleLine = true, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password))
            if (butuhKode) OutlinedTextField(kode, { kode = it }, lebar.testTag("kode"), label = { Text(stringResource(R.string.kode)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
            Keliru(galat)
            Button(
                onClick = {
                    sibuk = true
                    galat = null
                    scope.launch {
                        try {
                            gudang.masuk(server, email, sandi, kode)
                            onMasuk()
                        } catch (e: Galat) {
                            if (e.butuhKode) butuhKode = true
                            galat = e.message
                        } finally {
                            sibuk = false
                        }
                    }
                },
                modifier = lebar.testTag("masuk"), enabled = !sibuk && server.isNotBlank() && email.isNotBlank() && sandi.isNotEmpty(),
            ) { Text(stringResource(R.string.masuk)) }
            Merek()
        }
    }
}

/** Muat data, tampilkan galatnya, dan beri tombol coba lagi. */
@Composable
fun <T : Any> Muat(kunci: Any?, modifier: Modifier, ambil: suspend () -> T, isi: @Composable (T, () -> Unit) -> Unit) {
    var data by remember(kunci) { mutableStateOf<T?>(null) }
    var galat by remember(kunci) { mutableStateOf<String?>(null) }
    var ulang by remember { mutableIntStateOf(0) }
    LaunchedEffect(kunci, ulang) {
        galat = null
        try {
            data = ambil()
        } catch (e: Galat) {
            galat = e.message
        }
    }
    val d = data
    when {
        d != null -> isi(d) { ulang++ }
        galat != null -> Column(modifier.padding(16.dp), Arrangement.spacedBy(10.dp)) {
            Keliru(galat)
            OutlinedButton({ ulang++ }) { Text(stringResource(R.string.coba_lagi)) }
        }
        else -> Column(modifier.fillMaxSize(), Arrangement.Center, Alignment.CenterHorizontally) { CircularProgressIndicator() }
    }
}

@Composable
fun LayarBeranda(gudang: Gudang, akun: Akun, modifier: Modifier, buka: (Layar) -> Unit) {
    val scope = rememberCoroutineScope()
    val uri = LocalUriHandler.current
    var galat by remember { mutableStateOf<String?>(null) }
    Muat(akun.token, modifier, { gudang.beranda() }) { (d, segar), _ ->
        val menu = d.getJSONObject("menu")
        LazyColumn(modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            if (!segar) item { Redup(stringResource(R.string.luring)) }
            items(d.getJSONArray("angka").daftar().chunked(2)) { dua ->
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    dua.forEach { a ->
                        Bidang(Modifier.weight(1f)) {
                            Redup(a.teks("label"))
                            Text(a.teks("nilai"), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
            val n = d.optInt("persetujuan")
            val pilihan = buildList {
                if (menu.optBoolean("kasir")) add(Layar.KASIR)
                if (menu.optBoolean("absen")) add(Layar.ABSEN)
                add(Layar.PERSETUJUAN)
                if (menu.optBoolean("stok")) add(Layar.STOK)
            }
            items(pilihan) { l ->
                Bidang(Modifier.testTag("menu-${l.name}"), { buka(l) }) {
                    Text(stringResource(l.judul), style = MaterialTheme.typography.titleMedium)
                    if (l == Layar.PERSETUJUAN && n > 0) Text(stringResource(R.string.menunggu_anda, n), color = MaterialTheme.colorScheme.primary, style = MaterialTheme.typography.bodyMedium)
                }
            }
            items(d.getJSONArray("pengumuman").daftar()) { p ->
                Bidang {
                    Redup(stringResource(R.string.pengumuman))
                    Text(p.teks("judul"), fontWeight = FontWeight.SemiBold)
                    Text(p.teks("isi"), style = MaterialTheme.typography.bodyMedium)
                }
            }
            item {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (akun.pilihan.size > 1) Pilihan(stringResource(R.string.pindah), akun.pilihan, akun.perusahaan) { id ->
                        if (id != akun.perusahaan) scope.launch { try { gudang.pindah(id) } catch (e: Galat) { galat = e.message } }
                    }
                    Keliru(galat)
                    DuaSisi {
                        TextButton({ runCatching { uri.openUri(akun.server + "/app") } }) { Text(stringResource(R.string.versi_lengkap)) }
                        TextButton({ scope.launch { try { gudang.keluar() } catch (e: Galat) { galat = e.message } } }) { Text(stringResource(R.string.keluar)) }
                    }
                    Merek(Modifier.fillMaxWidth())
                }
            }
        }
    }
}

@Composable
fun LayarPersetujuan(gudang: Gudang, modifier: Modifier) {
    val scope = rememberCoroutineScope()
    var tolak by remember { mutableStateOf<JSONObject?>(null) }
    var alasan by remember { mutableStateOf("") }
    var galat by remember { mutableStateOf<String?>(null) }
    Muat(Unit, modifier, { gudang.persetujuan() }) { isi, ulang ->
        fun putuskan(id: Long, ya: Boolean, catatan: String = "") {
            scope.launch {
                galat = try {
                    gudang.putuskan(id, ya, catatan)
                    null
                } catch (e: Galat) {
                    e.message
                }
                ulang()
            }
        }
        LazyColumn(modifier.fillMaxSize().testTag("persetujuan-${isi.size}"), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item { Keliru(galat) }
            if (isi.isEmpty()) item { Redup(stringResource(R.string.tidak_ada_persetujuan)) }
            items(isi, key = { it.getLong("id") }) { a ->
                Bidang {
                    DuaSisi {
                        Text(a.teks("judul"), fontWeight = FontWeight.SemiBold)
                        Text(a.teks("nilai"))
                    }
                    Redup(listOf(a.teks("pihak"), a.teks("tanggal")).filter { it.isNotEmpty() }.joinToString(", "))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button({ putuskan(a.getLong("id"), true) }, Modifier.testTag("setujui")) { Text(stringResource(R.string.setujui)) }
                        OutlinedButton({ alasan = ""; tolak = a }) { Text(stringResource(R.string.tolak)) }
                    }
                }
            }
        }
        tolak?.let { a ->
            AlertDialog(
                onDismissRequest = { tolak = null },
                title = { Text(a.teks("judul")) },
                text = { OutlinedTextField(alasan, { alasan = it }, label = { Text(stringResource(R.string.alasan)) }) },
                confirmButton = { TextButton({ tolak = null; putuskan(a.getLong("id"), false, alasan) }) { Text(stringResource(R.string.tolak)) } },
                dismissButton = { TextButton({ tolak = null }) { Text(stringResource(R.string.batal)) } },
            )
        }
    }
}

@Composable
fun LayarStok(gudang: Gudang, modifier: Modifier) {
    var kata by rememberSaveable { mutableStateOf("") }
    var isi by remember { mutableStateOf<List<JSONObject>>(emptyList()) }
    var galat by remember { mutableStateOf<String?>(null) }
    val pindai = rememberPindai { kata = it }
    LaunchedEffect(kata) {
        delay(300)
        galat = try {
            isi = gudang.stok(kata)
            null
        } catch (e: Galat) {
            e.message
        }
    }
    LazyColumn(modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(kata, { kata = it }, Modifier.weight(1f), label = { Text(stringResource(R.string.cari_barang)) }, singleLine = true)
                OutlinedButton(pindai) { Text(stringResource(R.string.pindai)) }
            }
            Keliru(galat)
        }
        items(isi, key = { it.getLong("id") }) { p ->
            Bidang(Modifier.testTag("stok")) {
                DuaSisi {
                    Text(p.teks("nama"), Modifier.weight(1f), fontWeight = FontWeight.SemiBold)
                    Text("${jumlah(p.getDouble("stok"))} ${p.teks("satuan")}", fontWeight = FontWeight.SemiBold)
                }
                DuaSisi {
                    Redup(p.teks("sku"))
                    Redup(rp(p.getDouble("harga")))
                }
                p.getJSONArray("gudang").daftar().forEach { g ->
                    DuaSisi {
                        Redup(g.teks("nama"))
                        Redup(jumlah(g.getDouble("stok")))
                    }
                }
            }
        }
    }
}
