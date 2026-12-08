package com.widelyhr.kiosk.util

import android.content.Context
import android.media.AudioAttributes
import android.media.SoundPool
import android.util.Log

/**
 * Manages sound effects for the kiosk app.
 * Uses SoundPool for low-latency playback of short audio clips.
 *
 * Audio files sourced from the original StaffAttendance project.
 */
class SoundManager(context: Context) {

    companion object {
        /** Global mute flag — set from Settings to enable/disable all sounds. */
        @Volatile
        var isMuted: Boolean = false
    }

    private val soundPool: SoundPool
    private val soundIds = mutableMapOf<Sound, Int>()

    enum class Sound(val resourceName: String) {
        /** "Verification successful, welcome" — played on clock-in */
        WELCOME("welcome"),
        /** "Success" chime — played on enrollment complete */
        SUCCESS("success"),
        /** "Verification successful, goodbye" — played on clock-out */
        GOODBYE("goodbye"),
        /** "Verification failed, try again" — played when face not recognized */
        VERIFICATION_FAILED("verification_failed"),
        /** "Face captured successfully" — played during enrollment capture */
        FACE_CAPTURED("face_captured")
    }

    init {
        val audioAttributes = AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_NOTIFICATION)
            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
            .build()

        soundPool = SoundPool.Builder()
            .setMaxStreams(3)
            .setAudioAttributes(audioAttributes)
            .build()

        // Pre-load all sounds
        for (sound in Sound.entries) {
            val resId = context.resources.getIdentifier(
                sound.resourceName, "raw", context.packageName
            )
            if (resId != 0) {
                val soundId = soundPool.load(context, resId, 1)
                soundIds[sound] = soundId
                Log.d("SoundManager", "Loaded sound: ${sound.resourceName} (id=$soundId)")
            } else {
                Log.w("SoundManager", "Sound resource not found: ${sound.resourceName}")
            }
        }
    }

    /**
     * Play a sound effect.
     * @param sound The sound to play
     * @param volume Volume between 0.0 and 1.0 (default 1.0)
     */
    fun play(sound: Sound, volume: Float = 1.0f) {
        if (isMuted) return

        val soundId = soundIds[sound] ?: run {
            Log.w("SoundManager", "Sound not loaded: ${sound.resourceName}")
            return
        }

        soundPool.play(soundId, volume, volume, 1, 0, 1.0f)
        Log.d("SoundManager", "Playing sound: ${sound.resourceName}")
    }

    /**
     * Release resources. Call when the sound manager is no longer needed.
     */
    fun release() {
        soundPool.release()
        soundIds.clear()
    }
}
