@props(['title', 'icon'])

<div {{ $attributes->class(['cq-record-header', 'cq-jump-target']) }}>
    <div class="cq-record-overview">
        <div class="cq-record-identity">
            <span class="cq-record-icon" aria-hidden="true">@svg($icon, 'fi-icon')</span>
            <div class="cq-record-name">
                <h2><bdi>{{ $title }}</bdi></h2>
                {{ $details }}
            </div>
        </div>
        @isset($actions)
            <div class="cq-actions">{{ $actions }}</div>
        @endisset
    </div>
    <dl class="cq-record-metrics">{{ $slot }}</dl>
</div>
