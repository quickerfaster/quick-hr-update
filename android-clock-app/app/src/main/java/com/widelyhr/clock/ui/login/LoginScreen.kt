package com.widelyhr.clock.ui.login

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Fingerprint
import androidx.compose.material.icons.filled.QrCodeScanner
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.fragment.app.FragmentActivity
import androidx.hilt.navigation.compose.hiltViewModel
import com.widelyhr.clock.ui.components.QrScannerView
import com.widelyhr.clock.ui.theme.ClockColors
import com.widelyhr.clock.util.BiometricHelper

@Composable
fun LoginScreen(
    viewModel: LoginViewModel = hiltViewModel()
) {
    val uiState by viewModel.uiState.collectAsState()

    if (uiState.showQrScanner) {
        QrScannerView(
            onScanned = { viewModel.onQrCodeScanned(it) },
            onDismiss = { viewModel.toggleQrScanner() }
        )
        return
    }

    if (uiState.showBiometricSetup) {
        val activity = LocalContext.current as FragmentActivity
        BiometricSetupScreen(
            activity = activity,
            onEnable = {
                BiometricHelper.showBiometricEnrollmentPrompt(activity) { result ->
                    when (result) {
                        is BiometricHelper.BiometricResult.Success -> viewModel.enableBiometric()
                        is BiometricHelper.BiometricResult.Error -> {
                            // Failed, skip to PIN
                            viewModel.skipBiometric()
                        }
                        is BiometricHelper.BiometricResult.Failed -> viewModel.skipBiometric()
                    }
                }
            },
            onSkip = { viewModel.skipBiometric() }
        )
        return
    }

    if (uiState.showPinSetup) {
        PinSetupScreen(
            pinEntry = uiState.pinEntry,
            pinError = uiState.pinError,
            onDigitEntered = { viewModel.onPinDigitEntered(it) },
            onBackspace = { viewModel.onPinBackspace() },
            onConfirm = { viewModel.confirmPin() }
        )
        return
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .statusBarsPadding()
            .imePadding()
            .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        // Logo
        Text(
            text = "\uD83C\uDFE2",
            fontSize = 48.sp
        )
        Spacer(modifier = Modifier.height(8.dp))

        Text(
            text = "WidelyHR Clock",
            style = MaterialTheme.typography.headlineMedium,
            fontWeight = FontWeight.Bold,
            color = MaterialTheme.colorScheme.primary
        )
        Spacer(modifier = Modifier.height(32.dp))

        // Server URL
        OutlinedTextField(
            value = uiState.serverUrl,
            onValueChange = { viewModel.updateServerUrl(it) },
            label = { Text("Server URL") },
            placeholder = { Text("https://agriwatts-demo.quickerfaster.com") },
            modifier = Modifier.fillMaxWidth(),
            singleLine = true,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
            trailingIcon = {
                IconButton(onClick = { viewModel.toggleQrScanner() }) {
                    Icon(Icons.Default.QrCodeScanner, contentDescription = "Scan QR Code")
                }
            }
        )

        Spacer(modifier = Modifier.height(16.dp))

        // Email
        OutlinedTextField(
            value = uiState.email,
            onValueChange = { viewModel.updateEmail(it) },
            label = { Text("Email") },
            placeholder = { Text("employee@company.com") },
            modifier = Modifier.fillMaxWidth(),
            singleLine = true,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email)
        )

        Spacer(modifier = Modifier.height(12.dp))

        // Password
        var passwordVisible by remember { mutableStateOf(false) }
        OutlinedTextField(
            value = uiState.password,
            onValueChange = { viewModel.updatePassword(it) },
            label = { Text("Password") },
            placeholder = { Text("Your password") },
            modifier = Modifier.fillMaxWidth(),
            singleLine = true,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
            visualTransformation = if (passwordVisible) VisualTransformation.None else PasswordVisualTransformation(),
            trailingIcon = {
                IconButton(onClick = { passwordVisible = !passwordVisible }) {
                    Icon(
                        if (passwordVisible) Icons.Default.VisibilityOff else Icons.Default.Visibility,
                        contentDescription = "Toggle password visibility"
                    )
                }
            }
        )

        // Error message
        if (uiState.error != null) {
            Spacer(modifier = Modifier.height(12.dp))
            Text(
                text = uiState.error!!,
                color = MaterialTheme.colorScheme.error,
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth()
            )
        }

        Spacer(modifier = Modifier.height(24.dp))

        // Login button
        Button(
            onClick = { viewModel.login() },
            modifier = Modifier
                .fillMaxWidth()
                .height(50.dp),
            enabled = !uiState.isLoading,
            shape = RoundedCornerShape(12.dp)
        ) {
            if (uiState.isLoading) {
                CircularProgressIndicator(
                    modifier = Modifier.size(24.dp),
                    color = MaterialTheme.colorScheme.onPrimary
                )
            } else {
                Text("Login", fontSize = 16.sp, fontWeight = FontWeight.SemiBold)
            }
        }

        Spacer(modifier = Modifier.height(16.dp))

        Text(
            text = "Forgot password? Contact HR",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
    }
}

