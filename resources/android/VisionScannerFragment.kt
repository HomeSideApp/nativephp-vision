package cloud.homeside.vision

import android.Manifest
import android.content.Context
import android.content.pm.ActivityInfo
import android.content.pm.PackageManager
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Path
import android.graphics.drawable.GradientDrawable
import android.os.Bundle
import android.os.SystemClock
import android.util.Log
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.OnBackPressedCallback
import androidx.activity.result.ActivityResultLauncher
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.Camera
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.ImageProxy
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.fragment.app.Fragment
import androidx.fragment.app.FragmentActivity
import com.google.mlkit.vision.barcode.BarcodeScanner
import com.google.mlkit.vision.barcode.BarcodeScanning
import com.google.mlkit.vision.barcode.common.Barcode
import com.google.mlkit.vision.common.InputImage
import org.json.JSONObject
import java.util.concurrent.Executor
import java.util.concurrent.ExecutorService
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean

/**
 * Full-screen live scanner presented as an overlay on the host FragmentActivity.
 *
 * NativePHP plugins can only register an Activity through nativephp.json
 * `android.activities`; this plugin keeps its manifest minimal, so the scanner
 * uses the same overlay approach as image-cropper: a headless Fragment owns the
 * runtime CAMERA permission launcher and CameraX lifecycle, and the UI is added
 * full-screen to android.R.id.content.
 *
 * Lifecycle contract:
 *  - exactly one terminal event per session: ScanCancelled (cancel, back,
 *    auto-finish when continuous=false) or ScanFailed (permission/camera/error)
 *  - each detected code is emitted as CodeScanned before the terminal event
 */
internal class VisionScannerFragment : Fragment() {

    companion object {
        private const val TAG = "VisionScanner"
        private const val OVERLAY_TAG = "nativephp_vision_scanner_overlay"
    }

    var sessionConfig: VisionScannerConfig? = null
    var sessionToken: Any? = null
    val sessionId: String? get() = sessionConfig?.id

    private var finished = false
    private var started = false
    private lateinit var cameraPermissionLauncher: ActivityResultLauncher<String>

    private var currentActivity: FragmentActivity? = null
    private var scanner: BarcodeScanner? = null
    private var cameraProvider: ProcessCameraProvider? = null
    private var camera: Camera? = null
    private var previewView: PreviewView? = null
    private var overlayRoot: FrameLayout? = null
    private var torchButton: TextView? = null
    private var analysisExecutor: ExecutorService? = null
    private var previousOrientation: Int? = null
    private var backCallback: OnBackPressedCallback? = null

