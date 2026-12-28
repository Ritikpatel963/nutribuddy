<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Storefront\TestimonialPageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TestimonialsController extends Controller
{
    public function index(Request $request, TestimonialPageService $service): View
    {
        return view('frontend.storefront.pages.testimonials', $service->build($request));
    }
}
