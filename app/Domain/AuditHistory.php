<?php

namespace App\Domain;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AuditHistory
{
    private const ACTIONS = [
        'auth.login' => 'System login', 'attendance.in' => 'Arrival recorded', 'attendance.out' => 'Departure recorded', 'attendance.corrected' => 'Attendance corrected', 'service.custom_created' => 'Custom service created',
        'discount.applied' => 'Sale discount applied',
        'work.assigned' => 'Service employee changed', 'work.start' => 'Service started', 'work.complete' => 'Service completed', 'work.gate_override' => 'Service started with a payment exception',
        'catalog.saved' => 'Service details saved', 'customer.created' => 'Customer added', 'price.override' => 'Service price changed',
        'order.drafted' => 'Service order created', 'order.draft_edited' => 'Draft order updated', 'order.customer_linked' => 'Customer linked to order', 'order.issued' => 'Service order confirmed', 'order.revised' => 'Order payment terms changed', 'order.closed' => 'Service order closed', 'order.reopened' => 'Service order reopened',
        'payment.posted' => 'Customer payment recorded', 'line.canceled' => 'Service canceled', 'credit.posted' => 'Service credit recorded',
        'refund.requested' => 'Refund requested', 'refund.approved' => 'Refund approved', 'refund.rejected' => 'Refund rejected', 'refund.canceled' => 'Refund request canceled', 'refund.disbursed' => 'Refund paid to customer',
        'cash.opened' => 'Cash drawer opened', 'cash.movement' => 'Cash movement recorded', 'cash.closed' => 'Cash drawer counted and closed', 'cash.reviewed' => 'Cash difference reviewed',
        'settings.saved' => 'Business settings saved', 'user.saved' => 'User details saved', 'master.saved' => 'Business record saved', 'schedule.saved' => 'Schedule updated', 'schedule.canceled' => 'Scheduled appointment canceled',
        'financial.requested' => 'Financial correction requested', 'financial.approved' => 'Financial correction approved', 'financial.rejected' => 'Financial correction rejected', 'financial.canceled' => 'Financial correction canceled',
        'correction.note_requested' => 'Correction note requested', 'correction.note_approved' => 'Correction note approved', 'correction.note_rejected' => 'Correction note rejected', 'correction.note_canceled' => 'Correction note canceled',
        'daily.service' => 'Service order saved', 'daily.finish' => 'Service completed', 'daily.purchase' => 'Purchase saved', 'stock.item' => 'Product details saved', 'stock.adjust' => 'Stock quantity adjusted', 'stock.consume' => 'Service materials recorded', 'stock.consume_many' => 'Service materials recorded', 'stock.material_return' => 'Unused materials returned',
        'purchase.supplier' => 'Supplier details saved', 'purchase.create' => 'Purchase recorded', 'purchase.receive' => 'Purchased goods received', 'purchase.return' => 'Goods returned to supplier', 'purchase.pay' => 'Supplier payment recorded', 'purchase.refund' => 'Supplier refund received',
        'sale.create' => 'Product sale recorded', 'sale.collect' => 'Product payment collected', 'sale.return' => 'Products returned by customer', 'sale.refund' => 'Product refund paid',
    ];

    private const TABLES = [
        'attendance_intervals' => 'Attendance', 'orders' => 'Service order', 'order_lines' => 'Service', 'payments' => 'Payment', 'refund_requests' => 'Refund request', 'refunds' => 'Refund', 'cash_sessions' => 'Cash drawer session', 'cash_movements' => 'Cash movement',
        'services' => 'Service', 'customers' => 'Customer', 'users' => 'User', 'employees' => 'Employee', 'drawers' => 'Cash drawer', 'payment_methods' => 'Payment method', 'schedule_entries' => 'Appointment', 'shift_templates' => 'Shift',
        'financial_requests' => 'Financial request', 'financial_corrections' => 'Correction note', 'stock_items' => 'Product', 'stock_movements' => 'Stock movement', 'suppliers' => 'Supplier', 'purchases' => 'Purchase', 'purchase_receipts' => 'Goods receipt', 'purchase_returns' => 'Supplier return', 'product_sales' => 'Product sale', 'product_returns' => 'Product return', 'commerce_settlements' => 'Payment receipt',
    ];

