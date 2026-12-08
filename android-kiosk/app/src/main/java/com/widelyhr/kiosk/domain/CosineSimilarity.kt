package com.widelyhr.kiosk.domain

import kotlin.math.sqrt

object CosineSimilarity {

    fun compute(a: FloatArray, b: FloatArray): Float {
        if (a.size != b.size) return 0f

        var dot = 0f
        var normA = 0f
        var normB = 0f

        for (i in a.indices) {
            dot += a[i] * b[i]
            normA += a[i] * a[i]
            normB += b[i] * b[i]
        }

        val denominator = sqrt(normA) * sqrt(normB)
        return if (denominator > 0f) dot / denominator else 0f
    }

    fun averageEmbeddings(embeddings: List<FloatArray>): FloatArray {
        if (embeddings.isEmpty()) return FloatArray(0)
        val dimension = embeddings[0].size
        val result = FloatArray(dimension)
        for (embedding in embeddings) {
            for (i in 0 until dimension) {
                result[i] += embedding[i]
            }
        }
        for (i in 0 until dimension) {
            result[i] /= embeddings.size.toFloat()
        }
        return result
    }
}
