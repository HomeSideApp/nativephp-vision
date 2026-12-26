package cloud.homeside.vision

import android.os.Handler
import android.os.Looper
import android.util.Log
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.utils.NativeActionCoordinator
import org.json.JSONObject

/**
 * Native event names, reason codes and the single dispatch path back to PHP.
 *
 * Events are delivered through [NativeActionCoordinator.dispatchEvent], which
 * reaches the WebView and Edge/PHP listeners alike. That call MUST run on the
 * main thread (off-main dispatch silently fails), so every dispatch is routed
 * through a main-looper Handler when called from a worker thread.
 */
internal object VisionEvents {
    private const val TAG = "Vision"

    const val CODE_SCANNED = "HomeSide\\Vision\\Events\\CodeScanned"
    const val CODES_DETECTED = "HomeSide\\Vision\\Events\\CodesDetected"
    const val SCAN_CANCELLED = "HomeSide\\Vision\\Events\\ScanCancelled"
    const val SCAN_FAILED = "HomeSide\\Vision\\Events\\ScanFailed"
    const val TEXT_RECOGNIZED = "HomeSide\\Vision\\Events\\TextRecognized"
    const val RECOGNITION_FAILED = "HomeSide\\Vision\\Events\\RecognitionFailed"

    // ScanFailed reasons (live and image scans).
    const val REASON_CAMERA_PERMISSION_DENIED = "CAMERA_PERMISSION_DENIED"
    const val REASON_CAMERA_UNAVAILABLE = "CAMERA_UNAVAILABLE"
    const val REASON_BUSY = "BUSY"
    const val REASON_FILE_NOT_FOUND = "FILE_NOT_FOUND"
    const val REASON_UNREADABLE_IMAGE = "UNREADABLE_IMAGE"
    const val REASON_ERROR = "ERROR"

    private val mainHandler = Handler(Looper.getMainLooper())

    fun dispatch(activity: FragmentActivity?, event: String, payload: JSONObject) {
        if (activity == null) {
            Log.w(TAG, "Cannot dispatch $event: no host activity")
            return
        }

        val json = payload.toString()

        if (Looper.myLooper() == Looper.getMainLooper()) {
            safeDispatch(activity, event, json)
        } else {
            mainHandler.post { safeDispatch(activity, event, json) }
        }
    }

    private fun safeDispatch(activity: FragmentActivity, event: String, json: String) {
        try {
            NativeActionCoordinator.dispatchEvent(activity, event, json)
        } catch (t: Throwable) {
            Log.e(TAG, "Failed to dispatch $event: ${t.message}", t)
        }
    }

    fun scanFailedPayload(id: String?, reason: String): JSONObject = JSONObject().apply {
        id?.let { put("id", it) }
        put("reason", reason)
    }

    fun recognitionFailedPayload(id: String?, reason: String): JSONObject = JSONObject().apply {
        id?.let { put("id", it) }
        put("reason", reason)
    }

    fun scanCancelledPayload(id: String?): JSONObject = JSONObject().apply {
        id?.let { put("id", it) }
    }

    fun dispatchScanFailed(activity: FragmentActivity?, id: String?, reason: String) {
        dispatch(activity, SCAN_FAILED, scanFailedPayload(id, reason))
    }

    fun dispatchRecognitionFailed(activity: FragmentActivity?, id: String?, reason: String) {
        dispatch(activity, RECOGNITION_FAILED, recognitionFailedPayload(id, reason))
    }
}
