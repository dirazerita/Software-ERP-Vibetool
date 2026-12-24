package com.jodmdia.erp

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.jodmdia.erp.data.Gudang
import com.jodmdia.erp.ui.LayarAbsen
import com.jodmdia.erp.ui.LayarBeranda
import com.jodmdia.erp.ui.LayarKasir
import com.jodmdia.erp.ui.LayarMasuk
import com.jodmdia.erp.ui.LayarPersetujuan
import com.jodmdia.erp.ui.LayarStok
import com.jodmdia.erp.ui.Tema

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val gudang = (application as Aplikasi).gudang
        setContent { Tema { Utama(gudang) } }
    }
}

enum class Layar(val judul: Int) { BERANDA(R.string.beranda), KASIR(R.string.kasir), ABSEN(R.string.absen), PERSETUJUAN(R.string.persetujuan), STOK(R.string.stok) }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Utama(gudang: Gudang) {
    val akun by gudang.akun.collectAsStateWithLifecycle()
    var layar by rememberSaveable { mutableStateOf(Layar.BERANDA) }
    val a = akun
    if (a == null) {
        LayarMasuk(gudang) { layar = Layar.BERANDA }
        return
    }
    BackHandler(layar != Layar.BERANDA) { layar = Layar.BERANDA }
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(if (layar == Layar.BERANDA) a.namaPerusahaan else stringResource(layar.judul), maxLines = 1, overflow = TextOverflow.Ellipsis) },
                navigationIcon = { if (layar != Layar.BERANDA) TextButton(onClick = { layar = Layar.BERANDA }) { Text(stringResource(R.string.kembali)) } },
            )
        },
    ) { sela ->
        val m = Modifier.padding(sela)
        when (layar) {
            Layar.BERANDA -> LayarBeranda(gudang, a, m) { layar = it }
            Layar.KASIR -> LayarKasir(gudang, m)
            Layar.ABSEN -> LayarAbsen(gudang, m)
            Layar.PERSETUJUAN -> LayarPersetujuan(gudang, m)
            Layar.STOK -> LayarStok(gudang, m)
        }
    }
}
