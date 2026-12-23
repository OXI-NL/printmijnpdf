{{-- Melding boven de bestellingen: de back-up naar Dropbox staat uit, of er is een nacht gemist. --}}
@php
    $backupNotice = \App\Services\Backup\BackupHealth::notice();
@endphp
@if($backupNotice)
    <div class="alert {{ $backupNotice['level'] === 'error' ? 'alert-error' : 'alert-off' }}">
        {{ $backupNotice['text'] }}
        <a href="{{ route('admin.backup') }}" style="color: inherit; font-weight: 600;">Naar Back-up</a>
    </div>
@endif
