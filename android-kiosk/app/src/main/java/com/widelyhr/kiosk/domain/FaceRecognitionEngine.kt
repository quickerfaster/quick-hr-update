package com.widelyhr.kiosk.domain

import android.graphics.Bitmap
import android.graphics.Rect
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.data.repository.EmployeeRepository
import com.widelyhr.kiosk.data.repository.SettingsRepository
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import javax.inject.Inject
import javax.inject.Singleton
import kotlin.math.max
import kotlin.math.min

@Singleton
class FaceRecognitionEngine @Inject constructor(
    private val embeddingExtractor: FaceEmbeddingExtractor,
    private val employeeRepository: EmployeeRepository,
    private val settingsRepository: SettingsRepository
) {

    suspend fun initialize(): Result<Unit> {
        return embeddingExtractor.initialize()
    }

    suspend fun findMatch(
        faceBitmap: Bitmap,
        boundingBox: Rect
    ): FaceRecognitionResult = withContext(Dispatchers.Default) {
        try {
            if (!embeddingExtractor.isInitialized()) {
                val initResult = embeddingExtractor.initialize()
                if (initResult.isFailure) {
                    return@withContext FaceRecognitionResult.Error("Face recognition system not ready")
                }
            }

            // Crop and resize face
            val croppedFace = cropFace(faceBitmap, boundingBox)
            val embedding = embeddingExtractor.extract(croppedFace)

            val threshold = settingsRepository.getFaceMatchThreshold()
            val allEmployees = employeeRepository.getAllActiveWithEmbeddings()

            var bestMatch: Employee? = null
            var bestScore = 0f

            for (employee in allEmployees) {
                val storedEmbedding = employee.faceEmbedding ?: continue
                val similarity = CosineSimilarity.compute(embedding, storedEmbedding)
                if (similarity > bestScore && similarity >= threshold) {
                    bestScore = similarity
                    bestMatch = employee
                }
            }

            if (bestMatch != null) {
                FaceRecognitionResult.Matched(bestMatch, bestScore)
            } else {
                FaceRecognitionResult.NoMatch
            }
        } catch (e: Exception) {
            FaceRecognitionResult.Error(e.message ?: "Face recognition failed")
        }
    }

    suspend fun enrollEmployee(
        employee: Employee,
        faceBitmaps: List<Bitmap>
    ): Result<Employee> = withContext(Dispatchers.Default) {
        try {
            if (!embeddingExtractor.isInitialized()) {
                embeddingExtractor.initialize()
            }

            val embeddings = faceBitmaps.map { bitmap ->
                val resized = Bitmap.createScaledBitmap(bitmap, 112, 112, true)
                embeddingExtractor.extract(resized)
            }

            val averagedEmbedding = CosineSimilarity.averageEmbeddings(embeddings)
            employeeRepository.updateFaceEmbedding(employee.id, averagedEmbedding)

            val updated = employee.copy(
                faceEmbedding = averagedEmbedding,
                faceEnrolledAt = System.currentTimeMillis()
            )
            Result.success(updated)
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    private fun cropFace(bitmap: Bitmap, boundingBox: Rect): Bitmap {
        // Expand bounding box by 30% for context
        val expandX = (boundingBox.width() * 0.3).toInt()
        val expandY = (boundingBox.height() * 0.3).toInt()
        val expanded = Rect(
            max(0, boundingBox.left - expandX),
            max(0, boundingBox.top - expandY),
            min(bitmap.width, boundingBox.right + expandX),
            min(bitmap.height, boundingBox.bottom + expandY)
        )
        val cropped = Bitmap.createBitmap(
            bitmap,
            expanded.left,
            expanded.top,
            expanded.width(),
            expanded.height()
        )
        return Bitmap.createScaledBitmap(cropped, 112, 112, true)
    }

    fun isInitialized(): Boolean = embeddingExtractor.isInitialized()
}

sealed class FaceRecognitionResult {
    data class Matched(val employee: Employee, val confidence: Float) : FaceRecognitionResult()
    data object NoMatch : FaceRecognitionResult()
    data class Error(val message: String) : FaceRecognitionResult()
}
