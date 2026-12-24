package com.jodmdia.erp.data

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.room.Dao
import androidx.room.Database
import androidx.room.Entity
import androidx.room.Index
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.PrimaryKey
import androidx.room.Query
import androidx.room.RoomDatabase
import androidx.room.Transaction
import kotlinx.coroutines.flow.Flow
import org.json.JSONObject
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

@Entity(tableName = "barang", indices = [Index("kode"), Index("sku")])
data class Barang(
    @PrimaryKey val id: Long,
    val sku: String,
    val kode: String,
    val nama: String,
    val satuan: Long,
    val namaSatuan: String,
    val harga: Double,
    val pajak: Double,
    val stok: Double?,
    val lacak: String,
)

/** Satuan lain dari barang yang sama, misalnya dus, dengan harga dan kode batangnya sendiri. */
@Entity(tableName = "satuan", primaryKeys = ["barang", "satuan"], indices = [Index("kode")])
data class SatuanLain(val barang: Long, val satuan: Long, val namaSatuan: String, val kode: String, val harga: Double)

@Entity(tableName = "penjualan")
data class Penjualan(
    @PrimaryKey val ref: String,
    val isi: String,
    val total: Long,
    val waktu: Long,
    val terkirim: Boolean = false,
    val nomor: String? = null,
    val galat: String? = null,
)

@Entity(tableName = "catatan")
data class Catatan(@PrimaryKey val kunci: String, val isi: String)

@Dao
interface Akses {
    @Query("SELECT * FROM barang WHERE :kata = '' OR nama LIKE '%' || :kata || '%' OR sku LIKE '%' || :kata || '%' OR kode = :kata ORDER BY nama LIMIT 60")
    suspend fun cari(kata: String): List<Barang>

    @Query("SELECT * FROM barang WHERE kode = :kode OR sku = :kode COLLATE NOCASE LIMIT 1")
    suspend fun menurutKode(kode: String): Barang?

    @Query("SELECT * FROM satuan WHERE kode = :kode AND kode != '' LIMIT 1")
    suspend fun satuanMenurutKode(kode: String): SatuanLain?

    @Query("SELECT * FROM barang WHERE id = :id")
    suspend fun barang(id: Long): Barang?

    @Query("SELECT COUNT(*) FROM barang")
    suspend fun jumlahBarang(): Int

    @Query("UPDATE barang SET stok = stok - :qty WHERE id = :id AND stok IS NOT NULL")
    suspend fun kurangi(id: Long, qty: Double)

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun isiBarang(b: List<Barang>)

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun isiSatuan(s: List<SatuanLain>)

    @Query("DELETE FROM barang")
    suspend fun kosongkanBarang()

    @Query("DELETE FROM satuan")
    suspend fun kosongkanSatuan()

    @Transaction
    suspend fun gantiKatalog(b: List<Barang>, s: List<SatuanLain>) {
        kosongkanBarang()
        kosongkanSatuan()
        isiBarang(b)
        isiSatuan(s)
    }

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun simpan(p: Penjualan)

    @Query("SELECT * FROM penjualan WHERE terkirim = 0 ORDER BY waktu")
    suspend fun belumTerkirim(): List<Penjualan>

    @Query("SELECT * FROM penjualan WHERE terkirim = 0 ORDER BY waktu")
    fun antrean(): Flow<List<Penjualan>>

    @Query("DELETE FROM penjualan WHERE terkirim = 1 AND waktu < :sebelum")
    suspend fun bersihkan(sebelum: Long)

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun catat(c: Catatan)

    @Query("SELECT isi FROM catatan WHERE kunci = :kunci")
    suspend fun baca(kunci: String): String?

    @Query("DELETE FROM catatan")
    suspend fun kosongkanCatatan()
}

@Database(entities = [Barang::class, SatuanLain::class, Penjualan::class, Catatan::class], version = 1, exportSchema = false)
abstract class Basis : RoomDatabase() {
    abstract fun akses(): Akses
}

data class Akun(val server: String, val token: String, val nama: String, val email: String, val perusahaan: Long, val namaPerusahaan: String, val pilihan: List<Pair<Long, String>>)

/** Token masuk disimpan terenkripsi dengan kunci yang tidak pernah keluar dari perangkat. */
class Brankas(context: Context) {
    private val pref = context.getSharedPreferences("akun", Context.MODE_PRIVATE)

    var server: String
        get() = pref.getString("server", "").orEmpty()
        set(v) = pref.edit().putString("server", v).apply()

    private fun kunci(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").apply {
            init(
                KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                    .setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).build(),
            )
        }.generateKey()
    }

    fun simpan(isi: JSONObject?) {
        if (isi == null) {
            pref.edit().remove("isi").apply()
            return
        }
        val c = Cipher.getInstance(CARA).apply { init(Cipher.ENCRYPT_MODE, kunci()) }
        val rahasia = c.iv + c.doFinal(isi.toString().toByteArray())
        pref.edit().putString("isi", Base64.encodeToString(rahasia, Base64.NO_WRAP)).apply()
    }

    fun baca(): Akun? = runCatching {
        val b = Base64.decode(pref.getString("isi", null) ?: error("belum masuk"), Base64.NO_WRAP)
        val c = Cipher.getInstance(CARA).apply { init(Cipher.DECRYPT_MODE, kunci(), GCMParameterSpec(128, b, 0, 12)) }
        val j = JSONObject(String(c.doFinal(b, 12, b.size - 12)))
        val u = j.getJSONObject("pengguna")
        val p = j.getJSONObject("perusahaan")
        val pilihan = j.optJSONArray("pilihan")
        Akun(server, j.getString("token"), u.getString("name"), u.getString("email"), p.getLong("id"), p.getString("name"), List(pilihan?.length() ?: 0) { pilihan!!.getJSONObject(it).let { x -> x.getLong("id") to x.getString("name") } })
    }.getOrNull()

    private companion object {
        const val ALIAS = "erp-vibetool"
        const val CARA = "AES/GCM/NoPadding"
    }
}
