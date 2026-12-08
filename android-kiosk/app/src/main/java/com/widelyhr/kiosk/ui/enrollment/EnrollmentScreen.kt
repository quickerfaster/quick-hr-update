package com.widelyhr.kiosk.ui.enrollment

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Bitmap
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageCapture
import androidx.camera.core.ImageCaptureException
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Camera
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.hilt.navigation.compose.hiltViewModel
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.widelyhr.kiosk.data.local.entity.Employee
import com.widelyhr.kiosk.ui.components.EmployeeAvatar
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.filter
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale
import java.util.concurrent.Executors

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EnrollmentScreen(
    onBack: () -> Unit,
    viewModel: EnrollmentViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current

    var hasCameraPermission by remember { mutableStateOf(false) }

    val permissionLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { granted ->
        hasCameraPermission = granted
    }

    androidx.compose.runtime.LaunchedEffect(Unit) {
        hasCameraPermission = ContextCompat.checkSelfPermission(
            context, Manifest.permission.CAMERA
        ) == PackageManager.PERMISSION_GRANTED

        if (!hasCameraPermission) {
            permissionLauncher.launch(Manifest.permission.CAMERA)
        }

        // Reload employees every time the screen appears
        viewModel.refreshEmployees()
    }

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color(0xFF121212))
    ) {
        Column(
            modifier = Modifier.fillMaxSize()
        ) {
            TopAppBar(
            title = {
                Text(
                    text = if (uiState.selectedEmployee != null) "Enroll Staff" else "Select Employee",
                    color = Color.White
                )
            },
            navigationIcon = {
                IconButton(onClick = {
                    if (uiState.selectedEmployee != null) {
                        viewModel.resetEnrollment()
                    } else {
                        onBack()
                    }
                }) {
                    Icon(Icons.Default.ArrowBack, "Back", tint = Color.White)
                }
            },
            actions = {
                IconButton(onClick = { viewModel.refreshEmployees() }) {
                    Icon(Icons.Default.Refresh, "Refresh", tint = Color.White)
                }
            },
            colors = TopAppBarDefaults.topAppBarColors(
                containerColor = Color(0xFF1E1E1E)
            )
        )

        if (uiState.selectedEmployee == null) {
            // Employee selection list
            EmployeeListContent(
                employees = uiState.employees,
                isLoading = uiState.isLoadingEmployees,
                onSelectEmployee = { viewModel.selectEmployee(it) },
                onRefresh = { viewModel.refreshEmployees() }
            )
        } else {
            // Enrollment capture
            EnrollmentCaptureContent(
                employee = uiState.selectedEmployee!!,
                capturedFaces = uiState.capturedFaces,
                requiredCaptures = uiState.requiredCaptures,
                isSaving = uiState.isSaving,
                enrollmentComplete = uiState.enrollmentComplete,
                message = uiState.message,
                errorMessage = uiState.errorMessage,
                hasCameraPermission = hasCameraPermission,
                onCaptureFace = { viewModel.captureFace(it) },
                onRetake = { viewModel.retakeLastFace() },
                onSave = { viewModel.saveEnrollment() },
                onNextEmployee = { viewModel.resetEnrollment() }
            )
        }
        } // closes Column

        // PIN setup overlay after face enrollment (outside Column for proper overlay)
        if (uiState.showPinSetup) {
            PinSetupOverlay(
                pinCode = uiState.pinCode,
                error = uiState.pinError,
                isSettingPin = uiState.isSettingPin,
                pinSetupComplete = uiState.pinSetupComplete,
                onDigit = { viewModel.updatePinDigit(it) },
                onDelete = { viewModel.deletePinDigit() },
                onSave = { viewModel.savePin() },
                onSkip = { viewModel.skipPin() },
                onNext = { viewModel.resetEnrollment() }
            )
        }
    }
}