@Composable
fun BiometricSetupScreen(
    activity: FragmentActivity,
    onEnable: () -> Unit,
    onSkip: () -> Unit
) {
    val canUseBiometric = remember { BiometricHelper.canAuthenticate(activity) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Icon(
            imageVector = Icons.Default.Fingerprint,
            contentDescription = null,
            modifier = Modifier.size(64.dp),
            tint = MaterialTheme.colorScheme.primary
        )
        Spacer(modifier = Modifier.height(16.dp))

        Text(
            text = "Quick Unlock",
            style = MaterialTheme.typography.headlineSmall,
            fontWeight = FontWeight.Bold
        )
        Spacer(modifier = Modifier.height(12.dp))

        Text(
            text = if (canUseBiometric)
                "Use your fingerprint or face to unlock the app without typing your password"
            else
                "Biometric unlock is not available on this device. You'll use your PIN instead.",
            textAlign = TextAlign.Center,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(horizontal = 16.dp)
        )

        Spacer(modifier = Modifier.height(32.dp))

        if (canUseBiometric) {
            Button(
                onClick = onEnable,
                modifier = Modifier
                    .fillMaxWidth()
                    .height(50.dp),
                shape = RoundedCornerShape(12.dp)
            ) {
                Icon(Icons.Default.Fingerprint, contentDescription = null)
                Spacer(modifier = Modifier.width(8.dp))
                Text("Enable Biometric")
            }
        }

        Spacer(modifier = Modifier.height(12.dp))

        TextButton(onClick = onSkip) {
            Text("Skip")
        }
    }
}

