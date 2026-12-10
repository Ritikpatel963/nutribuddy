@extends('layouts.user-panel')
@section('title', 'My Returns — NutriBuddy Kids')
@section('panel-page-class', 'panel-returns')
@section('panel-content')

    <div class="page">
        @if(session('success'))
            <div class="alert alert-success" style="background: #e8f5e9; color: #2e7d32; padding: 15px; border-radius: 10px; margin-bottom: 20px;">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger" style="background: #ffebee; color: #c62828; padding: 15px; border-radius: 10px; margin-bottom: 20px;">
                {{ session('error') }}
            </div>
        @endif

        <div class="fade-in d1">
            @forelse($returns as $return)
                <div class="return-item-card">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px;">
                                <span style="font-family: 'Fredoka One', cursive; font-size: 1.3rem; color: var(--dk);">#{{ $return->return_number }}</span>
                                <span class="status-badge {{ $return->status === 'completed' ? 's-delivered' : ($return->status === 'rejected' ? 's-cancelled' : ($return->status === 'refund_processed' ? 's-shipped' : 's-pending')) }}"
                                    style="font-size: 0.75rem; padding: 6px 14px; border-radius: 50px; font-weight: 800; letter-spacing: 0.5px; display: inline-flex; align-items: center; gap: 6px;">
                                    {{ strtoupper(\App\Support\OrderFlow::returnStatusLabel($return->status)) }}
                                </span>
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 6px;">
                                <p style="margin: 0; color: #555; font-size: 0.95rem; font-weight: 600;">
                                    Reference Order: <a href="{{ route('user.orders.detail-page', $return->order_id) }}" style="color: var(--pk); text-decoration: none; border-bottom: 1px dashed var(--pk);">#{{ $return->order->order_number }}</a>
                                </p>
                                <p style="margin: 0; font-size: 0.85rem; color: #999; display: flex; align-items: center; gap: 5px;">
                                    <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 11h18" /></svg> Requested on {{ $return->created_at->format('d M Y, h:i A') }}
                                </p>
                            </div>
                        </div>
                        <div style="text-align: right; background: var(--cr); padding: 12px 20px; border-radius: 15px; border: 1.5px solid var(--border);">
                            <div style="font-family: 'Fredoka One', cursive; color: var(--pk); font-size: 1.4rem; margin-bottom: 2px;">
                                ₹{{ number_format($return->refund_amount, 2) }}
                            </div>
                            <span style="font-size: 0.7rem; color: #888; font-weight: 800; text-transform: uppercase; letter-spacing: 1px;">Refund Amount</span>
                        </div>
                    </div>

                    <div style="background: #fdfdfd; border-radius: 18px; padding: 20px; margin-bottom: 20px; border: 1.5px solid var(--border); position: relative;">
                        <!-- Return Status Timeline with Dropdown -->
                        <div style="margin-bottom: 20px;">
                            <strong style="display: flex; align-items: center; gap: 6px; font-size: 0.75rem; color: #aaa; text-transform: uppercase; margin-bottom: 15px; letter-spacing: 0.5px;">
                                <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></svg> Return Progress
                            </strong>
                            <div style="background: white; border: 1.5px solid var(--border); border-radius: 14px; padding: 20px; position: relative;">
                                <!-- Visual Timeline -->
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                                    @php
                                        $stages = [
                                            'pending' => ['name' => 'Requested', 'color' => '#fff3cd'],
                                            'approved' => ['name' => 'Approved', 'color' => '#d1fae5'],
                                            'pickup_scheduled' => ['name' => 'Pickup Scheduled', 'color' => '#fef3c7'],
                                            'pickup_done' => ['name' => 'Pickup Done', 'color' => '#e0f2fe'],
                                            'in_transit' => ['name' => 'In Transit', 'color' => '#cfe2ff'],
                                            'product_received' => ['name' => 'Product Received', 'color' => '#e2e3e5'],
                                            'refund_processed' => ['name' => 'Refund Processed', 'color' => '#ede9fe'],
                                            'completed' => ['name' => 'Refund Completed', 'color' => '#d1e7dd'],
                                        ];
                                        $stageOrder = \App\Support\OrderFlow::RETURN_PROGRESS_STAGES;
                                        $normalizedStage = $return->status === 'received' ? 'product_received' : $return->status;
                                        $currentIndex = array_search($normalizedStage, $stageOrder);
                                    @endphp
                                    
                                    @foreach($stageOrder as $index => $stage)
                                        @php
                                            $stageInfo = $stages[$stage];
                                            $isCompleted = $currentIndex !== false && $index <= $currentIndex;
                                            $isCurrent = $currentIndex !== false && $index === $currentIndex;
                                        @endphp
                                        <div style="flex: 1; display: flex; flex-direction: column; align-items: center; position: relative;">
                                            <!-- Stage Circle -->
                                            <div style="width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: {{ $isCompleted ? 'var(--pu)' : '#9ca3af' }}; background: {{ $isCompleted ? $stageInfo['color'] : '#f0f0f0' }}; border: 2.5px solid {{ $isCompleted ? ($isCurrent ? 'var(--pk)' : 'var(--mn)') : '#ddd' }}; margin-bottom: 10px; box-shadow: {{ $isCurrent ? '0 0 15px rgba(255, 77, 143, 0.3)' : 'none' }}; transition: all 0.3s;">
                                                <svg class="return-page-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                                    @switch($stage)
                                                        @case('pending')<circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />@break
                                                        @case('approved')<circle cx="12" cy="12" r="9" /><path d="m7.5 12.5 3 3 6-7" />@break
                                                        @case('pickup_scheduled')<rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" />@break
                                                        @case('pickup_done')<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" /><path d="m9 12 2 2 4-4" />@break
                                                        @case('in_transit')<path d="M10 17h4V5H2v12h3" /><path d="M20 17h2v-3.3a4 4 0 0 0-1.2-2.9L19 9h-5" /><circle cx="7.5" cy="17.5" r="2.5" /><circle cx="17.5" cy="17.5" r="2.5" />@break
                                                        @case('product_received')<path d="m3 7 9-4 9 4-9 4-9-4Z" /><path d="M3 7v10l9 4 9-4V7M12 11v10" />@break
                                                        @case('refund_processed')<rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18" />@break
                                                        @case('completed')<circle cx="12" cy="12" r="9" /><path d="m8 12 2.5 2.5L16 9" />@break
                                                    @endswitch
                                                </svg>
                                            </div>
                                            <!-- Stage Label -->
                                            <span style="font-size: 0.75rem; font-weight: {{ $isCompleted ? '800' : '600' }}; color: {{ $isCompleted ? 'var(--dk)' : '#999' }}; text-align: center; max-width: 90px; line-height: 1.3;">
                                                {{ $stageInfo['name'] }}
                                            </span>
                                            <!-- Connector Line -->
                                            @if($index < count($stageOrder) - 1)
                                                <div style="position: absolute; top: 25px; left: 60%; width: 40%; height: 3px; background: {{ $index < $currentIndex ? 'var(--mn)' : '#ddd' }}; z-index: -1;"></div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div style="margin-bottom: 15px;">
                            <strong style="display: flex; align-items: center; gap: 6px; font-size: 0.75rem; color: #aaa; text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px;">
                                <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z" /></svg> Reason & Comments
                            </strong>
                            <p style="margin: 0; color: var(--dk); font-weight: 700; font-size: 1rem; line-height: 1.5;">{{ $return->reason }}</p>
                        </div>
                        
                        @if($return->refund_arn || $return->refund_completed_at)
                            <div style="margin-top: 12px; padding: 12px 14px; border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0; font-size: 0.88rem; color: #065f46;">
                                <strong>Refund Completed:</strong>
                                @if($return->refund_completed_at)
                                    Settled on {{ $return->refund_completed_at->format('d M Y, h:i A') }}
                                @endif
                                @if($return->refund_arn)
                                    · Bank Reference (ARN): <code>{{ $return->refund_arn }}</code>
                                @endif
                            </div>
                        @endif

                        @if($return->histories && $return->histories->isNotEmpty())
                            <div style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed #eee;">
                                <strong style="display: flex; align-items: center; gap: 6px; font-size: 0.75rem; color: #888; text-transform: uppercase; margin-bottom: 10px; letter-spacing: 0.5px;">
                                    Activity Timeline
                                </strong>
                                <div style="display: flex; flex-direction: column; gap: 8px;">
                                    @foreach($return->histories->whereIn('event_type', ['requested', 'status_change', 'refund_queued', 'refund_completed'])->take(6) as $hist)
                                        <div style="background: #fff; border: 1px solid #f0ecf6; border-radius: 10px; padding: 10px 12px; font-size: 0.85rem;">
                                            <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                                <strong style="color: var(--dk);">{{ \App\Support\OrderFlow::returnStatusLabel($hist->to_status) }}</strong>
                                                <span style="color: #888; font-size: 0.78rem;">{{ optional($hist->created_at)->format('d M Y, h:i A') }}</span>
                                            </div>
                                            @if($hist->remark)
                                                <div style="color: #555; margin-top: 4px;">{{ $hist->remark }}</div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if($return->admin_note)
                            <div style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed #eee;">
                                <strong style="display: flex; align-items: center; gap: 6px; font-size: 0.75rem; color: var(--mn); text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px;">
                                    <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z" /><path d="m9 12 2 2 4-4" /></svg> Admin Response
                                </strong>
                                <p style="margin: 0; color: #444; font-size: 0.95rem; font-weight: 500; font-style: italic; background: #fff; padding: 10px; border-radius: 10px; border-left: 4px solid var(--mn);">{{ $return->admin_note }}</p>
                            </div>
                        @endif
                    </div>

                    @if($return->media_paths && count($return->media_paths) > 0)
                        <div style="margin-top: 20px;">
                            <strong style="display: flex; align-items: center; gap: 6px; font-size: 0.75rem; color: #aaa; text-transform: uppercase; margin-bottom: 12px; letter-spacing: 0.5px;">
                                <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 4h-4L8 7H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2-3Z" /><circle cx="12" cy="13" r="3" /></svg> Uploaded Media ({{ count($return->media_paths) }})
                            </strong>
                            <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                                @foreach($return->media_paths as $path)
                                    @php
                                        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                                        $isVideo = in_array($extension, ['mp4', 'mov', 'avi', 'wmv']);
                                    @endphp
                                    <div class="media-preview" style="width: 110px; height: 110px; border-radius: 16px; overflow: hidden; border: 2.5px solid var(--border); position: relative; background: #fafafa;">
                                        @if($isVideo)
                                            <video src="{{ asset('storage/' . $path) }}" style="width: 100%; height: 100%; object-fit: cover;"></video>
                                            <div style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,0.25);">
                                                <svg class="return-page-icon" viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" /><path d="m10 8 6 4-6 4V8Z" /></svg>
                                            </div>
                                        @else
                                            <img src="{{ asset('storage/' . $path) }}" alt="Return proof" style="width: 100%; height: 100%; object-fit: cover;" onclick="window.open('{{ asset('storage/' . $path) }}', '_blank')">
                                        @endif
                                        <a href="{{ asset('storage/' . $path) }}" target="_blank" rel="noopener noreferrer" aria-label="Open return attachment" style="position: absolute; bottom: 8px; right: 8px; background: #fff; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; text-decoration: none; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border: 1px solid #eee;"><svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7" /><path d="m20 20-4-4" /></svg></a>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div style="text-align: center; padding: 100px 20px; background: #fff; border-radius: 30px; border: 2.5px dashed var(--border);">
                    <div style="margin-bottom: 30px; color: var(--pu);"><svg class="return-page-icon" viewBox="0 0 24 24" width="72" height="72" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m3 7 9-4 9 4-9 4-9-4Z" /><path d="M3 7v10l9 4 9-4V7M12 11v10" /></svg></div>
                    <h3 style="font-family: 'Fredoka One', cursive; color: var(--dk); font-size: 1.8rem; margin-bottom: 15px;">No return requests yet</h3>
                    <p style="color: #999; font-size: 1.1rem; max-width: 500px; margin: 0 auto 30px; line-height: 1.6;">If you have any issues with your products, you can request a return from your order history within 7 days of delivery.</p>
                    <a href="{{ route('order') }}" style="text-decoration: none; display: inline-flex; align-items: center; gap: 10px; padding: 18px 40px; border-radius: 50px; background: linear-gradient(135deg, var(--pk), var(--pkd)); color: #fff; font-weight: 900; font-size: 1.1rem; box-shadow: 0 10px 25px rgba(255, 77, 143, 0.4); transition: transform 0.2s;">
                        <svg class="return-page-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" /><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6" /></svg> View My Orders
                    </a>
                </div>
            @endforelse

            <div style="margin-top: 40px;">
                {{ $returns->links() }}
            </div>
        </div>
    </div>
@endsection
