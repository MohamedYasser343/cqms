<?php

namespace App\Http\Controllers;

use App\Domain\Administration;
use App\Domain\Corrections;
use App\Domain\Money;
use App\Domain\Operations;
use App\Domain\Staffing;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActionController
{
    public function __invoke(Request $request, string $action, ?int $id = null): mixed
    {
        $op = new Operations($request->user());
        $staff = new Staffing($request->user());
        $admin = new Administration($request->user());
        $corrections = new Corrections($request->user());
        $data = $request->except(['_token', 'return_to']);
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
                'edit-draft' => $op->editDraft($id, $data),'link-customer' => $op->linkCustomer($id, $data),'financial-request' => $corrections->request($id, $data),'financial-approve' => $corrections->review($id, 'approve', $data),'financial-reject' => $corrections->review($id, 'reject', $data),'correction-note' => $corrections->note($id, $data),'note-approve' => $corrections->reviewNote($id, 'approve', $data),'note-reject' => $corrections->reviewNote($id, 'reject', $data),
                'service' => $op->service($data, $id), 'customer' => $op->customer($data), 'draft' => $op->draft($data), 'issue' => $op->issue($id, $data), 'revise' => $op->revise($id, $data), 'assign' => $op->assign($id, ! empty($data['employee_id']) ? (int) $data['employee_id'] : null, $data['reason'] ?? ''),
                'start','complete' => $op->work($id, $action, $data),'payment' => $op->payment($id, $data),'credit' => $op->credit($id, $data),'cancel-line' => $op->credit($id, $data, true),'refund-request' => $op->requestRefund($id, $data),'refund-approve' => $op->reviewRefund($id, 'approve', $data),'refund-reject' => $op->reviewRefund($id, 'reject', $data),'refund-cancel' => $op->reviewRefund($id, 'cancel', $data),'disburse' => $op->disburse($id, $data),'close-order' => $op->closeOrder($id),'reopen' => $op->reopen($id, $data),
                'open-session' => $op->openSession($data),'movement' => $op->movement($id, $data),'close-session' => $op->closeSession($id, $data),'review-session' => $op->reviewSession($id, $data),
                'template' => $staff->template($data, $id),'schedule' => $staff->schedule($data, $id),'generate' => $staff->generate($data),'publish' => $staff->publish($data['ids'] ?? []),'clock-in' => $staff->clock('in', $data),'clock-out' => $staff->clock('out', $data),'correction' => $staff->correction($id, $data),'correction-approve' => $staff->reviewCorrection($id, 'approve', $data),'correction-reject' => $staff->reviewCorrection($id, 'reject', $data),
                'settings' => $admin->settings($data),'user' => $admin->user($data, $id),'drawer' => $admin->master('drawers', $data, $id),'method' => $admin->master('payment_methods', $data, $id),default => abort(404),
            };
        } catch (QueryException|\PDOException $e) {
            report($e);
            throw ValidationException::withMessages(['operation' => __('The action could not be saved. Refresh and retry with the same request key.')]);
        }
        if ($request->expectsJson()) {
            return response()->json(['id' => $result, 'message' => __('Saved successfully.')]);
        }
        $target = $request->input('return_to', '/admin');
        abort_unless(is_string($target) && str_starts_with($target, '/admin') && ! str_starts_with($target, '//'), 400);
        if ($action === 'draft') {
            $target = '/admin/orders?order='.$result;
        }
        if ($action === 'payment') {
            $target = '/admin/orders?order='.$id.'&receipt='.$result;
        }

        return redirect($target)->with('success', __('Saved successfully.'));
    }
}
