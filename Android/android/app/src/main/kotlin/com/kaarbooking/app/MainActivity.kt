package com.kaarbooking.app

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // The app shows the same picture as the launcher: the KAAR_ICON of the brand file.
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "kaar/brand").setMethodCallHandler { call, result ->
            if (call.method == "icon") result.success(resources.openRawResource(R.drawable.brand_icon).use { it.readBytes() }) else result.notImplemented()
        }
    }
}
