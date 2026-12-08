@extends('layouts.admin')
@php
    $title = 'Customers';
    $subTitle = 'Ecommerce / Customers';
    $activeStateFilter = $selectedState ?? trim((string) request('state', ''));
    $activeCityFilter = $rawCity ?? trim((string) request('city', ''));
    $activeStatusFilter = $status ?? trim((string) request('status', ''));
    $activeSearchFilter = $search ?? trim((string) request('search', ''));
    $hasActiveFilters = $activeSearchFilter !== '' || $activeStateFilter !== '' || $activeCityFilter !== '' || $activeStatusFilter !== '';
    $selectedStateMeta = collect($states ?? [])->firstWhere('code', $activeStateFilter);
    $selectedStateName = $selectedStateMeta['name'] ?? $activeStateFilter;
@endphp

@section('content')
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body py-12 px-20 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('admin.ecommerce.customers.index', array_filter(['search' => $activeSearchFilter, 'state' => $activeStateFilter, 'city' => $activeCityFilter])) }}"
                   class="btn btn-sm radius-8 {{ $activeStatusFilter === '' ? 'btn-primary-600' : 'btn-outline-secondary' }}">
                    All Customers
                    <span class="badge bg-white text-dark ms-1">{{ number_format($statusCounts['all'] ?? $customers->total()) }}</span>
                </a>
                <a href="{{ route('admin.ecommerce.customers.index', array_filter(['status' => 'active', 'search' => $activeSearchFilter, 'state' => $activeStateFilter, 'city' => $activeCityFilter])) }}"
                   class="btn btn-sm radius-8 {{ $activeStatusFilter === 'active' ? 'btn-success-600 text-white' : 'btn-outline-secondary' }}">
                    Active
                    <span class="badge bg-success-100 text-success-600 ms-1">{{ number_format($statusCounts['active'] ?? 0) }}</span>
                </a>
                <a href="{{ route('admin.ecommerce.customers.index', array_filter(['status' => 'inactive', 'search' => $activeSearchFilter, 'state' => $activeStateFilter, 'city' => $activeCityFilter])) }}"
                   class="btn btn-sm radius-8 {{ $activeStatusFilter === 'inactive' ? 'btn-danger-600 text-white' : 'btn-outline-secondary' }}">
                    Inactive
                    <span class="badge bg-danger-100 text-danger-600 ms-1">{{ number_format($statusCounts['inactive'] ?? 0) }}</span>
                </a>
            </div>
            <div class="text-sm text-secondary-light">
                Showing <strong>{{ $customers->count() }}</strong> of <strong>{{ number_format($customers->total()) }}</strong> customers
            </div>
        </div>
    </div>

    <div class="card basic-data-table border-0 radius-12">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="card-title mb-0">Customer List</h5>
            @if ($hasActiveFilters)
                <a href="{{ route('admin.ecommerce.customers.index') }}" class="btn btn-sm btn-outline-secondary radius-8">
                    Reset All Filters
                </a>
            @endif
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.ecommerce.customers.index') }}" id="customerFilterForm" class="row g-3 mb-4 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="form-label text-sm fw-medium">Search Customer</label>
                    <input type="text" name="search" value="{{ $activeSearchFilter }}" class="form-control" placeholder="Name, #ID, email, phone, city or pincode...">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label text-sm fw-medium">Filter by State</label>
                    <select name="state" id="stateFilter" class="form-select form-control" onchange="updateCitiesDropdown(this.value)">
                        <option value="">All States</option>
                        @foreach ($states as $state)
                            <option value="{{ $state['code'] }}" {{ (string) $activeStateFilter === (string) $state['code'] ? 'selected' : '' }}>
                                {{ $state['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label text-sm fw-medium">Filter by District / City</label>
                    <select name="city" id="cityFilter" class="form-select form-control">
                        <option value="">All Districts / Cities</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city }}" {{ strcasecmp((string) $activeCityFilter, (string) $city) === 0 ? 'selected' : '' }}>
                                {{ $city }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-1 col-md-4">
                    <label class="form-label text-sm fw-medium">Status</label>
                    <select name="status" class="form-select form-control">
                        <option value="">All</option>
                        <option value="active" {{ $activeStatusFilter === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $activeStatusFilter === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-600 flex-grow-1">Filter</button>
                    <a href="{{ route('admin.ecommerce.customers.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            @if ($hasActiveFilters)
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3 text-xs">
                    <span class="text-secondary-light fw-medium">Active filters:</span>
                    @if ($activeSearchFilter !== '')
                        <span class="badge bg-primary-50 text-primary-600 border px-2 py-1">Search: "{{ $activeSearchFilter }}"</span>
                    @endif
                    @if ($activeStateFilter !== '')
                        <span class="badge bg-info-focus text-info-main border px-2 py-1">State: {{ $selectedStateName }}</span>
                    @endif
                    @if ($activeCityFilter !== '')
                        <span class="badge bg-info-focus text-info-main border px-2 py-1">District: {{ $activeCityFilter }}</span>
                    @endif
                    @if ($activeStatusFilter !== '')
                        <span class="badge bg-warning-focus text-warning-main border px-2 py-1">Status: {{ ucfirst($activeStatusFilter) }}</span>
                    @endif
                </div>
            @endif
            
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Location</th>
                            <th>NB Coins</th>
                            <th>Status</th>
                            <th>Joined At</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $customer)
                            @php
                                $matchingAddress = $customer->customerAddresses->first(function ($addr) use ($activeCityFilter, $activeStateFilter, $selectedStateName) {
                                    $cityMatches = $activeCityFilter === '' || stripos((string) $addr->city, $activeCityFilter) !== false;
                                    $stateMatches = $activeStateFilter === ''
                                        || strcasecmp(trim((string) $addr->state), trim((string) $activeStateFilter)) === 0
                                        || ($selectedStateName !== '' && stripos((string) $addr->state, $selectedStateName) !== false);

                                    return $cityMatches && $stateMatches;
                                });
                                $displayAddress = $matchingAddress ?: $customer->customerAddresses->first();
                                $fallbackOrder = $displayAddress ? null : $customer->orders->first(function ($ord) {
                                    return filled($ord->shipping_city) || filled($ord->shipping_state);
                                });
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex flex-column">
                                        <a href="{{ route('admin.ecommerce.customers.show', $customer) }}" class="text-md fw-semibold text-primary-600">{{ $customer->name }}</a>
                                        <small class="text-secondary-light">
                                            ID: #{{ $customer->id }} · {{ $customer->orders_count ?? 0 }} {{ ($customer->orders_count ?? 0) === 1 ? 'order' : 'orders' }}
                                            @if ($customer->hasPlaceholderName() && $customer->phone)
                                                · {{ $customer->phone }}
                                            @endif
                                        </small>
                                    </div>
                                </td>
                                <td>
                                    @if ($customer->email)
                                        <span class="text-sm text-dark fw-medium">{{ $customer->email }}</span>
                                    @else
                                        <span class="text-xs text-secondary-light">No email</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-sm text-dark fw-medium">{{ $customer->phone ?: ($displayAddress?->phone ?? 'No phone') }}</span>
                                </td>
                                <td>
                                    <div class="d-flex flex-column">
                                        @if ($displayAddress)
                                            <span class="text-sm text-dark fw-medium">{{ $displayAddress->city ?? 'N/A' }}</span>
                                            <small class="text-secondary-light">{{ $displayAddress->state ?? 'N/A' }}</small>
                                        @elseif ($fallbackOrder)
                                            <span class="text-sm text-dark fw-medium">{{ $fallbackOrder->shipping_city ?? 'N/A' }}</span>
                                            <small class="text-secondary-light">{{ $fallbackOrder->shipping_state ?? 'N/A' }} (Order)</small>
                                        @else
                                            <span class="text-sm text-secondary-light">No Address</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @php $pendingCoins = (int) ($customer->pending_coins_balance ?? 0); @endphp
                                    <div class="d-flex flex-column">
                                        <div class="d-flex align-items-center gap-1 fw-bold text-warning-main">
                                            <iconify-icon icon="solar:medal-ribbon-star-bold" class="text-xl"></iconify-icon>
                                            {{ number_format($customer->coins_balance ?? 0) }}
                                        </div>
                                        @if ($pendingCoins > 0)
                                            <small class="text-xs text-info-600 fw-semibold">+{{ number_format($pendingCoins) }} pending</small>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if ($customer->is_active)
                                        <span class="badge bg-success-100 text-success-600 px-2 fw-medium">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600 px-2 fw-medium">Inactive</span>
                                    @endif
                                </td>
                                <td><span class="text-sm text-secondary-light fw-medium">{{ optional($customer->created_at)->format('d M Y') ?? 'N/A' }}</span></td>
                                <td class="text-end">
                                    <div class="d-flex align-items-center justify-content-end gap-2">
                                        <a href="{{ route('admin.ecommerce.customers.show', $customer) }}" class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1">
                                            <iconify-icon icon="lucide:eye"></iconify-icon> View
                                        </a>
                                        <button type="button" class="btn btn-sm btn-outline-success-600 radius-8 d-inline-flex align-items-center gap-1 edit-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editCustomerModal"
                                            data-id="{{ $customer->id }}"
                                            data-name="{{ $customer->name }}"
                                            data-email="{{ $customer->email }}"
                                            data-phone="{{ $customer->phone ?? '' }}"
                                            data-is_active="{{ $customer->is_active }}"
                                            data-action="{{ route('admin.ecommerce.customers.update', $customer) }}">
                                            <iconify-icon icon="lucide:edit"></iconify-icon> Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.ecommerce.customers.destroy', $customer) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center gap-1" onclick="return confirm('Delete this customer account?')">
                                                <iconify-icon icon="mingcute:delete-2-line"></iconify-icon> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5">
                                    <div class="text-secondary-light mb-2">No customers matched the selected filters.</div>
                                    @if ($hasActiveFilters)
                                        <a href="{{ route('admin.ecommerce.customers.index') }}" class="btn btn-sm btn-outline-primary-600 radius-8">Clear Filters</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin.partials.pagination', ['items' => $customers])
        </div>
    </div>

    <!-- Edit Customer Modal -->
    <div class="modal fade" id="editCustomerModal" tabindex="-1" aria-labelledby="editCustomerModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editCustomerModalLabel">Edit Customer Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editCustomerForm" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Name</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="solar:user-broken"></iconify-icon>
                                    </span>
                                    <input type="text" name="name" id="edit_name" class="form-control" required>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Email</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="mdi:email-outline"></iconify-icon>
                                    </span>
                                    <input type="email" name="email" id="edit_email" class="form-control" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="mdi:phone-outline"></iconify-icon>
                                    </span>
                                    <input type="text" name="phone" id="edit_phone" class="form-control">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">New Password (optional)</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="mdi:lock-outline"></iconify-icon>
                                    </span>
                                    <input type="password" name="password" class="form-control" placeholder="Leave blank to keep current">
                                </div>
                            </div>
                            <div class="col-12 mt-4">
                                <div class="form-check form-switch mb-0">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="edit_is_active">
                                    <label class="form-check-label" for="edit_is_active">Active Account</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary-600">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const CUSTOMERS_CITIES_URL = @json(route('admin.ecommerce.customers.cities'));

        document.addEventListener('DOMContentLoaded', function() {
            const editModal = document.getElementById('editCustomerModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    if (!button) return;

                    const action = button.getAttribute('data-action');
                    const name = button.getAttribute('data-name');
                    const email = button.getAttribute('data-email');
                    const phone = button.getAttribute('data-phone');
                    const isActive = button.getAttribute('data-is_active');

                    const form = editModal.querySelector('#editCustomerForm');
                    form.setAttribute('action', action);

                    editModal.querySelector('#edit_name').value = name || '';
                    editModal.querySelector('#edit_email').value = email || '';
                    editModal.querySelector('#edit_phone').value = phone || '';
                    editModal.querySelector('#edit_is_active').checked = isActive === '1';
                });
            }
        });

        function updateCitiesDropdown(selectedState) {
            const districtFilter = document.getElementById('cityFilter');
            if (!districtFilter) return;

            const previousCity = districtFilter.value;
            districtFilter.disabled = true;
            districtFilter.innerHTML = '<option value="">Loading districts...</option>';

            const url = new URL(CUSTOMERS_CITIES_URL, window.location.origin);
            if (selectedState) {
                url.searchParams.set('state', selectedState);
            }

            fetch(url.toString(), {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to load districts');
                }
                return response.json();
            })
            .then(data => {
                districtFilter.innerHTML = '<option value="">All Districts / Cities</option>';
                if (Array.isArray(data.cities) && data.cities.length > 0) {
                    data.cities.forEach(district => {
                        const option = document.createElement('option');
                        option.value = district;
                        option.textContent = district;
                        if (previousCity && district.toLowerCase() === previousCity.toLowerCase()) {
                            option.selected = true;
                        }
                        districtFilter.appendChild(option);
                    });
                }
            })
            .catch(error => {
                console.error('Error fetching districts:', error);
                districtFilter.innerHTML = '<option value="">All Districts / Cities</option>';
            })
            .finally(() => {
                districtFilter.disabled = false;
            });
        }
    </script>
@endsection
