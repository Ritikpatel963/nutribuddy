@php
    $nbSkipCustomScripts = request()->is('checkout*', 'payment*', 'subscribe*', 'user/checkout*', 'login*', 'signin*', 'admin*', 'auth*');
    $customHeadCss = trim((string) \App\Models\Setting::get('custom_head_css', ''));
    $customHeadScripts = $nbSkipCustomScripts ? '' : trim((string) \App\Models\Setting::get('custom_head_scripts', ''));
@endphp
@if ($customHeadCss !== '')
    @if (stripos($customHeadCss, '<style') !== false)
        {!! $customHeadCss !!}
    @else
        <style data-nb-custom="css">
{!! $customHeadCss !!}
        </style>
    @endif
@endif
@if ($customHeadScripts !== '')
{!! $customHeadScripts !!}
@endif
