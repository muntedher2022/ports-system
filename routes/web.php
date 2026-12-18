<?php

use App\Http\Controllers\ReportPdfController;
use Illuminate\Support\Facades\Route;

// ─── البوابة الإخبارية والواجهة الأمامية الرسمية (Front-end) ───
Route::get('/', [\App\Http\Controllers\NewsController::class, 'index'])->name('news.index');
Route::get('/news/live-pulse', [\App\Http\Controllers\NewsController::class, 'livePulse'])
    ->middleware('throttle:60,1')
    ->name('news.pulse');
Route::get('/news/{activity}', [\App\Http\Controllers\NewsController::class, 'show'])->name('news.show');

// توجيه إضافي متوافق للمسار القديم
Route::get('/activities', fn () => redirect()->route('news.index'));
Route::get('/activities/{activity}', fn ($activity) => redirect()->route('news.show', ['activity' => $activity]));

Route::get('/login', fn () => redirect()->to('/ports/admin/login'))->name('login');

Route::middleware(['auth', 'throttle:30,1'])->prefix('admin/reports')->name('admin.reports.')->group(function () {
    Route::get('total-revenue-matrix/pdf', [ReportPdfController::class, 'exportTotalRevenueMatrix'])->name('total-revenue-matrix.pdf');
    Route::get('total-cumulative-capacity/pdf', [ReportPdfController::class, 'exportTotalCumulativeCapacity'])->name('total-cumulative-capacity.pdf');
    Route::get('capacity-comparison/pdf', [ReportPdfController::class, 'exportCapacityComparison'])->name('capacity-comparison.pdf');
    Route::get('revenue-comparison/pdf', [ReportPdfController::class, 'exportRevenueComparison'])->name('revenue-comparison.pdf');
    Route::get('multi-year-comparison/pdf', [ReportPdfController::class, 'exportMultiYearComparison'])->name('multi-year-comparison.pdf');
    Route::get('standard-deviation/pdf', [ReportPdfController::class, 'exportStandardDeviation'])->name('standard-deviation.pdf');

    Route::get('daily-vessel-traffic/preview', [ReportPdfController::class, 'previewDailyVesselTraffic'])->name('daily-vessel-traffic.preview');
    Route::get('daily-vessel-traffic/pdf', [ReportPdfController::class, 'exportDailyVesselTrafficPdf'])->name('daily-vessel-traffic.pdf');

    // تصدير Excel
    Route::get('monthly-port-records/excel', [\App\Http\Controllers\ReportExcelController::class, 'exportMonthlyPortRecords'])->name('monthly-port-records.excel');
    Route::get('revenue-records/excel', [\App\Http\Controllers\ReportExcelController::class, 'exportRevenueRecords'])->name('revenue-records.excel');
    Route::get('daily-vessel-traffic/excel', [\App\Http\Controllers\ReportExcelController::class, 'exportDailyVesselTraffic'])->name('daily-vessel-traffic.excel');
});

// ─── مسارات الحاويات المتخلفة والخطرة ───
Route::middleware(['auth'])->prefix('admin/containers')->name('admin.containers.')->group(function () {
    Route::get('export-excel', [\App\Http\Controllers\ReportExcelController::class, 'exportContainerStatus'])->name('export-excel');
    Route::get('export-detailed-excel', [\App\Http\Controllers\ReportExcelController::class, 'exportContainerItemsDetailed'])->name('export-detailed-excel');
});

// ─── مسارات المواد والبضائع المتخلفة والخطرة ───
Route::middleware(['auth'])->prefix('admin/cargo-status')->name('admin.cargo-status.')->group(function () {
    Route::get('export-excel', [\App\Http\Controllers\ReportExcelController::class, 'exportCargoStatus'])->name('export');
});

// ─── تحميل قوالب Excel (متوافق مع Chrome وEdge وكل المتصفحات) ───
Route::middleware(['auth'])->prefix('admin/templates')->name('admin.templates.')->group(function () {
    Route::get('port-records', function () {
        return response()->download(public_path('templates/port_records_template.xlsx'), 'قالب_البيانات_التشغيلية.xlsx');
    })->name('port-records');

    Route::get('revenue-records', function () {
        return response()->download(public_path('templates/revenue_records_template.xlsx'), 'قالب_بيانات_الإيراد.xlsx');
    })->name('revenue-records');
});

// ─── مسارات الكتب والمذكرات الرسمية (الإيراد، الطاقة، موقف الحاويات، موقف البضائع) ───
Route::middleware(['auth', 'throttle:30,1'])->prefix('admin/official-letters')->name('admin.official-letters.')->group(function () {
    Route::get('{type}/preview', [\App\Http\Controllers\OfficialLetterController::class, 'preview'])->name('preview');
    Route::get('{type}/docx', [\App\Http\Controllers\OfficialLetterController::class, 'downloadDocx'])->name('docx');
});

// المرفقات المحمية للأنشطة
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/attachments/{attachment}/stream', [\App\Http\Controllers\ProtectedAttachmentController::class, 'stream'])
        ->name('attachments.stream');
    Route::get('/attachments/{attachment}/download', [\App\Http\Controllers\ProtectedAttachmentController::class, 'download'])
        ->name('attachments.download');
});

// تقارير الأنشطة PDF
Route::middleware(['web', 'auth', 'throttle:20,1'])->group(function () {
    Route::get('/reports/periodic-pdf', [\App\Http\Controllers\ActivityReportController::class, 'generatePeriodicPdf'])
        ->name('reports.periodic.pdf');

    Route::get('/activities-pdf/{activity}', [\App\Http\Controllers\ActivityReportController::class, 'generateSingleActivityPdf'])
        ->name('activities.single.pdf');
});



// مسارات تفعيل التراخيص والتحقق والـ OTP (مع حماية معدل الطلبات وحماية إعادة الضبط من عبث الشبكة)
Route::middleware('throttle:20,1')->group(function () {
    Route::match(['get', 'post'], '/api/license/status', [\App\Licensing\LicenseController::class, 'status']);
    Route::post('/api/license/activate', [\App\Licensing\LicenseController::class, 'activate']);
    Route::post('/api/license/request-activation', [\App\Licensing\LicenseController::class, 'requestActivation']);
    Route::get('/api/license/request-status', [\App\Licensing\LicenseController::class, 'checkActivationRequest']);
    Route::post('/api/license/request-otp-phone', [\App\Licensing\LicenseController::class, 'requestPhoneOtp']);
    Route::post('/api/license/verify-otp-phone', [\App\Licensing\LicenseController::class, 'verifyPhoneOtp']);
    Route::match(['get', 'post'], '/api/license/reset', [\App\Licensing\LicenseController::class, 'reset']);
    Route::match(['get', 'post'], '/api/license/deactivate', [\App\Licensing\LicenseController::class, 'reset']);
    Route::match(['get', 'post'], '/license/reset', [\App\Licensing\LicenseController::class, 'reset']);
});
