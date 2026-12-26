package cloud.homeside.vision

import com.google.mlkit.vision.barcode.BarcodeScannerOptions
import com.google.mlkit.vision.barcode.common.Barcode
import org.json.JSONArray

/**
 * Canonical cross-platform format tokens <-> ML Kit barcode format constants.
 *
 * Mirrors the PHP `VisionBridge::FORMATS` list and the iOS mapping documented
 * in `docs/platform-formats.md`. The iOS-only `gs1_databar` token is ignored
 * on Android (ML Kit's bundled barcode scanner has no GS1 DataBar constant).
 */
internal object VisionFormats {

    val ALL: List<Int> = listOf(
        Barcode.FORMAT_QR_CODE,
        Barcode.FORMAT_AZTEC,
        Barcode.FORMAT_PDF417,
        Barcode.FORMAT_DATA_MATRIX,
        Barcode.FORMAT_CODE_128,
        Barcode.FORMAT_CODE_39,
        Barcode.FORMAT_CODE_93,
        Barcode.FORMAT_CODABAR,
        Barcode.FORMAT_EAN_13,
        Barcode.FORMAT_EAN_8,
        Barcode.FORMAT_UPC_A,
        Barcode.FORMAT_UPC_E,
        Barcode.FORMAT_ITF,
    )

    private val TOKEN_TO_FORMAT: Map<String, Int> = mapOf(
        "qr" to Barcode.FORMAT_QR_CODE,
        "aztec" to Barcode.FORMAT_AZTEC,
        "pdf417" to Barcode.FORMAT_PDF417,
        "data_matrix" to Barcode.FORMAT_DATA_MATRIX,
        "code128" to Barcode.FORMAT_CODE_128,
        "code39" to Barcode.FORMAT_CODE_39,
        "code93" to Barcode.FORMAT_CODE_93,
        "codabar" to Barcode.FORMAT_CODABAR,
        "ean13" to Barcode.FORMAT_EAN_13,
        "ean8" to Barcode.FORMAT_EAN_8,
        "upca" to Barcode.FORMAT_UPC_A,
        "upce" to Barcode.FORMAT_UPC_E,
        "itf" to Barcode.FORMAT_ITF,
    )

    /** ML Kit constant -> canonical token (matches iOS / PHP event payloads). */
    fun formatName(format: Int): String = when (format) {
        Barcode.FORMAT_QR_CODE -> "qr"
        Barcode.FORMAT_AZTEC -> "aztec"
        Barcode.FORMAT_PDF417 -> "pdf417"
        Barcode.FORMAT_DATA_MATRIX -> "data_matrix"
        Barcode.FORMAT_CODE_128 -> "code128"
        Barcode.FORMAT_CODE_39 -> "code39"
        Barcode.FORMAT_CODE_93 -> "code93"
        Barcode.FORMAT_CODABAR -> "codabar"
        Barcode.FORMAT_EAN_13 -> "ean13"
        Barcode.FORMAT_EAN_8 -> "ean8"
        Barcode.FORMAT_UPC_A -> "upca"
        Barcode.FORMAT_UPC_E -> "upce"
        Barcode.FORMAT_ITF -> "itf"
        else -> "unknown"
    }

    /**
     * Accepts both Kotlin Lists and org.json.JSONArray: the Android bridge
     * leaves nested JSON arrays as JSONArray (same caveat as image-cropper).
     */
    fun parseStringList(value: Any?): List<String> = when (value) {
        is List<*> -> value.mapNotNull { (it as? String)?.trim()?.takeIf { s -> s.isNotEmpty() } }
        is JSONArray -> (0 until value.length()).mapNotNull { index ->
            if (value.isNull(index)) null else value.optString(index).trim().takeIf { it.isNotEmpty() }
        }
        is String -> value.trim().takeIf { it.isNotEmpty() }?.let { listOf(it) } ?: emptyList()
        else -> emptyList()
    }

    fun parseFormats(value: Any?): List<String> = parseStringList(value)

    /**
     * Expands canonical tokens to ML Kit format constants. `all` (and an empty
     * request) expands to every canonical format; `gs1_databar` and unknown
     * tokens are ignored. If only ignored tokens were supplied, detect all so
     * the request still behaves like "no Android restriction".
     */
    fun mlKitFormats(tokens: List<String>): List<Int> {
        val normalized = tokens.map { it.trim().lowercase() }.filter { it.isNotEmpty() }

        if (normalized.isEmpty() || normalized.contains("all")) {
            return ALL
        }

        val mapped = normalized.mapNotNull { TOKEN_TO_FORMAT[it] }.distinct()

        return if (mapped.isEmpty()) ALL else mapped
    }

    /** Build ML Kit options from canonical tokens, defaulting to all formats. */
    fun scannerOptions(tokens: List<String>): BarcodeScannerOptions {
        val formats = mlKitFormats(tokens)
        val builder = BarcodeScannerOptions.Builder()

        if (formats.isNotEmpty()) {
            builder.setBarcodeFormats(formats.first(), *formats.drop(1).toIntArray())
        }

        return builder.build()
    }
}