    private var torchOn = false
    private var lastFrameKeys: Set<String> = emptySet()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        cameraPermissionLauncher = registerForActivityResult(
            ActivityResultContracts.RequestPermission()
        ) { granted ->
            onPermissionResult(granted)
        }
    }

    override fun onDestroy() {
        if (!finished) {
            finished = true
            val host = currentActivity ?: (activity as? FragmentActivity)
            val config = sessionConfig
            sessionConfig = null
            cleanup()
            VisionRuntime.onFragmentDestroyed(this)

            if (host != null && !host.isFinishing && !host.isDestroyed) {
                VisionEvents.dispatch(
                    host,
                    VisionEvents.SCAN_CANCELLED,
                    VisionEvents.scanCancelledPayload(config?.id)
                )
            }
        } else {
            cleanup()
        }

        super.onDestroy()
    }

    fun startSession() {
        if (started || finished) return
        started = true

        val config = sessionConfig
        val host = activity

        if (config == null || host == null) {
            finishFailed(VisionEvents.REASON_ERROR)
            return
        }

        currentActivity = host

        if (ContextCompat.checkSelfPermission(host, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            presentScanner(host, config)
        } else {
            try {
                cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
            } catch (t: Throwable) {
                Log.e(TAG, "Failed to request camera permission: ${t.message}", t)
                finishFailed(VisionEvents.REASON_ERROR)
            }
        }
    }

    fun cancelSession() {
        if (finished) return
        finishCancelled()
    }

    private fun onPermissionResult(granted: Boolean) {
        if (finished) return
        val config = sessionConfig ?: return
        val host = currentActivity ?: activity

        if (host == null) {
            finishFailed(VisionEvents.REASON_ERROR)
            return
        }

        if (granted) {
            presentScanner(host, config)
        } else {
            finishFailed(VisionEvents.REASON_CAMERA_PERMISSION_DENIED)
        }
    }

    private fun presentScanner(host: FragmentActivity, config: VisionScannerConfig) {
        if (finished) return

        if (!host.packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY)) {
            finishFailed(VisionEvents.REASON_CAMERA_UNAVAILABLE)
            return
        }

        val root = host.findViewById<ViewGroup>(android.R.id.content)

        if (root == null) {
            finishFailed(VisionEvents.REASON_ERROR)
            return
        }

        if (root.findViewWithTag<View>(OVERLAY_TAG) != null) {
            finishFailed(VisionEvents.REASON_BUSY)
            return
        }

        // Lock orientation while the programmatically-added overlay is up so a
        // configuration change cannot destroy it and strand the PHP session.
        previousOrientation = host.requestedOrientation
        try {
            host.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LOCKED
        } catch (_: Throwable) {
        }

        val density = host.resources.displayMetrics.density
        fun dp(value: Int): Int = (value * density).toInt()

        val overlay = FrameLayout(host).apply {
            tag = OVERLAY_TAG
            setBackgroundColor(Color.BLACK)
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
            )
            isClickable = true
        }

        val preview = PreviewView(host).apply {
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
            )
            scaleType = PreviewView.ScaleType.FILL_CENTER
        }
        previewView = preview
        overlay.addView(preview)
        overlay.addView(
            FramingOverlayView(host),
            FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT
            )
        )

        val promptText = config.prompt?.takeIf { it.isNotBlank() } ?: "Scan a barcode or QR code"
        val promptView = TextView(host).apply {
            text = promptText
            setTextColor(Color.WHITE)
            textSize = 16f
            gravity = Gravity.CENTER
            setPadding(dp(16), dp(10), dp(16), dp(10))
            background = GradientDrawable().apply {
                shape = GradientDrawable.RECTANGLE
                setColor(Color.parseColor("#99000000"))
                cornerRadius = dp(12).toFloat()
            }
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.WRAP_CONTENT
            ).apply {
                gravity = Gravity.TOP or Gravity.CENTER_HORIZONTAL
                marginStart = dp(24)
                marginEnd = dp(24)
                topMargin = dp(24)
            }
        }
        overlay.addView(promptView)

        val controls = LinearLayout(host).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
            layoutParams = FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT,
                ViewGroup.LayoutParams.WRAP_CONTENT
            ).apply {
                gravity = Gravity.BOTTOM or Gravity.CENTER_HORIZONTAL
                bottomMargin = dp(36)
            }
        }

        val torch = makeControlButton(host, "Torch: ${if (config.torch) "ON" else "OFF"}") {
            toggleTorch()
        }.apply {
            isEnabled = false
            alpha = 0.4f
            layoutParams = LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT,
                ViewGroup.LayoutParams.WRAP_CONTENT
            ).apply {
                marginEnd = dp(12)
            }
        }

        val cancel = makeControlButton(host, "Cancel") {
            finishCancelled()
        }

        torchButton = torch
        controls.addView(torch)
        controls.addView(cancel)
        overlay.addView(controls)

        ViewCompat.setOnApplyWindowInsetsListener(overlay) { view, insets ->
            val bars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            view.setPadding(0, bars.top, 0, bars.bottom)
            insets
        }
        ViewCompat.requestApplyInsets(overlay)

        root.addView(overlay)
        overlayRoot = overlay

        val callback = object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                finishCancelled()
            }
        }
        backCallback = callback
        host.onBackPressedDispatcher.addCallback(this, callback)

        startCamera(host, config)
    }

    private fun makeControlButton(context: Context, label: String, onClick: () -> Unit): TextView {
        val density = context.resources.displayMetrics.density
        fun dp(value: Int): Int = (value * density).toInt()

        return TextView(context).apply {
            text = label
            setTextColor(Color.WHITE)
            textSize = 15f
            gravity = Gravity.CENTER
            isClickable = true
            isFocusable = true
            setPadding(dp(18), dp(10), dp(18), dp(10))
            background = GradientDrawable().apply {
                shape = GradientDrawable.RECTANGLE
                setColor(Color.parseColor("#CC111111"))
                setStroke(dp(1), Color.parseColor("#80FFFFFF"))
                cornerRadius = dp(22).toFloat()
            }
            setOnClickListener { onClick() }
        }
    }

    private fun startCamera(host: FragmentActivity, config: VisionScannerConfig) {
        val executor = Executors.newSingleThreadExecutor()
        analysisExecutor = executor

        val barcodeScanner = BarcodeScanning.getClient(VisionFormats.scannerOptions(config.formats))
        scanner = barcodeScanner

        val mainExecutor = ContextCompat.getMainExecutor(host)

        try {
            val future = ProcessCameraProvider.getInstance(host)

            future.addListener({
                if (finished) return@addListener

                try {
                    val provider = future.get()
                    cameraProvider = provider
                    provider.unbindAll()

                    val selector = try {
                        when {
                            provider.hasCamera(CameraSelector.DEFAULT_BACK_CAMERA) ->
                                CameraSelector.DEFAULT_BACK_CAMERA

                            provider.hasCamera(CameraSelector.DEFAULT_FRONT_CAMERA) ->
                                CameraSelector.DEFAULT_FRONT_CAMERA

                            else -> null
                        }
                    } catch (t: Throwable) {
                        Log.w(TAG, "Camera selector probe failed: ${t.message}")
                        null
                    }

                    if (selector == null) {
                        finishFailed(VisionEvents.REASON_CAMERA_UNAVAILABLE)
                        return@addListener
                    }

                    val surfaceProvider = previewView?.surfaceProvider

                    if (surfaceProvider == null) {
                        finishFailed(VisionEvents.REASON_ERROR)
                        return@addListener
                    }

                    val preview = Preview.Builder().build().apply {
                        setSurfaceProvider(surfaceProvider)
                    }

                    val analysis = ImageAnalysis.Builder()
                        .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
                        .build()

                    val analyzer = BarcodeAnalyzer(
                        scanner = barcodeScanner,
                        mainExecutor = mainExecutor,
                        onCodes = { codes -> handleBarcodes(codes) },
                        onError = { t -> handleAnalyzerError(t) }
                    )
                    analysis.setAnalyzer(executor, analyzer)

                    val bound = provider.bindToLifecycle(this, selector, preview, analysis)
                    camera = bound
                    setupTorch(bound, config.torch, mainExecutor)
                } catch (t: Throwable) {
                    Log.e(TAG, "Camera provider setup failed: ${t.message}", t)
                    finishFailed(VisionEvents.REASON_ERROR)
                }
            }, mainExecutor)
        } catch (t: Throwable) {
            Log.e(TAG, "Failed to obtain camera provider: ${t.message}", t)
            finishFailed(VisionEvents.REASON_CAMERA_UNAVAILABLE)
        }
    }

    private fun setupTorch(camera: Camera, requestedOn: Boolean, mainExecutor: Executor) {
        val hasFlash = try {
            camera.cameraInfo.hasFlashUnit()
        } catch (t: Throwable) {
            false
        }

        val button = torchButton

        if (!hasFlash) {
            torchOn = false
            button?.isEnabled = false
            button?.alpha = 0.4f
            button?.text = "Torch: OFF"
            return
        }

        button?.isEnabled = true
        button?.alpha = 1f
        torchOn = requestedOn
        updateTorchLabel()

        if (!requestedOn) return

        try {
            val future = camera.cameraControl.enableTorch(true)
            future.addListener({
                try {
                    future.get()
                } catch (t: Throwable) {
                    Log.w(TAG, "Torch enable failed: ${t.message}")
                    torchOn = false
                    updateTorchLabel()
                }
            }, mainExecutor)
        } catch (t: Throwable) {
            Log.w(TAG, "Torch enable failed: ${t.message}")
            torchOn = false
            updateTorchLabel()
        }
    }

    private fun toggleTorch() {
        val cam = camera ?: return
        val host = currentActivity ?: return
        val next = !torchOn
        val mainExecutor = ContextCompat.getMainExecutor(host)

        try {
            val future = cam.cameraControl.enableTorch(next)
            torchOn = next
            updateTorchLabel()
            future.addListener({
                try {
                    future.get()
                } catch (t: Throwable) {
                    Log.w(TAG, "Torch toggle failed: ${t.message}")
                    torchOn = !next
                    updateTorchLabel()
                }
            }, mainExecutor)
        } catch (t: Throwable) {
            Log.w(TAG, "Torch toggle failed: ${t.message}")
        }
    }

    private fun updateTorchLabel() {
        torchButton?.text = "Torch: ${if (torchOn) "ON" else "OFF"}"
    }

    private fun handleBarcodes(barcodes: List<Barcode>) {
        if (finished) return
        if (barcodes.isEmpty()) return

        val config = sessionConfig ?: return
        val host = currentActivity ?: activity ?: return

        val currentFrameKeys = mutableSetOf<String>()
        val emittedThisFrame = mutableSetOf<String>()
        var dispatchedAny = false

        for (barcode in barcodes) {
            val data = barcode.rawValue ?: barcode.displayValue ?: continue
            val format = VisionFormats.formatName(barcode.format)
            val key = "$format:$data"

            currentFrameKeys.add(key)

            // Emit a code when it first appears in the viewfinder. Keeping it
            // steady in frame does not flood the app with duplicate events;
            // removing it and showing it again re-arms detection.
            if (key in lastFrameKeys || !emittedThisFrame.add(key)) {
                continue
            }

            val payload = JSONObject().apply {
                config.id?.let { put("id", it) }
                put("data", data)
                put("format", format)
            }
            VisionEvents.dispatch(host, VisionEvents.CODE_SCANNED, payload)
            dispatchedAny = true
        }

        lastFrameKeys = currentFrameKeys

        if (!config.continuous && dispatchedAny) {
            // continuous=false: emit every code in this frame, then finish.
            finishCancelled()
        }
    }

    private fun handleAnalyzerError(t: Throwable) {
        if (finished) return
        Log.e(TAG, "Barcode analysis failed: ${t.message}", t)
        finishFailed(VisionEvents.REASON_ERROR)
    }

    private fun finishCancelled() {
        if (finished) return
        finished = true

        val host = currentActivity ?: activity
        val id = sessionConfig?.id
        sessionConfig = null

        cleanup()

        if (host != null) {
            VisionEvents.dispatch(
                host,
                VisionEvents.SCAN_CANCELLED,
                VisionEvents.scanCancelledPayload(id)
            )
        }

        VisionRuntime.onSessionFinished(this)
    }

    private fun finishFailed(reason: String) {
        if (finished) return
        finished = true

        val host = currentActivity ?: activity
        val id = sessionConfig?.id
        sessionConfig = null

        cleanup()

        if (host != null) {
            VisionEvents.dispatchScanFailed(host, id, reason)
        }

        VisionRuntime.onSessionFinished(this)
    }

    private fun cleanup() {
        backCallback?.let { callback ->
            try {
                callback.remove()
            } catch (_: Throwable) {
            }
        }
        backCallback = null

        try {
            scanner?.close()
        } catch (_: Throwable) {
        }
        scanner = null

        try {
            cameraProvider?.unbindAll()
        } catch (_: Throwable) {
        }
        cameraProvider = null
        camera = null

        try {
            analysisExecutor?.shutdownNow()
        } catch (_: Throwable) {
        }
        analysisExecutor = null

        overlayRoot?.let { overlay ->
            (overlay.parent as? ViewGroup)?.removeView(overlay)
        }
        overlayRoot = null
        previewView = null
        torchButton = null

        val host = currentActivity
        val orientation = previousOrientation

        if (host != null && orientation != null) {
            try {
                host.requestedOrientation = orientation
            } catch (_: Throwable) {
            }
        }

        previousOrientation = null
        currentActivity = null
    }
}