@Composable
fun BiometricUnlockScreen(
    onUnlocked: () -> Unit,
    onUsePin: () -> Unit,
    activity: FragmentActivity
) {
    var showPinFallback by remember { mutableStateOf(false) }
    var pinEntry by remember { mutableStateOf("") }
    var pinError by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(Unit) {
        BiometricHelper.showBiometricPrompt(
            activity = activity,
            title = "Unlock WidelyHR Clock",
            subtitle = "Use your fingerprint or face",
            negativeButtonText = "Use PIN",
            onResult = { result ->
                when (result) {
                    is BiometricHelper.BiometricResult.Success -> onUnlocked()
                    is BiometricHelper.BiometricResult.Failed -> showPinFallback = true
                    is BiometricHelper.BiometricResult.Error -> {
                        pinError = result.message
                        showPinFallback = true
                    }
                }
            }
        )
    }

    if (showPinFallback) {
        // PIN fallback screen
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(32.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center
        ) {
            Text(text = "\uD83D\uDD12", fontSize = 48.sp)
            Spacer(modifier = Modifier.height(12.dp))
            Text("Enter PIN to Unlock", style = MaterialTheme.typography.titleMedium)

            Spacer(modifier = Modifier.height(16.dp))

            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                repeat(4) { index ->
                    Box(
                        modifier = Modifier
                            .size(20.dp)
                            .background(
                                if (index < pinEntry.length) MaterialTheme.colorScheme.primary
                                else MaterialTheme.colorScheme.surfaceVariant,
                                RoundedCornerShape(50)
                            )
                    )
                }
            }

            if (pinError != null) {
                Spacer(modifier = Modifier.height(8.dp))
                Text(pinError!!, color = MaterialTheme.colorScheme.error)
            }

            Spacer(modifier = Modifier.height(20.dp))

            // Keypad
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                for (row in listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"))) {
                    Row(
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        row.forEach { digit ->
                            OutlinedButton(
                                onClick = {
                                    if (pinEntry.length < 4) {
                                        pinEntry += digit
                                        if (pinEntry.length == 4) {
                                            // Verify PIN
                                            // Let MainActivity/ViewModel handle this
                                        }
                                    }
                                },
                                modifier = Modifier.weight(1f).height(52.dp),
                                shape = RoundedCornerShape(12.dp)
                            ) { Text(digit, fontSize = 20.sp) }
                        }
                    }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    OutlinedButton(
                        onClick = { showPinFallback = false },
                        modifier = Modifier.weight(1f)
                    ) { Text("Back") }
                    OutlinedButton(
                        onClick = { if (pinEntry.isNotEmpty()) pinEntry = pinEntry.dropLast(1) },
                        modifier = Modifier.weight(1f).height(52.dp),
                        shape = RoundedCornerShape(12.dp)
                    ) { Text("\u232B") }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PinSetupScreen(
    pinEntry: String,
    pinError: String?,
    onDigitEntered: (String) -> Unit,
    onBackspace: () -> Unit,
    onConfirm: () -> Unit
) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(32.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(text = "\uD83D\uDD12", fontSize = 48.sp)
        Spacer(modifier = Modifier.height(16.dp))

        Text(
            text = "Set Your PIN",
            style = MaterialTheme.typography.headlineSmall,
            fontWeight = FontWeight.Bold
        )

        Spacer(modifier = Modifier.height(8.dp))

        Text(
            text = "Create a 4-digit PIN for clock-in verification",
            textAlign = TextAlign.Center,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )

        Spacer(modifier = Modifier.height(24.dp))

        // PIN dots
        Row(
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            repeat(4) { index ->
                Box(
                    modifier = Modifier
                        .size(20.dp)
                        .background(
                            color = if (index < pinEntry.length)
                                MaterialTheme.colorScheme.primary
                            else
                                MaterialTheme.colorScheme.surfaceVariant,
                            shape = RoundedCornerShape(50)
                        )
                )
            }
        }

        if (pinError != null) {
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = pinError,
                color = MaterialTheme.colorScheme.error,
                style = MaterialTheme.typography.bodySmall
            )
        }

        Spacer(modifier = Modifier.height(24.dp))

        // Keypad
        Column(
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            for (row in listOf(listOf("1", "2", "3"), listOf("4", "5", "6"), listOf("7", "8", "9"))) {
                Row(
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    row.forEach { digit ->
                        OutlinedButton(
                            onClick = { onDigitEntered(digit) },
                            modifier = Modifier
                                .weight(1f)
                                .height(56.dp),
                            shape = RoundedCornerShape(12.dp)
                        ) {
                            Text(digit, fontSize = 20.sp, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }

            // Last row: 0 + backspace + confirm
            Row(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxWidth()
            ) {
                Spacer(modifier = Modifier.weight(1f))

                OutlinedButton(
                    onClick = onBackspace,
                    modifier = Modifier
                        .weight(1f)
                        .height(56.dp),
                    shape = RoundedCornerShape(12.dp)
                ) {
                    Text("\u232B", fontSize = 20.sp)
                }

                Button(
                    onClick = onConfirm,
                    modifier = Modifier
                        .weight(1f)
                        .height(56.dp),
                    shape = RoundedCornerShape(12.dp),
                    enabled = pinEntry.length == 4
                ) {
                    Text("Set", fontSize = 16.sp)
                }
            }
        }
    }
}
