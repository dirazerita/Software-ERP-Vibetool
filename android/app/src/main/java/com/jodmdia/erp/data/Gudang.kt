package com.jodmdia.erp.data

import android.content.Context
import android.os.Build
import androidx.room.Room
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.jodmdia.erp.Aplikasi
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import org.json.JSONArray
import org.json.JSONObject
import java.time.Instant
import java.util.UUID
import java.util.concurrent.TimeUnit

fun JSONArray.daftar(): List<JSONObject> = List(length()) { getJSONObject(it) }

fun JSONObject.teks(k: String): String = if (isNull(k)) "" else optString(k)

/** Satu pintu ke data: server bila tersambung, simpanan perangkat bila tidak. */
class Gudang(private val context: Context) {
    private val db = Room.databaseBuilder(context, Basis::class.java, "kasir").build()
    val akses: Akses = db.akses()
    val brankas = Brankas(context)
    private val kunciKirim = Mutex()

    private val _akun = MutableStateFlow(brankas.baca())
    val akun: StateFlow<Akun?> = _akun

    private suspend fun api(jalur: String, isi: JSONObject? = null, post: Boolean = isi != null): JSONObject {
        val a = _akun.value ?: throw Galat("Masuk dulu.", 401)
        try {
            return Api.kirim(a.server, a.token, jalur, isi, post)
        } catch (e: Galat) {
            // Penjualan yang belum terkirim tetap disimpan; masuk lagi akan mengirimnya.
            if (e.kode == 401) lupakan()
            throw e
        }
    }

    private fun lupakan() {
        brankas.simpan(null)
        _akun.value = null
    }

    suspend fun masuk(server: String, email: String, sandi: String, kode: String?) {
        val alamat = Api.rapikan(server)
        val r = Api.kirim(alamat, null, "masuk", JSONObject().put("email", email.trim()).put("sandi", sandi).put("kode", kode?.trim()?.ifEmpty { null }).put("perangkat", "${Build.MANUFACTURER} ${Build.MODEL}"))
        // Penjualan tertunda milik server atau orang lain tidak boleh terkirim lewat akun ini.
        val pemilik = "$alamat|${r.getJSONObject("data").getJSONObject("pengguna").getString("email")}"
        if (akses.belumTerkirim().isNotEmpty() && akses.baca("pemilik").let { it != null && it != pemilik }) {
            throw Galat("Masih ada penjualan akun lain yang belum terkirim di ponsel ini. Masuk dengan akun itu dulu.", 409)
        }
        brankas.server = alamat
        pakai(r.getJSONObject("data"))
        akses.catat(Catatan("pemilik", pemilik))
        jadwalkan()
    }

    private suspend fun pakai(data: JSONObject) {
        brankas.simpan(data)
        akses.gantiKatalog(emptyList(), emptyList())
        akses.catat(Catatan("kasir", ""))
        akses.catat(Catatan("beranda", ""))
        _akun.value = brankas.baca()
    }

    suspend fun pindah(perusahaan: Long) {
        kirimAntrean()
        if (akses.belumTerkirim().isNotEmpty()) throw Galat("Kirim dulu penjualan yang tertunda sebelum pindah perusahaan.", 409)
        pakai(api("pindah", JSONObject().put("perusahaan", perusahaan)).getJSONObject("data"))
    }

    suspend fun keluar() {
        kirimAntrean()
        if (akses.belumTerkirim().isNotEmpty()) throw Galat("Masih ada penjualan yang belum terkirim. Sambungkan ke internet dulu.", 409)
        runCatching { api("keluar", JSONObject()) }
        akses.gantiKatalog(emptyList(), emptyList())
        akses.kosongkanCatatan()
        lupakan()
    }

    /** Ambil dari server dan simpan; bila tidak tersambung pakai simpanan terakhir. */
    private suspend fun tersimpan(kunci: String, jalur: String): Pair<JSONObject, Boolean> = try {
        val d = api(jalur).getJSONObject("data")
        akses.catat(Catatan(kunci, d.toString()))
        d to true
    } catch (e: Galat) {
        val lama = akses.baca(kunci)?.ifEmpty { null }
        if (e.kode != 0 || lama == null) throw e
        JSONObject(lama) to false
    }

    suspend fun beranda() = tersimpan("beranda", "beranda")

    suspend fun kasir() = tersimpan("kasir", "kasir")

    suspend fun kasirTersimpan(): JSONObject? = akses.baca("kasir")?.ifEmpty { null }?.let(::JSONObject)

    suspend fun unduhKatalog() {
        val barang = mutableListOf<Barang>()
        val satuan = mutableListOf<SatuanLain>()
        var halaman = 1
        do {
            val r = api("kasir/katalog?halaman=$halaman")
            for (p in r.getJSONArray("data").daftar()) {
                barang += Barang(p.getLong("id"), p.teks("sku"), p.teks("kode"), p.getString("nama"), p.optLong("satuan"), p.teks("nama_satuan"), p.getDouble("harga"), p.getDouble("pajak"), if (p.isNull("stok")) null else p.getDouble("stok"), p.teks("lacak").ifEmpty { "tidak" })
                for (u in p.getJSONArray("lain").daftar()) satuan += SatuanLain(p.getLong("id"), u.getLong("satuan"), u.teks("nama_satuan"), u.teks("kode"), u.getDouble("harga"))
            }
        } while (halaman++ < r.getInt("jumlah_halaman"))
        akses.gantiKatalog(barang, satuan)
    }