/**
 * Throttled CameraX analyzer: at most one ML Kit barcode pass in flight and a
 * minimum interval between frames so preview/analysis stay responsive.
 */
private class BarcodeAnalyzer(
    private val scanner: BarcodeScanner,
    private val mainExecutor: Executor,
    private val throttleMs: Long = 180L,
    private val onCodes: (List<Barcode>) -> Unit,
    private val onError: (Throwable) -> Unit,
) : ImageAnalysis.Analyzer {

    private val processing = AtomicBoolean(false)
    private var lastAnalyzedAt = 0L

    override fun analyze(imageProxy: ImageProxy) {
        val now = SystemClock.elapsedRealtime()

        if (processing.get() || now - lastAnalyzedAt < throttleMs) {
            imageProxy.close()
            return
        }

        if (!processing.compareAndSet(false, true)) {
            imageProxy.close()
            return
        }

        lastAnalyzedAt = now
        val mediaImage = imageProxy.image

        if (mediaImage == null) {
            processing.set(false)
            imageProxy.close()
            return
        }

        try {
            val inputImage = InputImage.fromMediaImage(mediaImage, imageProxy.imageInfo.rotationDegrees)
            scanner.process(inputImage)
                .addOnSuccessListener(mainExecutor) { codes -> onCodes(codes) }
                .addOnFailureListener(mainExecutor) { error -> onError(error) }
                .addOnCompleteListener(mainExecutor) {
                    processing.set(false)
                    try {
                        imageProxy.close()
                    } catch (_: Throwable) {
                    }
                }
        } catch (t: Throwable) {
            processing.set(false)
            try {
                imageProxy.close()
            } catch (_: Throwable) {
            }
            mainExecutor.execute { onError(t) }
        }
    }
}

