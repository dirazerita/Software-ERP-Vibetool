package com.jodmdia.erp.ui

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.location.Location
import android.location.LocationManager
import android.net.Uri
import android.os.CancellationSignal
import android.provider.MediaStore
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContract
import androidx.compose.runtime.Composable
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.core.location.LocationManagerCompat

import androidx.exifinterface.media.ExifInterface
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import kotlinx.coroutines.withTimeoutOrNull
import java.io.ByteArrayOutputStream
import java.io.File
import kotlin.coroutines.resume

@Composable
fun rememberPindai(onHasil: (String) -> Unit): () -> Unit {
    val buka = rememberLauncherForActivityResult(ScanContract()) { r -> r.contents?.let(onHasil) }
    return { buka.launch(ScanOptions().setBeepEnabled(true).setOrientationLocked(false).setPrompt("")) }
}

fun bolehLokasi(c: Context) = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION).any { ContextCompat.checkSelfPermission(c, it) == PackageManager.PERMISSION_GRANTED }

/** Lokasi terkini tanpa layanan Google, supaya jalan di semua ponsel. */
@SuppressLint("MissingPermission")
suspend fun lokasi(c: Context): Location? {
    if (!bolehLokasi(c)) return null
    val m = c.getSystemService(LocationManager::class.java)
    for (sumber in listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER)) {
        if (!runCatching { m.isProviderEnabled(sumber) }.getOrDefault(false)) continue
        val hasil = withTimeoutOrNull(20_000) {
            suspendCancellableCoroutine<Location?> { lanjut ->
                val batal = CancellationSignal()
                lanjut.invokeOnCancellation { batal.cancel() }
                runCatching { LocationManagerCompat.getCurrentLocation(m, sumber, batal, ContextCompat.getMainExecutor(c)) { if (lanjut.isActive) lanjut.resume(it) } }.onFailure { if (lanjut.isActive) lanjut.resume(null) }
            }
        }
        if (hasil != null) return hasil
    }
    return null
}

/** Memotret langsung dari kamera; tidak ada pilihan mengambil dari galeri. */
class PotretWajah : ActivityResultContract<Uri, Boolean>() {
    override fun createIntent(context: Context, input: Uri): Intent = Intent(MediaStore.ACTION_IMAGE_CAPTURE)
        .putExtra(MediaStore.EXTRA_OUTPUT, input).addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION)
        .putExtra("android.intent.extras.CAMERA_FACING", 1).putExtra("android.intent.extras.LENS_FACING_FRONT", 1).putExtra("android.intent.extra.USE_FRONT_CAMERA", true)

    override fun parseResult(resultCode: Int, intent: Intent?): Boolean = resultCode == Activity.RESULT_OK
}

fun berkasFoto(c: Context): Pair<File, Uri> {
    val f = File(File(c.cacheDir, "foto").apply { mkdirs() }, "absen.jpg")
    return f to FileProvider.getUriForFile(c, c.packageName + ".berkas", f)
}

/** Foto dikecilkan sebelum dikirim, lalu berkas aslinya dihapus. */
suspend fun fotoKecil(f: File): String? = withContext(Dispatchers.Default) {
    val ukuran = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeFile(f.path, ukuran)
    if (ukuran.outWidth <= 0) return@withContext null
    val opsi = BitmapFactory.Options().apply { inSampleSize = maxOf(1, maxOf(ukuran.outWidth, ukuran.outHeight) / 1000) }
    val asal = BitmapFactory.decodeFile(f.path, opsi) ?: return@withContext null
    val putar = ExifInterface(f.path).rotationDegrees
    val skala = minOf(1f, 720f / maxOf(asal.width, asal.height))
    val b = Bitmap.createBitmap(asal, 0, 0, asal.width, asal.height, Matrix().apply { postScale(skala, skala); postRotate(putar.toFloat()) }, true)
    val keluar = ByteArrayOutputStream()
    b.compress(Bitmap.CompressFormat.JPEG, 80, keluar)
    f.delete()
    "data:image/jpeg;base64," + Base64.encodeToString(keluar.toByteArray(), Base64.NO_WRAP)
}
