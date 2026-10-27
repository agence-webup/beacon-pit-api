@php
    use App\Support\Audit\AuditPresenter;

    $changes = $log->changes ?? [];
    $isChange = fn (mixed $change): bool => is_array($change) && count($change) === 2 && array_is_list($change);
    $isUpdate = collect($changes)->contains($isChange);
    $browser = AuditPresenter::browser($log->user_agent);
    $subject = AuditPresenter::subject($log);
@endphp

<div class="space-y-6 text-sm">
    <dl class="grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-[9rem_1fr]">
        <dt class="text-gray-500 dark:text-gray-400">{{ __('Date') }}</dt>
        <dd class="mb-2 sm:mb-0">{{ $log->created_at->timezone(config('app.display_timezone'))->translatedFormat('l j F Y à H:i:s') }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">{{ __('Qui') }}</dt>
        <dd class="mb-2 sm:mb-0">{{ $log->actor }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">{{ __('Sur') }}</dt>
        <dd class="mb-2 sm:mb-0">{{ $subject !== '' ? $subject : '—' }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">{{ __('Adresse IP') }}</dt>
        <dd class="mb-2 font-mono sm:mb-0">{{ $log->ip_address ?: '—' }}</dd>
        <dt class="text-gray-500 dark:text-gray-400">{{ __('Navigateur') }}</dt>
        <dd>
            @if ($browser !== null)
                <span>{{ $browser }}</span>
                <span class="mt-0.5 block break-all text-xs text-gray-500 dark:text-gray-400">{{ $log->user_agent }}</span>
            @else
                <span class="break-all">{{ $log->user_agent ?: '—' }}</span>
            @endif
        </dd>
    </dl>

    @if ($changes !== [])
        <div>
            <h3 class="mb-2 font-semibold">{{ $isUpdate ? __('Ce qui a changé') : __('Valeurs enregistrées') }}</h3>
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full text-left">
                    <thead class="bg-gray-50 text-gray-600 dark:bg-white/5 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-2 font-medium">{{ __('Champ') }}</th>
                            @if ($isUpdate)
                                <th class="px-3 py-2 font-medium">{{ __('Avant') }}</th>
                                <th class="px-3 py-2 font-medium">{{ __('Après') }}</th>
                            @else
                                <th class="px-3 py-2 font-medium">{{ __('Valeur') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($changes as $field => $change)
                            <tr class="border-t border-gray-200 align-top dark:border-white/10">
                                <td class="px-3 py-2 font-medium">{{ AuditPresenter::field($log, $field) }}</td>
                                @if ($isChange($change))
                                    <td class="px-3 py-2 break-words text-gray-500 dark:text-gray-400">{{ AuditPresenter::value($log, $field, $change[0]) }}</td>
                                    <td class="px-3 py-2 break-words">{{ AuditPresenter::value($log, $field, $change[1]) }}</td>
                                @else
                                    <td class="px-3 py-2 break-words" @if ($isUpdate) colspan="2" @endif>{{ AuditPresenter::value($log, $field, $change) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
