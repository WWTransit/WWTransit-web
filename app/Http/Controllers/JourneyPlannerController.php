<?php

namespace App\Http\Controllers;

use App\Services\Transitous;
use Illuminate\Contracts\View\View;

class JourneyPlannerController extends Controller
{
    public function __construct(private Transitous $transitous) {}

    public function transitous(): View
    {
        return view('transitous-planner');
    }
}