    private const FIELDS = [
        'effective_in' => 'Arrival', 'effective_out' => 'Departure', 'original_in' => 'Original arrival', 'original_out' => 'Original departure',
        'subtotal' => 'Original total', 'discount_kind' => 'Discount type', 'discount_value' => 'Discount value', 'discount_amount' => 'Discount', 'total' => 'Net total',
        'customer_id' => 'Customer', 'supplier_id' => 'Supplier', 'method_id' => 'Payment method', 'drawer_id' => 'Cash drawer', 'order_id' => 'Service order', 'service_id' => 'Service', 'item_id' => 'Product',
        'name' => 'Name', 'contact' => 'Contact', 'notes' => 'Notes', 'employee_id' => 'Assigned employee', 'state' => 'Work status', 'status' => 'Status', 'active' => 'Active', 'roles' => 'Roles',
        'price' => 'Price', 'quoted' => 'Service price', 'catalog' => 'Catalog price', 'amount' => 'Amount', 'counted' => 'Counted cash', 'expected' => 'Expected cash', 'variance' => 'Cash difference', 'opening_float' => 'Opening cash', 'unit_price' => 'Unit price', 'unit_cost' => 'Unit cost', 'required_deposit' => 'Required deposit',
        'quantity' => 'Quantity', 'duration' => 'Duration', 'policy' => 'Payment policy', 'kind' => 'Type', 'forced' => 'Closed by another employee', 'starts_at' => 'Starts at', 'ends_at' => 'Ends at', 'started_at' => 'Started at', 'completed_at' => 'Completed at', 'date' => 'Date', 'external_reference' => 'Payment reference', 'direction' => 'Direction', 'disposition' => 'Returned goods', 'reason' => 'Reason',
    ];

    private const RELATIONS = ['employee_id' => 'employees', 'customer_id' => 'customers', 'supplier_id' => 'suppliers', 'method_id' => 'payment_methods', 'drawer_id' => 'drawers', 'order_id' => 'orders', 'service_id' => 'services', 'item_id' => 'stock_items'];

    /** @var array<string, array<int, object>> */
    private array $records = [];

    public function __construct(private array $settings) {}