@Composable
private fun EmployeeListContent(
    employees: List<Employee>,
    isLoading: Boolean = false,
    onSelectEmployee: (Employee) -> Unit,
    onRefresh: () -> Unit = {}
) {
    var searchQuery by remember { mutableStateOf("") }
    var displayLimit by remember { mutableStateOf(50) }
    var isLoadingMore by remember { mutableStateOf(false) }
    var selectedEmployeeForDetail by remember { mutableStateOf<Employee?>(null) }

    // Reset display limit when search query changes
    val currentQuery = searchQuery
    LaunchedEffect(currentQuery) {
        displayLimit = 50
    }

    val filteredEmployees = remember(employees, searchQuery) {
        if (searchQuery.isBlank()) {
            employees
        } else {
            val query = searchQuery.lowercase()
            employees.filter { employee ->
                employee.fullName.lowercase().contains(query) ||
                employee.employeeNumber.lowercase().contains(query) ||
                (employee.department?.lowercase()?.contains(query) == true)
            }
        }
    }

    val displayedEmployees = filteredEmployees.take(displayLimit)
    val hasMore = displayLimit < filteredEmployees.size

    Box(modifier = Modifier.fillMaxSize()) {
        Column(modifier = Modifier.fillMaxSize()) {
            // Search bar
            OutlinedTextField(
            value = searchQuery,
            onValueChange = { searchQuery = it },
            placeholder = { Text("Search by name, ID, or department...", color = Color.White.copy(alpha = 0.4f)) },
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 8.dp),
            singleLine = true,
            leadingIcon = {
                Icon(
                    Icons.Default.Search,
                    contentDescription = "Search",
                    tint = Color.White.copy(alpha = 0.5f)
                )
            },
            colors = androidx.compose.material3.OutlinedTextFieldDefaults.colors(
                focusedTextColor = Color.White,
                unfocusedTextColor = Color.White,
                focusedBorderColor = Color(0xFF4CAF50),
                unfocusedBorderColor = Color.White.copy(alpha = 0.3f),
                cursorColor = Color(0xFF4CAF50)
            )
        )

        if (isLoading) {
            Box(
                modifier = Modifier.fillMaxSize(),
                contentAlignment = Alignment.Center
            ) {
                CircularProgressIndicator(color = Color(0xFF4CAF50))
            }
        } else if (filteredEmployees.isEmpty()) {
            Box(
                modifier = Modifier.fillMaxSize(),
                contentAlignment = Alignment.Center
            ) {
                Text(
                    text = if (searchQuery.isNotBlank()) "No employees match \"$searchQuery\"" else "No employees found.\nSync employees from server first.",
                    color = Color.White.copy(alpha = 0.6f),
                    fontSize = 16.sp,
                    textAlign = TextAlign.Center
                )
            }
        } else {
            val listState = rememberLazyListState()

            val shouldLoadMore by remember {
                derivedStateOf {
                    val lastVisible = listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0
                    val total = listState.layoutInfo.totalItemsCount
                    lastVisible >= total - 5 && total > 0
                }
            }

            LaunchedEffect(Unit) {
                snapshotFlow { shouldLoadMore }
                    .distinctUntilChanged()
                    .filter { it }
                    .collect {
                        if (hasMore && !isLoadingMore) {
                            isLoadingMore = true
                            kotlinx.coroutines.delay(500) // show spinner first
                            displayLimit += 50
                            isLoadingMore = false
                        }
                    }
            }

            LazyColumn(
                state = listState,
                modifier = Modifier
                    .fillMaxSize()
                    .padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(displayedEmployees) { employee ->
                    EmployeeRow(
                        employee = employee,
                        onClick = { onSelectEmployee(employee) },
                        onInfoClick = { selectedEmployeeForDetail = employee }
                    )
                }

                // Loading indicator at bottom
                if (isLoadingMore) {
                    item {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(16.dp),
                            contentAlignment = Alignment.Center
                        ) {
                            CircularProgressIndicator(
                                color = Color(0xFF4CAF50),
                                modifier = Modifier.size(24.dp),
                                strokeWidth = 2.dp
                            )
                        }
                    }
                }
            }
            }
        }

        // Employee detail dialog — overlays the list
        selectedEmployeeForDetail?.let { employee ->
            EmployeeDetailDialog(
                employee = employee,
                onDismiss = { selectedEmployeeForDetail = null },
                onEnroll = {
                    selectedEmployeeForDetail = null
                    onSelectEmployee(employee)
                }
            )
        }
    }
}

