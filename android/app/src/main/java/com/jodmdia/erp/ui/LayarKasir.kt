package com.jodmdia.erp.ui

import android.content.Intent
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.itemsIndexed
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.jodmdia.erp.R
import com.jodmdia.erp.data.Barang
import com.jodmdia.erp.data.Baris
import com.jodmdia.erp.data.Galat
import com.jodmdia.erp.data.Gudang
import com.jodmdia.erp.data.Penjualan
import com.jodmdia.erp.data.daftar
import com.jodmdia.erp.data.hitung
import com.jodmdia.erp.data.pecahan
import com.jodmdia.erp.data.teks
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.text.DateFormat
import java.util.Date

private data class Tagihan(val total: Long, val promo: List<String>, val luring: Boolean)

@Composable
fun LayarKasir(gudang: Gudang, modifier: Modifier) {
    Muat(Unit, modifier, {
        val (d, segar) = gudang.kasir()
        if (segar && gudang.akses.jumlahBarang() == 0) gudang.unduhKatalog()
        if (segar) gudang.jadwalkan()
        d
    }) { d, ulang ->
        if (d.isNull("shift")) BukaShift(gudang, d, modifier, ulang) else Jual(gudang, d, modifier, ulang)
    }
}

@Composable
private fun BukaShift(gudang: Gudang, d: JSONObject, modifier: Modifier, ulang: () -> Unit) {
    val scope = rememberCoroutineScope()
    val mesin = d.getJSONArray("mesin").daftar().map { it.getLong("id") to it.getString("name") }
    var pilih by remember { mutableStateOf(mesin.firstOrNull()?.first) }
    var kas by remember { mutableStateOf("0") }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    Column(modifier.padding(16.dp).fillMaxWidth(), Arrangement.spacedBy(12.dp)) {
        Pilihan(stringResource(R.string.mesin_kasir), mesin, pilih, Modifier.fillMaxWidth()) { pilih = it }
        OutlinedTextField(kas, { kas = it.filter(Char::isDigit) }, Modifier.fillMaxWidth(), label = { Text(stringResource(R.string.kas_awal)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
        Keliru(galat)
        Button(
            onClick = {
                sibuk = true
                scope.launch {
                    try {
                        gudang.bukaShift(pilih!!, kas.toDoubleOrNull() ?: 0.0)
                        ulang()
                    } catch (e: Galat) {
                        galat = e.message
                        sibuk = false
                    }
                }
            },
            modifier = Modifier.fillMaxWidth().testTag("buka-shift"), enabled = pilih != null && !sibuk,
        ) { Text(stringResource(R.string.mulai_jual)) }
    }
}

@Composable
private fun Jual(gudang: Gudang, d: JSONObject, modifier: Modifier, ulang: () -> Unit) {
    val scope = rememberCoroutineScope()
    val keranjang = remember { mutableStateListOf<Baris>() }
    var kata by rememberSaveable { mutableStateOf("") }
    var barang by remember { mutableStateOf<List<Barang>>(emptyList()) }
    var versi by remember { mutableStateOf(0) }
    var lihat by remember { mutableStateOf(false) }
    var pelanggan by remember { mutableStateOf<Long?>(null) }
    var tagihan by remember { mutableStateOf<Tagihan?>(null) }
    var selesai by remember { mutableStateOf<Triple<Penjualan, List<Baris>, Pair<String, Double>>?>(null) }
    var antre by remember { mutableStateOf(false) }
    var tutup by remember { mutableStateOf(false) }
    var galat by remember { mutableStateOf<String?>(null) }
    val tertunda by gudang.akses.antrean().collectAsStateWithLifecycle(emptyList())
    val termasuk = d.optBoolean("harga_termasuk_pajak")
    val tidakAda = stringResource(R.string.barang_tidak_ada)

    LaunchedEffect(kata, versi) {
        delay(120)
        barang = gudang.akses.cari(kata.trim())
    }

    fun tambah(b: Barang, satuan: Long = b.satuan, nama: String = b.namaSatuan, harga: Double = b.harga) {
        galat = null
        val i = keranjang.indexOfFirst { it.id == b.id && it.satuan == satuan }
        if (i >= 0) keranjang[i] = keranjang[i].copy(qty = keranjang[i].qty + 1) else keranjang += Baris(b.id, b.nama, satuan, nama, harga, b.pajak, lacak = b.lacak)
    }

    fun kode(k: String) = scope.launch {
        val b = gudang.akses.menurutKode(k.trim())
        val u = if (b == null) gudang.akses.satuanMenurutKode(k.trim()) else null
        when {
            b != null -> tambah(b)
            u != null -> gudang.akses.barang(u.barang)?.let { tambah(it, u.satuan, u.namaSatuan, u.harga) }
            else -> { galat = tidakAda; return@launch }
        }
        kata = ""
    }
    val pindai = rememberPindai { kode(it) }
    val h = hitung(keranjang, termasuk)

    Column(modifier.fillMaxSize()) {
        Row(Modifier.padding(horizontal = 16.dp, vertical = 8.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
            OutlinedTextField(
                kata, { kata = it }, Modifier.weight(1f).testTag("cari"), label = { Text(stringResource(R.string.cari_barang)) }, singleLine = true,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search), keyboardActions = KeyboardActions(onSearch = { if (kata.isNotBlank()) kode(kata) }),
            )
            OutlinedButton(pindai) { Text(stringResource(R.string.pindai)) }
        }
        if (tertunda.isNotEmpty()) TextButton({ antre = true }, Modifier.padding(horizontal = 8.dp).testTag("antrean")) { Text(stringResource(R.string.belum_terkirim, tertunda.size), color = MaterialTheme.colorScheme.error) }
        Column(Modifier.padding(horizontal = 16.dp)) { Keliru(galat) }
        LazyVerticalGrid(GridCells.Adaptive(150.dp), Modifier.weight(1f), contentPadding = PaddingValues(16.dp, 4.dp), verticalArrangement = Arrangement.spacedBy(10.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            itemsIndexed(barang, key = { _, b -> b.id }) { i, b ->
                Bidang(Modifier.testTag("barang-$i"), { tambah(b) }) {
                    Text(b.nama, maxLines = 2, minLines = 2, overflow = TextOverflow.Ellipsis, style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.Medium)
                    DuaSisi {
                        Text(rp(b.harga), style = MaterialTheme.typography.bodyMedium)
                        b.stok?.let { Redup(jumlah(it)) }
                    }
                }
            }
        }
        Surface(tonalElevation = 0.dp, shadowElevation = 6.dp, color = MaterialTheme.colorScheme.surfaceContainer) {
            Column(Modifier.padding(16.dp, 10.dp)) {
                DuaSisi {
                    TextButton({ lihat = true }, Modifier.testTag("keranjang")) { Text("${stringResource(R.string.keranjang)} (${jumlah(keranjang.sumOf { it.qty })})") }
                    Text(rp(h.total), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.SemiBold)
                }
                Button(
                    onClick = {
                        scope.launch {
                            try {
                                val s = gudang.hitungServer(keranjang.toList(), pelanggan)
                                tagihan = Tagihan(if (s == null) hitung(keranjang, termasuk).total else Math.round(s.getDouble("total")), s?.getJSONArray("promo")?.let { p -> List(p.length()) { p.getString(it) } }.orEmpty(), s == null)
                            } catch (e: Galat) {
                                galat = e.message
                            }
                        }
                    },
                    modifier = Modifier.fillMaxWidth().testTag("bayar"), enabled = keranjang.isNotEmpty(),
                ) { Text(stringResource(R.string.bayar)) }
                DuaSisi {
                    TextButton({
                        scope.launch {
                            galat = try {
                                gudang.kasir()
                                gudang.unduhKatalog()
                                versi++
                                null
                            } catch (e: Galat) {
                                e.message
                            }
                        }
                    }) { Text(stringResource(R.string.perbarui)) }
                    TextButton({ tutup = true }, Modifier.testTag("tutup-shift")) { Text(stringResource(R.string.tutup_shift)) }
                }
            }
        }
    }

    if (lihat) LembarKeranjang(keranjang, d, pelanggan, { pelanggan = it }) { lihat = false }
    tagihan?.let { t ->
        DialogBayar(t, d, pelanggan != null, { tagihan = null }) { cara, uang ->
            val isi = keranjang.toList()
            val p = gudang.jual(isi, cara, uang, t.total, pelanggan, t.luring)
            tagihan = null
            keranjang.clear()
            pelanggan = null
            versi++
            selesai = Triple(p, isi, d.getJSONObject("cara").teks(cara) to uang)
        }
    }
    selesai?.let { (p, isi, bayar) -> DialogSelesai(p, isi, bayar, d) { selesai = null } }
    if (antre) DialogAntrean(gudang, tertunda) { antre = false }
    if (tutup) DialogTutup(gudang, { tutup = false }) { tutup = false; ulang() }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun LembarKeranjang(isi: SnapshotStateList<Baris>, d: JSONObject, pelanggan: Long?, onPelanggan: (Long?) -> Unit, tutup: () -> Unit) {
    val h = hitung(isi, d.optBoolean("harga_termasuk_pajak"))
    val maks = d.optDouble("diskon_maks", 100.0)
    val umum = stringResource(R.string.pelanggan_umum)
    val orang = remember(d) { listOf<Pair<Long?, String>>(null to umum) + d.getJSONArray("pelanggan").daftar().map { it.getLong("id") to it.getString("name") } }
    ModalBottomSheet(tutup, sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)) {
        LazyColumn(contentPadding = PaddingValues(16.dp, 0.dp, 16.dp, 24.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            item { Pilihan(stringResource(R.string.pelanggan), orang, pelanggan, Modifier.fillMaxWidth(), onPelanggan) }
            if (isi.isEmpty()) item { Redup(stringResource(R.string.keranjang_kosong)) }
            itemsIndexed(isi) { i, b ->
                val kurang = stringResource(R.string.kurangi, b.nama)
                val lebih = stringResource(R.string.tambah, b.nama)
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    DuaSisi {
                        Text(b.nama, Modifier.weight(1f), fontWeight = FontWeight.Medium)
                        Text(rp(b.jumlah))
                    }
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton({ if (b.qty <= 1) isi.removeAt(i) else isi[i] = b.copy(qty = b.qty - 1) }, Modifier.semantics { contentDescription = kurang }) { Text("-") }
                        Text("${jumlah(b.qty)} ${b.namaSatuan}")
                        OutlinedButton({ isi[i] = b.copy(qty = b.qty + 1) }, Modifier.semantics { contentDescription = lebih }) { Text("+") }
                        var disk by remember(b.id, b.satuan) { mutableStateOf(if (b.disk > 0) jumlah(b.disk) else "") }
                        OutlinedTextField(disk, {
                            disk = it.filter { c -> c.isDigit() || c == ',' }
                            isi[i] = b.copy(disk = (disk.replace(',', '.').toDoubleOrNull() ?: 0.0).coerceIn(0.0, maks))
                        }, Modifier.width(110.dp), label = { Text(stringResource(R.string.diskon)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal))
                    }
                    if (b.lacak != "tidak") OutlinedTextField(b.lot, { isi[i] = b.copy(lot = it) }, Modifier.fillMaxWidth(), label = { Text(stringResource(R.string.lot)) }, singleLine = true)
                    HorizontalDivider(Modifier.padding(top = 6.dp), color = MaterialTheme.colorScheme.outlineVariant)
                }
            }
            item {
                DuaSisi { Redup(stringResource(R.string.pajak)); Redup(rp(h.pajak)) }
                DuaSisi {
                    Text(stringResource(R.string.total), fontWeight = FontWeight.SemiBold)
                    Text(rp(h.total), fontWeight = FontWeight.SemiBold)
                }
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun DialogBayar(t: Tagihan, d: JSONObject, adaPelanggan: Boolean, tutup: () -> Unit, kirim: suspend (String, Double) -> Unit) {
    val scope = rememberCoroutineScope()
    val cara = remember(d) { d.getJSONObject("cara").let { c -> c.keys().asSequence().map { it to c.getString(it) }.toList() } }
    var pilih by remember { mutableStateOf("tunai") }
    var uang by remember { mutableStateOf(t.total.toString()) }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    val kurang = stringResource(R.string.uang_kurang)
    val pas = stringResource(R.string.harus_pas)
    val tanpa = stringResource(R.string.pilih_pelanggan)
    val terima = uang.toLongOrNull() ?: 0
    AlertDialog(
        onDismissRequest = { if (!sibuk) tutup() },
        title = { Text(rp(t.total)) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), Arrangement.spacedBy(10.dp)) {
                if (t.promo.isNotEmpty()) Text(stringResource(R.string.promo, t.promo.joinToString(", ")), color = MaterialTheme.colorScheme.primary)
                Pilihan("", cara, pilih, Modifier.fillMaxWidth()) { pilih = it; if (it != "tunai") uang = t.total.toString() }
                if (pilih != "tempo") OutlinedTextField(uang, { uang = it.filter(Char::isDigit) }, Modifier.fillMaxWidth().testTag("uang"), label = { Text(stringResource(R.string.uang_diterima)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
                if (pilih == "tunai") FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) { pecahan(t.total).forEach { p -> OutlinedButton({ uang = p.toString() }) { Text(rp(p)) } } }
                if (pilih == "tunai" && terima > t.total) Text(stringResource(R.string.uang_kembali, rp(terima - t.total)), fontWeight = FontWeight.SemiBold)
                Keliru(galat)
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    galat = when {
                        pilih == "tempo" -> if (adaPelanggan) null else tanpa
                        terima < t.total -> kurang
                        pilih != "tunai" && terima > t.total -> pas
                        else -> null
                    }
                    if (galat == null) {
                        sibuk = true
                        scope.launch {
                            try {
                                kirim(pilih, if (pilih == "tempo") 0.0 else terima.toDouble())
                            } catch (e: Galat) {
                                galat = e.message
                                sibuk = false
                            }
                        }
                    }
                },
                modifier = Modifier.testTag("selesaikan"), enabled = !sibuk,
            ) { Text(stringResource(R.string.selesaikan)) }
        },
        dismissButton = { TextButton(tutup, enabled = !sibuk) { Text(stringResource(R.string.batal)) } },
    )
}

@Composable
private fun DialogSelesai(p: Penjualan, isi: List<Baris>, bayar: Pair<String, Double>, d: JSONObject, tutup: () -> Unit) {
    val c = LocalContext.current
    val kembali = (bayar.second - p.total).coerceAtLeast(0.0)
    val toko = d.getJSONObject("toko")
    val merek = stringResource(R.string.merek).trimEnd() + " " + stringResource(R.string.merek_tautan)
    val teksTotal = stringResource(R.string.total)
    val teksKembali = stringResource(R.string.uang_kembali, rp(kembali))
    AlertDialog(
        onDismissRequest = tutup,
        title = { Text(stringResource(R.string.penjualan_selesai)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text(p.nomor ?: p.ref.take(8).uppercase(), Modifier.testTag("nomor"))
                Text(rp(p.total), style = MaterialTheme.typography.headlineSmall)
                if (kembali > 0) Text(teksKembali, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                if (!p.terkirim) Redup(stringResource(R.string.tersimpan_luring), Modifier.testTag("luring"))
                TextButton({
                    val struk = buildString {
                        appendLine(toko.teks("nama")).appendLine(toko.teks("alamat")).appendLine(p.nomor ?: p.ref.take(8).uppercase())
                        appendLine(DateFormat.getDateTimeInstance(DateFormat.SHORT, DateFormat.SHORT).format(Date(p.waktu))).appendLine()
                        isi.forEach { appendLine("${it.nama}\n  ${jumlah(it.qty)} ${it.namaSatuan} x ${rp(it.harga)} = ${rp(it.jumlah)}") }
                        appendLine().appendLine("$teksTotal ${rp(p.total)}").appendLine("${bayar.first} ${rp(bayar.second)}")
                        if (kembali > 0) appendLine(teksKembali)
                        appendLine().appendLine(d.teks("pesan_struk")).append(merek)
                    }
                    c.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).setType("text/plain").putExtra(Intent.EXTRA_TEXT, struk), null))
                }) { Text(stringResource(R.string.bagikan_struk)) }
            }
        },
        confirmButton = { Button(tutup, Modifier.testTag("jual-lagi")) { Text(stringResource(R.string.jual_lagi)) } },
    )
}

@Composable
private fun DialogAntrean(gudang: Gudang, isi: List<Penjualan>, tutup: () -> Unit) {
    val scope = rememberCoroutineScope()
    AlertDialog(
        onDismissRequest = tutup,
        title = { Text(if (isi.isEmpty()) stringResource(R.string.semua_terkirim) else stringResource(R.string.belum_terkirim, isi.size)) },
        text = {
            Column(Modifier.heightIn(max = 320.dp).verticalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
                isi.forEach { p ->
                    DuaSisi {
                        Text(DateFormat.getDateTimeInstance(DateFormat.SHORT, DateFormat.SHORT).format(Date(p.waktu)))
                        Text(rp(p.total))
                    }
                    if (p.galat != null) Keliru(p.galat) else Redup(stringResource(R.string.menunggu_jaringan))
                }
            }
        },
        confirmButton = { Button({ scope.launch { gudang.kirimAntrean() } }, enabled = isi.isNotEmpty()) { Text(stringResource(R.string.kirim_sekarang)) } },
        dismissButton = { TextButton(tutup) { Text(stringResource(R.string.tutup)) } },
    )
}

@Composable
private fun DialogTutup(gudang: Gudang, batal: () -> Unit, selesai: () -> Unit) {
    val scope = rememberCoroutineScope()
    var laci by remember { mutableStateOf<Double?>(null) }
    var kas by remember { mutableStateOf("") }
    var galat by remember { mutableStateOf<String?>(null) }
    var hasil by remember { mutableStateOf<Double?>(null) }
    LaunchedEffect(Unit) {
        try {
            gudang.kirimAntrean()
            val (d, segar) = gudang.kasir()
            if (!segar) throw Galat("Tidak tersambung ke server.", 0)
            laci = if (d.isNull("shift")) null else d.getJSONObject("shift").getDouble("laci")
            kas = Math.round(laci ?: 0.0).toString()
        } catch (e: Galat) {
            galat = e.message
        }
    }
    AlertDialog(
        onDismissRequest = { if (hasil == null) batal() else selesai() },
        title = { Text(stringResource(R.string.tutup_shift)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val h = hasil
                if (h != null) Text(stringResource(R.string.selisih, rp(h)), Modifier.testTag("selisih"))
                else laci?.let {
                    Text(stringResource(R.string.seharusnya, rp(it)))
                    OutlinedTextField(kas, { v -> kas = v.filter(Char::isDigit) }, label = { Text(stringResource(R.string.kas_dihitung)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
                }
                Keliru(galat)
            }
        },
        confirmButton = {
            if (hasil != null) Button(selesai) { Text(stringResource(R.string.tutup)) }
            else Button(
                onClick = { scope.launch { try { hasil = gudang.tutupShift(kas.toDoubleOrNull() ?: 0.0).getDouble("selisih"); galat = null } catch (e: Galat) { galat = e.message } } },
                modifier = Modifier.testTag("sah-tutup"), enabled = laci != null,
            ) { Text(stringResource(R.string.tutup_shift)) }
        },
        dismissButton = { if (hasil == null) TextButton(batal) { Text(stringResource(R.string.batal)) } },
    )
}
