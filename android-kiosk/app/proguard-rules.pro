# Retrofit
-keepattributes Signature
-keepattributes *Annotation*
-keep class com.widelyhr.kiosk.data.network.dto.** { *; }
-keep class com.widelyhr.kiosk.data.model.** { *; }

# Gson
-keep class com.google.gson.** { *; }
-keepattributes EnclosingMethod

# Room
-keep class * extends androidx.room.RoomDatabase
-keep @androidx.room.Entity class *
-dontwarn androidx.room.paging.**

# TFLite
-keep class org.tensorflow.lite.** { *; }
-dontwarn org.tensorflow.lite.**

# MLKit
-keep class com.google.mlkit.** { *; }
-dontwarn com.google.mlkit.**
