package com.jodmdia.erp.data

import com.jodmdia.erp.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.util.Locale

/** kode 0 berarti server tidak terjangkau, sehingga pekerjaan boleh dicoba lagi nanti. */
class Galat(pesan: String, val kode: Int, val butuhKode: Boolean = false) : Exception(pesan)

object Api {
    /** Menerima "erp.contoh.id" maupun alamat lengkap. Tanpa https hanya untuk versi uji. */
    fun rapikan(alamat: String): String {
        val a = alamat.trim().trimEnd('/')
        return when {
            a.startsWith("https://") -> a
            a.startsWith("http://") && BuildConfig.DEBUG -> a
            else -> "https://" + a.removePrefix("http://")
        }.removeSuffix("/app/login").removeSuffix("/app")
    }

    suspend fun kirim(server: String, token: String?, jalur: String, isi: JSONObject? = null, pakaiPost: Boolean = isi != null): JSONObject = withContext(Dispatchers.IO) {
        val c = try {
            URL("$server/api/v1/ponsel/$jalur").openConnection() as HttpURLConnection
        } catch (e: IOException) {
            throw Galat("Alamat server tidak benar.", 400)
        }
        try {
            c.connectTimeout = 10_000
            c.readTimeout = 25_000
            c.instanceFollowRedirects = false
            c.setRequestProperty("Accept", "application/json")
            c.setRequestProperty("Accept-Language", Locale.getDefault().language)
            token?.let { c.setRequestProperty("Authorization", "Bearer $it") }
            if (pakaiPost) {
                c.requestMethod = "POST"
                c.doOutput = true
                c.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                c.outputStream.use { it.write((isi ?: JSONObject()).toString().toByteArray()) }
            }
            val kode = c.responseCode
            val teks = (if (kode < 400) c.inputStream else c.errorStream)?.bufferedReader()?.use { it.readText() }.orEmpty()
            val j = runCatching { JSONObject(teks) }.getOrNull()
            when {
                kode in 200..299 && j != null -> j
                kode >= 500 -> throw Galat("Server sedang bermasalah.", 0)
                j == null -> throw Galat("Alamat ini bukan server ERP Vibetool.", 404)
                else -> throw Galat(j.optString("pesan").ifEmpty { j.optString("message") }.ifEmpty { "Permintaan ditolak ($kode)." }, kode, j.optBoolean("butuh_kode"))
            }
        } catch (e: IOException) {
            throw Galat("Tidak tersambung ke server.", 0)
        } finally {
            c.disconnect()
        }
    }
}
