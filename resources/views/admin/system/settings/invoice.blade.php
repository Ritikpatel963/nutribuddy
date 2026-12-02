@extends('layouts.admin')
@php
    $title = 'Company & Invoice Settings';
    $subTitle = 'Manage seller company details, GST number, and 15-digit invoice numbering';
@endphp

@section('content')
<div class="row g-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">Company Details &amp; Tax Invoice Configuration</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.ecommerce.settings.invoice.update') }}" method="POST">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Company Legal Name *</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:buildings-outline"></iconify-icon>
                                </span>
                                <input type="text" name="company_name" value="{{ old('company_name', $settings['company_name'] ?? '') }}" class="form-control" placeholder="e.g. NutriBuddy Kids Pvt. Ltd." required>
                            </div>
                            @error('company_name')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Store / Supplier State (Place of Supply) *</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:map-point-outline"></iconify-icon>
                                </span>
                                <select name="store_state" class="form-select form-control" required>
                                    @foreach($states as $st)
                                        @php $stateName = is_array($st) ? ($st['name'] ?? '') : (string) $st; @endphp
                                        @if($stateName !== '')
                                            <option value="{{ $stateName }}" {{ old('store_state', $settings['store_state'] ?? '') === $stateName ? 'selected' : '' }}>{{ $stateName }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            @error('store_state')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Company Phone</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:phone-outline"></iconify-icon>
                                </span>
                                <input type="text" name="company_phone" value="{{ old('company_phone', $settings['company_phone'] ?? '') }}" class="form-control" placeholder="+91 9876543210">
                            </div>
                            @error('company_phone')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Company Email</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="mage:email"></iconify-icon>
                                </span>
                                <input type="email" name="company_email" value="{{ old('company_email', $settings['company_email'] ?? '') }}" class="form-control" placeholder="billing@nutribuddy.in">
                            </div>
                            @error('company_email')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Website URL</label>
                            <div class="icon-field">
                                <span class="icon">
                                    <iconify-icon icon="solar:link-outline"></iconify-icon>
                                </span>
                                <input type="text" name="website_url" value="{{ old('website_url', $settings['website_url'] ?? '') }}" class="form-control" placeholder="https://nutribuddy.in">
                            </div>
                            @error('website_url')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Company Registered Address</label>
                            <textarea name="company_address" class="form-control" rows="2" placeholder="Full registered office address printed on invoices...">{{ old('company_address', $settings['company_address'] ?? '') }}</textarea>
                            @error('company_address')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <hr class="my-3">

                        <div class="col-12">
                            <h6 class="mb-1">GST &amp; Invoice Numbering</h6>
                        </div>

                        @include('admin.system.settings.partials.invoice-fields')

                        <div class="col-12 mt-4">
                            <button type="submit" class="btn btn-primary-600 px-32">Save Company &amp; Invoice Settings</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