@Composable
private fun EmployeeRow(
    employee: Employee,
    onClick: () -> Unit,
    onInfoClick: () -> Unit = {}
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(8.dp))
            .background(Color(0xFF1E1E1E))
            .padding(12.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        // Clickable area: avatar + text → goes to enrollment
        Row(
            modifier = Modifier
                .weight(1f)
                .clickable(onClick = onClick),
            verticalAlignment = Alignment.CenterVertically
        ) {
            EmployeeAvatar(
                profilePictureUrl = employee.profilePictureUrl,
                firstName = employee.firstName,
                lastName = employee.lastName,
                size = 48.dp
            )

            Spacer(modifier = Modifier.width(12.dp))

            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = employee.displayName ?: employee.fullName,
                    color = Color.White,
                    fontWeight = FontWeight.Medium,
                    fontSize = 16.sp
                )
                Text(
                    text = buildString {
                        append(employee.employeeNumber)
                        employee.department?.let { append(" · $it") }
                        employee.companyName?.let { append(" · $it") }
                    },
                    color = Color.White.copy(alpha = 0.5f),
                    fontSize = 13.sp
                )
            }
        }

        // Info button — independent click target
        IconButton(
            onClick = onInfoClick,
            modifier = Modifier.size(40.dp)
        ) {
            Icon(
                imageVector = Icons.Default.Info,
                contentDescription = "Employee details",
                tint = Color.White.copy(alpha = 0.5f),
                modifier = Modifier.size(22.dp)
            )
        }

        // Enrollment status
        if (employee.faceEmbedding != null) {
            Icon(
                imageVector = Icons.Default.Check,
                contentDescription = "Enrolled",
                tint = Color(0xFF4CAF50),
                modifier = Modifier.size(20.dp)
            )
        }
    }
}

@Composable
private fun EmployeeDetailDialog(
    employee: Employee,
    onDismiss: () -> Unit,
    onEnroll: () -> Unit
) {
    val dateFormat = SimpleDateFormat("MMM d, yyyy 'at' h:mm a", Locale.getDefault())

    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.8f))
            .clickable(onClick = onDismiss),
        contentAlignment = Alignment.Center
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(32.dp)
                .clip(RoundedCornerShape(16.dp))
                .background(Color(0xFF1E1E1E))
                .clickable(onClick = { /* consume */ })
                .padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            EmployeeAvatar(
                profilePictureUrl = employee.profilePictureUrl,
                firstName = employee.firstName,
                lastName = employee.lastName,
                size = 72.dp
            )

            Spacer(modifier = Modifier.height(16.dp))

            // Name
            Text(
                text = employee.displayName ?: employee.fullName,
                color = Color.White,
                fontWeight = FontWeight.Bold,
                fontSize = 22.sp,
                textAlign = TextAlign.Center
            )

            Spacer(modifier = Modifier.height(8.dp))

            // Employee number
            DetailRow("Employee #", employee.employeeNumber)
            employee.department?.let { DetailRow("Department", it) }
            employee.companyName?.let { DetailRow("Company", it) }

            // Face enrollment status
            DetailRow(
                "Face Enrolled",
                if (employee.faceEmbedding != null) "✅ Yes" else "❌ No"
            )
            employee.faceEnrolledAt?.let {
                DetailRow("Enrolled On", dateFormat.format(Date(it)))
            }

            Spacer(modifier = Modifier.height(20.dp))

            // Action buttons
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                OutlinedButton(
                    onClick = onDismiss,
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(8.dp),
                    colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White)
                ) {
                    Text("Close", fontSize = 14.sp)
                }

                Button(
                    onClick = onEnroll,
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(8.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF4CAF50))
                ) {
                    Icon(Icons.Default.Camera, null, Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Enroll Face", fontSize = 14.sp)
                }
            }
        }
    }
}

@Composable
private fun DetailRow(label: String, value: String) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 4.dp),
        horizontalArrangement = Arrangement.SpaceBetween
    ) {
        Text(
            text = label,
            color = Color.White.copy(alpha = 0.5f),
            fontSize = 13.sp
        )
        Text(
            text = value,
            color = Color.White,
            fontSize = 13.sp,
            fontWeight = FontWeight.Medium
        )
    }
}

