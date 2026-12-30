@php
    $nbSkipCustomScripts = request()->is('checkout*', 'payment*', 'subscribe*', 'user/checkout*', 'login*', 'signin*', 'admin*', 'auth*');
    $customBodyScripts = $nbSkipCustomScripts ? '' : trim((string) \App\Models\Setting::get('custom_body_scripts', ''));
@endphp
@if ($customBodyScripts !== '')
{!! $customBodyScripts !!}
@endif
