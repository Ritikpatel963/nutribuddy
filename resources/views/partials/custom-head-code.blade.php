@php
    $customHeadCss = trim((string) \App\Models\Setting::get('custom_head_css', ''));
    $customHeadScripts = trim((string) \App\Models\Setting::get('custom_head_scripts', ''));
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
