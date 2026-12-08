@php
    $customBodyScripts = trim((string) \App\Models\Setting::get('custom_body_scripts', ''));
@endphp
@if ($customBodyScripts !== '')
{!! $customBodyScripts !!}
@endif
