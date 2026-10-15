<?php

use App\Domain\Access;
use App\Domain\CommerceReporting;
use App\Domain\Reporting;
use App\Http\Controllers\ActionController;
use App\Http\Controllers\CommercePrintController;
use App\Http\Controllers\PrintController;
use App\Http\Middleware\ActiveUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/dashboard');
Route::middleware(['auth', ActiveUser::class])->group(function () {
    Route::post('/actions/{action}/{id?}', ActionController::class)->whereNumber('id')->name('operation');
});
Route::middleware(['auth', ActiveUser::class])->group(function () {
    Route::get('/commerce/print/{kind}/{id}', CommercePrintController::class)->whereNumber('id')->name('commerce.print');
    Route::get('/print/{kind}/{id}', PrintController::class)->whereNumber('id');
    Route::get('/commerce/export', function () {
        Access::require(auth()->user(), 'reports');
        $filters = Reporting::filters();
        $data = CommerceReporting::data($filters['start'], $filters['end']);

        return response()->streamDownload(function () use ($data, $filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [__('Posting dates'), $filters['from'], $filters['to']], ',', '"', '');
            fputcsv($out, [__('Metric'), __('Amount (minor units)')], ',', '"', '');
            foreach ($data['metrics'] as $label => $amount) {
                fputcsv($out, [Reporting::safeCsv(__($label)), $amount], ',', '"', '');
            }
            fputcsv($out, [__('Item code'), __('Item name'), __('Stock unit'), __('Quantity (thousandths)'), __('Stock value (minor units)')], ',', '"', '');
            foreach ($data['stock'] as $item) {
                fputcsv($out, array_map([Reporting::class, 'safeCsv'], [$item->code, $item->name, $item->unit, $item->quantity, $item->stock_value]), ',', '"', '');
            }
            fputcsv($out, array_map('__', ['Document type', 'Reference', 'Charge (minor units)', 'Net paid (minor units)', 'Balance due (minor units)', 'Refunds due (minor units)']), ',', '"', '');
            foreach ($data['documents'] as $document) {
                fputcsv($out, array_map([Reporting::class, 'safeCsv'], [__($document['kind'] === 'sale' ? 'Product sales' : 'Purchasing'), $document['reference'], $document['charge'], $document['net_paid'], $document['due'], $document['refund_due']]), ',', '"', '');
            }
            fputcsv($out, array_map('__', ['Document type', 'Cashier', 'Method', 'Session', 'Gross minor units', 'Refund minor units', 'Net minor units']), ',', '"', '');
            foreach ($data['money'] as $row) {
                fputcsv($out, array_map([Reporting::class, 'safeCsv'], [__($row->kind === 'sale' ? 'Product sales' : 'Purchasing'), $row->cashier, $row->method, $row->session, (int) $row->gross, (int) $row->refunds, (int) $row->net]), ',', '"', '');
            }
            fclose($out);
        }, 'inventory-commerce.csv', ['Content-Type' => 'text/csv']);
    })->name('commerce.export');
    Route::get('/commerce/settlements/export', function () {
        Access::require(auth()->user(), 'reports');
        $filters = Reporting::filters();

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [__('Posting dates'), $filters['from'], $filters['to']], ',', '"', '');
            fputcsv($out, array_map('__', ['Reference', 'Document type', 'Document ID', 'Posted', 'Cashier', 'Method', 'Session', 'Direction', 'Amount (minor units)', 'External reference']), ',', '"', '');
            $records = CommerceReporting::settlements($filters['start'], $filters['end'])->select('s.*', 'u.name as cashier', 'p.name as method', 'c.reference as session')->orderBy('s.posted_at')->orderBy('s.id')->cursor();
            foreach ($records as $row) {
                fputcsv($out, array_map([Reporting::class, 'safeCsv'], [$row->reference, __($row->document_type === 'sale' ? 'Product sales' : 'Purchasing'), $row->document_id, $row->posted_at.' UTC', $row->cashier, $row->method, $row->session, $row->direction, $row->amount, $row->external_reference]), ',', '"', '');
            }
            fclose($out);
        }, 'commerce-settlements.csv', ['Content-Type' => 'text/csv']);
    })->name('commerce.settlements.export');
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
