package com.jodmdia.erp.ui

import android.Manifest
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.location.LocationCompat
import com.jodmdia.erp.R
import com.jodmdia.erp.data.Galat
import com.jodmdia.erp.data.Gudang
import com.jodmdia.erp.data.daftar
import com.jodmdia.erp.data.teks
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.time.Instant
import java.time.ZoneOffset

@Composable
fun LayarAbsen(gudang: Gudang, modifier: Modifier) {
    val c = LocalContext.current
    val scope = rememberCoroutineScope()
    var galat by remember { mutableStateOf<String?>(null) }
    var kabar by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    var cuti by remember { mutableStateOf(false) }
    val izin = stringResource(R.string.izin_lokasi)

    Muat(Unit, modifier, { gudang.absen() }) { d, ulang ->
        val hari = if (d.isNull("hari_ini")) null else d.getJSONObject("hari_ini")

        fun kirim(foto: String?) {
            sibuk = true
            galat = null
            scope.launch {
                try {
                    val l = lokasi(c)
                    if (l == null && d.optBoolean("lokasi_wajib")) throw Galat(izin, 400)
                    gudang.catatAbsen(l?.latitude, l?.longitude, l?.accuracy, l != null && LocationCompat.isMock(l), foto)
                    ulang()
                } catch (e: Galat) {
                    galat = e.message
                } finally {
                    sibuk = false
                }
            }
        }

        val potret = rememberLauncherForActivityResult(PotretWajah()) { jadi -> if (jadi) scope.launch { kirim(fotoKecil(berkasFoto(c).first)) } }
        // Manifes meminta izin kamera untuk pemindai, jadi kamera sistem pun baru mau dibuka setelah izinnya diberikan.
        val mulai = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { hasil ->
            when {
                !d.optBoolean("foto_wajib") -> kirim(null)
                hasil[Manifest.permission.CAMERA] != false -> runCatching { potret.launch(berkasFoto(c).second) }.onFailure { galat = it.message }
            }
        }

        LazyColumn(modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item {
                Bidang {
                    Text(d.teks("nama"), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                    if (d.teks("shift").isNotEmpty()) Redup(d.teks("shift"))
                    val masuk = hari?.teks("masuk").orEmpty()
                    val pulang = hari?.teks("pulang").orEmpty()
                    Text(
                        when {
                            masuk.isEmpty() -> stringResource(R.string.belum_absen)
                            pulang.isEmpty() -> stringResource(R.string.jam_masuk, masuk)
                            else -> stringResource(R.string.jam_masuk, masuk) + ", " + stringResource(R.string.jam_pulang, pulang)
                        },
                    )
                    if (d.optBoolean("foto_wajib")) Redup(stringResource(R.string.perlu_foto))
                    Keliru(galat)
                    if (pulang.isEmpty()) {
                        Button(
                            onClick = { mulai.launch(listOfNotNull(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION, Manifest.permission.CAMERA.takeIf { d.optBoolean("foto_wajib") }).toTypedArray()) },
                            modifier = Modifier.fillMaxWidth().testTag("absen"), enabled = !sibuk,
                        ) { Text(stringResource(if (sibuk) R.string.mencari_lokasi else if (masuk.isEmpty()) R.string.absen_masuk else R.string.absen_pulang)) }
                    } else Redup(stringResource(R.string.sudah_lengkap))
                }
            }
            item {
                Bidang {
                    DuaSisi {
                        Text(stringResource(R.string.sisa_cuti, d.optInt("sisa_cuti")))
                        OutlinedButton({ kabar = null; cuti = true }) { Text(stringResource(R.string.ajukan_cuti)) }
                    }
                    kabar?.let { Text(it, color = MaterialTheme.colorScheme.primary) }
                    d.getJSONArray("cuti").daftar().take(5).forEach { x ->
                        DuaSisi {
                            Redup("${x.teks("jenis")}, ${x.teks("mulai")} - ${x.teks("sampai")}")
                            Redup(x.teks("status"))
                        }
                    }
                }
            }
            item { Text(stringResource(R.string.riwayat), fontWeight = FontWeight.SemiBold) }
            items(d.getJSONArray("riwayat").daftar()) { x ->
                DuaSisi {
                    Text(x.teks("tanggal"))
                    Redup(listOf(x.teks("masuk"), x.teks("pulang")).filter { it.isNotEmpty() }.joinToString(" - ").ifEmpty { x.teks("status") })
                }
            }
        }
        if (cuti) {
            val pesan = stringResource(R.string.cuti_terkirim)
            FormulirCuti(d, { cuti = false }) { jenis, a, b, alasan ->
                val hariCuti = gudang.cuti(jenis, a, b, alasan)
                cuti = false
                kabar = pesan.replace("%1\$d", hariCuti.toString())
                ulang()
            }
        }
    }
}

@Composable
private fun FormulirCuti(d: JSONObject, tutup: () -> Unit, kirim: suspend (Long, String, String, String) -> Unit) {
    val scope = rememberCoroutineScope()
    val jenis = d.getJSONArray("jenis_cuti").daftar().map { it.getLong("id") to it.getString("name") }
    var pilih by remember { mutableStateOf(jenis.firstOrNull()?.first) }
    var mulai by remember { mutableStateOf("") }
    var sampai by remember { mutableStateOf("") }
    var alasan by remember { mutableStateOf("") }
    var galat by remember { mutableStateOf<String?>(null) }
    AlertDialog(
        onDismissRequest = tutup,
        title = { Text(stringResource(R.string.ajukan_cuti)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Pilihan(stringResource(R.string.jenis), jenis, pilih) { pilih = it }
                Tanggal(stringResource(R.string.mulai), mulai) { mulai = it; if (sampai < it) sampai = it }
                Tanggal(stringResource(R.string.sampai), sampai) { sampai = it }
                OutlinedTextField(alasan, { alasan = it }, label = { Text(stringResource(R.string.alasan)) })
                Keliru(galat)
            }
        },
        confirmButton = {
            TextButton(
                onClick = { scope.launch { try { kirim(pilih!!, mulai, sampai, alasan) } catch (e: Galat) { galat = e.message } } },
                enabled = pilih != null && mulai.isNotEmpty() && sampai.isNotEmpty() && alasan.isNotBlank(),
            ) { Text(stringResource(R.string.kirim)) }
        },
        dismissButton = { TextButton(tutup) { Text(stringResource(R.string.batal)) } },
    )
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun Tanggal(label: String, nilai: String, onPilih: (String) -> Unit) {
    var buka by remember { mutableStateOf(false) }
    OutlinedButton({ buka = true }, Modifier.fillMaxWidth()) { Text(if (nilai.isEmpty()) label else "$label: $nilai") }
    if (buka) {
        val s = rememberDatePickerState()
        DatePickerDialog(
            onDismissRequest = { buka = false },
            confirmButton = {
                TextButton({
                    s.selectedDateMillis?.let { onPilih(Instant.ofEpochMilli(it).atOffset(ZoneOffset.UTC).toLocalDate().toString()) }
                    buka = false
                }) { Text("OK") }
            },
        ) { DatePicker(s) }
    }
}
