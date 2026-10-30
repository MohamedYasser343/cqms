<?php

namespace App\Http\Controllers;

use App\Domain\Administration;
use App\Domain\Attendance;
use App\Domain\Corrections;
use App\Domain\DailyOperations;
use App\Domain\Inventory;
use App\Domain\Money;
use App\Domain\Operations;
use App\Domain\ProductSales;
use App\Domain\Purchasing;
use App\Domain\Staffing;
use App\Filament\Pages\Customers;
use App\Filament\Pages\Overview;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ActionController
{
    public function __invoke(Request $request, string $action, ?int $id = null): mixed
    {
        $op = new Operations($request->user());
        $staff = new Staffing($request->user());
        $admin = new Administration($request->user());
        $corrections = new Corrections($request->user());
        $inventory = new Inventory($request->user());
        $purchasing = new Purchasing($request->user());
        $sales = new ProductSales($request->user());
        $data = $request->except(['_token', 'return_to', '_operation', '_record']);
        foreach (['allocations', 'lines', 'line', 'employee_ids', 'dates', 'ids', 'checkout'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                try {
                    $data[$field] = json_decode($data[$field], true, 512, JSON_THROW_ON_ERROR);
                } catch (\Throwable) {
                    throw ValidationException::withMessages([$field => __('Invalid submitted data.')]);
                }
            }
        }
        $precision = (int) DB::table('settings')->where('key', 'precision')->value('value');
        $data = Money::decode($data, $precision);
        if ($action === 'product-sale') {
            validator($data, ['collect_now' => 'sometimes|in:0,1,2'])->validate();
            if (! in_array((string) ($data['collect_now'] ?? '0'), ['1', '2'], true)) {
                unset($data['checkout']);
            }
            if (isset($data['checkout'])) {
                $data['checkout']['full'] = (string) $data['collect_now'] === '1';
            }
            unset($data['collect_now']);
        }
        foreach (['deposit_display' => 'deposit_value', 'revised_deposit_display' => 'deposit_value'] as $display => $stored) {
            if (isset($data[$display])) {
                $data[$stored] = Money::parse((string) $data[$display], ($data['deposit_kind'] ?? 'fixed') === 'percent' ? 2 : $precision);
                unset($data[$display]);
            }
        }
        if (isset($data['allocations']) && is_array($data['allocations'])) {
            $data['allocations'] = array_filter($data['allocations'], fn ($v) => $v !== null && $v !== '' && (string) $v !== '0');
            if (! $data['allocations'] && $action === 'payment') {
                unset($data['allocations']);
            }
        }
        if (isset($data['line']) && empty($data['line']['service_id'])) {
            unset($data['line']);
        }
        try {
            $result = match ($action) {
                'service-order' => (new DailyOperations($request->user()))->serviceOrder($data),
                'quick-purchase' => (new DailyOperations($request->user()))->purchase($data),
                'finish-service' => (new DailyOperations($request->user()))->finishService($id, $data),
                'stock-item' => $inventory->item($data, $id),
                'stock-count','stock-adjust' => $inventory->adjust($id, $data),
                'materials' => $inventory->consumeMany($id, $data),
                'material-consume' => $inventory->consume($id, $data),
                'material-return' => $inventory->returnMaterial($id, $data),
                'supplier' => $purchasing->supplier($data, $id),
                'purchase' => $purchasing->create($data),
                'purchase-receive' => $purchasing->receive($id, $data),
                'purchase-return' => $purchasing->returnGoods($id, $data),
                'supplier-pay' => $purchasing->pay($id, $data),
                'supplier-refund' => $purchasing->refund($id, $data),
                'product-sale' => $sales->create($data),
                'product-collect' => $sales->collect($id, $data),
                'product-return' => $sales->returnGoods($id, $data),
                'product-refund' => $sales->refund($id, $data),
                'edit-draft' => $op->editDraft($id, $data),'link-customer' => $op->linkCustomer($id, $data),'financial-request' => $corrections->request($id, $data),'financial-approve' => $corrections->review($id, 'approve', $data),'financial-reject' => $corrections->review($id, 'reject', $data),'correction-note' => $corrections->note($id, $data),'note-approve' => $corrections->reviewNote($id, 'approve', $data),'note-reject' => $corrections->reviewNote($id, 'reject', $data),
                'service' => $op->service($data, $id), 'customer' => $op->customer($data), 'draft' => $op->draft($data), 'issue' => $op->issue($id, $data), 'revise' => $op->revise($id, $data), 'assign' => $op->assign($id, ! empty($data['employee_id']) ? (int) $data['employee_id'] : null, $data['reason'] ?? ''),
                'start','complete' => $op->work($id, $action, $data),'payment' => $op->payment($id, $data),'credit' => $op->credit($id, $data),'cancel-line' => $op->credit($id, $data, true),'refund-request' => $op->requestRefund($id, $data),'refund-approve' => $op->reviewRefund($id, 'approve', $data),'refund-reject' => $op->reviewRefund($id, 'reject', $data),'refund-cancel' => $op->reviewRefund($id, 'cancel', $data),'disburse' => $op->disburse($id, $data),'close-order' => $op->closeOrder($id),'reopen' => $op->reopen($id, $data),
                'open-session' => $op->openSession($data),'movement' => $op->movement($id, $data),'close-session' => $op->closeSession($id, $data),'review-session' => $op->reviewSession($id, $data),
                'attendance-in' => (new Attendance($request->user()))->clockIn(),
                'attendance-out' => (new Attendance($request->user()))->clockOut(),
                'attendance-correct' => (new Attendance($request->user()))->correct($id, $data),
                'schedule' => $staff->schedule($data, $id), 'cancel-schedule' => $staff->cancel($id),
                'settings' => $admin->settings($data),'user' => $admin->user($data, $id),'drawer' => $admin->master('drawers', $data, $id),'method' => $admin->master('payment_methods', $data, $id),default => abort(404),
            };
        } catch (QueryException|\PDOException $e) {
            report($e);
            throw ValidationException::withMessages(['operation' => __('The action could not be saved. Refresh and retry with the same request key.')]);
        }
        if ($request->expectsJson()) {
            return response()->json(['id' => $result, 'message' => __('Saved successfully.'), 'next_request_key' => (string) Str::uuid()]);
        }
        $target = $request->input('return_to', '/admin');
        abort_unless(is_string($target) && str_starts_with($target, '/admin') && ! str_starts_with($target, '//'), 400);
        if ($action === 'stock-item' && $id === null) {
            $target = '/admin/inventory?item='.$result.'#item-'.$result;
        }
        if (in_array($action, ['purchase', 'quick-purchase'], true)) {
            $target = '/admin/purchasing?purchase='.$result;
        }
        if (in_array($action, ['product-sale', 'service-order'], true)) {
            $target = Overview::getUrl(isAbsolute: false);
        }
        if ($action === 'customer') {
            $target = Customers::getUrl(['customer' => $result], isAbsolute: false);
        }
        if ($action === 'draft') {
            $target = '/admin/orders?order='.$result;
        }
        if ($action === 'payment') {
            $target = '/admin/orders?order='.$id.'&receipt='.$result;
        }

        $receipt = in_array($action, ['supplier-pay', 'supplier-refund', 'product-collect', 'product-refund'], true) ? $result : null;
        if ($action === 'product-sale') {
            $receipt = DB::table('commerce_settlements')->where('document_type', 'sale')->where('document_id', $result)->whereNull('original_id')->value('id');
        }

        $next = match ($action) {
            'service-order' => 'Saved to the sales log.',
            'quick-purchase' => 'The purchase is saved with the goods and payment you recorded.',
            'finish-service' => 'The service is finished.',
            'purchase' => 'Receive the goods when they arrive. Supplier payment is a separate action.',
            'purchase-receive' => 'The goods are in stock. Review the supplier balance before recording actual payment.',
            'product-sale' => 'Saved to the sales log.',
            'product-return' => 'The manager-approved return is saved. Return any money owed using the original receipt.',
            'materials','material-consume','material-return','stock-count','stock-adjust' => 'The stock movement is saved. Review the available quantity and movement history.',
            'customer' => 'Choose this customer in New order.',
            'draft','edit-draft' => 'Review the services and choose how the customer will pay before confirming the order.',
            'issue' => 'Follow the next step shown on this order for payment or work.',
            'payment' => 'Print the receipt and check the remaining balance and next step.',
            'refund-request' => 'Your request is waiting for manager review. The original records remain unchanged until approval.',
            'refund-approve' => 'The refund is approved. Return the money using Disburse refund when it is actually paid.',
            'disburse' => 'The money returned is recorded. Print the refund receipt and check the order balance.',
            'schedule' => 'The shift is saved and visible to the assigned employee.',
            'cancel-schedule' => 'The shift is canceled. The calendar is updated.',
            'open-session' => 'Your drawer is ready for cash collections.',
            'close-session' => 'The drawer is closed. You can print its summary.',
            default => 'The change is saved. Check the updated record before your next action.',
        };

        return redirect($target)->with('success', __('Saved successfully.'))->with('next_step', __($next))->with('commerce_receipt', $receipt)->with('saved_sale', in_array($action, ['service-order', 'product-sale'], true) ? ['kind' => $action === 'service-order' ? 'service' : 'product', 'id' => $result] : null)->with('closed_cash_session', $action === 'close-session' ? $result : null);
    }
}
