@php
    $show = fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value ? 'oui' : 'non') : ($value === null || $value === '' ? '—' : (string) $value));
    $isUpdate = collect($log->changes ?? [])->contains(fn ($change) => is_array($change) && count($change) === 2 && array_is_list($change));
@endphp

<div class="space-y-4 text-sm">
    <dl class="grid grid-cols-3 gap-x-4 gap-y-1">
        <dt class="text-gray-500">Date</dt>
        <dd class="col-span-2">{{ $log->created_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i:s') }}</dd>
        <dt class="text-gray-500">Qui</dt>
        <dd class="col-span-2">{{ $log->actor }}</dd>
        <dt class="text-gray-500">Sur</dt>
        <dd class="col-span-2">{{ $log->subject_label ?: '—' }}</dd>
        <dt class="text-gray-500">Adresse IP</dt>
        <dd class="col-span-2">{{ $log->ip_address ?: '—' }}</dd>
        <dt class="text-gray-500">Navigateur</dt>
        <dd class="col-span-2 break-all">{{ $log->user_agent ?: '—' }}</dd>
    </dl>

    @if (! empty($log->changes))
        <table class="w-full text-left">
            <thead>
                <tr class="text-gray-500">
                    <th class="py-1 pr-2 font-medium">Champ</th>
                    @if ($isUpdate)
                        <th class="py-1 pr-2 font-medium">Avant</th>
                        <th class="py-1 font-medium">Après</th>
                    @else
                        <th class="py-1 font-medium">Valeur</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($log->changes as $field => $change)
                    <tr class="border-t border-gray-200 dark:border-white/10">
                        <td class="py-1 pr-2 font-mono">{{ $field }}</td>
                        @if (is_array($change) && count($change) === 2 && array_is_list($change))
                            <td class="py-1 pr-2 break-all">{{ $show($change[0]) }}</td>
                            <td class="py-1 break-all">{{ $show($change[1]) }}</td>
                        @else
                            <td class="py-1 break-all">{{ $show($change) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