    /** @return array<string, mixed> */
    public static function data(User $user, array $settings): array
    {
        Access::require($user, 'audit');
        $validator = validator(request()->only('search', 'activity', 'from', 'to'), ['search' => 'nullable|string|max:160', 'activity' => 'nullable|in:assignments', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $validator->after(function ($validator): void {
            if (! $validator->errors()->has('from') && ! $validator->errors()->has('to') && request('from') && request('to') && request('to') < request('from')) {
                $validator->errors()->add('to', __('Check your search and dates. The end date must be on or after the start date.'));
            }
        });
        $invalidFilters = $validator->fails();
        $filters = $invalidFilters ? [] : $validator->validated();
        $search = trim($filters['search'] ?? '');
        $matchingActions = array_keys(array_filter(self::ACTIONS, fn (string $label): bool => $search !== '' && mb_stripos(__($label), $search) !== false));
        $matchingEmployees = $search !== '' ? DB::table('employees')->where('name', 'like', '%'.$search.'%')->pluck('id')->all() : [];
        $query = DB::table('audit_events as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->leftJoin('order_lines as l', fn ($join) => $join->on('l.id', '=', 'a.entity_id')->where('a.entity_type', 'order_lines'))
            ->leftJoin('orders as o', fn ($join) => $join->on('o.id', '=', 'l.order_id')->orOn(fn ($nested) => $nested->on('o.id', '=', 'a.entity_id')->where('a.entity_type', 'orders')))
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->select('a.*', 'u.name as actor_name', 'l.name as service_name', 'o.reference as order_reference', 'c.name as customer_name')
            ->when(($filters['activity'] ?? '') === 'assignments', fn ($q) => $q->where('a.action', 'work.assigned'))
            ->when(! empty($filters['from']), fn ($q) => $q->where('a.posted_at', '>=', LocalTime::dayStartUtc($filters['from'])))
            ->when(! empty($filters['to']), fn ($q) => $q->where('a.posted_at', '<', LocalTime::dayStartUtc(CarbonImmutable::parse($filters['to'])->addDay()->format('Y-m-d'))))
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search, $matchingActions, $matchingEmployees): void {
                foreach (['a.action', 'u.name', 'a.reason', 'l.name', 'o.reference', 'c.name'] as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
                $encodedSearch = substr(json_encode($search), 1, -1);
                $q->orWhere('a.before_json', 'like', '%'.$encodedSearch.'%')->orWhere('a.after_json', 'like', '%'.$encodedSearch.'%')->orWhereIn('a.action', $matchingActions);
                if ($matchingEmployees !== []) {
                    foreach (['before_json', 'after_json'] as $column) {
                        $q->orWhereIn(DB::raw("json_extract(CASE WHEN json_valid(a.{$column}) THEN a.{$column} ELSE '{}' END, '$.employee_id')"), $matchingEmployees);
                    }
                }
            }));
        $events = $query->when($invalidFilters, fn ($q) => $q->whereRaw('1 = 0'))->orderByDesc('a.id')->paginate(20)->withQueryString();
        $presenter = new self($settings);
        $presenter->loadRecords($events->items());
        $events->through(fn (object $event): array => $presenter->present($event));

        return ['events' => $events, 'auditFilterError' => $invalidFilters ? __('Check your search and dates. The end date must be on or after the start date.') : null];
    }

    private function table(object $event): ?string
    {
        if ($event->entity_type !== 'commerce') {
            return isset(self::TABLES[$event->entity_type]) ? $event->entity_type : null;
        }

        return match ($event->action) {
            'daily.service' => 'orders', 'daily.finish' => 'order_lines', 'daily.purchase', 'purchase.create' => 'purchases',
            'sale.create' => 'product_sales', 'stock.item' => 'stock_items', 'purchase.supplier' => 'suppliers',
            'stock.adjust', 'stock.consume', 'stock.consume_many', 'stock.material_return' => 'stock_movements',
            'purchase.receive' => 'purchase_receipts', 'purchase.return' => 'purchase_returns', 'sale.return' => 'product_returns',
            'sale.collect', 'sale.refund', 'purchase.pay', 'purchase.refund' => 'commerce_settlements', default => null,
        };
    }

    /** @param array<int, object> $events */
    private function loadRecords(array $events): void
    {
        $ids = [];
        foreach ($events as $event) {
            $table = $this->table($event);
            if ($table && $event->entity_id) {
                $ids[$table][] = $event->entity_id;
            }
            foreach ([$this->snapshot($event->before_json), $this->snapshot($event->after_json)] as $snapshot) {
                $this->collectRelatedIds($snapshot, $ids);
            }
        }
        foreach ($ids as $table => $tableIds) {
            $columns = $table === 'users' ? ['id', 'name'] : ['*'];
            $this->records[$table] = DB::table($table)->whereIn('id', array_unique($tableIds))->get($columns)->keyBy('id')->all();
        }
    }

    private function collectRelatedIds(array $snapshot, array &$ids): void
    {
        foreach (self::RELATIONS as $field => $table) {
            if (! empty($snapshot[$field]) && is_numeric($snapshot[$field])) {
                $ids[$table][] = (int) $snapshot[$field];
            }
        }
        foreach (['checkout', 'customer', 'lines', 'line'] as $field) {
            if (! is_array($snapshot[$field] ?? null)) {
                continue;
            }
            $nested = $snapshot[$field];
            if (in_array($field, ['lines', 'line'], true)) {
                foreach ($nested as $item) {
                    if (is_array($item)) {
                        $this->collectRelatedIds($item, $ids);
                    }
                }
            } else {
                $this->collectRelatedIds($nested, $ids);
            }
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(?string $json): array
    {
        $value = json_decode($json ?? '', true);

        return is_array($value) ? $value : [];
    }

    private function employee(array $snapshot): string
    {
        if (array_key_exists('employee_name', $snapshot) && $snapshot['employee_name'] !== null) {
            return (string) $snapshot['employee_name'];
        }
        if (! array_key_exists('employee_id', $snapshot)) {
            return __('Not recorded');
        }
        if ($snapshot['employee_id'] === null || $snapshot['employee_id'] === '') {
            return __('Not assigned yet');
        }

        return $this->records['employees'][$snapshot['employee_id']]->name ?? __('Employee #:number', ['number' => $snapshot['employee_id']]);
    }

    /** @return array<string, mixed> */
    private function present(object $event): array
    {
        $before = $this->snapshot($event->before_json);
        $after = $this->snapshot($event->after_json);
        $table = $this->table($event);
        $record = $this->records[$table][$event->entity_id] ?? null;
        $assignment = $event->action === 'work.assigned';
        $context = is_array($after['assignment_context'] ?? null) ? $after['assignment_context'] : [];
        $recordName = $context['service_name'] ?? $event->service_name ?? $after['name'] ?? $record->reference ?? $record->name ?? null;
        $reference = $context['order_reference'] ?? $event->order_reference;
        if ($reference === $recordName) {
            $reference = null;
        }
        $customer = array_key_exists('customer_name', $context) ? ($context['customer_name'] ?? __('Walk-in')) : $event->customer_name;
        $changes = $this->changes($before, $after, '', $assignment);

        return [
            'id' => $event->id, 'title' => __(self::ACTIONS[$event->action] ?? 'Other activity'), 'actor' => $event->actor_name ?? __('System'),
            'time' => CarbonImmutable::parse($event->posted_at, 'UTC')->setTimezone($this->settings['timezone'] ?? 'Africa/Cairo')->locale(app()->getLocale())->translatedFormat('d M Y H:i P'),
            'record' => $recordName ?? ($table ? __(self::TABLES[$table]).' #'.$event->entity_id : __('Business activity')), 'reference' => $reference, 'customer' => $customer,
            'reason' => $event->reason, 'assignment' => $assignment, 'previous_employee' => $assignment ? $this->employee($before) : null, 'next_employee' => $assignment ? $this->employee($after) : null,
            'legacy_assignment' => $assignment && ! array_key_exists('employee_name', $after), 'changes' => $changes,
        ];
    }

    /** @return array<int, array{label:string, before:?string, after:string}> */
    private function changes(array $before, array $after, string $prefix = '', bool $skipEmployee = false): array
    {
        $changes = [];
        foreach (self::FIELDS as $key => $label) {
            if (! array_key_exists($key, $after) || (array_key_exists($key, $before) && $before[$key] === $after[$key]) || ($skipEmployee && $key === 'employee_id')) {
                continue;
            }
            $changes[] = ['label' => $prefix.__($label), 'before' => array_key_exists($key, $before) ? $this->value($key, $before[$key], $before) : null, 'after' => $this->value($key, $after[$key], $after)];
        }
        foreach (['checkout' => 'Payment details', 'customer' => 'Customer details', 'lines' => 'Item', 'line' => 'Item'] as $key => $label) {
            if (! is_array($after[$key] ?? null)) {
                continue;
            }
            if (in_array($key, ['lines', 'line'], true)) {
                foreach ($after[$key] as $index => $item) {
                    if (is_array($item)) {
                        $changes = array_merge($changes, $this->changes(is_array($before[$key][$index] ?? null) ? $before[$key][$index] : [], $item, $prefix.__($label).' '.((int) $index + 1).' · '));
                    }
                }
            } else {
                $changes = array_merge($changes, $this->changes(is_array($before[$key] ?? null) ? $before[$key] : [], $after[$key], $prefix.__($label).' · '));
            }
        }

        return $changes;
    }

    private function value(string $field, mixed $value, array $snapshot): string
    {
        if ($value === null || $value === '') {
            return __('Not set');
        }
        if ($field === 'employee_id') {
            return $this->employee($snapshot);
        }
        if ($field === 'discount_value' && ($snapshot['discount_kind'] ?? null) === 'percent') {
            return Money::decimal((int) $value, 2).'%';
        }
        if (isset(self::RELATIONS[$field])) {
            $record = $this->records[self::RELATIONS[$field]][$value] ?? null;

            return $record->name ?? $record->reference ?? __('Not recorded');
        }
        if (in_array($field, ['active', 'forced'], true)) {
            return $value ? __('Yes') : __('No');
        }
        if (in_array($field, ['price', 'quoted', 'catalog', 'amount', 'counted', 'expected', 'variance', 'opening_float', 'unit_price', 'unit_cost', 'required_deposit', 'subtotal', 'discount_value', 'discount_amount', 'total'], true) && is_numeric($value)) {
            return __($snapshot['currency'] ?? $this->settings['currency'] ?? '').' '.($value < 0 ? '-' : '').Money::decimal(abs((int) $value), (int) ($snapshot['precision'] ?? $this->settings['precision'] ?? 2));
        }
        if (in_array($field, ['starts_at', 'ends_at', 'started_at', 'completed_at', 'effective_in', 'effective_out', 'original_in', 'original_out'], true)) {
            return CarbonImmutable::parse($value, 'UTC')->setTimezone($this->settings['timezone'] ?? 'Africa/Cairo')->locale(app()->getLocale())->translatedFormat('d M Y H:i P');
        }
        if (is_array($value)) {
            return implode('، ', array_map(fn ($item): string => is_scalar($item) ? __((string) $item) : __('Recorded'), $value));
        }

        return __((string) $value);
    }
}