    suspend fun bukaShift(mesin: Long, kas: Double) {
        val shift = api("kasir/buka", JSONObject().put("mesin", mesin).put("kas", kas)).getJSONObject("data")
        kasirTersimpan()?.let { akses.catat(Catatan("kasir", it.put("shift", shift).toString())) }
        jadwalkan()
    }

    suspend fun tutupShift(kas: Double): JSONObject {
        kirimAntrean()
        if (akses.belumTerkirim().isNotEmpty()) throw Galat("Masih ada penjualan yang belum terkirim.", 409)
        val r = api("kasir/tutup", JSONObject().put("kas", kas)).getJSONObject("data")
        kasirTersimpan()?.let { akses.catat(Catatan("kasir", it.put("shift", JSONObject.NULL).toString())) }
        return r
    }

    private fun keranjang(baris: List<Baris>) = JSONArray(baris.map { JSONObject().put("id", it.id).put("qty", it.qty).put("satuan", it.satuan).put("disk", it.disk).put("harga", it.harga).put("lot", it.lot.ifEmpty { null }) })

    /** Total dengan promo dan harga pelanggan dari server, atau null bila sedang luring. */
    suspend fun hitungServer(baris: List<Baris>, pelanggan: Long?): JSONObject? = try {
        api("kasir/hitung", JSONObject().put("baris", keranjang(baris)).put("pelanggan", pelanggan)).getJSONObject("data")
    } catch (e: Galat) {
        if (e.kode == 0) null else throw e
    }

    /**
     * Nomor ref dibuat sekali di sini. Bila jawaban server tidak sampai, penjualan disimpan
     * dan dikirim ulang dengan nomor yang sama, sehingga tidak pernah tercatat dua kali.
     */
    suspend fun jual(baris: List<Baris>, cara: String, uang: Double, total: Long, pelanggan: Long?, luring: Boolean): Penjualan {
        val waktu = System.currentTimeMillis()
        val isi = JSONObject().put("ref", UUID.randomUUID().toString()).put("baris", keranjang(baris)).put("pelanggan", pelanggan).put("waktu", Instant.ofEpochMilli(waktu).toString())
            .put("bayar", JSONArray().put(JSONObject().put("cara", cara).put("jumlah", uang)))
        var jual = Penjualan(isi.getString("ref"), JSONObject(isi.toString()).put("luring", true).toString(), total, waktu)
        if (!luring) {
            try {
                val r = api("kasir/jual", isi.put("luring", false)).getJSONObject("data")
                jual = jual.copy(terkirim = true, nomor = r.getString("nomor"), total = Math.round(r.getDouble("total")))
            } catch (e: Galat) {
                if (e.kode != 0) throw e
            }
        }
        akses.simpan(jual)
        for (b in baris) if (akses.barang(b.id)?.satuan == b.satuan) akses.kurangi(b.id, b.qty)
        if (!jual.terkirim) jadwalkan()
        return jual
    }

    /** true bila semua terkirim atau sisanya memang ditolak server. */
    suspend fun kirimAntrean(): Boolean = kunciKirim.withLock {
        for (j in akses.belumTerkirim()) {
            try {
                val r = api("kasir/jual", JSONObject(j.isi)).getJSONObject("data")
                akses.simpan(j.copy(terkirim = true, nomor = r.getString("nomor"), galat = null))
            } catch (e: Galat) {
                if (e.kode == 0 || e.kode == 401 || e.kode == 429) return@withLock false
                akses.simpan(j.copy(galat = e.message))
            }
        }
        akses.bersihkan(System.currentTimeMillis() - TimeUnit.DAYS.toMillis(30))
        true
    }

    fun jadwalkan() {
        val kerja = OneTimeWorkRequestBuilder<Pengirim>()
            .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
            .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 15, TimeUnit.SECONDS).build()
        WorkManager.getInstance(context).enqueueUniqueWork("kirim", ExistingWorkPolicy.REPLACE, kerja)
    }

    suspend fun absen() = api("absen").getJSONObject("data")

    suspend fun catatAbsen(lat: Double?, lng: Double?, akurasi: Float?, palsu: Boolean, foto: String?) =
        api("absen", JSONObject().put("lat", lat).put("lng", lng).put("akurasi", akurasi?.toDouble()).put("palsu", palsu).put("foto", foto)).getJSONObject("data")

    suspend fun cuti(jenis: Long, mulai: String, sampai: String, alasan: String) =
        api("cuti", JSONObject().put("jenis", jenis).put("mulai", mulai).put("sampai", sampai).put("alasan", alasan)).getJSONObject("data").getInt("hari")

    suspend fun persetujuan() = api("persetujuan").getJSONArray("data").daftar()

    suspend fun putuskan(id: Long, setuju: Boolean, catatan: String) {
        api("persetujuan/$id", JSONObject().put("setuju", setuju).put("catatan", catatan.ifEmpty { null }))
    }

    suspend fun stok(kata: String) = api("stok?cari=" + java.net.URLEncoder.encode(kata, "UTF-8")).getJSONArray("data").daftar()
}

/** Mengirim penjualan luring di belakang layar begitu ada jaringan, walau aplikasi ditutup. */
class Pengirim(context: Context, p: WorkerParameters) : CoroutineWorker(context, p) {
    override suspend fun doWork(): Result = if ((applicationContext as Aplikasi).gudang.kirimAntrean()) Result.success() else Result.retry()
}
