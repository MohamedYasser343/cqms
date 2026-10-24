@props(['session', 'expected', 'precision' => 2, 'currency' => '', 'forced' => false])
<x-op action="close-session" :id="$session->id" label="Close drawer" class="cq-cash-close" data-cash-close :data-expected-cash="$expected" :data-cash-precision="$precision" :data-cash-currency="__($currency)" :data-forced-close="$forced?'1':'0'" :data-cash-labels="json_encode(['empty'=>__('Enter your count to see the difference.'),'matches'=>__('Cash matches the expected amount.'),'short'=>__('Cash is short by'),'over'=>__('Cash is over by')])">
    <x-field label="Counted cash" name="counted" :money="true" inputmode="decimal" autocomplete="off" required/>
    <div class="cq-cash-difference" data-cash-difference role="status" aria-live="polite">{{ __('Enter your count to see the difference.') }}</div>
    <x-field :label="$forced?'Reason for closing this employee’s drawer':'Explain the difference'" name="reason" :required="$forced"/>
    <p class="cq-cash-close-note">{{ __('The balance is checked again when you close the drawer.') }}</p>
</x-op>
