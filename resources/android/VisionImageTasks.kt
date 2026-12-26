package cloud.homeside.vision

import android.net.Uri
import android.util.Log
import androidx.fragment.app.FragmentActivity
import com.google.android.gms.tasks.Tasks
import com.google.mlkit.vision.barcode.BarcodeScanning
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.text.TextRecognition
import com.google.mlkit.vision.text.latin.TextRecognizerOptions
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

/**
 * Offline image operations (barcode detection on a file and OCR).
 *
 * Reason mapping for ScanImage / RecognizeText (kept aligned with iOS):
 *  - path blank, missing or not a regular file -> FILE_NOT_FOUND
 *  - file exists but cannot be read or decoded  -> UNREADABLE_IMAGE
 *  - another Vision operation is already active -> BUSY (emitted by bridge)
 *  - any other ML Kit / decoding failure        -> ERROR
 */
internal object VisionImageTasks {
    private const val TAG = "Vision"

    fun scanImage(
        activity: FragmentActivity,
        id: String?,
        path: String,
        formats: List<String>,
        token: Any,
    ) {
        try {
            Thread({ runScanImage(activity, id, path, formats, token) }, "Vision-ScanImage").start()
        } catch (t: Throwable) {
            Log.e(TAG, "Failed to start ScanImage worker: ${t.message}", t)
            VisionRuntime.release(token)
            VisionEvents.dispatchScanFailed(activity, id, VisionEvents.REASON_ERROR)
        }
    }

    fun recognizeText(
        activity: FragmentActivity,
        id: String?,
        path: String,
        token: Any,
    ) {
        try {
            Thread({ runRecognizeText(activity, id, path, token) }, "Vision-RecognizeText").start()
        } catch (t: Throwable) {
            Log.e(TAG, "Failed to start RecognizeText worker: ${t.message}", t)
            VisionRuntime.release(token)
            VisionEvents.dispatchRecognitionFailed(activity, id, VisionEvents.REASON_ERROR)
        }
    }

    private fun runScanImage(
        activity: FragmentActivity,
        id: String?,
        path: String,
        formats: List<String>,
        token: Any,
    ) {
        try {
            val problem = checkFile(path)
            if (problem != null) {
                VisionEvents.dispatchScanFailed(activity, id, problem)
                return
            }

            val inputImage = try {
                InputImage.fromFilePath(activity, Uri.fromFile(File(path)))
            } catch (t: Throwable) {
                Log.e(TAG, "ScanImage could not decode $path: ${t.message}", t)
                VisionEvents.dispatchScanFailed(activity, id, VisionEvents.REASON_UNREADABLE_IMAGE)
                return
            }

            val scanner = BarcodeScanning.getClient(VisionFormats.scannerOptions(formats))

            try {
                val barcodes = Tasks.await(scanner.process(inputImage))
                val codes = JSONArray()

                for (barcode in barcodes) {
                    val code = JSONObject().apply {
                        put("data", barcode.rawValue ?: barcode.displayValue ?: "")
                        put("format", VisionFormats.formatName(barcode.format))
                    }
                    codes.put(code)
                }

                val payload = JSONObject().apply {
                    id?.let { put("id", it) }
                    put("path", path)
                    put("codes", codes)
                }

                VisionEvents.dispatch(activity, VisionEvents.CODES_DETECTED, payload)
            } catch (t: Throwable) {
                Log.e(TAG, "ScanImage processing failed for $path: ${t.message}", t)
                VisionEvents.dispatchScanFailed(activity, id, VisionEvents.REASON_ERROR)
            } finally {
                try {
                    scanner.close()
                } catch (_: Throwable) {
                }
            }
        } finally {
            VisionRuntime.release(token)
        }
    }

    private fun runRecognizeText(
        activity: FragmentActivity,
        id: String?,
        path: String,
        token: Any,
    ) {
        try {
            val problem = checkFile(path)
            if (problem != null) {
                VisionEvents.dispatchRecognitionFailed(activity, id, problem)
                return
            }

            val inputImage = try {
                InputImage.fromFilePath(activity, Uri.fromFile(File(path)))
            } catch (t: Throwable) {
                Log.e(TAG, "RecognizeText could not decode $path: ${t.message}", t)
                VisionEvents.dispatchRecognitionFailed(activity, id, VisionEvents.REASON_UNREADABLE_IMAGE)
                return
            }

            val width = inputImage.width ?: 0
            val height = inputImage.height ?: 0

            // Bundled Latin ML Kit model (~4 MB): covers es/en/fr/de/it/pt and
            // other Latin-script languages. Unlike iOS VNRecognizeTextRequest,
            // ML Kit's bundled Latin recognizer has no per-request language list
            // or language-correction toggle, so `languages` and
            // `languageCorrection` are accepted but not applied here.
            val recognizer = TextRecognition.getClient(TextRecognizerOptions.DEFAULT_OPTIONS)

            try {
                val result = Tasks.await(recognizer.process(inputImage))
                val lines = JSONArray()

                for (block in result.textBlocks) {
                    for (line in block.lines) {
                        val box = line.boundingBox
                        val lineJson = JSONObject().apply {
                            put("text", line.text)
                            put("box", JSONObject().apply {
                                if (box != null) {
                                    put("x", box.left)
                                    put("y", box.top)
                                    put("width", box.width())
                                    put("height", box.height())
                                } else {
                                    put("x", 0)
                                    put("y", 0)
                                    put("width", 0)
                                    put("height", 0)
                                }
                            })
                        }
                        lines.put(lineJson)
                    }
                }

                val payload = JSONObject().apply {
                    id?.let { put("id", it) }
                    put("path", path)
                    put("text", result.text)
                    put("lines", lines)
                    put("width", width)
                    put("height", height)
                }

                VisionEvents.dispatch(activity, VisionEvents.TEXT_RECOGNIZED, payload)
            } catch (t: Throwable) {
                Log.e(TAG, "RecognizeText processing failed for $path: ${t.message}", t)
                VisionEvents.dispatchRecognitionFailed(activity, id, VisionEvents.REASON_ERROR)
            } finally {
                try {
                    recognizer.close()
                } catch (_: Throwable) {
                }
            }
        } finally {
            VisionRuntime.release(token)
        }
    }

    private fun checkFile(path: String): String? {
        if (path.isBlank()) {
            return VisionEvents.REASON_FILE_NOT_FOUND
        }

        val file = File(path)

        if (!file.exists() || !file.isFile) {
            return VisionEvents.REASON_FILE_NOT_FOUND
        }

        if (!file.canRead()) {
            return VisionEvents.REASON_UNREADABLE_IMAGE
        }

        return null
    }
}
