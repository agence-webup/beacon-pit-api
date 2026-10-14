@php
    $client = config('broadcasting.browser');
@endphp

{{-- Keeps the counters of the menu up to date: Reverb says something changed, the page asks for the new counters. --}}
<script>
    window.beaconPitLive = @js([
        'key' => config('broadcasting.connections.reverb.key'),
        'host' => $client['host'] ?: request()->getHost(),
        'port' => (int) $client['port'],
        'scheme' => $client['scheme'],
        'badgesUrl' => route('filament.admin.navigation-badges'),
    ])
</script>
@vite('resources/js/admin-live.js')
