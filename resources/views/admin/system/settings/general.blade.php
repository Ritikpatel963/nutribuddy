@extends('layouts.admin')
@php
    $title = 'General Settings';
    $subTitle = 'Manage site-wide configurations and SEO defaults';
@endphp

@section('content')
<div class="row g-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">Site Configuration</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.ecommerce.settings.general.update') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Site Name</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:global-outline"></iconify-icon>
                                </span>
                                <input type="text" name="site_name" value="{{ old('site_name', $settings['site_name'] ?? '') }}" class="form-control" placeholder="Enter Site Name">
                            </div>
                            @error('site_name')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Legal Company Name (for Invoices)</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:buildings-outline"></iconify-icon>
                                </span>
                                <input type="text" name="company_name" value="{{ old('company_name', $settings['company_name'] ?? '') }}" class="form-control" placeholder="e.g. NutriBuddy Kids Pvt. Ltd.">
                            </div>
                            <p class="text-xs text-secondary-light mt-1">Legal entity name printed on tax invoices.</p>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Contact Email</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="mage:email"></iconify-icon>
                                </span>
                                <input type="email" name="contact_email" value="{{ old('contact_email', $settings['contact_email'] ?? '') }}" class="form-control" placeholder="admin@nutribuddy.com">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:phone-outline"></iconify-icon>
                                </span>
                                <input type="text" name="contact_phone" value="{{ old('contact_phone', $settings['contact_phone'] ?? '') }}" class="form-control" placeholder="+91 XXXX XXXX">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Website URL</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:link-outline"></iconify-icon>
                                </span>
                                <input type="text" name="website_url" value="{{ old('website_url', $settings['website_url'] ?? '') }}" class="form-control" placeholder="https://nutribuddy.in">
                            </div>
                            <p class="text-xs text-secondary-light mt-1">Printed on invoices and footers.</p>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Store / Supplier State (Place of Supply)</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:map-point-outline"></iconify-icon>
                                </span>
                                <select name="store_state" class="form-select form-control">
                                    @foreach($states as $st)
                                        @php $stateName = is_array($st) ? ($st['name'] ?? '') : (string) $st; @endphp
                                        @if($stateName !== '')
                                            <option value="{{ $stateName }}" {{ old('store_state', $settings['store_state'] ?? '') === $stateName ? 'selected' : '' }}>{{ $stateName }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <p class="text-xs text-secondary-light mt-1">Orders within this state apply CGST + SGST (e.g. 2.5% + 2.5%). Other states apply IGST (e.g. 5%).</p>
                        </div>

                        @include('admin.system.settings.partials.invoice-fields')

                        <div class="col-md-12">
                            <label class="form-label">Registered Office Address</label>
                            <textarea name="address" class="form-control" rows="2" placeholder="Full registered office address...">{{ old('address', $settings['address'] ?? '') }}</textarea>
                        </div>

                        <hr class="my-4">

                        <div class="col-12">
                            <h6 class="mb-3">Global SEO Defaults</h6>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Default Meta Description</label>
                            <textarea name="meta_description" class="form-control" rows="3" placeholder="This shows when a page doesn't have its own description">{{ old('meta_description', $settings['meta_description'] ?? '') }}</textarea>
                            <p class="text-xs text-secondary-light mt-8">Recommended: 150-160 characters. Used for Home, Contact, and other generic pages.</p>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Default Meta Keywords</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="lucide:hash"></iconify-icon>
                                </span>
                                <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $settings['meta_keywords'] ?? '') }}" class="form-control" placeholder="keyword1, keyword2, keyword3">
                            </div>
                            <p class="text-xs text-secondary-light mt-8">Separated by commas.</p>
                        </div>

                        <hr class="my-4">

                        <div class="col-12">
                            <h6 class="mb-1">Custom Scripts &amp; Styles (Storefront Only)</h6>
                            <p class="text-xs text-secondary-light mb-3">Inject analytics pixels, verification tags, or custom CSS/JS across customer storefront pages. Not executed inside the Admin Panel.</p>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Custom CSS (<code>&lt;head&gt;</code>)</label>
                            <textarea name="custom_head_css" class="form-control font-monospace text-sm" rows="4" placeholder="/* Example: body { --nb-accent: #7C3AED; } */">{{ old('custom_head_css', $settings['custom_head_css'] ?? '') }}</textarea>
                            @error('custom_head_css')<span class="text-danger small">{{ $message }}</span>@enderror
                            <p class="text-xs text-secondary-light mt-1">Write raw CSS rules (auto-wrapped in <code>&lt;style&gt;</code>) or include your own <code>&lt;style&gt;</code> tag.</p>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Custom Header Scripts / Meta Tags (Before <code>&lt;/head&gt;</code>)</label>
                            <textarea name="custom_head_scripts" class="form-control font-monospace text-sm" rows="4" placeholder="<!-- Google Tag Manager, Meta Pixel, Search Console meta tag, etc. -->">{{ old('custom_head_scripts', $settings['custom_head_scripts'] ?? '') }}</textarea>
                            @error('custom_head_scripts')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Custom Footer Scripts (Before <code>&lt;/body&gt;</code>)</label>
                            <textarea name="custom_body_scripts" class="form-control font-monospace text-sm" rows="4" placeholder="<!-- Chat widget or footer tracking script -->">{{ old('custom_body_scripts', $settings['custom_body_scripts'] ?? '') }}</textarea>
                            @error('custom_body_scripts')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-12 mt-4">
                            <button type="submit" class="btn btn-primary-600 px-32">Save All Settings</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
