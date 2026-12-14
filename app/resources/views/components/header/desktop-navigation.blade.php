@props([
    'links' => [],
    'location' => null,
])

<nav aria-label="Navigazione principale" class="hidden gap-12 xl:flex">
    @foreach ($links as $link)
        <div class="group relative">
            <a
                href="{{ $link['url'] }}"
                @class([
                    'relative flex h-20 items-center gap-2 font-semibold text-heading-400 transition-colors duration-100 hover:text-primary-500',
                    'text-primary-400' => isset($link['loc']) && $location === $link['loc'],
                    'text-heading-400' => ! isset($link['loc']) || $location !== $link['loc'],
                ])
                @if (isset($link['loc']) && $location === $link['loc']) aria-current="page" @endif
            >
                @if (! empty($link['featured']))
                    <span class="bg-primary-400/15 text-primary-400 hover:bg-primary-400/25 hover:text-primary-300 flex items-center gap-2 rounded-full px-4 py-2 transition-colors">
                        <x-icon-discount class="size-4" />
                        {{ $link['title'] }}
                    </span>
                @else
                    {{ $link['title'] }}
                @endif

                @if (isset($link['dropdown']))
                    <x-icon-arrow-simple-down class="w-4 shrink-0" />
                @endif

                @if (! empty($link['new']))
                    <span class="[&_svg]:size-[1.2rem] absolute top-1/2 right-0 translate-x-[70%] -translate-y-full text-red-500">
                        <x-icon-discount />
                    </span>
                @endif
            </a>

            @if (isset($link['dropdown']))
                <div class="header-dropdown bg-primary-400 light absolute left-1/2 z-10 max-h-0 w-57.5 -translate-x-1/2 overflow-hidden rounded-b-lg transition-[max-height] group-focus-within:max-h-75 group-hover:max-h-75">
                    @foreach ($link['dropdown'] as $dropdownLink)
                        <a
                            href="{{ $dropdownLink[1] }}"
                            class="hover:bg-primary-300 hover:text-heading-400 block p-[1em] text-left text-sm leading-none font-medium text-white transition-colors"
                        >
                            {{ $dropdownLink[0] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</nav>

@pushOnce('styles')
    <style>
        .header-dropdown {
            top: calc(100% + 1px);
        }
    </style>
@endpushOnce
