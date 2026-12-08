package com.widelyhr.kiosk.domain

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Color
import dagger.hilt.android.qualifiers.ApplicationContext
import org.tensorflow.lite.Interpreter
import org.tensorflow.lite.support.common.FileUtil
import java.io.IOException
import javax.inject.Inject
import javax.inject.Singleton

@Singleton
class FaceEmbeddingExtractor @Inject constructor(
    @ApplicationContext private val context: Context
) {
    private var interpreter: Interpreter? = null

    @Synchronized
    fun initialize(): Result<Unit> {
        return try {
            if (interpreter != null) {
                return Result.success(Unit)
            }
            val modelFile = FileUtil.loadMappedFile(context, "mobilefacenet.tflite")
            val options = Interpreter.Options().apply {
                setNumThreads(2)
            }
            interpreter = Interpreter(modelFile, options)
            Result.success(Unit)
        } catch (e: IOException) {
            Result.failure(Exception("Failed to load TFLite model: ${e.message}", e))
        }
    }

    fun extract(faceBitmap: Bitmap): FloatArray {
        val interpreter = this.interpreter
            ?: throw IllegalStateException("FaceEmbeddingExtractor not initialized")

        // Resize to 112x112
        val resized = Bitmap.createScaledBitmap(faceBitmap, 112, 112, true)

        // Preprocess: normalize pixel values to [-1, 1]
        val input = Array(1) { Array(112) { Array(112) { FloatArray(3) } } }
        for (y in 0 until 112) {
            for (x in 0 until 112) {
                val pixel = resized.getPixel(x, y)
                input[0][y][x][0] = (Color.red(pixel) - 127.5f) / 127.5f
                input[0][y][x][1] = (Color.green(pixel) - 127.5f) / 127.5f
                input[0][y][x][2] = (Color.blue(pixel) - 127.5f) / 127.5f
            }
        }

        val output = Array(1) { FloatArray(192) }
        interpreter.run(input, output)
        return output[0]
    }

    fun isInitialized(): Boolean = interpreter != null

    fun close() {
        interpreter?.close()
        interpreter = null
    }
}