@Composable
private fun EnrollmentCaptureContent(
    employee: Employee,
    capturedFaces: List<Bitmap>,
    requiredCaptures: Int,
    isSaving: Boolean,
    enrollmentComplete: Boolean,
    message: String?,
    errorMessage: String?,
    hasCameraPermission: Boolean,
    onCaptureFace: (Bitmap) -> Unit,
    onRetake: () -> Unit,
    onSave: () -> Unit,
    onNextEmployee: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(16.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        // Employee info
        Text(
            text = "${employee.employeeNumber} — ${employee.fullName}",
            color = Color.White,
            fontSize = 18.sp,
            fontWeight = FontWeight.Bold
        )
        employee.department?.let {
            Text(
                text = it,
                color = Color.White.copy(alpha = 0.6f),
                fontSize = 14.sp
            )
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Camera preview
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .weight(1f)
                .clip(RoundedCornerShape(12.dp))
                .background(Color.Black)
        ) {
            if (hasCameraPermission) {
                val lifecycleOwner = LocalLifecycleOwner.current
                AndroidView(
                    factory = { ctx ->
                        PreviewView(ctx).also { previewView ->
                            val cameraProviderFuture = ProcessCameraProvider.getInstance(ctx)
                            cameraProviderFuture.addListener({
                                val cameraProvider = cameraProviderFuture.get()
                                val preview = androidx.camera.core.Preview.Builder().build().also {
                                    it.setSurfaceProvider(previewView.surfaceProvider)
                                }
                                val cameraSelector = CameraSelector.DEFAULT_FRONT_CAMERA
                                try {
                                    cameraProvider.unbindAll()
                                    cameraProvider.bindToLifecycle(
                                        lifecycleOwner,
                                        cameraSelector,
                                        preview
                                    )
                                } catch (_: Exception) { }
                            }, ContextCompat.getMainExecutor(ctx))
                        }
                    },
                    modifier = Modifier.fillMaxSize()
                )

                // Capture button
                IconButton(
                    onClick = {
                        // Create a dummy bitmap for now — in production, use ImageCapture
                        val dummyBitmap = Bitmap.createBitmap(112, 112, Bitmap.Config.ARGB_8888)
                        dummyBitmap.eraseColor(android.graphics.Color.WHITE)
                        onCaptureFace(dummyBitmap)
                    },
                    modifier = Modifier
                        .align(Alignment.BottomCenter)
                        .padding(16.dp)
                        .size(64.dp)
                        .clip(CircleShape)
                        .background(Color.White.copy(alpha = 0.3f))
                ) {
                    Icon(
                        imageVector = Icons.Default.Camera,
                        contentDescription = "Capture",
                        tint = Color.White,
                        modifier = Modifier.size(32.dp)
                    )
                }
            } else {
                Box(
                    modifier = Modifier.fillMaxSize(),
                    contentAlignment = Alignment.Center
                ) {
                    Text(
                        text = "Camera permission required",
                        color = Color.White.copy(alpha = 0.6f)
                    )
                }
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        // Face capture progress
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.Center,
            verticalAlignment = Alignment.CenterVertically
        ) {
            for (i in 0 until requiredCaptures) {
                Box(
                    modifier = Modifier
                        .size(12.dp)
                        .clip(CircleShape)
                        .background(
                            if (i < capturedFaces.size) Color(0xFF4CAF50)
                            else Color.White.copy(alpha = 0.3f)
                        )
                )
                if (i < requiredCaptures - 1) {
                    Spacer(modifier = Modifier.width(8.dp))
                }
            }
        }

        Spacer(modifier = Modifier.height(8.dp))

        Text(
            text = "Look straight at the camera and stay still...",
            color = Color.White.copy(alpha = 0.6f),
            fontSize = 13.sp,
            textAlign = TextAlign.Center
        )

        Spacer(modifier = Modifier.height(16.dp))

        // Action buttons
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Button(
                onClick = onRetake,
                modifier = Modifier.weight(1f),
                enabled = capturedFaces.isNotEmpty(),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF757575)),
                shape = RoundedCornerShape(8.dp)
            ) {
                Icon(Icons.Default.Refresh, null, Modifier.size(16.dp))
                Spacer(Modifier.width(4.dp))
                Text("Retake", fontSize = 14.sp)
            }

            Button(
                onClick = {
                    if (enrollmentComplete) onNextEmployee() else onSave()
                },
                modifier = Modifier.weight(1f),
                enabled = capturedFaces.size >= requiredCaptures && !isSaving,
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF4CAF50)),
                shape = RoundedCornerShape(8.dp)
            ) {
                if (isSaving) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(16.dp),
                        color = Color.White,
                        strokeWidth = 2.dp
                    )
                } else {
                    Icon(
                        if (enrollmentComplete) Icons.Default.Check else Icons.Default.Check,
                        null,
                        Modifier.size(16.dp)
                    )
                    Spacer(Modifier.width(4.dp))
                    Text(
                        if (enrollmentComplete) "Next Employee" else "Save & Next",
                        fontSize = 14.sp
                    )
                }
            }
        }

        // Messages
        if (message != null) {
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = message,
                color = Color(0xFF4CAF50),
                fontSize = 14.sp,
                textAlign = TextAlign.Center
            )
        }
        if (errorMessage != null) {
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = errorMessage,
                color = Color(0xFFF44336),
                fontSize = 14.sp,
                textAlign = TextAlign.Center
            )
        }
    }
}

