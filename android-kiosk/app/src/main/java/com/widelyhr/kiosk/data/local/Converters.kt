package com.widelyhr.kiosk.data.local

import androidx.room.TypeConverter
import java.nio.ByteBuffer
import java.nio.ByteOrder

class Converters {

    @TypeConverter
    fun fromFloatArray(embedding: FloatArray?): ByteArray? {
        if (embedding == null) return null
        val buffer = ByteBuffer.allocate(embedding.size * Float.SIZE_BYTES)
        buffer.order(ByteOrder.LITTLE_ENDIAN)
        embedding.forEach { buffer.putFloat(it) }
        return buffer.array()
    }

    @TypeConverter
    fun toFloatArray(bytes: ByteArray?): FloatArray? {
        if (bytes == null) return null
        val buffer = ByteBuffer.wrap(bytes).order(ByteOrder.LITTLE_ENDIAN)
        val floats = FloatArray(bytes.size / Float.SIZE_BYTES)
        for (i in floats.indices) {
            floats[i] = buffer.float
        }
        return floats
    }
}
