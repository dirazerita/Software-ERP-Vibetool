package com.jodmdia.erp.ui

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExposedDropdownMenuBox
import androidx.compose.material3.ExposedDropdownMenuDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MenuAnchorType
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Shapes
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import com.jodmdia.erp.R
import java.text.NumberFormat
import java.util.Locale

private val angka: NumberFormat = NumberFormat.getIntegerInstance(Locale("id", "ID"))
private val pecah: NumberFormat = NumberFormat.getNumberInstance(Locale("id", "ID")).apply { maximumFractionDigits = 3 }

fun rp(n: Number): String = "Rp " + angka.format(Math.round(n.toDouble()))

fun jumlah(n: Double): String = pecah.format(n)

private val terang = lightColorScheme(
    primary = Color(0xFF0F766E), onPrimary = Color.White, primaryContainer = Color(0xFFCCEBE7), onPrimaryContainer = Color(0xFF06302B),
    background = Color(0xFFFAFAF9), surface = Color(0xFFFAFAF9), surfaceContainer = Color.White, surfaceContainerLow = Color.White, surfaceContainerHigh = Color.White, surfaceContainerHighest = Color(0xFFF3F1EF),
    onSurface = Color(0xFF1C1917), onSurfaceVariant = Color(0xFF5C5651), outline = Color(0xFFB8B1AB), outlineVariant = Color(0xFFE7E5E4), error = Color(0xFFB91C1C),
)
private val gelap = darkColorScheme(
    primary = Color(0xFF2DD4BF), onPrimary = Color(0xFF06302B), primaryContainer = Color(0xFF134E48), onPrimaryContainer = Color(0xFFCCEBE7),
    background = Color(0xFF171412), surface = Color(0xFF171412), surfaceContainer = Color(0xFF211D1A), surfaceContainerLow = Color(0xFF211D1A), surfaceContainerHigh = Color(0xFF211D1A), surfaceContainerHighest = Color(0xFF2C2723),
    onSurface = Color(0xFFF5F5F4), onSurfaceVariant = Color(0xFFB5AEA8), outline = Color(0xFF6F6862), outlineVariant = Color(0xFF3A342F), error = Color(0xFFF87171),
)

@Composable
fun Tema(isi: @Composable () -> Unit) = MaterialTheme(
    colorScheme = if (isSystemInDarkTheme()) gelap else terang,
    shapes = Shapes(small = RoundedCornerShape(8.dp), medium = RoundedCornerShape(12.dp), large = RoundedCornerShape(16.dp)),
    content = isi,
)

@Composable
fun Bidang(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, isi: @Composable ColumnScope.() -> Unit) {
    val warna = CardDefaults.outlinedCardColors(containerColor = MaterialTheme.colorScheme.surfaceContainer)
    val m = modifier.fillMaxWidth()
    val dalam: @Composable ColumnScope.() -> Unit = { Column(Modifier.padding(16.dp), Arrangement.spacedBy(6.dp), content = isi) }
    if (onClick == null) Card(m, colors = warna, border = CardDefaults.outlinedCardBorder(), content = dalam) else Card(onClick, m, colors = warna, border = CardDefaults.outlinedCardBorder(), content = dalam)
}

@Composable
fun DuaSisi(modifier: Modifier = Modifier, isi: @Composable RowScope.() -> Unit) = Row(modifier.fillMaxWidth(), Arrangement.SpaceBetween, Alignment.CenterVertically, isi)

@Composable
fun Redup(teks: String, modifier: Modifier = Modifier) = Text(teks, modifier, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodySmall)

@Composable
fun Keliru(teks: String?) {
    if (!teks.isNullOrEmpty()) Text(teks, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium)
}

/** Merek wajib tampil persis seperti di web. */
@Composable
fun Merek(modifier: Modifier = Modifier) {
    val buka = LocalUriHandler.current
    val warna = MaterialTheme.colorScheme.primary
    val depan = stringResource(R.string.merek)
    val tautan = stringResource(R.string.merek_tautan)
    TextButton(onClick = { runCatching { buka.openUri("https://vibetool.id") } }, modifier = modifier) {
        Text(
            buildAnnotatedString {
                append(depan.trimEnd() + " ")
                withStyle(SpanStyle(color = warna)) { append(tautan) }
            },
            style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center,
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun <T> Pilihan(label: String, isi: List<Pair<T, String>>, terpilih: T?, modifier: Modifier = Modifier, onPilih: (T) -> Unit) {
    var buka by remember { mutableStateOf(false) }
    ExposedDropdownMenuBox(buka, { buka = it }, modifier) {
        OutlinedTextField(
            value = isi.firstOrNull { it.first == terpilih }?.second.orEmpty(), onValueChange = {}, readOnly = true, singleLine = true, label = { Text(label) },
            trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(buka) }, modifier = Modifier.menuAnchor(MenuAnchorType.PrimaryNotEditable).fillMaxWidth(),
        )
        ExposedDropdownMenu(buka, { buka = false }) {
            isi.forEach { (k, n) -> DropdownMenuItem(text = { Text(n) }, onClick = { onPilih(k); buka = false }) }
        }
    }
}
