{{--
    Las reglas de proceso (HC-14 a HC-21) y los umbrales que viven en el código: solo se leen, no se configuran.
--}}
<details data-testid="other-rules" class="rounded-box border border-base-300 bg-base-100">
    <summary class="cursor-pointer px-3 py-2.5 text-sm font-semibold max-md:min-h-11">
        Otras reglas (no configurables) <span class="font-mono text-neutral">{{ count($list['process']) }}</span>
    </summary>
    <ul class="divide-y divide-base-300 border-t border-base-300">
        @foreach ($list['process'] as $item)
            <li class="flex items-start gap-3 px-3 py-2.5">
                <span class="w-14 shrink-0 font-mono text-sm font-semibold">{{ $item['id'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium">{{ $item['label'] }}</span>
                    <span class="block text-[12.5px] text-neutral">{{ $item['summary'] }}</span>
                </span>
                <x-core::status-badge tone="neutral" icon="o-code-bracket" label="En el código" />
            </li>
        @endforeach
    </ul>
</details>
