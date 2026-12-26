package cloud.homeside.vision

import android.util.Log
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction

/**
 * Bridge functions for the Vision plugin.
 * Namespace: "Vision.*"
 *
 * Every call is fire-and-forget and returns an empty map; results are emitted
 * asynchronously as events:
 *   - Vision.Scan          -> CodeScanned / ScanCancelled / ScanFailed
 *   - Vision.ScanImage     -> CodesDetected / ScanFailed
 *   - Vision.RecognizeText -> TextRecognized / RecognitionFailed
 *   - Vision.Cancel        -> cancels the active live scan
 */
object VisionFunctions {
    private const val TAG = "VisionFunctions"

    /**
     * Open the full-screen live barcode/QR scanner.
     *
     * Parameters: id?, formats[], continuous, torch, prompt?
     */
    class Scan(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val config = VisionScannerConfig(
                id = parameters["id"] as? String,
                formats = VisionFormats.parseFormats(parameters["formats"]),
                continuous = parameters["continuous"] as? Boolean ?: false,
                torch = parameters["torch"] as? Boolean ?: false,
                prompt = parameters["prompt"] as? String,
            )

            Log.d(
                TAG,
                "Scan requested id=${config.id} formats=${config.formats} continuous=${config.continuous} torch=${config.torch}"
            )

            val token = VisionRuntime.acquire()

            if (token == null) {
                VisionEvents.dispatchScanFailed(activity, config.id, VisionEvents.REASON_BUSY)
                return emptyMap()
            }

            VisionRuntime.requestScan(activity, config, token)

            return emptyMap()
        }
    }

    /**
     * Detect every barcode/QR code in an existing image file.
     *
     * Parameters: id, path, formats[]
     */
    class ScanImage(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = parameters["id"] as? String
            val path = parameters["path"] as? String ?: ""
            val formats = VisionFormats.parseFormats(parameters["formats"])

            Log.d(TAG, "ScanImage requested id=$id path=$path formats=$formats")

            val token = VisionRuntime.acquire()

            if (token == null) {
                VisionEvents.dispatchScanFailed(activity, id, VisionEvents.REASON_BUSY)
                return emptyMap()
            }

            VisionImageTasks.scanImage(activity, id, path, formats, token)

            return emptyMap()
        }
    }

    /**
     * Run offline OCR on an existing image file.
     *
     * Parameters: id, path, languages[], languageCorrection
     */
    class RecognizeText(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = parameters["id"] as? String
            val path = parameters["path"] as? String ?: ""
            val languages = VisionFormats.parseStringList(parameters["languages"])
            val languageCorrection = parameters["languageCorrection"] as? Boolean ?: false

            Log.d(
                TAG,
                "RecognizeText requested id=$id path=$path languages=$languages languageCorrection=$languageCorrection"
            )

            val token = VisionRuntime.acquire()

            if (token == null) {
                VisionEvents.dispatchRecognitionFailed(activity, id, VisionEvents.REASON_BUSY)
                return emptyMap()
            }

            VisionImageTasks.recognizeText(activity, id, path, token)

            return emptyMap()
        }
    }

    /**
     * Cancel the active live scan session.
     *
     * Parameters: id? (when supplied, only cancels that correlation id)
     */
    class Cancel(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = parameters["id"] as? String

            Log.d(TAG, "Cancel requested id=$id")

            VisionRuntime.cancel(id)

            return emptyMap()
        }
    }
}
