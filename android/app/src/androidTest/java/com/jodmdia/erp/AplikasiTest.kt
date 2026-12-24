package com.jodmdia.erp

import android.graphics.Bitmap
import android.os.ParcelFileDescriptor
import androidx.compose.ui.test.ExperimentalTestApi
import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onAllNodesWithTag
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.performTextReplacement
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.rule.GrantPermissionRule
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import java.io.File

/** Dijalankan di emulator dengan server ERP sungguhan di komputer yang sama (10.0.2.2). */
@OptIn(ExperimentalTestApi::class)
@RunWith(AndroidJUnit4::class)
class AplikasiTest {
    @get:Rule
    val izin: GrantPermissionRule = GrantPermissionRule.grant(android.Manifest.permission.ACCESS_FINE_LOCATION, android.Manifest.permission.CAMERA)

    @get:Rule
    val layar = createAndroidComposeRule<MainActivity>()

    private val alat = InstrumentationRegistry.getInstrumentation()
    private val gudang get() = (layar.activity.application as Aplikasi).gudang

    private fun perintah(p: String) = ParcelFileDescriptor.AutoCloseInputStream(alat.uiAutomation.executeShellCommand(p)).bufferedReader().use { it.readText() }

    private fun jaringan(nyala: Boolean) {
        val s = if (nyala) "enable" else "disable"
        perintah("svc wifi $s")
        perintah("svc data $s")
        Thread.sleep(if (nyala) 8000 else 3000)
    }

    private fun tunggu(tag: String, detik: Long = 40) = layar.waitUntilAtLeastOneExists(hasTestTag(tag), detik * 1000)

    private fun foto(nama: String) {
        layar.waitForIdle()
        Thread.sleep(400)
        val f = File(alat.targetContext.getExternalFilesDir(null), "$nama.png")
        f.outputStream().use { alat.uiAutomation.takeScreenshot().compress(Bitmap.CompressFormat.PNG, 90, it) }
    }

    private fun masuk(siapa: String) {
        tunggu("server")
        layar.onNodeWithTag("server").performTextReplacement("http://10.0.2.2:8000")
        layar.onNodeWithTag("email").performTextInput("$siapa@demo.test")
        layar.onNodeWithTag("sandi").performTextInput("demo12345")
        layar.onNodeWithTag("masuk").performScrollTo().performClick()
        tunggu("menu-PERSETUJUAN")
    }

    private fun jual() {
        layar.onNodeWithTag("barang-0").performClick()
        layar.onNodeWithTag("barang-1").performClick()
        layar.onNodeWithTag("barang-1").performClick()
        layar.onNodeWithTag("bayar").performClick()
        tunggu("selesaikan", 60)
    }

    private fun transaksi() = runBlocking { gudang.kasir().first.getJSONObject("shift").getInt("transaksi") }

    @Test
    fun kasirTetapJalanTanpaJaringanDanTidakMenggandakan() {
        masuk("kasir")
        foto("a-beranda")
        layar.onNodeWithTag("menu-KASIR").performClick()
        layar.waitUntil(60_000) { layar.onAllNodesWithTag("buka-shift").fetchSemanticsNodes().isNotEmpty() || layar.onAllNodesWithTag("barang-0").fetchSemanticsNodes().isNotEmpty() }
        if (layar.onAllNodesWithTag("buka-shift").fetchSemanticsNodes().isNotEmpty()) layar.onNodeWithTag("buka-shift").performClick()
        tunggu("barang-1", 60)
        val awal = transaksi()
        jual()
        foto("a-bayar")
        layar.onNodeWithTag("selesaikan").performClick()
        tunggu("jual-lagi", 60)
        layar.onNodeWithTag("jual-lagi").performClick()
        assertEquals(awal + 1, transaksi())

        jaringan(false)
        try {
            repeat(2) {
                jual()
                layar.onNodeWithTag("selesaikan").performClick()
                tunggu("luring", 60)
                if (it == 0) foto("a-luring")
                layar.onNodeWithTag("jual-lagi").performClick()
            }
            tunggu("antrean")
            foto("a-kasir")
            assertEquals(2, runBlocking { gudang.akses.belumTerkirim().size })
            // Aplikasi dibuka ulang tanpa jaringan: katalog, shift, dan antrean masih ada.
            layar.activityRule.scenario.recreate()
        } finally {
            jaringan(true)
        }
        // WorkManager mengirim sendiri begitu jaringan kembali.
        val batas = System.currentTimeMillis() + 120_000
        while (runBlocking { gudang.akses.belumTerkirim().isNotEmpty() } && System.currentTimeMillis() < batas) Thread.sleep(1000)
        assertTrue("Antrean kosong setelah tersambung", runBlocking { gudang.akses.belumTerkirim().isEmpty() })
        assertEquals("Dua penjualan luring masuk tepat sekali", awal + 3, transaksi())
        runBlocking { gudang.tutupShift(gudang.kasir().first.getJSONObject("shift").getDouble("laci")) }.let { assertEquals(0.0, it.getDouble("selisih"), 0.01) }
        runBlocking { gudang.keluar() }
        tunggu("server")
    }

    @Test
    fun berandaPersetujuanStokDanAbsen() {
        masuk("sales")
        layar.onNodeWithTag("menu-STOK").performScrollTo().performClick()
        tunggu("stok")
        foto("a-stok")
        layar.activityRule.scenario.onActivity { it.onBackPressedDispatcher.onBackPressed() }
        tunggu("menu-ABSEN")
        layar.onNodeWithTag("menu-ABSEN").performClick()
        tunggu("absen")
        foto("a-absen")
        runBlocking { gudang.keluar() }
        tunggu("server")
        masuk("pemilik")
        foto("a-pemilik")
        layar.onNodeWithTag("menu-PERSETUJUAN").performScrollTo().performClick()
        tunggu("persetujuan-1")
        foto("a-persetujuan")
        layar.onNodeWithTag("setujui").performClick()
        tunggu("persetujuan-0")
        runBlocking { gudang.keluar() }
        tunggu("server")
    }
}
