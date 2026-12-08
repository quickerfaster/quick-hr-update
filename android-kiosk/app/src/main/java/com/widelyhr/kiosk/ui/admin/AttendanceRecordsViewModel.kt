package com.widelyhr.kiosk.ui.admin

import android.content.Context
import android.content.Intent
import androidx.core.content.FileProvider
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.widelyhr.kiosk.data.local.dao.ClockEventDao
import com.widelyhr.kiosk.data.local.entity.ClockEvent
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import javax.inject.Inject

data class AttendanceRecordsUiState(
    val events: List<ClockEvent> = emptyList(),
    val isLoading: Boolean = false,
    val isLoadingMore: Boolean = false,
    val hasMore: Boolean = true,
    val searchQuery: String = "",
    val filterInOnly: Boolean = false,
    val filterOutOnly: Boolean = false,
    val startDate: Long? = null,
    val endDate: Long? = null,
    val totalCount: Int = 0,
    val message: String? = null
)

@HiltViewModel
class AttendanceRecordsViewModel @Inject constructor(
    private val clockEventDao: ClockEventDao,
    @ApplicationContext private val context: Context
) : ViewModel() {

    private val _uiState = MutableStateFlow(AttendanceRecordsUiState())
    val uiState: StateFlow<AttendanceRecordsUiState> = _uiState.asStateFlow()

    private val pageSize = 50
    private var currentOffset = 0

    init {
        loadEvents()
    }

    fun loadEvents() {
        viewModelScope.launch {
            currentOffset = 0
            _uiState.value = _uiState.value.copy(isLoading = true, hasMore = true)
            val state = _uiState.value
            val events = if (state.startDate != null && state.endDate != null) {
                clockEventDao.getEventsByDateRange(state.startDate, state.endDate)
            } else {
                clockEventDao.getEventsPaginated(pageSize, 0)
            }
            val total = clockEventDao.getTotalCount()
            kotlinx.coroutines.delay(400) // minimum spinner visibility
            _uiState.value = _uiState.value.copy(
                events = events,
                isLoading = false,
                totalCount = total,
                hasMore = events.size >= pageSize
            )
        }
    }

    fun loadMore() {
        if (_uiState.value.isLoadingMore || !_uiState.value.hasMore) return
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoadingMore = true)
            currentOffset += pageSize
            val state = _uiState.value
            val moreEvents = if (state.startDate != null && state.endDate != null) {
                emptyList() // date range returns all at once
            } else {
                clockEventDao.getEventsPaginated(pageSize, currentOffset)
            }
            kotlinx.coroutines.delay(500) // ensure spinner is visible
            _uiState.value = _uiState.value.copy(
                events = _uiState.value.events + moreEvents,
                isLoadingMore = false,
                hasMore = moreEvents.size >= pageSize
            )
        }
    }

    fun search(query: String) {
        _uiState.value = _uiState.value.copy(searchQuery = query)
        viewModelScope.launch {
            currentOffset = 0
            _uiState.value = _uiState.value.copy(isLoading = true, hasMore = true)
            val events = if (query.isBlank()) {
                clockEventDao.getEventsPaginated(pageSize, 0)
            } else {
                clockEventDao.searchEvents(query)
            }
            _uiState.value = _uiState.value.copy(
                events = events,
                isLoading = false,
                hasMore = events.size >= pageSize
            )
        }
    }

    fun filterByType(inOnly: Boolean, outOnly: Boolean) {
        _uiState.value = _uiState.value.copy(
            filterInOnly = inOnly,
            filterOutOnly = outOnly
        )
        applyFilters()
    }

    fun updateDateRange(startDate: Long?, endDate: Long?) {
        currentOffset = 0
        _uiState.value = _uiState.value.copy(startDate = startDate, endDate = endDate, hasMore = true)
        applyFilters()
    }

    fun clearDateRange() {
        currentOffset = 0
        _uiState.value = _uiState.value.copy(startDate = null, endDate = null, hasMore = true)
        applyFilters()
    }

    private fun applyFilters() {
        viewModelScope.launch {
            val state = _uiState.value
            var events = when {
                state.startDate != null && state.endDate != null -> {
                    clockEventDao.getEventsByDateRange(state.startDate, state.endDate)
                }
                !state.searchQuery.isBlank() -> {
                    clockEventDao.searchEvents(state.searchQuery)
                }
                else -> {
                    clockEventDao.getEventsPaginated(pageSize, 0)
                }
            }

            if (state.filterInOnly) {
                events = events.filter { it.eventType == "check-in" }
            } else if (state.filterOutOnly) {
                events = events.filter { it.eventType == "check-out" }
            }

            _uiState.value = _uiState.value.copy(
                events = events,
                hasMore = events.size >= pageSize
            )
        }
    }

    fun exportToCsv() {
        viewModelScope.launch {
            try {
                val allEvents = clockEventDao.getEventsPaginated(10000, 0)
                if (allEvents.isEmpty()) {
                    _uiState.value = _uiState.value.copy(message = "No records to export")
                    return@launch
                }

                val dateFormat = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US)
                val file = File(context.cacheDir, "attendance_export_${System.currentTimeMillis()}.csv")

                file.bufferedWriter().use { writer ->
                    writer.write("Date,Time,Employee Number,Employee Name,Event Type,Device\n")
                    allEvents.forEach { event ->
                        val date = dateFormat.format(Date(event.timestamp))
                        val type = if (event.eventType == "check-in") "Clock In" else "Clock Out"
                        val name = event.employeeName.ifBlank { event.employeeNumber }
                        writer.write("$date,${event.employeeNumber},\"$name\",$type,${event.deviceName}\n")
                    }
                }

                val uri = FileProvider.getUriForFile(
                    context,
                    "${context.packageName}.fileprovider",
                    file
                )

                val shareIntent = Intent(Intent.ACTION_SEND).apply {
                    type = "text/csv"
                    putExtra(Intent.EXTRA_STREAM, uri)
                    addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                }

                val chooser = Intent.createChooser(shareIntent, "Export Attendance Records")
                chooser.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                context.startActivity(chooser)
                _uiState.value = _uiState.value.copy(message = "Exported ${allEvents.size} records")
            } catch (e: Exception) {
                _uiState.value = _uiState.value.copy(message = "Export failed: ${e.message}")
            }
        }
    }

    fun dismissMessage() {
        _uiState.value = _uiState.value.copy(message = null)
    }
}