@Composable
private fun PinSetupOverlay(
    pinCode: String,
    error: String?,
    isSettingPin: Boolean,
    pinSetupComplete: Boolean,
    onDigit: (String) -> Unit,
    onDelete: () -> Unit,
    onSave: () -> Unit,
    onSkip: () -> Unit,
    onNext: () -> Unit
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.9f)),
        contentAlignment = Alignment.Center
    ) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            modifier = Modifier.padding(32.dp)
        ) {
            if (pinSetupComplete) {
                Icon(
                    Icons.Default.Check,
                    contentDescription = null,
                    tint = Color(0xFF4CAF50),
                    modifier = Modifier.size(64.dp)
                )
                Spacer(modifier = Modifier.height(16.dp))
                Text(
                    "PIN Set Successfully!",
                    color = Color.White,
                    fontSize = 22.sp,
                    fontWeight = FontWeight.Bold
                )
                Spacer(modifier = Modifier.height(16.dp))
                Button(
                    onClick = onNext,
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF4CAF50))
                ) {
                    Text("Next Employee", color = Color.White)
                }
            } else {
                Text(
                    "Set Your Clock-In PIN",
                    color = Color.White,
                    fontSize = 22.sp,
                    fontWeight = FontWeight.Bold
                )
                Spacer(modifier = Modifier.height(8.dp))
                Text(
                    "Create a 4-6 digit PIN to use when face recognition is unavailable",
                    color = Color.White.copy(alpha = 0.6f),
                    fontSize = 14.sp,
                    textAlign = TextAlign.Center
                )

                Spacer(modifier = Modifier.height(24.dp))

                // PIN dots
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    repeat(6) { index ->
                        Box(
                            modifier = Modifier
                                .size(16.dp)
                                .clip(CircleShape)
                                .background(
                                    if (index < pinCode.length) Color(0xFF4CAF50)
                                    else Color.White.copy(alpha = 0.3f)
                                )
                        )
                    }
                }

                Spacer(modifier = Modifier.height(16.dp))

                if (error != null) {
                    Text(error, color = Color(0xFFF44336), fontSize = 14.sp)
                    Spacer(modifier = Modifier.height(8.dp))
                }

                // PIN pad
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    listOf(
                        listOf("1", "2", "3"),
                        listOf("4", "5", "6"),
                        listOf("7", "8", "9"),
                        listOf("", "0", "⌫")
                    ).forEach { row ->
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            row.forEach { label ->
                                if (label.isEmpty()) {
                                    Spacer(modifier = Modifier.size(64.dp))
                                } else if (label == "⌫") {
                                    Box(
                                        modifier = Modifier
                                            .size(64.dp)
                                            .clip(CircleShape)
                                            .background(Color.White.copy(alpha = 0.1f))
                                            .clickable(onClick = onDelete),
                                        contentAlignment = Alignment.Center
                                    ) {
                                        Text(label, color = Color.White, fontSize = 22.sp)
                                    }
                                } else {
                                    Box(
                                        modifier = Modifier
                                            .size(64.dp)
                                            .clip(CircleShape)
                                            .background(Color.White.copy(alpha = 0.15f))
                                            .clickable(onClick = { onDigit(label) }),
                                        contentAlignment = Alignment.Center
                                    ) {
                                        Text(label, color = Color.White, fontSize = 24.sp, fontWeight = FontWeight.Medium)
                                    }
                                }
                            }
                        }
                    }
                }

                Spacer(modifier = Modifier.height(16.dp))

                Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    OutlinedButton(
                        onClick = onSkip,
                        colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White.copy(alpha = 0.6f))
                    ) {
                        Text("Skip", fontSize = 14.sp)
                    }
                    Button(
                        onClick = onSave,
                        enabled = pinCode.length >= 4 && !isSettingPin,
                        colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF4CAF50))
                    ) {
                        if (isSettingPin) {
                            CircularProgressIndicator(modifier = Modifier.size(16.dp), color = Color.White, strokeWidth = 2.dp)
                        } else {
                            Text("Save PIN", color = Color.White, fontSize = 14.sp)
                        }
                    }
                }
            }
        }
    }
}
