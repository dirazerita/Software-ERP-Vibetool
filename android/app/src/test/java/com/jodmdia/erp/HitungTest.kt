package com.jodmdia.erp

import com.jodmdia.erp.data.Baris
import com.jodmdia.erp.data.hitung
import com.jodmdia.erp.data.pecahan
import org.junit.Assert.assertEquals
import org.junit.Test

class HitungTest {
    private fun b(harga: Double, qty: Double, pajak: Double, disk: Double = 0.0) = Baris(1, "x", 1, "Pcs", harga, pajak, qty, disk)

    @Test
    fun pajakDiTambahkan() {
        val h = hitung(listOf(b(25_000.0, 2.0, 0.11), b(10_000.0, 1.0, 0.0, 10.0)), false)
        assertEquals(59_000.0, h.subtotal, 0.001)
        assertEquals(5_500.0, h.pajak, 0.001)
        assertEquals(64_500, h.total)
    }

    @Test
    fun hargaSudahTermasukPajak() {
        val h = hitung(listOf(b(111_000.0, 1.0, 0.11)), true)
        assertEquals(11_000.0, h.pajak, 0.001)
        assertEquals(111_000, h.total)
    }

    @Test
    fun pecahanUang() {
        assertEquals(listOf(64_500L, 70_000L, 80_000L, 100_000L), pecahan(64_500))
        assertEquals(listOf(100_000L), pecahan(100_000))
    }
}
