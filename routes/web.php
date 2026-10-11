<?php

use App\Domain\Access;
use App\Domain\Reporting;
use App\Http\Controllers\ActionController;
use App\Http\Controllers\PrintController;
use App\Http\Middleware\ActiveUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/dashboard');
Route::middleware(['auth', ActiveUser::class])->group(function () {
    Route::post('/actions/{action}/{id?}', ActionController::class)->whereNumber('id')->name('operation');
});
Route::middleware(['auth', ActiveUser::class])->group(function () {
    Route::get('/print/{kind}/{id}', PrintController::class)->whereNumber('id');
    Route::get('/reports/export', function () {
        Access::require(auth()->user(), 'reports');
        $f = Reporting::filters();
        $r = Reporting::financial($f['start'], $f['end']);

        return response()->streamDownload(function () use ($r, $f) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [__('Posting dates'), $f['from'], $f['to']], ',', '"', '');
            fputcsv($out, array_map('__', ['Method', 'Gross minor units', 'Refund minor units', 'Net minor units']), ',', '"', '');
            foreach ($r['methods'] as $row) {
                fputcsv($out, array_map([Reporting::class, 'safeCsv'], $row), ',', '"', '');
            }fclose($out);
        }, 'collections.csv', ['Content-Type' => 'text/csv']);
    });
    Route::get('/staff/{employee}/{section}', function (int $employee, string $section) {
        Access::ownEmployee(auth()->user(), $employee);
        abort_unless(in_array($section, ['attendance', 'schedule']), 404);
        $table = $section === 'attendance' ? 'attendance_intervals' : 'schedule_entries';
        $q = DB::table($table)->where('employee_id', $employee);
        if ($section === 'schedule' && ! auth()->user()->canDo('schedule')) {
            $q->where('status', 'published');
        }

        return $q->get();
    });
});
Route::get('/language/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['ar', 'en']), 404);
    session(['locale' => $locale]);

    return redirect(auth()->check() ? '/admin/dashboard' : '/admin/login');
})->name('language');
