@props(['layout','backUrl'])
<style id="paper-style">@page{size:{{ $layout['paper']==='receipt'?'auto':'A4' }};margin:{{ $layout['margin'] }}mm}@media print{body.receipt{width:calc({{ $layout['width'] }}mm - {{ $layout['margin']*2 }}mm);max-width:calc({{ $layout['width'] }}mm - {{ $layout['margin']*2 }}mm)}}</style>
<div class="controls">
<form method="GET" action="{{ request()->url() }}" class="cq-page-filter">
@if(request('internal'))<input type="hidden" name="internal" value="1">@endif
<label>{{ __('Paper layout') }} <select name="paper"><option value="a4" @selected($layout['paper']==='a4')>A4</option><option value="receipt" @selected($layout['paper']==='receipt')>{{ __('Receipt') }}</option></select></label>
<label>{{ __('Receipt width (mm)') }} <input name="width" type="number" min="58" max="100" value="{{ $layout['width'] }}" required></label>
<label>{{ __('Paper margin (mm)') }} <input name="margin" type="number" min="0" max="20" value="{{ $layout['margin'] }}" required></label>
<button type="submit">{{ __('Apply print layout') }}</button>
</form>
<p>{{ __('Choose the printer and matching paper in your browser print dialog.') }}</p>
<button type="button" class="print-action" onclick="document.getElementById('reprint').hidden=false;window.print()">{{ __('Print / reprint') }}</button><button type="button" data-toggle-paper>{{ __('Toggle receipt / A4') }}</button><a href="{{ $backUrl }}">{{ __('Back to workspace') }}</a>
</div>
<script>
const paperSelect=document.querySelector('[name="paper"]');
const marginInput=document.querySelector('[name="margin"]');
let previousPaper=paperSelect.value;
const updateMargin=paper=>{
    const previousDefault=previousPaper==='receipt'?0:12;
    if(Number(marginInput.value)===previousDefault)marginInput.value=paper==='receipt'?'0':'12';
    previousPaper=paper;
};
paperSelect.addEventListener('change',()=>updateMargin(paperSelect.value));
document.querySelector('[data-toggle-paper]').addEventListener('click',()=>{
    const receipt=document.body.classList.toggle('receipt');
    paperSelect.value=receipt?'receipt':'a4';
    updateMargin(paperSelect.value);
    document.body.dataset.printMargin=marginInput.value;
    const width=document.body.dataset.receiptWidth;
    const margin=Number(marginInput.value);
    document.getElementById('paper-style').textContent='@page{size:'+(receipt?'auto':'A4')+';margin:'+margin+'mm}@media print{body.receipt{width:calc('+width+'mm - '+(margin*2)+'mm);max-width:calc('+width+'mm - '+(margin*2)+'mm)}}';
});
</script>
