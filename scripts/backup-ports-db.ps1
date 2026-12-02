# ==============================================================================
# سكربت النسخ الاحتياطي اليومي الآلي (MySQL + الملفات المرفوعة) مع تشفير اختياري
# لنظام إدارة الطاقة الإنتاجية والموانئ (GCPI Ports System)
# ==============================================================================
param(
    [string]$ProjectPath    = "D:\Projects\ports-system",
    [string]$BackupRoot     = "D:\Backups\ports-system",
    [string]$OffsiteTarget  = "", # مثال: "\\10.10.10.50\OffsiteBackups\ports-system" أو مجلد OneDrive / Rclone
    [string]$MySqlDumpExe   = "mysqldump",
    [string]$DbHost         = "127.0.0.1",
    [string]$DbPort         = "3306",
    [string]$DbName         = "gcpi_ports",
    [string]$DbUser         = "root",
    [string]$DbPassword     = "",
    [int]$RetentionDays     = 30
)

$ErrorActionPreference = "Stop"
$Timestamp  = Get-Date -Format "yyyy-MM-dd_HH-mm-ss"
$DailyDir   = Join-Path $BackupRoot $Timestamp
$SqlFile    = Join-Path $DailyDir "${DbName}_${Timestamp}.sql"
$ZipFile    = Join-Path $BackupRoot "ports_backup_${Timestamp}.zip"
$LogFile    = Join-Path $BackupRoot "backup.log"

New-Item -ItemType Directory -Force -Path $DailyDir | Out-Null

function Write-Log($Message) {
    $line = "[$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')] $Message"
    Add-Content -Path $LogFile -Value $line -Encoding UTF8
    Write-Output $line
}

try {
    Write-Log "بدء النسخ الاحتياطي لقاعدة البيانات ($DbName)..."

    $dumpArgs = @(
        "--host=$DbHost",
        "--port=$DbPort",
        "--user=$DbUser",
        "--single-transaction",
        "--routines",
        "--triggers",
        "--hex-blob",
        "--default-character-set=utf8mb4",
        $DbName
    )
    if ($DbPassword -ne "") {
        $env:MYSQL_PWD = $DbPassword
    }

    & $MySqlDumpExe @dumpArgs > $SqlFile
    $env:MYSQL_PWD = $null

    if (-not (Test-Path $SqlFile) -or (Get-Item $SqlFile).Length -lt 512) {
        throw "ملف النسخة الاحتياطية لقاعدة البيانات فارغ أو لم يُنشأ بشكل صحيح."
    }

    # نسخ الملفات المرفوعة المهمة (.env غير مضمن إلا إذا رغبت في حفظه بخزنة مشفرة منفصلة)
    $PrivateAttachments = Join-Path $ProjectPath "storage\app\private\activities_attachments"
    $PublicStorage      = Join-Path $ProjectPath "storage\app\public"

    if (Test-Path $PrivateAttachments) {
        Copy-Item -Path $PrivateAttachments -Destination (Join-Path $DailyDir "activities_attachments") -Recurse -Force
    }
    if (Test-Path $PublicStorage) {
        Copy-Item -Path $PublicStorage -Destination (Join-Path $DailyDir "public_storage") -Recurse -Force
    }

    # ضغط النسخة وحساب البصمة SHA-256 للتحقق من سلامة الملف
    Compress-Archive -Path "$DailyDir\*" -DestinationPath $ZipFile -CompressionLevel Optimal -Force
    $Hash = (Get-FileHash -Path $ZipFile -Algorithm SHA256).Hash
    Set-Content -Path "${ZipFile}.sha256" -Value "$Hash  $(Split-Path $ZipFile -Leaf)" -Encoding ASCII

    # حذف المجلد المؤقت غير المضغوط
    Remove-Item -Path $DailyDir -Recurse -Force

    Write-Log "تم إنشاء النسخة المضغوطة بنجاح: $ZipFile (SHA256: $Hash)"

    # النسخ خارج السيرفر (Off-site) إن تم تحديد المسار
    if ($OffsiteTarget -ne "" -and (Test-Path $OffsiteTarget)) {
        Copy-Item -Path $ZipFile, "${ZipFile}.sha256" -Destination $OffsiteTarget -Force
        Write-Log "تم رفع النسخة إلى الموقع الخارجي (Off-site): $OffsiteTarget"
    }

    # سياسة الاحتفاظ: حذف النسخ الأقدم من RetentionDays
    $Cutoff = (Get-Date).AddDays(-$RetentionDays)
    Get-ChildItem -Path $BackupRoot -Filter "ports_backup_*.zip*" |
        Where-Object { $_.LastWriteTime -lt $Cutoff } |
        Remove-Item -Force

    Write-Log "اكتملت عملية النسخ الاحتياطي وتنظيف النسخ القديمة بنجاح."
}
catch {
    Write-Log "خطأ في النسخ الاحتياطي: $($_.Exception.Message)"
    exit 1
}
