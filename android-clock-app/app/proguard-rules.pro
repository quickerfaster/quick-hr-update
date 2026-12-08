# ProGuard rules for WidelyHR Clock

# Retrofit
-keepattributes Signature
-keepattributes *Annotation*
-keep class com.widelyhr.clock.data.network.dto.** { *; }
-keepclassmembers class com.widelyhr.clock.data.network.dto.** { *; }

# Gson
-keep class com.google.gson.** { *; }
-keepattributes EnclosingMethod

# OkHttp
-dontwarn okhttp3.**
-dontwarn okio.**
