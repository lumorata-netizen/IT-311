<<<<<<< HEAD
$ErrorActionPreference = 'Stop'

$php = 'C:\xampp\php\php.exe'
if (-not (Test-Path $php)) {
    throw "XAMPP PHP was not found at $php."
}

$fullName = Read-Host 'Admin full name'
$email = Read-Host 'Admin email'
$securePassword = Read-Host 'Admin password (minimum 12 characters)' -AsSecureString

if ($securePassword.Length -lt 12) {
    throw 'The password must be at least 12 characters.'
}

$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
    $env:HOTEL_MANAGER_ADMIN_NAME = $fullName
    $env:HOTEL_MANAGER_ADMIN_EMAIL = $email
    $env:HOTEL_MANAGER_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)

    & $php (Join-Path $PSScriptRoot 'create_admin.php')
    if ($LASTEXITCODE -ne 0) {
        throw 'Admin account setup failed.'
    }
}
finally {
    Remove-Item Env:HOTEL_MANAGER_ADMIN_NAME -ErrorAction SilentlyContinue
    Remove-Item Env:HOTEL_MANAGER_ADMIN_EMAIL -ErrorAction SilentlyContinue
    Remove-Item Env:HOTEL_MANAGER_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
=======
$ErrorActionPreference = 'Stop'

$php = 'C:\xampp\php\php.exe'
if (-not (Test-Path $php)) {
    throw "XAMPP PHP was not found at $php."
}

$fullName = Read-Host 'Admin full name'
$email = Read-Host 'Admin email'
$securePassword = Read-Host 'Admin password (minimum 12 characters)' -AsSecureString

if ($securePassword.Length -lt 12) {
    throw 'The password must be at least 12 characters.'
}

$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
    $env:HOTEL_MANAGER_ADMIN_NAME = $fullName
    $env:HOTEL_MANAGER_ADMIN_EMAIL = $email
    $env:HOTEL_MANAGER_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)

    & $php (Join-Path $PSScriptRoot 'create_admin.php')
    if ($LASTEXITCODE -ne 0) {
        throw 'Admin account setup failed.'
    }
}
finally {
    Remove-Item Env:HOTEL_MANAGER_ADMIN_NAME -ErrorAction SilentlyContinue
    Remove-Item Env:HOTEL_MANAGER_ADMIN_EMAIL -ErrorAction SilentlyContinue
    Remove-Item Env:HOTEL_MANAGER_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
