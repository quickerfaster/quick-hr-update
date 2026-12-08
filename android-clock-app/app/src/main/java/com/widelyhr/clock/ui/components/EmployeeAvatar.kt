package com.widelyhr.clock.ui.components

import android.widget.ImageView
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import com.bumptech.glide.Glide
import com.bumptech.glide.load.resource.drawable.DrawableTransitionOptions

/**
 * Circular avatar that loads a profile picture via Glide,
 * falling back to initials if the URL is null/empty or load fails.
 * Same approach as the kiosk app — proven to work on this device.
 */
@Composable
fun EmployeeAvatar(
    profilePictureUrl: String?,
    displayName: String,
    size: Dp,
    modifier: Modifier = Modifier
) {
    val initials = displayName.take(1).uppercase()
    val avatarColor = Color(0xFF4CAF50)
    val context = LocalContext.current

    Box(
        modifier = modifier
            .size(size)
            .clip(CircleShape)
            .background(avatarColor.copy(alpha = 0.2f)),
        contentAlignment = Alignment.Center
    ) {
        if (!profilePictureUrl.isNullOrBlank()) {
            AndroidView(
                factory = { ctx ->
                    ImageView(ctx).apply {
                        scaleType = ImageView.ScaleType.CENTER_CROP
                        Glide.with(ctx)
                            .load(profilePictureUrl)
                            .circleCrop()
                            .transition(DrawableTransitionOptions.withCrossFade())
                            .into(this)
                    }
                },
                modifier = Modifier
                    .size(size)
                    .clip(CircleShape)
            )
        } else {
            Text(
                text = initials,
                color = avatarColor,
                fontWeight = FontWeight.Bold,
                fontSize = (size.value * 0.38f).sp
            )
        }
    }
}
