<a class="cq-language-switch" href="{{ route('language',app()->getLocale()==='ar'?'en':'ar') }}" lang="{{ app()->getLocale()==='ar'?'en':'ar' }}" hreflang="{{ app()->getLocale()==='ar'?'en':'ar' }}">
    <span class="cq-language-icon" aria-hidden="true">@svg('heroicon-o-language', 'fi-icon')</span>
    <span>{{ app()->getLocale()==='ar'?'English':'العربية' }}</span>
</a>
