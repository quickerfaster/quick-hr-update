package com.widelyhr.kiosk.ui.components

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.unit.dp

enum class FaceGuideState {
    IDLE, DETECTED, MATCHED, NOT_RECOGNIZED
}

@Composable
fun FaceGuideOverlay(
    state: FaceGuideState,
    modifier: Modifier = Modifier
) {
    val color = when (state) {
        FaceGuideState.IDLE -> Color.White.copy(alpha = 0.5f)
        FaceGuideState.DETECTED -> Color(0xFF4CAF50).copy(alpha = 0.7f)
        FaceGuideState.MATCHED -> Color(0xFF2196F3).copy(alpha = 0.7f)
        FaceGuideState.NOT_RECOGNIZED -> Color(0xFFF44336).copy(alpha = 0.7f)
    }

    Canvas(modifier = modifier.fillMaxSize()) {
        val canvasWidth = size.width
        val canvasHeight = size.height

        // Draw oval face guide
        val ovalWidth = canvasWidth * 0.65f
        val ovalHeight = canvasHeight * 0.45f
        val ovalLeft = (canvasWidth - ovalWidth) / 2
        val ovalTop = (canvasHeight - ovalHeight) / 2.5f

        // Semi-transparent background with cutout
        // Top
        drawRect(
            color = Color.Black.copy(alpha = 0.4f),
            topLeft = Offset(0f, 0f),
            size = Size(canvasWidth, ovalTop)
        )
        // Bottom
        drawRect(
            color = Color.Black.copy(alpha = 0.4f),
            topLeft = Offset(0f, ovalTop + ovalHeight),
            size = Size(canvasWidth, canvasHeight - ovalTop - ovalHeight)
        )
        // Left
        drawRect(
            color = Color.Black.copy(alpha = 0.4f),
            topLeft = Offset(0f, ovalTop),
            size = Size(ovalLeft, ovalHeight)
        )
        // Right
        drawRect(
            color = Color.Black.copy(alpha = 0.4f),
            topLeft = Offset(ovalLeft + ovalWidth, ovalTop),
            size = Size(canvasWidth - ovalLeft - ovalWidth, ovalHeight)
        )

        // Draw oval outline
        drawOval(
            color = color,
            topLeft = Offset(ovalLeft, ovalTop),
            size = Size(ovalWidth, ovalHeight),
            style = Stroke(width = 4.dp.toPx())
        )

        // Draw corner brackets
        val bracketLength = 40.dp.toPx()
        val bracketStroke = 6.dp.toPx()

        // Top-left corner
        drawLine(color, Offset(ovalLeft, ovalTop + bracketLength), Offset(ovalLeft, ovalTop), bracketStroke)
        drawLine(color, Offset(ovalLeft, ovalTop), Offset(ovalLeft + bracketLength, ovalTop), bracketStroke)

        // Top-right corner
        drawLine(color, Offset(ovalLeft + ovalWidth - bracketLength, ovalTop), Offset(ovalLeft + ovalWidth, ovalTop), bracketStroke)
        drawLine(color, Offset(ovalLeft + ovalWidth, ovalTop), Offset(ovalLeft + ovalWidth, ovalTop + bracketLength), bracketStroke)

        // Bottom-left corner
        drawLine(color, Offset(ovalLeft, ovalTop + ovalHeight - bracketLength), Offset(ovalLeft, ovalTop + ovalHeight), bracketStroke)
        drawLine(color, Offset(ovalLeft, ovalTop + ovalHeight), Offset(ovalLeft + bracketLength, ovalTop + ovalHeight), bracketStroke)

        // Bottom-right corner
        drawLine(color, Offset(ovalLeft + ovalWidth - bracketLength, ovalTop + ovalHeight), Offset(ovalLeft + ovalWidth, ovalTop + ovalHeight), bracketStroke)
        drawLine(color, Offset(ovalLeft + ovalWidth, ovalTop + ovalHeight), Offset(ovalLeft + ovalWidth, ovalTop + ovalHeight - bracketLength), bracketStroke)
    }
}
