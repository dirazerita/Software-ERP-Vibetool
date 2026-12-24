package com.jodmdia.erp.data

import kotlin.math.roundToLong

data class Baris(
    val id: Long,
    val nama: String,
    val satuan: Long,
    val namaSatuan: String,
    val harga: Double,
    val pajak: Double,
    val qty: Double = 1.0,
    val disk: Double = 0.0,
    val lacak: String = "tidak",
    val lot: String = "",
) {
    val jumlah: Double get() = bulat(qty * harga * (1 - disk / 100))
}

data class Jumlah(val subtotal: Double, val pajak: Double, val total: Long)

fun bulat(n: Double): Double = (n * 100).roundToLong() / 100.0

/** Hitungan yang sama dengan server, supaya total saat luring tidak berubah ketika dikirim. */
fun hitung(baris: List<Baris>, termasukPajak: Boolean): Jumlah {
    var subtotal = 0.0
    var pajak = 0.0
    var bersih = 0.0
    for (b in baris) {
        val kotor = b.jumlah
        val p = if (termasukPajak && b.pajak > 0) bulat(kotor - kotor / (1 + b.pajak)) else bulat(kotor * b.pajak)
        subtotal += kotor
        pajak += p
        bersih += if (termasukPajak) kotor - p else kotor
    }
    return Jumlah(bulat(subtotal), bulat(pajak), bulat(bersih + pajak).roundToLong())
}

/** Pecahan uang yang mungkin diberikan pembeli. */
fun pecahan(total: Long): List<Long> =
    (listOf(total) + listOf(10_000L, 20_000L, 50_000L, 100_000L).map { ((total + it - 1) / it) * it }).distinct().take(4)
