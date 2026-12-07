@extends('layouts.admin')
@php
    $title = 'Products';
    $subTitle = 'Ecommerce / Products';
@endphp

@section('content')
    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <h5 class="card-title mb-0">Product List</h5>
                @component('admin.partials.index-search', [
                    'action' => route('admin.ecommerce.products.index'),
                    'placeholder' => 'Search product or SKU...',
                ])
                    <select name="category_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                        <option value="">All Categories</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>
                                {{ $cat->name }}
                            </option>
                        @endforeach
                    </select>
                @endcomponent
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('admin.ecommerce.combos.index') }}" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="solar:box-minimalistic-bold-duotone"></iconify-icon> Combo Packs
                </a>
                <a href="{{ route('admin.ecommerce.products.trash') }}" class="btn btn-sm btn-outline-danger-600">
                    <i class="fas fa-trash"></i> Trash
                    @if(($trashCount ?? 0) > 0)
                        <span class="badge bg-danger-600 text-white ms-1">{{ $trashCount }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.ecommerce.products.create') }}" class="btn btn-sm btn-primary-600"><i class="ri-add-line"></i> Add New Product</a>
            </div>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>Product Details</th>
                            <th>SKU</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Status/Stock</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td>
                                    @php
                                        $thumbUrl = $product->adminThumbnailUrl('assets/images/logo-icon.png');
                                    @endphp
                                    <div class="d-flex align-items-center">
                                        <img src="{{ $thumbUrl }}"
                                            alt="{{ $product->name }}" class="w-48-px h-48-px radius-8 border flex-shrink-0 object-fit-cover"
                                            onerror="this.onerror=null;this.src='{{ asset('assets/images/logo-icon.png') }}';">
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex flex-column">
                                        <span class="text-md fw-semibold text-dark mb-0">{{ $product->name }}</span>
                                        <div class="d-flex align-items-center gap-2">
                                            @if($product->is_variant_enabled)
                                                <span class="badge text-xs bg-info-100 text-info-600 px-2 fw-medium">Variants ({{ $product->variants->count() }})</span>
                                            @endif
                                            @if($product->is_featured)
                                                <span class="badge text-xs bg-warning-100 text-warning-600 px-2 fw-medium">Featured</span>
                                            @endif
                                            @if($product->is_combo)
                                                <a href="{{ route('admin.ecommerce.combos.edit', $product) }}" class="badge text-xs bg-success-100 text-success-700 px-2 fw-medium text-decoration-none">Combo Pack</a>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td><span class="text-sm text-secondary-light fw-medium">{{ $product->sku }}</span></td>
                                <td>
                                    @if($product->category)
                                        <span class="badge bg-info-100 text-info-600">{{ $product->category->name }}</span>
                                    @else
                                        <span class="badge bg-secondary-100 text-secondary-600">Uncategorized</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold text-primary-600">INR {{ number_format((float) $product->display_price, 0) }}</div>
                                    @if($product->display_compare_price > $product->display_price)
                                        <small class="text-decoration-line-through text-secondary-light">INR {{ number_format((float) $product->display_compare_price, 0) }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex flex-column gap-1">
                                        @if($product->is_active)
                                            <span class="badge bg-success-100 text-success-600 w-fit">Active</span>
                                        @else
                                            <span class="badge bg-danger-100 text-danger-600 w-fit">Inactive</span>
                                        @endif
                                        @php
                                            $productLiveStock = $product->liveSellableStock();
                                        @endphp
                                        <small class="text-xs {{ ($productLiveStock === null || $productLiveStock > 10) ? 'text-success-main' : 'text-danger-main' }} fw-bold">
                                            @if($product->is_combo)
                                                Combo Stock: {{ $productLiveStock !== null ? number_format($productLiveStock) : 'Unlimited' }}
                                            @elseif($productLiveStock === null)
                                                Stock: Untracked
                                            @else
                                                Stock: {{ number_format($productLiveStock) }}
                                            @endif
                                        </small>
                                        @if(!$product->is_combo)
                                            <a href="{{ route('admin.ecommerce.inventory.index', ['product_id' => $product->id]) }}" class="text-xs text-primary-600 text-decoration-underline">
                                                Manage Batches
                                            </a>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex align-items-center justify-content-end gap-2">
                                           <a href="{{ route('admin.ecommerce.products.preview', $product) }}" target="_blank" rel="noopener"
                                            class="btn btn-sm btn-outline-secondary radius-8 d-inline-flex align-items-center gap-1" title="Preview on desktop">
                                             <iconify-icon icon="lucide:monitor"></iconify-icon> Preview
                                        </a>
                                         <a href="{{ route('admin.ecommerce.products.preview', $product) }}"
                                           onclick="window.open(this.href, 'productPreviewMobile', 'width=420,height=860,resizable=yes,scrollbars=yes'); return false;"
                                          class="btn btn-sm btn-outline-secondary radius-8 d-inline-flex align-items-center gap-1" title="Preview at phone width">
                                          <iconify-icon icon="lucide:smartphone"></iconify-icon> Mobile
                                        </a>
                                        <a href="{{ $product->is_combo ? route('admin.ecommerce.combos.edit', $product) : route('admin.ecommerce.products.edit', $product) }}" class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1">
                                            <iconify-icon icon="lucide:edit"></iconify-icon> Edit
                                        </a>
                                        <form method="POST" action="{{ route('admin.ecommerce.products.destroy', $product) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center gap-1" onclick="return confirm('Move this product to trash?')">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('admin.partials.pagination', ['items' => $products])
        </div>
    </div>
@endsection