/** Scanner framing overlay: dims outside the viewfinder and draws corner brackets. */
private class FramingOverlayView(context: Context) : View(context) {
    private val density = resources.displayMetrics.density

    private val dimPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = Color.parseColor("#80000000")
        style = Paint.Style.FILL
    }

    private val framePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = Color.WHITE
        style = Paint.Style.STROKE
        strokeWidth = 3f * density
        strokeCap = Paint.Cap.ROUND
    }

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)

        val w = width.toFloat()
        val h = height.toFloat()

        if (w <= 0f || h <= 0f) return

        val size = minOf(w, h) * 0.68f
        val left = (w - size) / 2f
        val top = (h - size) / 2f
        val right = left + size
        val bottom = top + size

        val dimPath = Path().apply {
            fillType = Path.FillType.EVEN_ODD
            addRect(0f, 0f, w, h, Path.Direction.CW)
            addRect(left, top, right, bottom, Path.Direction.CW)
        }
        canvas.drawPath(dimPath, dimPaint)

        val corner = size * 0.12f

        // top-left
        canvas.drawLine(left, top, left + corner, top, framePaint)
        canvas.drawLine(left, top, left, top + corner, framePaint)
        // top-right
        canvas.drawLine(right, top, right - corner, top, framePaint)
        canvas.drawLine(right, top, right, top + corner, framePaint)
        // bottom-left
        canvas.drawLine(left, bottom, left + corner, bottom, framePaint)
        canvas.drawLine(left, bottom, left, bottom - corner, framePaint)
        // bottom-right
        canvas.drawLine(right, bottom, right - corner, bottom, framePaint)
        canvas.drawLine(right, bottom, right, bottom - corner, framePaint)
    }
}
