{{-- Melding boven de bestellingen: de back-up naar Dropbox staat uit, of er is een nacht gemist. --}}
@php
    $backupNotice = \App\Services\Backup\BackupHealth::notice();
@endphp
@if($backupNotice)
    <div class="alert {{ $backupNotice['level'] === 'error' ? 'alert-error' : '' }}"
         @if($backupNotice['level'] !== 'error') style="background: #fff3cd; color: #664d03; border: 1px solid #ffe69c;" @endif>
        {{ $backupNotice['text'] }}
        <a href="{{ route('admin.backup') }}" style="color: inherit; font-weight: 600;">Naar Back-up</a>
    </div>
@endif
