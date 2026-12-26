import java.util.Base64
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Values of brand/app.json, given with --dart-define-from-file. The Dart code reads the same ones.
val brand = (findProperty("dart-defines") as String?).orEmpty().split(",").filter { it.isNotEmpty() }
    .map { String(Base64.getDecoder().decode(it)) }.associate { it.substringBefore("=") to it.substringAfter("=").trim() }

fun brand(name: String, fallback: String) = brand[name].orEmpty().ifEmpty { fallback }

fun require(name: String, value: String, pattern: String, help: String): String =
    if (Regex(pattern).matches(value)) value else throw GradleException("$name in the brand file is \"$value\". $help")

val brandIcon = rootDir.parentFile.resolve(brand("KAAR_ICON", "brand/icon.png"))
val copyBrandIcon = tasks.register<Copy>("copyBrandIcon") {
    from(brandIcon) { rename { "brand_icon.png" } }
    into(layout.buildDirectory.dir("brand-res/drawable-nodpi"))
    doFirst { if (!brandIcon.isFile || brandIcon.extension != "png") throw GradleException("KAAR_ICON must be a PNG file. Not found: $brandIcon") }
}
tasks.named("preBuild") { dependsOn(copyBrandIcon) }

// A release that points at the example address, or that sends tokens without encryption, must not be built.
gradle.taskGraph.whenReady {
    if (allTasks.any { it.project == project && Regex("(assemble|bundle|package).*Release.*").matches(it.name) }) {
        require("KAAR_SERVER_URL", brand("KAAR_SERVER_URL", ""), "https://(?!example\\.|[^/]*\\.(invalid|test|example)\\b)[^\\s]+", "Enter the https address of your Joomla site.")
    }
}

android {
    sourceSets["main"].res.srcDir(layout.buildDirectory.dir("brand-res").get().asFile)
    buildFeatures.resValues = true
    namespace = "com.kaarbooking.app"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // Google Play fixes the ID with the first upload.
        applicationId = require("KAAR_APP_ID", brand("KAAR_APP_ID", "com.kaarbooking.app"), "[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*)+", "Use a form like com.yourcompany.app.")
        manifestPlaceholders["appName"] = brand("KAAR_APP_NAME", "Kaar Booking")
        resValue("color", "brand", require("KAAR_COLOR", brand("KAAR_COLOR", "#1268E8"), "#[0-9A-Fa-f]{6}", "Use a form like #1268E8."))
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    val keys = Properties()
    rootProject.file("key.properties").takeIf { it.exists() }?.inputStream()?.use { keys.load(it) }

    if (!keys.isEmpty) {
        signingConfigs.create("release") {
            storeFile = rootProject.file(keys.getProperty("storeFile"))
            storePassword = keys.getProperty("storePassword")
            keyAlias = keys.getProperty("keyAlias")
            keyPassword = keys.getProperty("keyPassword")
        }
    }

    buildTypes {
        release {
            // Without android/key.properties the release build stays unsigned, so a test key can never reach customers.
            signingConfig = signingConfigs.findByName("release")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}
