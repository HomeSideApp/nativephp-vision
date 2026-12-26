package cloud.homeside.vision

import android.os.Handler
import android.os.Looper
import android.util.Log
import androidx.fragment.app.FragmentActivity
import java.util.concurrent.atomic.AtomicReference

/** Live-scanner request parameters parsed from the Vision.Scan bridge call. */
internal data class VisionScannerConfig(
    val id: String?,
    val formats: List<String>,
    val continuous: Boolean,
    val torch: Boolean,
    val prompt: String?,
)

/**
 * Single-operation gate shared by live scanning, image scanning and OCR.
 *
 * A token is issued on acquire and only the holder of that exact token can
 * release it, so a late fragment teardown can never release a newer operation.
 * All FragmentManager work is confined to the main thread.
 */
internal object VisionRuntime {
    private const val TAG = "Vision"
    private const val FRAGMENT_TAG = "NativePHPVisionScannerFragment"

    private val activeToken = AtomicReference<Any?>(null)
    private val mainHandler = Handler(Looper.getMainLooper())
    private var activeFragment: VisionScannerFragment? = null

    /** Returns an ownership token, or null when another operation is active. */
    fun acquire(): Any? {
        val token = Any()

        return if (activeToken.compareAndSet(null, token)) token else null
    }

    fun release(token: Any?) {
        if (token != null) {
            activeToken.compareAndSet(token, null)
        }
    }

    fun requestScan(activity: FragmentActivity, config: VisionScannerConfig, token: Any) {
        mainHandler.post {
            try {
                if (activeFragment != null) {
                    release(token)
                    VisionEvents.dispatchScanFailed(activity, config.id, VisionEvents.REASON_BUSY)

                    return@post
                }

                val fragmentManager = activity.supportFragmentManager

                // Remove a stale, finished copy left behind by an earlier session.
                fragmentManager.findFragmentByTag(FRAGMENT_TAG)?.let { stale ->
                    fragmentManager.beginTransaction().remove(stale).commitNowAllowingStateLoss()
                }

                val fragment = VisionScannerFragment()
                fragment.sessionConfig = config
                fragment.sessionToken = token
                activeFragment = fragment
                fragmentManager.beginTransaction()
                    .add(fragment, FRAGMENT_TAG)
                    .commitNowAllowingStateLoss()
                fragment.startSession()
            } catch (t: Throwable) {
                Log.e(TAG, "Failed to start scanner: ${t.message}", t)
                activeFragment = null
                release(token)
                VisionEvents.dispatchScanFailed(activity, config.id, VisionEvents.REASON_ERROR)
            }
        }
    }

    /**
     * Vision.Cancel: cancels the active live scan. When an id is supplied it
     * only cancels the session with that correlation id; a mismatched id or
     * no active session is a no-op.
     */
    fun cancel(id: String?) {
        mainHandler.post {
            val fragment = activeFragment ?: return@post

            if (id == null || fragment.sessionId == id) {
                fragment.cancelSession()
            }
        }
    }

    /** Called by the fragment after it has emitted its single terminal event. */
    fun onSessionFinished(fragment: VisionScannerFragment) {
        if (activeFragment === fragment) {
            activeFragment = null
        }
        release(fragment.sessionToken)
        fragment.sessionToken = null

        try {
            if (fragment.isAdded) {
                fragment.parentFragmentManager.beginTransaction()
                    .remove(fragment)
                    .commitAllowingStateLoss()
            }
        } catch (t: Throwable) {
            Log.w(TAG, "Failed to remove scanner fragment: ${t.message}")
        }
    }

    /** Called from Fragment.onDestroy when the host tears the fragment down. */
    fun onFragmentDestroyed(fragment: VisionScannerFragment) {
        if (activeFragment === fragment) {
            activeFragment = null
            release(fragment.sessionToken)
            fragment.sessionToken = null
        }
    }
}
