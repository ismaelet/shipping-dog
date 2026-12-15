@props(['hint' => null, 'compact' => false])

@if ($hint)
    <span
        @class([
            'inline-flex items-center gap-1 rounded-full font-bold',
            'absolute -top-1 -right-1 bg-primary-400 text-background-400 p-0.5' => $compact,
            'bg-primary-400/15 text-primary-400 px-2 py-1 text-[11px] leading-none' => ! $compact,
        ])
        title="In offerta a {{ price($hint['price']) }}: risparmi {{ price($hint['saving']) }}"
        data-offer-option="{{ $hint['field'] }}:{{ $hint['option_id'] }}"
    >
        @if ($compact)
            <x-icon-discount class="size-3" />
        @else
            <span aria-hidden="true">−{{ $hint['percentage'] }}%</span>
        @endif
        <span class="sr-only">In offerta a {{ price($hint['price']) }}, risparmi {{ price($hint['saving']) }}</span>
    </span>
@endif
